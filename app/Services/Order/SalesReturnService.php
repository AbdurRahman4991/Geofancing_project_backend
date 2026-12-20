<?php

namespace App\Services\Order;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\ProductStock;
use App\Models\SalesReturn;
use App\Services\Hierarchy\HierarchyAccessService;
use App\Traits\ScopesCompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SalesReturnService
{
    use ScopesCompanyAccess;

    public function __construct(private readonly HierarchyAccessService $hierarchyAccess) {}

    public function index(Request $request)
    {
        $query = $this->returnQuery($this->companyId($request))
            ->with(['invoice:id,invoice_number,total,paid_amount,returned_amount,status', 'warehouse:id,warehouse_name', 'items.product:id,product_name']);
        if ($request->filled('invoice_id')) {
            $query->where('invoice_id', $request->integer('invoice_id'));
        }
        return $query->latest('id')->paginate(min(max($request->integer('per_page', 10), 1), 100))->withQueryString();
    }

    public function show(Request $request, int $id): SalesReturn
    {
        return $this->returnQuery($this->companyId($request))
            ->with(['invoice:id,invoice_number,total,paid_amount,returned_amount,status', 'warehouse:id,warehouse_name', 'items.product:id,product_name'])
            ->findOrFail($id);
    }

    public function store(Request $request, int $invoiceId): SalesReturn
    {
        $data = $request->validate([
            'return_date' => ['sometimes', 'date'],
            'reason' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.invoice_item_id' => ['required', 'integer', 'distinct', 'exists:invoice_items,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
        ]);
        $companyId = $this->companyId($request);

        return DB::transaction(function () use ($request, $data, $invoiceId, $companyId) {
            $invoice = $this->invoiceQuery($companyId)->lockForUpdate()->findOrFail($invoiceId);
            $invoice->load(['items', 'challan']);
            $challan = $invoice->challan;
            if (!$challan?->warehouse_id) {
                throw ValidationException::withMessages(['invoice_id' => 'The invoice delivery challan has no warehouse. Sales return cannot update stock.']);
            }

            $return = SalesReturn::create([
                'company_id' => $companyId,
                'invoice_id' => $invoice->id,
                'delivery_challan_id' => $challan->id,
                'warehouse_id' => $challan->warehouse_id,
                'created_by' => $request->user()->id,
                'return_number' => 'SR-' . now()->format('Ymd') . '-' . Str::upper(Str::random(8)),
                'return_date' => $data['return_date'] ?? now()->toDateString(),
                'reason' => $data['reason'] ?? null,
                'return_amount' => 0,
            ]);

            $subtotalReturn = 0.0;
            foreach ($data['items'] as $line) {
                /** @var InvoiceItem|null $invoiceItem */
                $invoiceItem = $invoice->items->firstWhere('id', (int) $line['invoice_item_id']);
                if (!$invoiceItem) {
                    throw ValidationException::withMessages(['items' => 'Every returned item must belong to this invoice.']);
                }

                $previouslyReturned = (float) DB::table('sales_return_items')
                    ->join('sales_returns', 'sales_returns.id', '=', 'sales_return_items.sales_return_id')
                    ->where('sales_returns.invoice_id', $invoice->id)
                    ->where('sales_return_items.invoice_item_id', $invoiceItem->id)
                    ->sum('sales_return_items.quantity');
                $quantity = (float) $line['quantity'];
                if ($previouslyReturned + $quantity > (float) $invoiceItem->quantity) {
                    throw ValidationException::withMessages(['items' => 'Return quantity cannot exceed the invoice quantity that has not already been returned.']);
                }

                $stock = ProductStock::query()
                    ->where('company_id', $companyId)
                    ->where('warehouse_id', $challan->warehouse_id)
                    ->where('product_id', $invoiceItem->product_id)
                    ->lockForUpdate()
                    ->first();
                if (!$stock) {
                    throw ValidationException::withMessages(['items' => 'No stock record exists for a returned product in the original warehouse.']);
                }

                $lineAmount = round($quantity * (float) $invoiceItem->unit_price, 2);
                $subtotalReturn += $lineAmount;
                $return->items()->create([
                    'invoice_item_id' => $invoiceItem->id,
                    'product_id' => $invoiceItem->product_id,
                    'quantity' => number_format($quantity, 3, '.', ''),
                    'unit_price' => $invoiceItem->unit_price,
                    'line_total' => number_format($lineAmount, 2, '.', ''),
                ]);
                $stock->quantity = round((float) $stock->quantity + $quantity, 3);
                $stock->save();
            }

            $subtotal = (float) $invoice->subtotal;
            $discountShare = $subtotal > 0 ? $subtotalReturn * (float) $invoice->discount / $subtotal : 0;
            $taxShare = $subtotal > 0 ? $subtotalReturn * (float) $invoice->tax / $subtotal : 0;
            $returnAmount = round($subtotalReturn - $discountShare + $taxShare, 2);
            $return->update(['return_amount' => number_format($returnAmount, 2, '.', '')]);

            $invoice->returned_amount = round((float) $invoice->returned_amount + $returnAmount, 2);
            $invoice->status = ((float) $invoice->paid_amount + (float) $invoice->returned_amount) >= (float) $invoice->total
                ? 'paid'
                : ((float) $invoice->paid_amount > 0 ? 'partial' : 'unpaid');
            $invoice->save();

            return $return->load(['invoice:id,invoice_number,total,paid_amount,returned_amount,status', 'warehouse:id,warehouse_name', 'items.product:id,product_name']);
        });
    }

    private function invoiceQuery(int $companyId): Builder
    {
        return Invoice::query()->where('company_id', $companyId)
            ->whereHas('challan.order', fn (Builder $query) => $query->whereIn(
                'geofence_id',
                $this->hierarchyAccess->accessibleGeofences()->where('geofences.company_id', $companyId)->select('geofences.id')
            ));
    }

    private function returnQuery(int $companyId): Builder
    {
        return SalesReturn::query()->where('company_id', $companyId)
            ->whereHas('invoice.challan.order', fn (Builder $query) => $query->whereIn(
                'geofence_id',
                $this->hierarchyAccess->accessibleGeofences()->where('geofences.company_id', $companyId)->select('geofences.id')
            ));
    }

    private function companyId(Request $request): int
    {
        $user = $request->user();
        $companyId = $user?->hasRole('Super-Admin')
            ? ($request->input('company_id') ?? $request->query('company_id'))
            : ($user?->company_id ?? $user?->employee?->company_id);
        abort_unless($companyId, 422, 'A company_id is required for this account.');
        return (int) $companyId;
    }
}

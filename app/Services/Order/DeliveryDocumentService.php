<?php

namespace App\Services\Order;

use App\Models\DeliveryChallan;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\ProductStock;
use App\Models\Warehouse;
use App\Services\Hierarchy\HierarchyAccessService;
use App\Traits\ScopesCompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DeliveryDocumentService
{
    use ScopesCompanyAccess;

    public function __construct(private readonly HierarchyAccessService $hierarchyAccess) {}

    public function challans(Request $request)
    {
        return $this->challanQuery($this->companyId($request))
            ->with(['order.geofence:id,firm_name,address', 'warehouse:id,warehouse_name', 'items.product:id,product_name', 'invoice'])
            ->latest()->paginate(min(max($request->integer('per_page', 10), 1), 100))->withQueryString();
    }

    public function challan(Request $request, int $id): DeliveryChallan
    {
        return $this->challanQuery($this->companyId($request))
            ->with(['order.geofence:id,firm_name,address', 'warehouse:id,warehouse_name', 'items.product:id,product_name', 'invoice'])
            ->findOrFail($id);
    }

    public function createChallan(Request $request, int $orderId): DeliveryChallan
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'challan_date' => ['sometimes', 'date'],
            'receiver_name' => ['nullable', 'string', 'max:255'],
            'vehicle_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);
        $companyId = $this->companyId($request);

        return DB::transaction(function () use ($request, $data, $orderId, $companyId) {
            if (!Warehouse::query()->where('company_id', $companyId)->whereKey($data['warehouse_id'])->exists()) {
                throw ValidationException::withMessages(['warehouse_id' => 'The selected warehouse does not belong to this company.']);
            }

            $order = $this->orderQuery($companyId)->with('items')->lockForUpdate()->findOrFail($orderId);
            if (!in_array($order->status, ['confirmed', 'processing', 'completed', 'delivered'], true)) {
                throw ValidationException::withMessages(['order_id' => 'Only confirmed or processing orders can be delivered.']);
            }

            $challan = DeliveryChallan::create([
                'company_id' => $companyId,
                'order_id' => $order->id,
                'warehouse_id' => $data['warehouse_id'],
                'created_by' => $request->user()->id,
                'challan_number' => 'DC-' . now()->format('Ymd') . '-' . Str::upper(Str::random(8)),
                'challan_date' => $data['challan_date'] ?? now()->toDateString(),
                'status' => 'delivered',
                'receiver_name' => $data['receiver_name'] ?? null,
                'vehicle_number' => $data['vehicle_number'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['items'] as $item) {
                $orderedItem = $order->items->firstWhere('product_id', (int) $item['product_id']);
                if (!$orderedItem) {
                    throw ValidationException::withMessages(['items' => 'Every delivered product must belong to this order.']);
                }
                $alreadyDelivered = (float) DeliveryChallan::query()
                    ->where('order_id', $order->id)
                    ->whereHas('items', fn (Builder $q) => $q->where('product_id', $item['product_id']))
                    ->with('items')->get()->flatMap->items
                    ->where('product_id', (int) $item['product_id'])->sum(fn ($row) => (float) $row->quantity);
                if ($alreadyDelivered + (float) $item['quantity'] > (float) $orderedItem->quantity) {
                    throw ValidationException::withMessages(['items' => 'Delivered quantity cannot exceed the remaining ordered quantity.']);
                }
                $stock = ProductStock::query()
                    ->where('company_id', $companyId)
                    ->where('warehouse_id', $data['warehouse_id'])
                    ->where('product_id', (int) $item['product_id'])
                    ->lockForUpdate()
                    ->first();

                if (!$stock) {
                    throw ValidationException::withMessages(['items' => 'No stock record exists for product ID ' . $item['product_id'] . ' in the selected warehouse.']);
                }

                $availableQuantity = (float) $stock->quantity - (float) $stock->reserved_quantity;
                if ((float) $item['quantity'] > $availableQuantity) {
                    throw ValidationException::withMessages(['items' => 'Insufficient available stock for product ID ' . $item['product_id'] . '.']);
                }

                $challan->items()->create(['product_id' => $item['product_id'], 'quantity' => $item['quantity']]);
                $stock->quantity = round((float) $stock->quantity - (float) $item['quantity'], 3);
                $stock->save();
            }

            return $challan->load(['order.geofence:id,firm_name,address', 'warehouse:id,warehouse_name', 'items.product:id,product_name']);
        });
    }

    public function invoices(Request $request)
    {
        return $this->invoiceQuery($this->companyId($request))
            ->with([
                'challan.order.geofence:id,firm_name,address',
                'items.product:id,product_name',
                'salesReturns:id,invoice_id,return_number,return_date,return_amount,reason',
                'salesReturns.items.product:id,product_name',
            ])
            ->latest()->paginate(min(max($request->integer('per_page', 10), 1), 100))->withQueryString();
    }

    public function invoice(Request $request, int $id): Invoice
    {
        return $this->invoiceQuery($this->companyId($request))
            ->with([
                'challan.order.geofence:id,firm_name,address',
                'items.product:id,product_name',
                'salesReturns:id,invoice_id,return_number,return_date,return_amount,reason',
                'salesReturns.items.product:id,product_name',
            ])
            ->findOrFail($id);
    }

    public function createInvoice(Request $request, int $challanId): Invoice
    {
        $data = $request->validate([
            'invoice_date' => ['sometimes', 'date'],
            'discount' => ['sometimes', 'numeric', 'min:0'],
            'tax' => ['sometimes', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $companyId = $this->companyId($request);

        return DB::transaction(function () use ($request, $data, $challanId, $companyId) {
            $challan = $this->challanQuery($companyId)->with(['items', 'order.items'])->lockForUpdate()->findOrFail($challanId);
            if ($challan->invoice()->exists()) {
                throw ValidationException::withMessages(['delivery_challan_id' => 'An invoice already exists for this delivery challan.']);
            }
            $subtotal = 0;
            $lines = [];
            foreach ($challan->items as $item) {
                $orderedItem = $challan->order->items->firstWhere('product_id', $item->product_id);
                $price = (float) $orderedItem->unit_price;
                $lineTotal = round((float) $item->quantity * $price, 2);
                $subtotal += $lineTotal;
                $lines[] = ['product_id' => $item->product_id, 'quantity' => $item->quantity, 'unit_price' => $price, 'line_total' => $lineTotal];
            }
            $discount = (float) ($data['discount'] ?? 0);
            if ($discount > $subtotal) {
                throw ValidationException::withMessages(['discount' => 'Discount cannot exceed the subtotal.']);
            }
            $tax = (float) ($data['tax'] ?? 0);
            $invoice = Invoice::create([
                'company_id' => $companyId,
                'delivery_challan_id' => $challan->id,
                'created_by' => $request->user()->id,
                'invoice_number' => 'INV-' . now()->format('Ymd') . '-' . Str::upper(Str::random(8)),
                'invoice_date' => $data['invoice_date'] ?? now()->toDateString(),
                'subtotal' => round($subtotal, 2),
                'discount' => round($discount, 2),
                'tax' => round($tax, 2),
                'total' => round($subtotal - $discount + $tax, 2),
                'paid_amount' => 0,
                'status' => 'unpaid',
                'notes' => $data['notes'] ?? null,
            ]);
            $invoice->items()->createMany($lines);
            return $invoice->load(['challan.order.geofence:id,firm_name,address', 'items.product:id,product_name']);
        });
    }

    public function payments(Request $request, int $invoiceId)
    {
        $invoice = $this->invoiceQuery($this->companyId($request))->findOrFail($invoiceId);
        return $invoice->payments()->with('receivedBy:id,name')->orderByDesc('payment_date')->orderByDesc('id')->paginate(50);
    }

    public function recordPayment(Request $request, int $invoiceId): Invoice
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'payment_date' => ['sometimes', 'date'],
            'payment_method' => ['required', 'string', 'in:cash,bank_transfer,mobile_banking,card,cheque,other'],
            'reference_number' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $companyId = $this->companyId($request);

        return DB::transaction(function () use ($request, $data, $invoiceId, $companyId) {
            $invoice = $this->invoiceQuery($companyId)->lockForUpdate()->findOrFail($invoiceId);
            $amount = (float) $data['amount'];
            $balance = round((float) $invoice->total - (float) $invoice->returned_amount - (float) $invoice->paid_amount, 2);
            if ($amount > $balance) {
                throw ValidationException::withMessages(['amount' => ['Payment cannot exceed the outstanding balance of ' . number_format($balance, 2) . '.']]);
            }

            $invoice->payments()->create([
                'received_by' => $request->user()->id,
                'amount' => number_format($amount, 2, '.', ''),
                'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                'payment_method' => $data['payment_method'],
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $invoice->paid_amount = round((float) $invoice->paid_amount + $amount, 2);
            $invoice->status = ((float) $invoice->paid_amount + (float) $invoice->returned_amount) >= (float) $invoice->total ? 'paid' : 'partial';
            $invoice->save();

            return $invoice->load(['challan.order.geofence:id,firm_name,address', 'items.product:id,product_name', 'payments.receivedBy:id,name']);
        });
    }

    private function orderQuery(int $companyId): Builder
    {
        $accessible = $this->hierarchyAccess->accessibleGeofencesForCompany($companyId)->select('geofences.id');
        $query = Order::query()->where('orders.company_id', $companyId)->whereIn('orders.geofence_id', $accessible);
        return $this->scopeToCurrentCompany($query);
    }

    private function challanQuery(int $companyId): Builder
    {
        return DeliveryChallan::query()->where('company_id', $companyId)->whereHas('order', fn (Builder $q) => $q->whereIn('geofence_id', $this->hierarchyAccess->accessibleGeofencesForCompany($companyId)->select('geofences.id')));
    }

    private function invoiceQuery(int $companyId): Builder
    {
        return Invoice::query()->where('company_id', $companyId)->whereHas('challan.order', fn (Builder $q) => $q->whereIn('geofence_id', $this->hierarchyAccess->accessibleGeofencesForCompany($companyId)->select('geofences.id')));
    }

    private function companyId(Request $request): int
    {
        $user = $request->user();
        $companyId = $user?->hasRole('Super-Admin') ? ($request->input('company_id') ?? $request->query('company_id')) : ($user?->company_id ?? $user?->employee?->company_id);
        abort_unless($companyId, 422, 'A company_id is required for this account.');
        return (int) $companyId;
    }
}

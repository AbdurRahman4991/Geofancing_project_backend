<?php

namespace App\Services\Order;

use App\Models\Geofence;
use App\Models\Invoice;
use App\Services\Hierarchy\HierarchyAccessService;
use App\Traits\ScopesCompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerLedgerService
{
    use ScopesCompanyAccess;

    public function __construct(private readonly HierarchyAccessService $hierarchyAccess) {}

    public function index(Request $request)
    {
        $companyId = $this->companyId($request);
        $accessible = $this->hierarchyAccess->accessibleGeofencesForCompany($companyId)->select('geofences.id');
        $invoiceTotals = DB::table('invoices')
            ->join('delivery_challans', 'delivery_challans.id', '=', 'invoices.delivery_challan_id')
            ->join('orders', 'orders.id', '=', 'delivery_challans.order_id')
            ->where('invoices.company_id', $companyId)
            ->whereIn('orders.geofence_id', $accessible)
            ->groupBy('orders.geofence_id')
            ->selectRaw('orders.geofence_id, SUM(invoices.total) as sales, SUM(invoices.paid_amount) as paid, SUM(invoices.returned_amount) as returned');

        $query = $this->hierarchyAccess->accessibleGeofencesForCompany($companyId)
            ->leftJoinSub($invoiceTotals, 'ledger_totals', fn ($join) => $join->on('ledger_totals.geofence_id', '=', 'geofences.id'))
            ->select([
                'geofences.id', 'geofences.customer_code', 'geofences.firm_name', 'geofences.address',
                DB::raw('COALESCE(ledger_totals.sales, 0) as sales'),
                DB::raw('COALESCE(ledger_totals.paid, 0) as paid'),
                DB::raw('COALESCE(ledger_totals.returned, 0) as returned'),
                DB::raw('COALESCE(ledger_totals.sales, 0) - COALESCE(ledger_totals.paid, 0) - COALESCE(ledger_totals.returned, 0) as due'),
            ]);
        if ($request->filled('search')) {
            $search = '%' . trim($request->string('search')->toString()) . '%';
            $query->where(fn ($q) => $q->where('geofences.firm_name', 'like', $search)->orWhere('geofences.customer_code', 'like', $search));
        }

        return $query->orderBy('geofences.firm_name')
            ->paginate(min(max($request->integer('per_page', 20), 1), 100))->withQueryString()
            ->through(function ($customer) {
                foreach (['sales', 'paid', 'returned', 'due'] as $amount) {
                    $customer->{$amount} = number_format((float) $customer->{$amount}, 2, '.', '');
                }
                return $customer;
            });
    }

    public function show(Request $request, int $customerId): array
    {
        $data = $request->validate([
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);
        $companyId = $this->companyId($request);
        $customer = $this->hierarchyAccess->accessibleGeofencesForCompany($companyId)->findOrFail($customerId);

        $base = $this->invoiceQuery($companyId)->whereHas('challan.order', fn (Builder $query) => $query->where('geofence_id', $customer->id));
        $entries = collect();

        foreach ((clone $base)->with('challan:id,order_id')->get(['id', 'delivery_challan_id', 'invoice_number', 'invoice_date', 'total']) as $invoice) {
            $entries->push([
                'date' => $invoice->invoice_date->toDateString(), 'type' => 'invoice',
                'reference' => $invoice->invoice_number, 'invoice_id' => $invoice->id,
                'debit' => (float) $invoice->total, 'credit' => 0.0,
            ]);
        }
        $paymentQuery = \App\Models\InvoicePayment::query()->whereIn('invoice_id', (clone $base)->select('invoices.id'));
        foreach ($paymentQuery->with('invoice:id,invoice_number')->get() as $payment) {
            $entries->push([
                'date' => $payment->payment_date->toDateString(), 'type' => 'payment',
                'reference' => $payment->reference_number ?: $payment->invoice?->invoice_number,
                'invoice_id' => $payment->invoice_id, 'debit' => 0.0, 'credit' => (float) $payment->amount,
            ]);
        }
        $returnQuery = \App\Models\SalesReturn::query()->whereIn('invoice_id', (clone $base)->select('invoices.id'));
        foreach ($returnQuery->with('invoice:id,invoice_number')->get() as $return) {
            $entries->push([
                'date' => $return->return_date->toDateString(), 'type' => 'sales_return',
                'reference' => $return->return_number, 'invoice_id' => $return->invoice_id,
                'invoice_number' => $return->invoice?->invoice_number,
                'debit' => 0.0, 'credit' => (float) $return->return_amount,
            ]);
        }

        $entries = $entries->sortBy(fn (array $entry) => $entry['date'] . ':' . ($entry['type'] === 'invoice' ? '0' : '1') . ':' . $entry['reference'])->values();
        $from = $data['from'] ?? null;
        $to = $data['to'] ?? null;
        $opening = 0.0;
        if ($from) {
            foreach ($entries->filter(fn (array $entry) => $entry['date'] < $from) as $entry) {
                $opening += $entry['debit'] - $entry['credit'];
            }
        }
        $visible = $entries->filter(fn (array $entry) => (!$from || $entry['date'] >= $from) && (!$to || $entry['date'] <= $to));
        $balance = $opening;
        $transactions = $visible->map(function (array $entry) use (&$balance) {
            $balance = round($balance + $entry['debit'] - $entry['credit'], 2);
            $entry['balance'] = number_format($balance, 2, '.', '');
            $entry['debit'] = number_format($entry['debit'], 2, '.', '');
            $entry['credit'] = number_format($entry['credit'], 2, '.', '');
            return $entry;
        })->values();

        return [
            'customer' => $customer->only(['id', 'customer_code', 'firm_name', 'address']),
            'period' => ['from' => $from, 'to' => $to],
            'opening_balance' => number_format($opening, 2, '.', ''),
            'transactions' => $transactions,
            'closing_balance' => number_format($balance, 2, '.', ''),
        ];
    }

    private function invoiceQuery(int $companyId): Builder
    {
        return Invoice::query()->where('company_id', $companyId)
            ->whereHas('challan.order', fn (Builder $query) => $query->whereIn(
                'geofence_id',
                $this->hierarchyAccess->accessibleGeofencesForCompany($companyId)->select('geofences.id')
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

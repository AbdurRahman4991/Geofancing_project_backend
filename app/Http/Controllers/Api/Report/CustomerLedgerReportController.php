<?php

namespace App\Http\Controllers\Api\Report;

use App\Http\Controllers\Controller;
use App\Services\Hierarchy\HierarchyAccessService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CustomerLedgerReportController extends Controller
{
    public function index(Request $request, HierarchyAccessService $hierarchyAccess)
    {
        abort_unless($request->user()?->can('order-report.view'), 403, 'You do not have permission to view customer ledger reports.');

        $user = $request->user();
        $isSuperAdmin = $user->hasAnyRole(['Super-Admin', 'super-admin']);
        $companyId = $isSuperAdmin
            ? $request->input('company_id')
            : ($user->company_id ?? $user->employee?->company_id);

        $validated = $request->validate([
            'company_id' => [$isSuperAdmin ? 'required' : 'prohibited', 'integer', 'exists:companies,id'],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'status' => ['nullable', Rule::in(['paid', 'unpaid', 'due'])],
            'search' => ['nullable', 'string', 'max:150'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'export' => ['nullable', Rule::in(['pdf'])],
        ]);

        abort_unless($companyId, 422, 'A company_id is required for this account.');
        $companyId = (int) $companyId;
        $fromDate = Carbon::parse($validated['from_date'] ?? now()->startOfMonth()->toDateString())->toDateString();
        $toDate = Carbon::parse($validated['to_date'] ?? now()->endOfMonth()->toDateString())->toDateString();

        $sales = $this->invoiceTotals($companyId)
            ->whereBetween('invoices.invoice_date', [$fromDate, $toDate])
            ->groupBy('orders.geofence_id')
            ->selectRaw('orders.geofence_id, SUM(invoices.total) as amount');

        $payments = $this->transactionTotals($companyId, 'invoice_payments', 'invoice_payments.payment_date', 'invoice_payments.amount')
            ->whereBetween('invoice_payments.payment_date', [$fromDate, $toDate])
            ->groupBy('orders.geofence_id')
            ->selectRaw('orders.geofence_id, SUM(invoice_payments.amount) as amount');

        $returns = $this->transactionTotals($companyId, 'sales_returns', 'sales_returns.return_date', 'sales_returns.return_amount')
            ->whereBetween('sales_returns.return_date', [$fromDate, $toDate])
            ->groupBy('orders.geofence_id')
            ->selectRaw('orders.geofence_id, SUM(sales_returns.return_amount) as amount');

        $openingSales = $this->invoiceTotals($companyId)
            ->where('invoices.invoice_date', '<', $fromDate)
            ->groupBy('orders.geofence_id')
            ->selectRaw('orders.geofence_id, SUM(invoices.total) as amount');
        $openingPayments = $this->transactionTotals($companyId, 'invoice_payments', 'invoice_payments.payment_date', 'invoice_payments.amount')
            ->where('invoice_payments.payment_date', '<', $fromDate)
            ->groupBy('orders.geofence_id')
            ->selectRaw('orders.geofence_id, SUM(invoice_payments.amount) as amount');
        $openingReturns = $this->transactionTotals($companyId, 'sales_returns', 'sales_returns.return_date', 'sales_returns.return_amount')
            ->where('sales_returns.return_date', '<', $fromDate)
            ->groupBy('orders.geofence_id')
            ->selectRaw('orders.geofence_id, SUM(sales_returns.return_amount) as amount');

        $query = $hierarchyAccess->accessibleGeofencesForCompany($companyId)
            ->leftJoinSub($sales, 'period_sales', fn ($join) => $join->on('period_sales.geofence_id', '=', 'geofences.id'))
            ->leftJoinSub($payments, 'period_payments', fn ($join) => $join->on('period_payments.geofence_id', '=', 'geofences.id'))
            ->leftJoinSub($returns, 'period_returns', fn ($join) => $join->on('period_returns.geofence_id', '=', 'geofences.id'))
            ->leftJoinSub($openingSales, 'opening_sales', fn ($join) => $join->on('opening_sales.geofence_id', '=', 'geofences.id'))
            ->leftJoinSub($openingPayments, 'opening_payments', fn ($join) => $join->on('opening_payments.geofence_id', '=', 'geofences.id'))
            ->leftJoinSub($openingReturns, 'opening_returns', fn ($join) => $join->on('opening_returns.geofence_id', '=', 'geofences.id'))
            ->select([
                'geofences.id', 'geofences.customer_code', 'geofences.firm_name', 'geofences.address',
                DB::raw('COALESCE(opening_sales.amount, 0) - COALESCE(opening_payments.amount, 0) - COALESCE(opening_returns.amount, 0) as opening_balance'),
                DB::raw('COALESCE(period_sales.amount, 0) as sales'),
                DB::raw('COALESCE(period_payments.amount, 0) as paid'),
                DB::raw('COALESCE(period_returns.amount, 0) as returned'),
                DB::raw('COALESCE(opening_sales.amount, 0) - COALESCE(opening_payments.amount, 0) - COALESCE(opening_returns.amount, 0) + COALESCE(period_sales.amount, 0) - COALESCE(period_payments.amount, 0) - COALESCE(period_returns.amount, 0) as due'),
            ]);

        if (!empty($validated['search'])) {
            $search = '%' . trim($validated['search']) . '%';
            $query->where(fn ($q) => $q->where('geofences.firm_name', 'like', $search)->orWhere('geofences.customer_code', 'like', $search));
        }

        if (!empty($validated['status'])) {
            $status = $validated['status'];
            $query->whereRaw(match ($status) {
                'paid' => '(COALESCE(opening_sales.amount, 0) - COALESCE(opening_payments.amount, 0) - COALESCE(opening_returns.amount, 0) + COALESCE(period_sales.amount, 0) - COALESCE(period_payments.amount, 0) - COALESCE(period_returns.amount, 0)) <= 0',
                'unpaid' => 'COALESCE(period_payments.amount, 0) <= 0 AND (COALESCE(opening_sales.amount, 0) - COALESCE(opening_payments.amount, 0) - COALESCE(opening_returns.amount, 0) + COALESCE(period_sales.amount, 0) - COALESCE(period_returns.amount, 0)) > 0',
                default => '(COALESCE(opening_sales.amount, 0) - COALESCE(opening_payments.amount, 0) - COALESCE(opening_returns.amount, 0) + COALESCE(period_sales.amount, 0) - COALESCE(period_payments.amount, 0) - COALESCE(period_returns.amount, 0)) > 0 AND COALESCE(period_payments.amount, 0) > 0',
            });
        }

        $query->orderBy('geofences.firm_name');

        if (($validated['export'] ?? null) === 'pdf') {
            $customers = $query->get()->map(fn ($customer) => $this->formatCustomer($customer));
            $summary = $this->summary($customers);
            $company = DB::table('companies')->where('id', $companyId)->first();
            $pdf = Pdf::loadView('reports.customer_ledger_report_pdf', [
                'company' => $company,
                'customers' => $customers,
                'summary' => $summary,
                'filters' => ['from_date' => $fromDate, 'to_date' => $toDate, 'status' => $validated['status'] ?? null],
            ])->setPaper('a4', 'landscape');

            return $pdf->download('customer_ledger_report_' . $fromDate . '_to_' . $toDate . '.pdf');
        }

        $summaryCustomers = (clone $query)->get()->map(fn ($customer) => $this->formatCustomer($customer));
        $customers = (clone $query)->paginate($validated['per_page'] ?? 20)->through(fn ($customer) => $this->formatCustomer($customer));
        $summary = $this->summary($summaryCustomers);

        return response()->json([
            'message' => 'Customer ledger report retrieved successfully.',
            'filters' => ['from_date' => $fromDate, 'to_date' => $toDate, 'status' => $validated['status'] ?? null],
            'summary' => $summary,
            'data' => $customers->items(),
            'pagination' => ['current_page' => $customers->currentPage(), 'per_page' => $customers->perPage(), 'total' => $customers->total(), 'last_page' => $customers->lastPage()],
        ]);
    }

    private function invoiceTotals(int $companyId)
    {
        return DB::table('invoices')
            ->join('delivery_challans', 'delivery_challans.id', '=', 'invoices.delivery_challan_id')
            ->join('orders', 'orders.id', '=', 'delivery_challans.order_id')
            ->where('invoices.company_id', $companyId);
    }

    private function transactionTotals(int $companyId, string $table, string $dateColumn, string $amountColumn)
    {
        return DB::table($table)
            ->join('invoices', 'invoices.id', '=', $table . '.invoice_id')
            ->join('delivery_challans', 'delivery_challans.id', '=', 'invoices.delivery_challan_id')
            ->join('orders', 'orders.id', '=', 'delivery_challans.order_id')
            ->where('invoices.company_id', $companyId);
    }

    private function formatCustomer(object $customer): array
    {
        $opening = (float) $customer->opening_balance;
        $sales = (float) $customer->sales;
        $paid = (float) $customer->paid;
        $returned = (float) $customer->returned;
        $due = (float) $customer->due;
        $status = $due <= 0 ? 'paid' : ($paid <= 0 ? 'unpaid' : 'due');

        return [
            'id' => (int) $customer->id,
            'customer_code' => $customer->customer_code,
            'firm_name' => $customer->firm_name,
            'address' => $customer->address,
            'opening_balance' => number_format($opening, 2, '.', ''),
            'sales' => number_format($sales, 2, '.', ''),
            'paid' => number_format($paid, 2, '.', ''),
            'returned' => number_format($returned, 2, '.', ''),
            'due' => number_format($due, 2, '.', ''),
            'status' => $status,
        ];
    }

    private function summary($customers): array
    {
        return [
            'total_customers' => $customers->count(),
            'paid_customers' => $customers->where('status', 'paid')->count(),
            'unpaid_customers' => $customers->where('status', 'unpaid')->count(),
            'due_customers' => $customers->where('status', 'due')->count(),
            'total_sales' => number_format($customers->sum(fn ($customer) => (float) $customer['sales']), 2, '.', ''),
            'total_paid' => number_format($customers->sum(fn ($customer) => (float) $customer['paid']), 2, '.', ''),
            'total_returned' => number_format($customers->sum(fn ($customer) => (float) $customer['returned']), 2, '.', ''),
            'total_due' => number_format($customers->sum(fn ($customer) => (float) $customer['due']), 2, '.', ''),
        ];
    }
}

<?php

namespace App\Http\Controllers\Api\Order;

use App\Http\Controllers\Controller;
use App\Services\Order\CustomerLedgerService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerLedgerController extends Controller
{
    public function __construct(private readonly CustomerLedgerService $ledger) {}

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->can('order.view'), 403, 'You do not have permission to view customer ledgers.');

        return response()->json(['data' => $this->ledger->index($request)]);
    }

    public function show(Request $request, int $customerId)
    {
        abort_unless(auth()->user()?->can('order.view'), 403, 'You do not have permission to view customer ledgers.');

        $data = $this->ledger->show($request, $customerId);

        if ($request->query('export') === 'pdf') {
            $companyId = auth()->user()?->hasRole('Super-Admin')
                ? $request->integer('company_id')
                : (auth()->user()?->company_id ?? auth()->user()?->employee?->company_id);
            $company = DB::table('companies')->where('id', $companyId)->first();
            $pdf = Pdf::loadView('reports.customer_ledger_pdf', compact('data', 'company'))
                ->setPaper('a4', 'portrait');

            return $pdf->download('customer_ledger_' . $customerId . '.pdf');
        }

        return response()->json(['data' => $data]);
    }
}

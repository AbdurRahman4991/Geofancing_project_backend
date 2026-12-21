<?php

namespace App\Http\Controllers\Api\Order;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Order\DeliveryDocumentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class DeliveryDocumentController extends Controller
{
    public function __construct(private readonly DeliveryDocumentService $documents) {}

    public function challans(Request $request)
    {
        $this->authorizeAction('view');
        return response()->json(['data' => $this->documents->challans($request)]);
    }

    public function showChallan(Request $request, int $id)
    {
        $this->authorizeAction('view');
        return response()->json(['data' => $this->documents->challan($request, $id)]);
    }

    public function printChallan(Request $request, int $id)
    {
        $this->authorizeAction('view');
        $challan = $this->documents->challan($request, $id);
        $company = Company::query()->findOrFail($challan->company_id);
        $pdf = Pdf::loadView('reports.delivery_challan_pdf', compact('company', 'challan'))->setPaper('a4', 'portrait');

        return $pdf->stream($challan->challan_number . '.pdf');
    }

    public function createChallan(Request $request, int $orderId)
    {
        $this->authorizeAction('create');
        return response()->json(['message' => 'Delivery challan created successfully', 'data' => $this->documents->createChallan($request, $orderId)], 201);
    }

    public function invoices(Request $request)
    {
        $this->authorizeAction('view');
        return response()->json(['data' => $this->documents->invoices($request)]);
    }

    public function showInvoice(Request $request, int $id)
    {
        $this->authorizeAction('view');
        return response()->json(['data' => $this->documents->invoice($request, $id)]);
    }

    public function printInvoice(Request $request, int $id)
    {
        $this->authorizeAction('view');
        $invoice = $this->documents->invoice($request, $id);
        $company = Company::query()->findOrFail($invoice->company_id);
        $pdf = Pdf::loadView('reports.invoice_pdf', compact('company', 'invoice'))->setPaper('a4', 'portrait');

        return $pdf->stream($invoice->invoice_number . '.pdf');
    }

    public function createInvoice(Request $request, int $challanId)
    {
        $this->authorizeAction('create');
        return response()->json(['message' => 'Invoice created successfully', 'data' => $this->documents->createInvoice($request, $challanId)], 201);
    }

    public function payments(Request $request, int $invoiceId)
    {
        $this->authorizeAction('view');
        return response()->json(['data' => $this->documents->payments($request, $invoiceId)]);
    }

    public function recordPayment(Request $request, int $invoiceId)
    {
        $this->authorizeAction('create');
        return response()->json(['message' => 'Invoice payment recorded successfully', 'data' => $this->documents->recordPayment($request, $invoiceId)], 201);
    }

    private function authorizeAction(string $action): void
    {
        abort_unless(auth()->user()?->can('order.' . $action), 403, 'You do not have permission to ' . $action . ' delivery documents.');
    }
}

<?php

namespace App\Http\Controllers\Api\MealManagementModule;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\MealManagementModule\MealReceiptService;
use Barryvdh\DomPDF\Facade\Pdf;

class MealReceiptController extends Controller
{
      public function __construct(
        protected MealReceiptService $receiptService
    ) {}

    public function monthlyPdf(Request $request)
    {
        // 1. Request validation
        $data = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'between:1,12'],
        ]);

        // 2. Super Admin হলে company_id validation
        if ($request->user()->hasRole('Super-Admin')) {
            $data['company_id'] = $request->validate([
                'company_id' => ['required', 'integer', 'exists:companies,id'],
            ])['company_id'];
        }

        // 3. Service call
        $result = $this->receiptService->getAllEmployeeMonthlyBills(
            $request,
            $data
        );

        // 4. Generate PDF
        $pdf = Pdf::loadView(
            'meal-management.receipts.all-employee-monthly',
            $result
        )->setPaper('a4', 'portrait');

        return $pdf->download(
            'all-employee-meal-bill-' .
            $data['year'] . '-' .
            str_pad((string) $data['month'], 2, '0', STR_PAD_LEFT) .
            '.pdf'
        );
    }
}

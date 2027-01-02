<?php

namespace App\Services\MealManagementModule;

use App\Models\MealBill;
use App\Models\MealTransaction;
use App\Models\User;
use App\Traits\ScopesCompanyAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class MealReceiptService
{
    use ScopesCompanyAccess;

    public function getAllEmployeeMonthlyBills(
        Request $request,
        array $filters
    ): array {
        $viewer = $request->user();

        if (!$this->isAdmin($viewer)) {
            abort(403, 'You are not authorized to view all employee bills.');
        }

        // Determine company
        if ($viewer->hasRole('Super-Admin')) {
            $companyId = (int) $filters['company_id'];
        } else {
            $companyId = (int) (
                $viewer->company_id
                ?? $viewer->employee?->company_id
            );

            if (!$companyId) {
                abort(422, 'Company ID is required.');
            }
        }

        // Get all employee bills for selected month
        $billsQuery = MealBill::query();

        $this->scopeToCurrentCompany($billsQuery);

        $billsQuery
            ->where('company_id', $companyId)
            ->where('year', $filters['year'])
            ->where('month', $filters['month']);

        if (!empty($filters['user_id'])) {
            $billsQuery->where('user_id', $filters['user_id']);
        }

        $bills = $billsQuery
            ->with('user:id,name,email')
            ->orderBy('user_id')
            ->get();

        // Get all transaction types for the selected month.
        // Advance transactions may not have meal_bill_id.
        $transactionQuery = MealTransaction::query();

        $this->scopeToCurrentCompany($transactionQuery);

       $transactionsQuery = $transactionQuery
        ->where('company_id', $companyId)
        ->whereYear('transaction_date', $filters['year'])
        ->whereMonth('transaction_date', $filters['month'])
        ->whereIn('type', [
            'advance',
            'collection',
            'refund',
            'bill_charge',
        ]);

        // User filter
        if (!empty($filters['user_id'])) {
            $transactionsQuery->where('user_id', $filters['user_id']);
        }

        $transactions = $transactionsQuery
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get()
            ->groupBy('user_id');

        // Attach monthly transactions to each employee's bill
        foreach ($bills as $bill) {
            $bill->setRelation(
                'monthlyTransactions',
                $transactions->get($bill->user_id, collect())
            );
        }

        return [
            'bills' => $bills,
            'year' => (int) $filters['year'],
            'month' => (int) $filters['month'],
            'company_id' => $companyId,
            'total_employees' => $bills->count(),
        ];
    }

    private function isAdmin(User $user): bool
    {
        return $user->hasAnyRole([
            'Super-Admin',
            'Company Admin',
            'admin',
            'Admin',
        ]);
    }
}
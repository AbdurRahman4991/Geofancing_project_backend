<?php

namespace App\Services\MealManagementModule;

use App\Models\MealBill;
use App\Models\MealBooking;
use App\Models\MealPricing;
use App\Models\MealTransaction;
use App\Models\User;
use App\Traits\ScopesCompanyAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MealBillingService
{
    use ScopesCompanyAccess;

    public function getBills(Request $request, array $filters = [])
    {
        $query = $this->visibleBills($request->user());

        foreach (['year', 'month', 'status'] as $filter) {
            if (array_key_exists($filter, $filters) && $filters[$filter] !== null) {
                $query->where($filter, $filters[$filter]);
            }
        }
        if ($request->user()->hasAnyRole(['Super-Admin', 'Company Admin', 'admin', 'Admin']) && !empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        return $query->with('user:id,name,email')
            ->orderByDesc('year')->orderByDesc('month')->orderByDesc('id')
            ->paginate(min(max((int) ($filters['per_page'] ?? 10), 1), 100))
            ->withQueryString();
    }

    public function getBill(int $id, User $viewer): MealBill
    {
        return $this->visibleBills($viewer)
            ->with(['user:id,name,email', 'transactions' => fn ($query) => $query->orderBy('id')])
            ->findOrFail($id);
    }

    public function generate(array $data, User $actor, Request $request): MealBill
    {
        [$bookingUser, $companyId] = $this->targetContext($data['user_id'], $actor, $request);
        $year = (int) $data['year'];
        $month = (int) $data['month'];

        $existing = MealBill::query()
            ->where('company_id', $companyId)
            ->where('user_id', $bookingUser->id)
            ->where('year', $year)
            ->where('month', $month)
            ->exists();
        if ($existing) {
            throw ValidationException::withMessages([
                'month' => ['A bill already exists for this user, company, and month.'],
            ]);
        }

        $hasLaterBill = MealBill::query()
            ->where('company_id', $companyId)
            ->where('user_id', $bookingUser->id)
            ->where(function (Builder $query) use ($year, $month) {
                $query->where('year', '>', $year)
                    ->orWhere(function (Builder $sameYear) use ($year, $month) {
                        $sameYear->where('year', $year)->where('month', '>', $month);
                    });
            })
            ->exists();
        if ($hasLaterBill) {
            throw ValidationException::withMessages([
                'month' => ['Generate bills in chronological order so previous balance is carried correctly.'],
            ]);
        }

        $pricing = MealPricing::query()
            ->where('company_id', $companyId)
            ->where('year', $year)
            ->where('month', $month)
            ->first();
        if (!$pricing) {
            throw ValidationException::withMessages([
                'month' => ['Meal pricing has not been configured for this company and month.'],
            ]);
        }

        $periodStart = CarbonImmutable::create($year, $month, 1)->startOfMonth();
        $periodEnd = $periodStart->endOfMonth();
        $quantities = MealBooking::query()
            ->join('meal_types', 'meal_types.id', '=', 'meal_bookings.meal_type_id')
            ->where('meal_bookings.company_id', $companyId)
            ->where('meal_bookings.user_id', $bookingUser->id)
            ->where('meal_bookings.status', true)
            ->whereBetween('meal_bookings.booking_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
            ->selectRaw("SUM(CASE WHEN LOWER(TRIM(meal_types.name)) = 'vip' THEN meal_bookings.quantity ELSE 0 END) AS vip_quantity")
            ->selectRaw("SUM(CASE WHEN LOWER(TRIM(meal_types.name)) = 'vip' THEN 0 ELSE meal_bookings.quantity END) AS normal_quantity")
            ->first();

        $vipQuantity = (int) ($quantities->vip_quantity ?? 0);
        $normalQuantity = (int) ($quantities->normal_quantity ?? 0);
        $vipPriceCents = $this->toCents($pricing->vip_price);
        $normalPriceCents = $this->toCents($pricing->normal_price);
        $chargeCents = ($vipQuantity * $vipPriceCents) + ($normalQuantity * $normalPriceCents);

        return DB::transaction(function () use (
            $companyId, $bookingUser, $year, $month, $periodEnd,
            $vipQuantity, $normalQuantity, $pricing, $chargeCents, $actor
        ) {
            $openingBalanceCents = $this->accountBalanceCents(
                $companyId,
                (int) $bookingUser->id,
                $periodEnd->toDateString(),
            );
            $closingBalanceCents = $openingBalanceCents - $chargeCents;

            $bill = MealBill::query()->create([
                'company_id' => $companyId,
                'user_id' => $bookingUser->id,
                'year' => $year,
                'month' => $month,
                'normal_quantity' => $normalQuantity,
                'vip_quantity' => $vipQuantity,
                'normal_unit_price' => $pricing->normal_price,
                'vip_unit_price' => $pricing->vip_price,
                'total_amount' => $this->fromCents($chargeCents),
                'opening_balance' => $this->fromCents($openingBalanceCents),
                'paid_amount' => '0.00',
                'closing_balance' => $this->fromCents($closingBalanceCents),
                'status' => $this->billStatus($closingBalanceCents, 0),
            ]);

            $this->createTransaction([
                'company_id' => $companyId,
                'user_id' => $bookingUser->id,
                'meal_bill_id' => $bill->id,
                'created_by' => $actor->id,
                'type' => 'bill_charge',
                'amount' => $this->fromCents($chargeCents),
                'transaction_date' => $periodEnd->toDateString(),
                'notes' => 'Monthly meal bill charge',
            ]);

            return $bill->load('user:id,name,email', 'transactions');
        });
    }

    public function advance(array $data, User $actor, Request $request): MealTransaction
    {
        [$targetUser, $companyId] = $this->targetContext($data['user_id'], $actor, $request);
        $amountCents = $this->toCents($data['amount']);

        return $this->createTransaction([
            'company_id' => $companyId,
            'user_id' => $targetUser->id,
            'created_by' => $actor->id,
            'type' => 'advance',
            'amount' => $this->fromCents($amountCents),
            'transaction_date' => now()->toDateString(),
            'payment_method' => $data['payment_method'] ?? null,
            'reference' => $data['reference'] ?? null,
            'notes' => $data['notes'] ?? null,
        ])->load('user:id,name,email');
    }

    public function collect(int $billId, array $data, User $actor): MealBill
    {
        return DB::transaction(function () use ($billId, $data, $actor) {
            $bill = $this->visibleBills($actor)->whereKey($billId)->lockForUpdate()->firstOrFail();
            $amountCents = $this->toCents($data['amount']);
            $paidCents = $this->toCents($bill->paid_amount) + $amountCents;
            $closingCents = $this->toCents($bill->closing_balance) + $amountCents;

            $this->createTransaction([
                'company_id' => $bill->company_id,
                'user_id' => $bill->user_id,
                'meal_bill_id' => $bill->id,
                'created_by' => $actor->id,
                'type' => 'collection',
                'amount' => $this->fromCents($amountCents),
                'transaction_date' => now()->toDateString(),
                'payment_method' => $data['payment_method'] ?? null,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $bill->update([
                'paid_amount' => $this->fromCents($paidCents),
                'closing_balance' => $this->fromCents($closingCents),
                'status' => $this->billStatus($closingCents, $paidCents),
            ]);

            return $bill->refresh()->load('user:id,name,email', 'transactions');
        });
    }

    public function refund(int $billId, array $data, User $actor): MealBill
    {
        return DB::transaction(function () use ($billId, $data, $actor) {
            $bill = $this->visibleBills($actor)->whereKey($billId)->lockForUpdate()->firstOrFail();
            $amountCents = $this->toCents($data['amount']);
            $closingCents = $this->toCents($bill->closing_balance);

            if ($closingCents <= 0 || $amountCents > $closingCents) {
                throw ValidationException::withMessages([
                    'amount' => ['Refund amount cannot exceed the user credit available on this bill.'],
                ]);
            }

            $newClosingCents = $closingCents - $amountCents;
            $this->createTransaction([
                'company_id' => $bill->company_id,
                'user_id' => $bill->user_id,
                'meal_bill_id' => $bill->id,
                'created_by' => $actor->id,
                'type' => 'refund',
                'amount' => $this->fromCents($amountCents),
                'transaction_date' => now()->toDateString(),
                'payment_method' => $data['payment_method'] ?? null,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $bill->update([
                'closing_balance' => $this->fromCents($newClosingCents),
                'status' => $this->billStatus($newClosingCents, $this->toCents($bill->paid_amount)),
            ]);

            return $bill->refresh()->load('user:id,name,email', 'transactions');
        });
    }

    public function getTransactions(Request $request, array $filters = [])
    {
        $query = MealTransaction::query();
        $this->scopeToCurrentCompany($query);
        $viewer = $request->user();
        $isAdmin = $this->isAdmin($viewer);

        if (!$viewer->hasRole('Super-Admin') && $isAdmin) {
            $companyId = $viewer->company_id ?? $viewer->employee?->company_id;
            $query->where('company_id', $companyId);
        } elseif (!$isAdmin) {
            $query->where('user_id', $viewer->id);
        }
        if ($isAdmin && !empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }
        if (!empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        return $query->with(['user:id,name,email', 'bill:id,year,month,status'])
            ->orderByDesc('transaction_date')->orderByDesc('id')
            ->paginate(min(max((int) ($filters['per_page'] ?? 10), 1), 100))
            ->withQueryString();
    }

    private function createTransaction(array $data): MealTransaction
    {
        return MealTransaction::query()->create($data);
    }

    private function targetContext(int $userId, User $actor, Request $request): array
    {
        $companyId = $this->companyId($request);
        $target = User::query()->with('employee')->findOrFail($userId);
        $targetCompanyId = $target->company_id ?? $target->employee?->company_id;
        $actorCompanyId = $actor->company_id ?? $actor->employee?->company_id;

        if (!$targetCompanyId || (int) $targetCompanyId !== $companyId
            || (!$actor->hasRole('Super-Admin') && (int) $actorCompanyId !== $companyId)) {
            throw ValidationException::withMessages([
                'user_id' => ['The selected user must belong to your company.'],
            ]);
        }

        return [$target, $companyId];
    }

    private function visibleBills(User $viewer): Builder
    {
        $query = MealBill::query();
        $this->scopeToCurrentCompany($query);

        if ($viewer->hasRole('Super-Admin')) {
            return $query;
        }
        if ($this->isAdmin($viewer)) {
            return $query;
        }

        return $query->where('meal_bills.user_id', $viewer->id);
    }

    private function isAdmin(User $user): bool
    {
        return $user->hasAnyRole(['Super-Admin', 'Company Admin', 'admin', 'Admin']);
    }

    private function companyId(Request $request): int
    {
        $user = $request->user();
        if ($user?->hasRole('Super-Admin')) {
            $companyId = $request->validate([
                'company_id' => ['required', 'integer', 'exists:companies,id'],
            ])['company_id'];
        } else {
            $companyId = $user?->company_id ?? $user?->employee?->company_id;
        }

        abort_unless($companyId, 422, 'A company_id is required for this account.');

        return (int) $companyId;
    }

    private function accountBalanceCents(int $companyId, int $userId, string $throughDate): int
    {
        $query = MealTransaction::query()
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->whereDate('transaction_date', '<=', $throughDate);

        $credits = (float) (clone $query)->whereIn('type', ['advance', 'collection'])->sum('amount');
        $debits = (float) (clone $query)->whereIn('type', ['bill_charge', 'refund'])->sum('amount');

        return $this->toCents($credits) - $this->toCents($debits);
    }

    private function billStatus(int $closingBalanceCents, int $paidAmountCents): string
    {
        if ($closingBalanceCents > 0) {
            return 'credit';
        }
        if ($closingBalanceCents === 0) {
            return 'paid';
        }

        return $paidAmountCents > 0 ? 'partial' : 'due';
    }

    private function toCents(string|int|float $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private function fromCents(int $cents): string
    {
        $absolute = abs($cents);
        $amount = intdiv($absolute, 100) . '.' . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);

        return $cents < 0 ? '-' . $amount : $amount;
    }
}

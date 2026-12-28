<?php

namespace App\Services\MealManagementModule;

use App\Models\MealPricing;
use App\Traits\ScopesCompanyAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class MealPricingService
{
    use ScopesCompanyAccess;

    public function getAll(Request $request, array $filters = [])
    {
        $query = $this->companyQuery($this->companyId($request));

        if (!empty($filters['year'])) {
            $query->where('year', $filters['year']);
        }

        if (!empty($filters['month'])) {
            $query->where('month', $filters['month']);
        }

        $paginator = $query->orderByDesc('year')
            ->orderByDesc('month')
            ->paginate(min(max((int) ($filters['per_page'] ?? 10), 1), 100))
            ->withQueryString();

        $this->addMonthlyAmounts($paginator->getCollection());

        return $paginator;
    }

    public function getById(int $id, Request $request): MealPricing
    {
        $pricing = $this->companyQuery($this->companyId($request))->findOrFail($id);
        $this->addMonthlyAmounts(collect([$pricing]));

        return $pricing;
    }

    public function create(Request $request): MealPricing
    {
        $companyId = $this->companyId($request);
        $data = $this->validatedData($request);
        $this->checkDuplicate($data, $companyId);

        $pricing = MealPricing::query()->create($data + ['company_id' => $companyId]);
        $this->addMonthlyAmounts(collect([$pricing]));

        return $pricing;
    }

    public function update(int $id, Request $request): MealPricing
    {
        $companyId = $this->companyId($request);
        $pricing = $this->companyQuery($companyId)->findOrFail($id);
        $data = $this->validatedData($request, $pricing);
        $mergedData = array_merge($pricing->only(['year', 'month']), $data);

        $this->checkDuplicate($mergedData, $companyId, $id);
        $pricing->update($data);

        $pricing = $pricing->fresh();
        $this->addMonthlyAmounts(collect([$pricing]));

        return $pricing;
    }

    public function delete(int $id, Request $request): bool
    {
        return (bool) $this->getById($id, $request)->delete();
    }

    private function validatedData(Request $request, ?MealPricing $pricing = null): array
    {
        $required = $pricing ? 'sometimes' : 'required';

        return $request->validate([
            'year' => [$required, 'integer', 'min:2000', 'max:9999'],
            'month' => [$required, 'integer', 'between:1,12'],
            'vip_price' => [$required, 'numeric', 'min:0', 'max:99999999.99'],
            'normal_price' => [$required, 'numeric', 'min:0', 'max:99999999.99'],
        ]);
    }

    private function checkDuplicate(array $data, int $companyId, ?int $ignoreId = null): void
    {
        $exists = MealPricing::query()
            ->where('company_id', $companyId)
            ->where('year', $data['year'])
            ->where('month', $data['month'])
            ->when($ignoreId, fn (Builder $query) => $query->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'month' => ['Meal pricing already exists for this company, year, and month.'],
            ]);
        }
    }

    private function companyQuery(int $companyId): Builder
    {
        $query = MealPricing::query();
        $this->scopeToCurrentCompany($query);

        return $query->where('meal_pricings.company_id', $companyId);
    }

    private function addMonthlyAmounts(Collection $pricings): void
    {
        if ($pricings->isEmpty()) {
            return;
        }

        $firstDate = $pricings->map(fn (MealPricing $pricing) =>
            CarbonImmutable::create($pricing->year, $pricing->month, 1)->startOfMonth()->toDateString()
        )->min();
        $lastDate = $pricings->map(fn (MealPricing $pricing) =>
            CarbonImmutable::create($pricing->year, $pricing->month, 1)->endOfMonth()->toDateString()
        )->max();
        $companyId = (int) $pricings->first()->company_id;

        $quantities = \App\Models\MealBooking::query()
            ->join('meal_types', 'meal_types.id', '=', 'meal_bookings.meal_type_id')
            ->where('meal_bookings.company_id', $companyId)
            ->where('meal_bookings.status', true)
            ->whereBetween('meal_bookings.booking_date', [$firstDate, $lastDate])
            ->selectRaw('meal_bookings.booking_date, LOWER(TRIM(meal_types.name)) as meal_type_name, SUM(meal_bookings.quantity) as quantity')
            ->groupBy('meal_bookings.booking_date', 'meal_types.name')
            ->get()
            ->groupBy(fn ($row) => CarbonImmutable::parse($row->booking_date)->format('Y-m'));

        foreach ($pricings as $pricing) {
            $monthKey = sprintf('%04d-%02d', $pricing->year, $pricing->month);
            $normalQuantity = 0;
            $vipQuantity = 0;

            foreach ($quantities->get($monthKey, collect()) as $row) {
                if ($row->meal_type_name === 'vip') {
                    $vipQuantity += (int) $row->quantity;
                } else {
                    $normalQuantity += (int) $row->quantity;
                }
            }

            $normalAmountCents = $normalQuantity * (int) round((float) $pricing->normal_price * 100);
            $vipAmountCents = $vipQuantity * (int) round((float) $pricing->vip_price * 100);
            $pricing->setAttribute('normal_quantity', $normalQuantity);
            $pricing->setAttribute('vip_quantity', $vipQuantity);
            $pricing->setAttribute('normal_amount', $this->fromCents($normalAmountCents));
            $pricing->setAttribute('vip_amount', $this->fromCents($vipAmountCents));
            $pricing->setAttribute('total_amount', $this->fromCents($normalAmountCents + $vipAmountCents));
        }
    }

    private function fromCents(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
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
}

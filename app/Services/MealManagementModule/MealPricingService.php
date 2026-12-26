<?php

namespace App\Services\MealManagementModule;

use App\Models\MealPricing;
use App\Traits\ScopesCompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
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

        return $query->orderByDesc('year')
            ->orderByDesc('month')
            ->paginate(min(max((int) ($filters['per_page'] ?? 10), 1), 100))
            ->withQueryString();
    }

    public function getById(int $id, Request $request): MealPricing
    {
        return $this->companyQuery($this->companyId($request))->findOrFail($id);
    }

    public function create(Request $request): MealPricing
    {
        $companyId = $this->companyId($request);
        $data = $this->validatedData($request);
        $this->checkDuplicate($data, $companyId);

        return MealPricing::query()->create($data + ['company_id' => $companyId]);
    }

    public function update(int $id, Request $request): MealPricing
    {
        $companyId = $this->companyId($request);
        $pricing = $this->companyQuery($companyId)->findOrFail($id);
        $data = $this->validatedData($request, $pricing);
        $mergedData = array_merge($pricing->only(['year', 'month']), $data);

        $this->checkDuplicate($mergedData, $companyId, $id);
        $pricing->update($data);

        return $pricing->fresh();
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

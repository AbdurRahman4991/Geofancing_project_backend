<?php

namespace App\Services\MealManagementModule;

use App\Models\MealMenu;
use App\Traits\ScopesCompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MealMenuService
{
    use ScopesCompanyAccess;

    public function index(Request $request)
    {
        $query = $this->companyQuery((int) $this->companyId($request))
            ->with('mealType:id,name');

        if ($request->filled('search')) {
            $search = $request->string('search')->trim()->toString();
            $query->where('description', 'like', "%{$search}%");
        }

        foreach (['meal_type_id', 'menu_date', 'status'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }

        return $query->orderByDesc('menu_date')
            ->orderBy('meal_type_id')
            ->paginate(min(max($request->integer('per_page', 10), 1), 100))
            ->withQueryString();
    }

    public function store(Request $request): MealMenu
    {
        $companyId = $this->companyId($request);
        $data = $this->validatedData($request, $companyId);

        $menu = MealMenu::create($data + ['company_id' => $companyId]);

        return $this->companyQuery($companyId)->with('mealType:id,name')->findOrFail($menu->id);
    }

    public function show(Request $request, int $id): MealMenu
    {
        return $this->companyQuery($this->companyId($request))
            ->with('mealType:id,name')
            ->findOrFail($id);
    }

    public function update(Request $request, int $id): MealMenu
    {
        $companyId = $this->companyId($request);
        $menu = $this->companyQuery($companyId)->findOrFail($id);
        $menu->update($this->validatedData($request, $companyId, $menu));

        return $this->companyQuery($companyId)->with('mealType:id,name')->findOrFail($menu->id);
    }

    public function destroy(Request $request, int $id): void
    {
        $this->companyQuery($this->companyId($request))->findOrFail($id)->delete();
    }

    private function validatedData(Request $request, int $companyId, ?MealMenu $menu = null): array
    {
        $required = $menu ? 'sometimes' : 'required';

        return $request->validate([
            'meal_type_id' => [
                $required,
                'integer',
                Rule::exists('meal_types', 'id')->where('company_id', $companyId),
            ],
            'menu_date' => [$required, 'date'],
            'description' => [$required, 'string', 'max:10000'],
            'price' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);
    }

    private function companyQuery(int $companyId): Builder
    {
        $query = MealMenu::query();
        $this->scopeToCurrentCompany($query);

        return $query->where('meal_menus.company_id', $companyId);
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

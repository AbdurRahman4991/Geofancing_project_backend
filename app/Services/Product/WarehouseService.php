<?php

namespace App\Services\Product;

use App\Models\Warehouse;
use App\Traits\ScopesCompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WarehouseService
{
    use ScopesCompanyAccess;

    public function index(Request $request)
    {
        $query = $this->companyQuery($this->companyId($request));
        if ($request->filled('search')) {
            $search = $request->string('search')->trim()->toString();
            $query->where(fn (Builder $q) => $q->where('warehouse_name', 'like', "%{$search}%")
                ->orWhere('address', 'like', "%{$search}%"));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        return $query->orderBy('warehouse_name')
            ->paginate(min(max($request->integer('per_page', 10), 1), 100))
            ->withQueryString();
    }

    public function store(Request $request): Warehouse
    {
        $companyId = $this->companyId($request);
        return Warehouse::create($this->validatedData($request, $companyId) + ['company_id' => $companyId]);
    }

    public function show(Request $request, int $id): Warehouse
    {
        return $this->companyQuery($this->companyId($request))->findOrFail($id);
    }

    public function update(Request $request, int $id): Warehouse
    {
        $companyId = $this->companyId($request);
        $warehouse = $this->companyQuery($companyId)->findOrFail($id);
        $warehouse->update($this->validatedData($request, $companyId, $warehouse));
        return $warehouse->refresh();
    }

    public function destroy(Request $request, int $id): void
    {
        $warehouse = $this->companyQuery($this->companyId($request))->findOrFail($id);
        if ($warehouse->productStocks()->exists() || $warehouse->deliveryChallans()->exists()) {
            throw ValidationException::withMessages([
                'warehouse' => 'This warehouse is referenced by stock or delivery records and cannot be deleted.',
            ]);
        }
        $warehouse->delete();
    }

    private function validatedData(Request $request, int $companyId, ?Warehouse $warehouse = null): array
    {
        return $request->validate([
            'warehouse_name' => [
                $warehouse ? 'sometimes' : 'required', 'string', 'max:255',
                Rule::unique('warehouses', 'warehouse_name')->where('company_id', $companyId)->ignore($warehouse?->id),
            ],
            'address' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);
    }

    private function companyQuery(int $companyId): Builder
    {
        $query = Warehouse::query();
        $this->scopeToCurrentCompany($query);
        return $query->where('warehouses.company_id', $companyId);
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

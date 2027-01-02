<?php

namespace App\Services\Product;

use App\Models\Supplier;
use App\Models\CountryHiearchyNode;
use App\Traits\ScopesCompanyAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplierService {

 use ScopesCompanyAccess;

    public function index(array $filters = [])
    {
        $query = Supplier::query()
            ->with('countryHierarchyNode');

        $this->scopeToCurrentCompany($query);

        if (!empty($filters['search'])) {
            $search = $filters['search'];

            $query->where(function ($q) use ($search) {
                $q->where('supplier_name', 'ilike', "%{$search}%")
                    ->orWhere('supplier_code', 'ilike', "%{$search}%")
                    ->orWhere('phone', 'ilike', "%{$search}%")
                    ->orWhere('email', 'ilike', "%{$search}%");
            });
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->latest()
            ->paginate($filters['per_page'] ?? 15);
    }

    public function store(array $data): Supplier
    {
        return DB::transaction(function () use ($data) {

            $companyId = $this->getCurrentCompanyId();

            $this->validateSupplierCode(
                $data['supplier_code'],
                $companyId
            );

            $this->validateLocation(
                $data['country_hiearchy_node_id'] ?? null,
                $companyId
            );

            $data['company_id'] = $companyId;

            return Supplier::create($data);
        });
    }

    public function show(int $id): Supplier
    {
        $query = Supplier::with('countryHierarchyNode');

        $this->scopeToCurrentCompany($query);

        return $query->findOrFail($id);
    }

    public function update(int $id, array $data): Supplier
    {
        return DB::transaction(function () use ($id, $data) {

            $supplier = $this->show($id);

            $companyId = $supplier->company_id;

            if (isset($data['supplier_code'])) {
                $this->validateSupplierCode(
                    $data['supplier_code'],
                    $companyId,
                    $supplier->id
                );
            }

            if (array_key_exists('country_hiearchy_node_id', $data)) {
                $this->validateLocation(
                    $data['country_hiearchy_node_id'],
                    $companyId
                );
            }

            $supplier->update($data);

            return $supplier->fresh('countryHierarchyNode');
        });
    }

    public function destroy(int $id): bool
    {
        $supplier = $this->show($id);

        return DB::transaction(function () use ($supplier) {
            return (bool) $supplier->delete();
        });
    }

    private function getCurrentCompanyId(): int
    {
        $user = auth()->user();

        if ($user?->hasRole('Super-Admin')) {
            throw ValidationException::withMessages([
                'company_id' => 'Super Admin must select a company.',
            ]);
        }

        $companyId = $user?->company_id
            ?? $user?->employee?->company_id;

        if (!$companyId) {
            throw ValidationException::withMessages([
                'company_id' => 'Company not assigned to this user.',
            ]);
        }

        return $companyId;
    }

    private function validateSupplierCode(
        string $code,
        int $companyId,
        ?int $ignoreId = null
    ): void {
        $query = Supplier::where('company_id', $companyId)
            ->where('supplier_code', $code);

        if ($ignoreId) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'supplier_code' => 'Supplier code already exists.',
            ]);
        }
    }

    private function validateLocation(
        ?int $locationId,
        int $companyId
    ): void {
        if (!$locationId) {
            return;
        }

        $exists = CountryHiearchyNode::where('id', $locationId)
            ->where('company_id', $companyId)
            ->exists();

        if (!$exists) {
            throw ValidationException::withMessages([
                'country_hiearchy_node_id' =>
                    'Invalid location for this company.',
            ]);
        }
    }
}
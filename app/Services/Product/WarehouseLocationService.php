<?php

namespace App\Services\Product;

use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Traits\ScopesCompanyAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WarehouseLocationService {
    
    use ScopesCompanyAccess;

    public function index(Request $request)
    {
        $query = $this->scopeToCurrentCompany(
            WarehouseLocation::with(['warehouse', 'parent'])
        );

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->warehouse_id);
        }

        if ($request->filled('parent_id')) {
            $query->where('parent_id', $request->parent_id);
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where('location_name', 'ilike', "%{$search}%")
                    ->orWhere('location_code', 'ilike', "%{$search}%");
            });
        }

        return $query->latest()->paginate(
            $request->integer('per_page', 15)
        );
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'parent_id' => ['nullable', 'integer'],
            'location_name' => ['required', 'string', 'max:150'],
            'location_code' => ['required', 'string', 'max:50'],
            'type' => ['required', 'in:location,rack,shelf'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        return DB::transaction(function () use ($data) {

            $warehouse = $this->getAccessibleWarehouse(
                $data['warehouse_id']
            );

            $this->validateParent(
                $data['parent_id'] ?? null,
                $warehouse->id,
                $data['type']
            );

            return WarehouseLocation::create([
                'company_id' => $warehouse->company_id,
                'warehouse_id' => $warehouse->id,
                'parent_id' => $data['parent_id'] ?? null,
                'location_name' => $data['location_name'],
                'location_code' => $data['location_code'],
                'type' => $data['type'],
                'status' => $data['status'] ?? 'active',
            ]);
        });
    }

    public function show(int $id)
    {
        return $this->scopeToCurrentCompany(
            WarehouseLocation::with([
                'warehouse',
                'parent',
                'children',
            ])
        )->findOrFail($id);
    }

    public function update(Request $request, int $id)
    {
        $location = $this->show($id);

        $data = $request->validate([
            'warehouse_id' => ['sometimes', 'required', 'integer', 'exists:warehouses,id'],
            'parent_id' => ['sometimes', 'nullable', 'integer'],
            'location_name' => ['sometimes', 'required', 'string', 'max:150'],
            'location_code' => ['sometimes', 'required', 'string', 'max:50'],
            'type' => ['sometimes', 'required', 'in:location,rack,shelf'],
            'status' => ['sometimes', 'required', 'in:active,inactive'],
        ]);

        return DB::transaction(function () use ($location, $data) {

            $warehouseId = $data['warehouse_id'] ?? $location->warehouse_id;

            $warehouse = $this->getAccessibleWarehouse($warehouseId);

            $parentId = array_key_exists('parent_id', $data)
                ? $data['parent_id']
                : $location->parent_id;

            $type = $data['type'] ?? $location->type;

            if ($parentId == $location->id) {
                throw ValidationException::withMessages([
                    'parent_id' => 'A location cannot be its own parent.',
                ]);
            }

            $this->validateParent($parentId, $warehouse->id, $type);

            if ($location->children()->exists()) {
                if ($warehouseId != $location->warehouse_id) {
                    throw ValidationException::withMessages([
                        'warehouse_id' => 'Cannot change warehouse while child locations exist.',
                    ]);
                }
            }

            $location->update(array_merge($data, [
                'company_id' => $warehouse->company_id,
                'warehouse_id' => $warehouse->id,
            ]));

            return $location->fresh(['warehouse', 'parent', 'children']);
        });
    }

    public function destroy(int $id): void
    {
        $location = $this->show($id);

        if ($location->children()->exists()) {
            throw ValidationException::withMessages([
                'location' => 'Cannot delete this location because child locations exist.',
            ]);
        }

        $location->delete();
    }

    private function getAccessibleWarehouse(int $warehouseId): Warehouse
    {
        return $this->scopeToCurrentCompany(
            Warehouse::query()
        )->findOrFail($warehouseId);
    }

    private function validateParent(
        ?int $parentId,
        int $warehouseId,
        string $type
    ): void {
        if (!$parentId) {
            if ($type !== 'location') {
                throw ValidationException::withMessages([
                    'parent_id' => 'Rack and Shelf must have a parent.',
                ]);
            }

            return;
        }

        $parent = WarehouseLocation::where('warehouse_id', $warehouseId)
            ->find($parentId);

        if (!$parent) {
            throw ValidationException::withMessages([
                'parent_id' => 'Selected parent does not belong to this warehouse.',
            ]);
        }

        $validParent = match ($type) {
            'rack' => $parent->type === 'location',
            'shelf' => $parent->type === 'rack',
            default => false,
        };

        if (!$validParent) {
            throw ValidationException::withMessages([
                'parent_id' => 'Invalid parent type for this location.',
            ]);
        }
    }
}
<?php

namespace App\Http\Controllers\Api\Product;

use App\Http\Controllers\Controller;
use App\Services\Product\WarehouseService;
use Illuminate\Http\Request;

class WarehouseController extends Controller
{
    public function __construct(private readonly WarehouseService $warehouseService) {}

    public function index(Request $request)
    {
        $this->authorizeAction('view');
        return response()->json(['message' => 'Warehouse list retrieved successfully', 'data' => $this->warehouseService->index($request)]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('create');
        return response()->json(['message' => 'Warehouse created successfully', 'data' => $this->warehouseService->store($request)], 201);
    }

    public function show(Request $request, int $id)
    {
        $this->authorizeAction('edit');
        return response()->json(['data' => $this->warehouseService->show($request, $id)]);
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeAction('update');
        return response()->json(['message' => 'Warehouse updated successfully', 'data' => $this->warehouseService->update($request, $id)]);
    }

    public function destroy(Request $request, int $id)
    {
        $this->authorizeAction('delete');
        $this->warehouseService->destroy($request, $id);
        return response()->json(['message' => 'Warehouse deleted successfully']);
    }

    private function authorizeAction(string $action): void
    {
        abort_unless(auth()->user()?->can('warehouse.' . $action), 403, 'You do not have permission to ' . $action . ' warehouses.');
    }
}

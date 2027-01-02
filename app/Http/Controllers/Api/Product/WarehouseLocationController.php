<?php

namespace App\Http\Controllers\Api\Product;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Services\Product\WarehouseLocationService;

class WarehouseLocationController extends Controller
{
    public function __construct(
        private readonly WarehouseLocationService $locationService
    ) {}

    public function index(Request $request)
    {
        $this->authorizeAction('view');

        return response()->json([
            'message' => 'Warehouse locations retrieved successfully',
            'data' => $this->locationService->index($request),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('create');

        return response()->json([
            'message' => 'Warehouse location created successfully',
            'data' => $this->locationService->store($request),
        ], 201);
    }

    public function show(int $id)
    {
        $this->authorizeAction('edit');

        return response()->json([
            'data' => $this->locationService->show($id),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeAction('update');

        return response()->json([
            'message' => 'Warehouse location updated successfully',
            'data' => $this->locationService->update($request, $id),
        ]);
    }

    public function destroy(int $id)
    {
        $this->authorizeAction('delete');

        $this->locationService->destroy($id);

        return response()->json([
            'message' => 'Warehouse location deleted successfully',
        ]);
    }

    private function authorizeAction(string $action): void
    {
        abort_unless(
            auth()->user()?->can('warehouse-location.' . $action),
            403,
            'You do not have permission to ' . $action . ' warehouse locations.'
        );
    }
}

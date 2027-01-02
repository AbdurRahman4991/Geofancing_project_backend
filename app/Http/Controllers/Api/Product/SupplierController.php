<?php

namespace App\Http\Controllers\Api\Product;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\Product\SupplierService;

class SupplierController extends Controller
{
     public function __construct(
        private readonly SupplierService $supplierService
    ) {
    }

    public function index(Request $request)
    {
        $this->authorizeAction('view');

        return response()->json([
            'message' => 'Supplier list retrieved successfully',
            'data' => $this->supplierService->index($request->all()),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('create');

        $validated = $request->validate([
            'supplier_name' => 'required|string|max:255',
            'supplier_code' => 'required|string|max:100',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
            'country_hiearchy_node_id' => 'nullable|integer',
            'status' => 'nullable|string',
        ]);

        return response()->json([
            'message' => 'Supplier created successfully',
            'data' => $this->supplierService->store($validated),
        ], 201);
    }

    public function show(int $id)
    {
        $this->authorizeAction('view');

        return response()->json([
            'message' => 'Supplier details retrieved successfully',
            'data' => $this->supplierService->show($id),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeAction('update');

        $validated = $request->validate([
            'supplier_name' => 'sometimes|required|string|max:255',
            'supplier_code' => 'sometimes|required|string|max:100',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
            'country_hiearchy_node_id' => 'sometimes|nullable|integer',
            'status' => 'nullable|string',
        ]);

        return response()->json([
            'message' => 'Supplier updated successfully',
            'data' => $this->supplierService->update(
                $id,
                $validated
            ),
        ]);
    }

    public function destroy(int $id)
    {
        $this->authorizeAction('delete');

        $this->supplierService->destroy($id);

        return response()->json([
            'message' => 'Supplier deleted successfully',
        ]);
    }

    private function authorizeAction(string $action): void
    {
        abort_unless(
            auth()->user()?->can('supplier.' . $action),
            403,
            'You do not have permission to ' . $action . ' suppliers.'
        );
    }
}

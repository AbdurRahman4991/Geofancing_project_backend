<?php

namespace App\Http\Controllers\Api\MealManagementModule;

use App\Http\Controllers\Controller;
use App\Services\MealManagementModule\MealPricingService;
use Illuminate\Http\Request;

class MealPricingController extends Controller
{
    public function __construct(private readonly MealPricingService $mealPricingService)
    {
    }

    public function index(Request $request)
    {
        $this->authorizeAction('view');
        $filters = $request->validate([
            'company_id' => ['sometimes', 'integer', 'exists:companies,id'],
            'year' => ['sometimes', 'integer', 'min:2000', 'max:9999'],
            'month' => ['sometimes', 'integer', 'between:1,12'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json([
            'message' => 'Meal pricing records retrieved successfully.',
            'data' => $this->mealPricingService->getAll($request, $filters),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('create');

        return response()->json([
            'message' => 'Meal pricing created successfully.',
            'data' => $this->mealPricingService->create($request),
        ], 201);
    }

    public function show(Request $request, int $id)
    {
        $this->authorizeAction('view');

        return response()->json([
            'data' => $this->mealPricingService->getById($id, $request),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeAction('edit');

        return response()->json([
            'message' => 'Meal pricing updated successfully.',
            'data' => $this->mealPricingService->update($id, $request),
        ]);
    }

    public function destroy(Request $request, int $id)
    {
        $this->authorizeAction('delete');
        $this->mealPricingService->delete($id, $request);

        return response()->json([
            'message' => 'Meal pricing deleted successfully.',
        ]);
    }

    private function authorizeAction(string $action): void
    {
        abort_unless(
            auth()->user()?->can('meal-pricing.' . $action),
            403,
            'You do not have permission to ' . $action . ' meal pricing.'
        );
    }
}

<?php

namespace App\Http\Controllers\Api\MealManagementModule;

use App\Http\Controllers\Controller;
use App\Services\MealManagementModule\MealTypeService;
use Illuminate\Http\Request;

class MealTypeController extends Controller
{
    public function __construct(private readonly MealTypeService $mealTypeService)
    {
    }

    public function index(Request $request)
    {
        $this->authorizeAction('view');

        return response()->json([
            'message' => 'Meal types retrieved successfully.',
            'data' => $this->mealTypeService->index($request),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('create');

        return response()->json([
            'message' => 'Meal type created successfully.',
            'data' => $this->mealTypeService->store($request),
        ], 201);
    }

    public function show(Request $request, int $id)
    {
        $this->authorizeAction('view');

        return response()->json(['data' => $this->mealTypeService->show($request, $id)]);
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeAction('edit');

        return response()->json([
            'message' => 'Meal type updated successfully.',
            'data' => $this->mealTypeService->update($request, $id),
        ]);
    }

    public function destroy(Request $request, int $id)
    {
        $this->authorizeAction('delete');
        $this->mealTypeService->destroy($request, $id);

        return response()->json(['message' => 'Meal type deleted successfully.']);
    }

    private function authorizeAction(string $action): void
    {
        abort_unless(auth()->user()?->can('meal-type.' . $action), 403, 'You do not have permission to ' . $action . ' meal types.');
    }
}

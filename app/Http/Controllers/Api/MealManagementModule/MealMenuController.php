<?php

namespace App\Http\Controllers\Api\MealManagementModule;

use App\Http\Controllers\Controller;
use App\Services\MealManagementModule\MealMenuService;
use Illuminate\Http\Request;

class MealMenuController extends Controller
{
    public function __construct(private readonly MealMenuService $mealMenuService)
    {
    }

    public function index(Request $request)
    {
        $this->authorizeAction('view');

        return response()->json([
            'message' => 'Meal menus retrieved successfully.',
            'data' => $this->mealMenuService->index($request),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('create');

        return response()->json([
            'message' => 'Meal menu created successfully.',
            'data' => $this->mealMenuService->store($request),
        ], 201);
    }

    public function show(Request $request, int $id)
    {
        $this->authorizeAction('view');

        return response()->json(['data' => $this->mealMenuService->show($request, $id)]);
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeAction('edit');

        return response()->json([
            'message' => 'Meal menu updated successfully.',
            'data' => $this->mealMenuService->update($request, $id),
        ]);
    }

    public function destroy(Request $request, int $id)
    {
        $this->authorizeAction('delete');
        $this->mealMenuService->destroy($request, $id);

        return response()->json(['message' => 'Meal menu deleted successfully.']);
    }

    private function authorizeAction(string $action): void
    {
        abort_unless(auth()->user()?->can('meal-menu.' . $action), 403, 'You do not have permission to ' . $action . ' meal menus.');
    }
}

<?php

namespace App\Http\Controllers\Api\MealManagementModule;

use App\Http\Controllers\Controller;
use App\Services\MealManagementModule\MealBookingService;
use Illuminate\Http\Request;

class MealBookingController extends Controller
{
    public function __construct(private readonly MealBookingService $mealBookingService)
    {
    }

    public function index(Request $request)
    {
        $this->authorizeAction('view');

        return response()->json([
            'message' => 'Meal bookings retrieved successfully.',
            'data' => $this->mealBookingService->index($request),
        ]);
    }

    public function options(Request $request)
    {
        $this->authorizeAction('view');

        return response()->json([
            'message' => 'Monthly meal options retrieved successfully.',
            'data' => $this->mealBookingService->options($request),
        ]);
    }

    public function confirmMonth(Request $request)
    {
        $this->authorizeAction('create');

        return response()->json($this->mealBookingService->confirmMonth($request));
    }

    public function bookDay(Request $request)
    {
        $this->authorizeAction('create');

        return response()->json([
            'message' => 'Meal booking confirmed successfully.',
            'data' => $this->mealBookingService->bookDay($request),
        ], 201);
    }

    public function disableMonthly(Request $request)
    {
        $this->authorizeAction('create');

        return response()->json($this->mealBookingService->disableMonthly($request));
    }

    public function cancel(Request $request, int $id)
    {
        $this->authorizeAction('cancel');

        return response()->json([
            'message' => 'Meal booking turned off successfully.',
            'data' => $this->mealBookingService->cancel($request, $id),
        ]);
    }

    private function authorizeAction(string $action): void
    {
        abort_unless(auth()->user()?->can('meal-booking.' . $action), 403, 'You do not have permission to ' . $action . ' meal bookings.');
    }
}

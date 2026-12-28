<?php

namespace App\Http\Controllers\Api\MealManagementModule;

use App\Http\Controllers\Controller;
use App\Services\MealManagementModule\MealBookingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class MealBookingController extends Controller
{
    public function __construct(private readonly MealBookingService $mealBookingService)
    {
    }

    public function index(Request $request)
    {
        $this->authorizeAction('view');

        $filters = $request->validate([
            'status' => ['sometimes', 'in:true,false,1,0'],
            'period' => ['sometimes', 'nullable', 'in:all,daily,weekly,monthly,yearly'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'meal_type_id' => ['sometimes', 'nullable', 'integer', 'exists:meal_types,id'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Meal bookings retrieved successfully',
            'data' => $this->mealBookingService->getAll($request->user(), $filters),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('create');

        $isAdmin = $request->user()->hasAnyRole(['Super-Admin', 'Company Admin', 'admin', 'Admin']);

        $validator = Validator::make($request->all(), [
            'meal_type_id' => ['required', 'integer', 'exists:meal_types,id'],
            'booking_date' => ['required', 'date'],
            'quantity' => ['required', 'integer', 'min:1'],
            'status' => ['sometimes', 'boolean'],
            'user_id' => [$isAdmin ? 'required' : 'prohibited', 'integer', 'exists:users,id'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        $data['status'] = $data['status'] ?? true;
        $data['user_id'] = $isAdmin ? (int) $data['user_id'] : (int) $request->user()->id;

        $booking = $this->mealBookingService->create($data, $request->user());

        return response()->json([
            'status' => true,
            'message' => 'Meal booking created successfully',
            'data' => $booking,
        ], 201);
    }

    public function storeMultiple(Request $request)
    {
        $this->authorizeAction('create');

        $isAdmin = $request->user()->hasAnyRole(['Super-Admin', 'Company Admin', 'admin', 'Admin']);

        $validator = Validator::make($request->all(), [
            'meal_type_id' => ['required', 'integer', 'exists:meal_types,id'],
            'booking_dates' => ['required', 'array', 'min:1'],
            'booking_dates.*' => ['required', 'date_format:Y-m-d', 'distinct'],
            'quantity' => ['required', 'integer', 'min:1'],
            'status' => ['sometimes', 'boolean'],
            'user_id' => [$isAdmin ? 'required' : 'prohibited', 'integer', 'exists:users,id'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        $data['status'] = $data['status'] ?? true;
        $data['user_id'] = $isAdmin ? (int) $data['user_id'] : (int) $request->user()->id;

        $bookings = $this->mealBookingService->createMultiple($data, $request->user());

        return response()->json([
            'status' => true,
            'message' => 'Meal bookings created successfully',
            'data' => $bookings,
        ], 201);
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeAction('edit');

        $validator = Validator::make($request->all(), [
            'quantity' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', 'boolean'],
        ]);

        $validator->after(function ($validator) use ($request) {
            $input = $request->all();
            if (!array_key_exists('quantity', $input) && !array_key_exists('status', $input)) {
                $validator->errors()->add('booking', 'Send quantity, status, or both to update the booking.');
            }
        });

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        return response()->json([
            'status' => true,
            'message' => 'Meal booking updated successfully',
            'data' => $this->mealBookingService->updateBooking($id, $validator->validated(), $request->user()),
        ]);
    }

    private function authorizeAction(string $action): void
    {
        $user = auth()->user();
        $hasPermission = $user?->can('meal-booking.' . $action)
            || ($action === 'edit' && $user?->can('meal-booking.create'));

        abort_unless($hasPermission, 403, 'You do not have permission to ' . $action . ' meal bookings.');
    }
}

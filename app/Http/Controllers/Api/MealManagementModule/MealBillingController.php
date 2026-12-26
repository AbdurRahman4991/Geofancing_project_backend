<?php

namespace App\Http\Controllers\Api\MealManagementModule;

use App\Http\Controllers\Controller;
use App\Services\MealManagementModule\MealBillingService;
use Illuminate\Http\Request;

class MealBillingController extends Controller
{
    public function __construct(private readonly MealBillingService $mealBillingService)
    {
    }

    public function index(Request $request)
    {
        $this->authorizeAction('view');
        $filters = $request->validate([
            'year' => ['sometimes', 'integer', 'min:2000', 'max:9999'],
            'month' => ['sometimes', 'integer', 'between:1,12'],
            'status' => ['sometimes', 'in:due,partial,paid,credit'],
            'user_id' => ['sometimes', 'integer', 'exists:users,id'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json([
            'message' => 'Meal bills retrieved successfully.',
            'data' => $this->mealBillingService->getBills($request, $filters),
        ]);
    }

    public function show(Request $request, int $id)
    {
        $this->authorizeAction('view');

        return response()->json([
            'data' => $this->mealBillingService->getBill($id, $request->user()),
        ]);
    }

    public function generate(Request $request)
    {
        $this->authorizeAction('generate');
        $isAdmin = $this->isAdmin($request);
        $data = $request->validate([
            'company_id' => ['sometimes', 'integer', 'exists:companies,id'],
            'user_id' => [$isAdmin ? 'required' : 'prohibited', 'integer', 'exists:users,id'],
            'year' => ['required', 'integer', 'min:2000', 'max:9999'],
            'month' => ['required', 'integer', 'between:1,12'],
        ]);
        $data['user_id'] = $isAdmin ? (int) $data['user_id'] : (int) $request->user()->id;

        return response()->json([
            'message' => 'Meal bill generated successfully.',
            'data' => $this->mealBillingService->generate($data, $request->user(), $request),
        ], 201);
    }

    public function advance(Request $request)
    {
        $this->authorizeAction('advance');
        $isAdmin = $this->isAdmin($request);
        $data = $request->validate([
            'company_id' => ['sometimes', 'integer', 'exists:companies,id'],
            'user_id' => [$isAdmin ? 'required' : 'prohibited', 'integer', 'exists:users,id'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999.99'],
            'payment_method' => ['sometimes', 'nullable', 'string', 'max:50'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
        $data['user_id'] = $isAdmin ? (int) $data['user_id'] : (int) $request->user()->id;

        return response()->json([
            'message' => 'Meal advance recorded successfully.',
            'data' => $this->mealBillingService->advance($data, $request->user(), $request),
        ], 201);
    }

    public function collect(Request $request, int $id)
    {
        $this->authorizeAction('collect');
        $data = $request->validate($this->paymentRules());

        return response()->json([
            'message' => 'Meal payment recorded successfully.',
            'data' => $this->mealBillingService->collect($id, $data, $request->user()),
        ], 201);
    }

    public function refund(Request $request, int $id)
    {
        $this->authorizeAction('refund');
        $data = $request->validate($this->paymentRules());

        return response()->json([
            'message' => 'Meal refund recorded successfully.',
            'data' => $this->mealBillingService->refund($id, $data, $request->user()),
        ], 201);
    }

    public function transactions(Request $request)
    {
        $this->authorizeAction('view');
        $filters = $request->validate([
            'user_id' => ['sometimes', 'integer', 'exists:users,id'],
            'type' => ['sometimes', 'in:advance,bill_charge,collection,refund'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json([
            'message' => 'Meal transactions retrieved successfully.',
            'data' => $this->mealBillingService->getTransactions($request, $filters),
        ]);
    }

    private function paymentRules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999.99'],
            'payment_method' => ['sometimes', 'nullable', 'string', 'max:50'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    private function isAdmin(Request $request): bool
    {
        return $request->user()->hasAnyRole(['Super-Admin', 'Company Admin', 'admin', 'Admin']);
    }

    private function authorizeAction(string $action): void
    {
        abort_unless(
            auth()->user()?->can('meal-billing.' . $action),
            403,
            'You do not have permission to ' . $action . ' meal billing.'
        );
    }
}

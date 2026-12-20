<?php

namespace App\Http\Controllers\Api\Order;

use App\Http\Controllers\Controller;
use App\Services\Order\SalesReturnService;
use Illuminate\Http\Request;

class SalesReturnController extends Controller
{
    public function __construct(private readonly SalesReturnService $salesReturns) {}

    public function index(Request $request)
    {
        $this->authorizeAction('view');
        return response()->json(['data' => $this->salesReturns->index($request)]);
    }

    public function show(Request $request, int $id)
    {
        $this->authorizeAction('view');
        return response()->json(['data' => $this->salesReturns->show($request, $id)]);
    }

    public function store(Request $request, int $invoiceId)
    {
        $this->authorizeAction('create');
        return response()->json([
            'message' => 'Sales return recorded successfully',
            'data' => $this->salesReturns->store($request, $invoiceId),
        ], 201);
    }

    private function authorizeAction(string $action): void
    {
        abort_unless(auth()->user()?->can('sales-return.' . $action), 403, 'You do not have permission to ' . $action . ' sales returns.');
    }
}

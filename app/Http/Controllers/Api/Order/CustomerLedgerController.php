<?php

namespace App\Http\Controllers\Api\Order;

use App\Http\Controllers\Controller;
use App\Services\Order\CustomerLedgerService;
use Illuminate\Http\Request;

class CustomerLedgerController extends Controller
{
    public function __construct(private readonly CustomerLedgerService $ledger) {}

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->can('order.view'), 403, 'You do not have permission to view customer ledgers.');

        return response()->json(['data' => $this->ledger->index($request)]);
    }

    public function show(Request $request, int $customerId)
    {
        abort_unless(auth()->user()?->can('order.view'), 403, 'You do not have permission to view customer ledgers.');

        return response()->json(['data' => $this->ledger->show($request, $customerId)]);
    }
}

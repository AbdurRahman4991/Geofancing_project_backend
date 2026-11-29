<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Menu\MenuService;
use Illuminate\Http\Request;

class MenuController extends Controller
{
    public function __construct(private readonly MenuService $menuService) {}

    public function index(Request $request)
    {
        $this->authorizeAction('view');

        return response()->json(['message' => 'Menu list retrieved successfully.', 'data' => $this->menuService->index($request)]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('create');

        return response()->json(['message' => 'Menu created successfully.', 'data' => $this->menuService->store($request)], 201);
    }

    public function show(int $menu)
    {
        $this->authorizeAction('view');

        return response()->json(['data' => $this->menuService->show($menu)]);
    }

    public function update(Request $request, int $menu)
    {
        $this->authorizeAction('update');

        return response()->json(['message' => 'Menu updated successfully.', 'data' => $this->menuService->update($request, $menu)]);
    }

    public function destroy(int $menu)
    {
        $this->authorizeAction('delete');
        $this->menuService->destroy($menu);

        return response()->json(['message' => 'Menu deleted successfully.']);
    }

    private function authorizeAction(string $action): void
    {
        abort_unless(
            auth()->user()?->hasAnyRole(['Super-Admin', 'super-admin']),
            403,
            'Only Super Admin can ' . $action . ' menus.'
        );
    }
}

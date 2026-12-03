<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Menu\MenuPermissionService;
use Illuminate\Http\Request;

class MenuPermissionController extends Controller
{
    public function __construct(private readonly MenuPermissionService $service) {}

    public function index(Request $request)
    {
        $this->authorizeSuperAdmin('view');
        return response()->json(['message' => 'Menu permission list retrieved successfully.', 'data' => $this->service->index($request)]);
    }

    public function store(Request $request)
    {
        $this->authorizeSuperAdmin('create');
        return response()->json(['message' => 'Permissions assigned to menu successfully.', 'data' => $this->service->store($request)], 201);
    }

    public function show(int $menuPermission)
    {
        $this->authorizeSuperAdmin('view');
        return response()->json(['data' => $this->service->show($menuPermission)]);
    }

    public function update(Request $request, int $menuPermission)
    {
        $this->authorizeSuperAdmin('update');
        return response()->json(['message' => 'Menu permission updated successfully.', 'data' => $this->service->update($request, $menuPermission)]);
    }

    public function destroy(int $menuPermission)
    {
        $this->authorizeSuperAdmin('delete');
        $this->service->destroy($menuPermission);
        return response()->json(['message' => 'Menu permission removed successfully.']);
    }

    private function authorizeSuperAdmin(string $action): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['Super-Admin', 'super-admin']), 403, 'Only Super Admin can ' . $action . ' menu permissions.');
    }
}

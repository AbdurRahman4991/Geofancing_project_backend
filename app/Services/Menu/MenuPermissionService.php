<?php

namespace App\Services\Menu;

use App\Models\MenuPermission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MenuPermissionService
{
    public function index(Request $request)
    {
        $query = MenuPermission::query()->with([
            'menu:id,module_id,name,code',
            'menu.module:id,name,code',
            'permission:id,name,guard_name',
        ])->orderByDesc('id');

        foreach (['menu_id', 'permission_id'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->integer($filter));
            }
        }
        if ($request->filled('search')) {
            $search = $request->string('search')->trim()->toString();
            $query->where(fn (Builder $builder) => $builder
                ->whereHas('menu', fn (Builder $menu) => $menu->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%"))
                ->orWhereHas('permission', fn (Builder $permission) => $permission->where('name', 'like', "%{$search}%")));
        }

        return $query->paginate(min(max($request->integer('per_page', 15), 1), 100))->withQueryString();
    }

    public function store(Request $request)
    {
        $data = $this->validatedData($request);
        $permissionIds = $data['permission_ids'] ?? [$data['permission_id']];
        $now = now();

        DB::transaction(function () use ($data, $permissionIds, $now): void {
            $rows = collect($permissionIds)->map(fn (int $permissionId) => [
                'menu_id' => $data['menu_id'],
                'permission_id' => $permissionId,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            // The unique(menu_id, permission_id) constraint makes retries safe.
            DB::table('menu_permissions')->insertOrIgnore($rows);
        });

        return MenuPermission::with(['menu.module', 'permission'])
            ->where('menu_id', $data['menu_id'])
            ->whereIn('permission_id', $permissionIds)
            ->get();
    }

    public function show(int $id): MenuPermission
    {
        return MenuPermission::with(['menu.module', 'permission'])->findOrFail($id);
    }

    public function update(Request $request, int $id): MenuPermission
    {
        $record = MenuPermission::findOrFail($id);
        $data = $this->validatedData($request, true);
        $menuId = (int) ($data['menu_id'] ?? $record->menu_id);
        $permissionId = (int) ($data['permission_id'] ?? $record->permission_id);
        $this->ensurePairIsUnique($menuId, $permissionId, $record->id);
        $record->update($data);

        return $record->fresh()->load(['menu.module', 'permission']);
    }

    public function destroy(int $id): void
    {
        MenuPermission::findOrFail($id)->delete();
    }

    private function validatedData(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        $rules = [
            'menu_id' => [$required, 'integer', 'exists:menus,id'],
            'permission_id' => [$partial ? 'sometimes' : 'required_without:permission_ids', 'integer', 'exists:permissions,id'],
        ];

        if (!$partial) {
            $rules['permission_ids'] = ['required_without:permission_id', 'array', 'min:1'];
            $rules['permission_ids.*'] = ['integer', 'distinct', 'exists:permissions,id'];
        }

        return $request->validate($rules);
    }

    private function ensurePairIsUnique(int $menuId, int $permissionId, ?int $ignoreId = null): void
    {
        $query = DB::table('menu_permissions')->where('menu_id', $menuId)->where('permission_id', $permissionId);
        if ($ignoreId !== null) {
            $query->where('id', '<>', $ignoreId);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages(['permission_id' => 'This permission is already assigned to the selected menu.']);
        }
    }
}

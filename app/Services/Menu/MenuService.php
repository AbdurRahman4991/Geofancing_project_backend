<?php

namespace App\Services\Menu;

use App\Models\Menu;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MenuService
{
    public function index(Request $request)
    {
        $query = Menu::query()->with(['module:id,name,code,sort_order', 'parent:id,name,code'])
            ->orderBy('sort_order')->orderBy('name');
        $this->scopeToAssignedModules($query);

        if ($request->filled('module_id')) {
            $query->where('module_id', $request->integer('module_id'));
        }
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }
        if ($request->filled('search')) {
            $search = $request->string('search')->trim()->toString();
            $query->where(fn (Builder $builder) => $builder
                ->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")
                ->orWhere('route', 'like', "%{$search}%"));
        }

        return $query->paginate(min(max($request->integer('per_page', 10), 1), 100))->withQueryString();
    }

    public function store(Request $request): Menu
    {
        $data = $this->validatedData($request);
        $this->ensureParentMatchesModule($data);

        return Menu::create($data)->load(['module:id,name,code', 'parent:id,name,code']);
    }

    public function show(int $id): Menu
    {
        $query = Menu::with(['module:id,name,code', 'parent:id,name,code', 'children']);
        $this->scopeToAssignedModules($query);
        return $query->findOrFail($id);
    }

    public function update(Request $request, int $id): Menu
    {
        $menu = Menu::findOrFail($id);
        $data = $this->validatedData($request, $menu);
        $moduleId = (int) ($data['module_id'] ?? $menu->module_id);
        $parentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : $menu->parent_id;

        if ($parentId !== null) {
            $this->ensureParentMatchesModule(['module_id' => $moduleId, 'parent_id' => $parentId]);
            $this->ensureNoCycle($menu, (int) $parentId);
        }

        $menu->update($data);

        return $menu->fresh()->load(['module:id,name,code', 'parent:id,name,code']);
    }

    public function destroy(int $id): void
    {
        Menu::findOrFail($id)->delete();
    }

    private function validatedData(Request $request, ?Menu $menu = null): array
    {
        return $request->validate([
            'module_id' => [$menu ? 'sometimes' : 'required', 'integer', 'exists:modules,id'],
            'name' => [$menu ? 'sometimes' : 'required', 'string', 'max:150'],
            'code' => [$menu ? 'sometimes' : 'required', 'string', 'max:100', Rule::unique('menus', 'code')->ignore($menu?->id)],
            'icon' => ['sometimes', 'nullable', 'string', 'max:100'],
            'route' => ['sometimes', 'nullable', 'string', 'max:255'],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'exists:menus,id'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    private function ensureParentMatchesModule(array $data): void
    {
        if (!empty($data['parent_id'])) {
            $parent = Menu::findOrFail($data['parent_id']);
            if ((int) $parent->module_id !== (int) $data['module_id']) {
                throw ValidationException::withMessages(['parent_id' => 'Parent menu must belong to the selected module.']);
            }
        }
    }

    private function ensureNoCycle(Menu $menu, int $parentId): void
    {
        $parent = Menu::findOrFail($parentId);
        while ($parent) {
            if ($parent->id === $menu->id) {
                throw ValidationException::withMessages(['parent_id' => 'A menu cannot be moved under itself or one of its descendants.']);
            }
            $parent = $parent->parent_id ? Menu::find($parent->parent_id) : null;
        }
    }

    private function scopeToAssignedModules(Builder $query): void
    {
        $user = auth()->user();
        if ($user?->hasAnyRole(['Super-Admin', 'super-admin'])) {
            return;
        }

        $companyId = $user?->company_id ?? $user?->employee?->company_id;
        $query->whereHas('module.companyAssignments', fn (Builder $assignment) =>
            $assignment->where('company_id', $companyId ?? 0)
        );
    }
}

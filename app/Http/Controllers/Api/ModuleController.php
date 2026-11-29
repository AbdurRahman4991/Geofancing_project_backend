<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Module;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ModuleController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAction('view');
        $query = Module::query()->orderBy('sort_order')->orderBy('name');
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }
        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%"));
        }

        return response()->json(['data' => $query->get()]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('create');
        $data = $request->validate($this->rules());
        $module = Module::create($data);

        return response()->json(['message' => 'Module created successfully.', 'data' => $module], 201);
    }

    public function show(int $module)
    {
        $this->authorizeAction('view');
        return response()->json(['data' => Module::findOrFail($module)]);
    }

    public function update(Request $request, int $module)
    {
        $this->authorizeAction('update');
        $record = Module::findOrFail($module);
        $data = $request->validate($this->rules($record, true));
        $record->update($data);

        return response()->json(['message' => 'Module updated successfully.', 'data' => $record->fresh()]);
    }

    public function destroy(int $module)
    {
        $this->authorizeAction('delete');
        $record = Module::findOrFail($module);
        $record->delete();

        return response()->json(['message' => 'Module deleted successfully.']);
    }

    private function rules(?Module $module = null, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:150'],
            'code' => [$required, 'string', 'max:100', Rule::unique('modules', 'code')->ignore($module?->id)],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'icon' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    private function authorizeAction(string $action): void
    {
        abort_unless(
            auth()->user()?->hasAnyRole(['Super-Admin', 'super-admin']),
            403,
            'Only Super Admin can ' . $action . ' modules.'
        );
    }
}

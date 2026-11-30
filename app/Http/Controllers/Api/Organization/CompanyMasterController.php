<?php

namespace App\Http\Controllers\Api\Organization;

use App\Http\Controllers\Controller;
use App\Traits\ScopesCompanyAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

abstract class CompanyMasterController extends Controller
{
    use ScopesCompanyAccess;

    abstract protected function modelClass(): string;
    abstract protected function permissionPrefix(): string;
    abstract protected function label(): string;

    public function index(Request $request)
    {
        $this->authorizeAction('view');
        $model = $this->modelClass();
        $query = $model::query()->with('company:id,company_name');
        $this->scopeToCurrentCompany($query);

        if ($request->filled('search')) {
            $search = $request->string('search')->trim()->toString();
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%"));
        }
        if ($request->filled('status')) {
            $request->validate(['status' => ['in:active,inactive']]);
            $query->where('status', $request->input('status'));
        }

        $sort = $request->input('orderBy', 'name');
        $sort = in_array($sort, ['id', 'name', 'status', 'created_at'], true) ? $sort : 'name';
        $direction = strtolower($request->input('order', 'asc'));
        $direction = in_array($direction, ['asc', 'desc'], true) ? $direction : 'asc';
        $data = $query->orderBy($sort, $direction)
            ->paginate(min(max((int) $request->input('per_page', 10), 1), 100));

        return response()->json(['message' => $this->label() . ' list retrieved successfully', 'data' => $data]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('create');
        $model = $this->modelClass();
        $data = $this->validatedData($request);
        $data['company_id'] = $this->resolveCompanyId($request, $data['company_id'] ?? null);

        return response()->json([
            'message' => $this->label() . ' created successfully',
            'data' => $model::create($data)->load('company:id,company_name'),
        ], 201);
    }

    public function show(int $id)
    {
        $this->authorizeAction('edit');
        $model = $this->modelClass();
        $query = $model::query()->with('company:id,company_name');
        $this->scopeToCurrentCompany($query);

        return response()->json(['data' => $query->findOrFail($id)]);
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeAction('update');
        $model = $this->modelClass();
        $query = $model::query();
        $this->scopeToCurrentCompany($query);
        $record = $query->findOrFail($id);
        $data = $this->validatedData($request, $record->company_id, $record->id);
        unset($data['company_id']);
        $record->update($data);

        return response()->json([
            'message' => $this->label() . ' updated successfully',
            'data' => $record->refresh()->load('company:id,company_name'),
        ]);
    }

    public function destroy(int $id)
    {
        $this->authorizeAction('delete');
        $model = $this->modelClass();
        $query = $model::query();
        $this->scopeToCurrentCompany($query);
        $query->findOrFail($id)->delete();

        return response()->json(['message' => $this->label() . ' deleted successfully']);
    }

    private function validatedData(Request $request, ?int $companyId = null, ?int $ignoreId = null): array
    {
        $isSuperAdmin = $request->user()->hasRole('Super-Admin');
        $companyId ??= $isSuperAdmin ? $request->input('company_id') : ($request->user()->company_id ?? $request->user()->employee?->company_id);
        $table = (new ($this->modelClass()))->getTable();

        return $request->validate([
            'company_id' => [$ignoreId !== null || !$isSuperAdmin ? 'sometimes' : 'required', 'integer', 'exists:companies,id'],
            'name' => [$ignoreId !== null ? 'sometimes' : 'required', 'string', 'max:255', Rule::unique($table, 'name')->where('company_id', $companyId)->ignore($ignoreId)],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);
    }

    private function resolveCompanyId(Request $request, mixed $requestedCompanyId): int
    {
        if ($request->user()->hasRole('Super-Admin')) {
            return (int) $requestedCompanyId;
        }
        $companyId = $request->user()->company_id ?? $request->user()->employee?->company_id;
        abort_unless($companyId, 403, 'Your account is not associated with a company.');

        return (int) $companyId;
    }

    private function authorizeAction(string $action): void
    {
        abort_unless(auth()->user()?->can($this->permissionPrefix() . '.' . $action), 403, 'You do not have permission to manage ' . strtolower($this->label()) . ' records.');
    }
}

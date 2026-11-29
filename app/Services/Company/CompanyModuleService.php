<?php

namespace App\Services\Company;

use App\Models\CompanyModule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CompanyModuleService
{
    public function index(Request $request)
    {
        $query = CompanyModule::query()->with([
            'company:id,company_name,email',
            'module:id,name,code,description,icon,sort_order,is_active',
        ])->orderByDesc('id');

        foreach (['company_id', 'module_id'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->integer($filter));
            }
        }
        if ($request->filled('search')) {
            $search = $request->string('search')->trim()->toString();
            $query->where(fn (Builder $builder) => $builder
                ->whereHas('company', fn (Builder $company) => $company->where('company_name', 'like', "%{$search}%"))
                ->orWhereHas('module', fn (Builder $module) => $module
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")));
        }

        return $query->paginate(min(max($request->integer('per_page', 15), 1), 100))->withQueryString();
    }

    public function store(Request $request): CompanyModule
    {
        $data = $this->validatedData($request);
        $this->ensurePairIsUnique($data['company_id'], $data['module_id']);

        return CompanyModule::create($data)->load(['company', 'module']);
    }

    public function show(int $id): CompanyModule
    {
        return CompanyModule::with(['company', 'module'])->findOrFail($id);
    }

    public function update(Request $request, int $id): CompanyModule
    {
        $record = CompanyModule::findOrFail($id);
        $data = $this->validatedData($request, true);
        $companyId = (int) ($data['company_id'] ?? $record->company_id);
        $moduleId = (int) ($data['module_id'] ?? $record->module_id);
        $this->ensurePairIsUnique($companyId, $moduleId, $record->id);
        $record->update($data);

        return $record->fresh()->load(['company', 'module']);
    }

    public function destroy(int $id): void
    {
        CompanyModule::findOrFail($id)->delete();
    }

    private function validatedData(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'company_id' => [$required, 'integer', 'exists:companies,id'],
            'module_id' => [$required, 'integer', 'exists:modules,id'],
        ]);
    }

    private function ensurePairIsUnique(int $companyId, int $moduleId, ?int $ignoreId = null): void
    {
        $query = CompanyModule::query()->where('company_id', $companyId)->where('module_id', $moduleId);
        if ($ignoreId !== null) {
            $query->where('id', '<>', $ignoreId);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages(['module_id' => 'This module is already assigned to the selected company.']);
        }
    }
}

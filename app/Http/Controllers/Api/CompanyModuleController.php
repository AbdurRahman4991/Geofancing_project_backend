<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Company\CompanyModuleService;
use Illuminate\Http\Request;

class CompanyModuleController extends Controller
{
    public function __construct(private readonly CompanyModuleService $service) {}

    public function index(Request $request)
    {
        $this->authorizeSuperAdmin('view');
        return response()->json(['message' => 'Company module assignments retrieved successfully.', 'data' => $this->service->index($request)]);
    }

    public function store(Request $request)
    {
        $this->authorizeSuperAdmin('create');
        return response()->json(['message' => 'Module assigned to company successfully.', 'data' => $this->service->store($request)], 201);
    }

    public function show(int $companyModule)
    {
        $this->authorizeSuperAdmin('view');
        return response()->json(['data' => $this->service->show($companyModule)]);
    }

    public function update(Request $request, int $companyModule)
    {
        $this->authorizeSuperAdmin('update');
        return response()->json(['message' => 'Company module assignment updated successfully.', 'data' => $this->service->update($request, $companyModule)]);
    }

    public function destroy(int $companyModule)
    {
        $this->authorizeSuperAdmin('delete');
        $this->service->destroy($companyModule);
        return response()->json(['message' => 'Module unassigned from company successfully.']);
    }

    private function authorizeSuperAdmin(string $action): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['Super-Admin', 'super-admin']), 403, 'Only Super Admin can ' . $action . ' company module assignments.');
    }
}

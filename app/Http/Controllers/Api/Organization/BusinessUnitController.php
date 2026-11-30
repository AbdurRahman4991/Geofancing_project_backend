<?php

namespace App\Http\Controllers\Api\Organization;

use App\Models\BusinessUnit;

class BusinessUnitController extends CompanyMasterController
{
    protected function modelClass(): string { return BusinessUnit::class; }
    protected function permissionPrefix(): string { return 'business-unit'; }
    protected function label(): string { return 'Business unit'; }
}

<?php

namespace App\Http\Controllers\Api\Organization;

use App\Models\Division;

class DivisionController extends CompanyMasterController
{
    protected function modelClass(): string { return Division::class; }
    protected function permissionPrefix(): string { return 'division'; }
    protected function label(): string { return 'Division'; }
}

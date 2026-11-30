<?php

namespace App\Http\Controllers\Api\Organization;

use App\Models\NatureOfEmployment;

class NatureOfEmploymentController extends CompanyMasterController
{
    protected function modelClass(): string { return NatureOfEmployment::class; }
    protected function permissionPrefix(): string { return 'nature-of-employment'; }
    protected function label(): string { return 'Nature of employment'; }
}

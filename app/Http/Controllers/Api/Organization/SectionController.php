<?php

namespace App\Http\Controllers\Api\Organization;

use App\Models\Section;

class SectionController extends CompanyMasterController
{
    protected function modelClass(): string { return Section::class; }
    protected function permissionPrefix(): string { return 'section'; }
    protected function label(): string { return 'Section'; }
}

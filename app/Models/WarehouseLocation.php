<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WarehouseLocation extends Model
{
    protected $fillable = [
        'company_id',
        'warehouse_id',
        'parent_id',
        'location_name',
        'location_code',
        'type',
        'status',
    ];

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function parent()
    {
        return $this->belongsTo(
            WarehouseLocation::class,
            'parent_id'
        );
    }

    public function children()
    {
        return $this->hasMany(
            WarehouseLocation::class,
            'parent_id'
        );
    }
}

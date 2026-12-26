<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MealPricing extends Model
{
    protected $fillable = [
        'company_id',
        'year',
        'month',
        'vip_price',
        'normal_price',
    ];

    protected $casts = [
        'company_id' => 'integer',
        'year' => 'integer',
        'month' => 'integer',
        'vip_price' => 'decimal:2',
        'normal_price' => 'decimal:2',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}

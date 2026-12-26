<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MealBill extends Model
{
    protected $fillable = [
        'company_id', 'user_id', 'year', 'month',
        'normal_quantity', 'vip_quantity',
        'normal_unit_price', 'vip_unit_price',
        'total_amount', 'opening_balance', 'paid_amount', 'closing_balance', 'status',
    ];

    protected $casts = [
        'year' => 'integer',
        'month' => 'integer',
        'normal_quantity' => 'integer',
        'vip_quantity' => 'integer',
        'normal_unit_price' => 'decimal:2',
        'vip_unit_price' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'opening_balance' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'closing_balance' => 'decimal:2',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(MealTransaction::class);
    }
}

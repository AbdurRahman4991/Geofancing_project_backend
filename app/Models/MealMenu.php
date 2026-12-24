<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MealMenu extends Model
{
    protected $fillable = [
        'company_id',
        'meal_type_id',
        'menu_date',
        'description',
        'price',
        'status',
    ];

    protected $casts = [
        'menu_date' => 'date:Y-m-d',
        'price' => 'decimal:2',
    ];

    public function mealType(): BelongsTo
    {
        return $this->belongsTo(MealType::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}

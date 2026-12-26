<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MealBooking extends Model
{
    protected $fillable = [
        'company_id',
        'user_id',
        'meal_type_id',
        'booking_date',
        'quantity',
        'status',
    ];

    protected $casts = [
        'booking_date' => 'date:Y-m-d',
        'quantity' => 'integer',
        'status' => 'boolean',
    ];

    public function mealType(): BelongsTo
    {
        return $this->belongsTo(MealType::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}

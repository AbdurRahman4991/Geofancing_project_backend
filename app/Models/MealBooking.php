<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MealBooking extends Model
{
    protected $fillable = ['company_id', 'user_id', 'meal_menu_id', 'booking_date', 'status'];

    protected $casts = ['booking_date' => 'date:Y-m-d'];

    public function mealMenu(): BelongsTo
    {
        return $this->belongsTo(MealMenu::class);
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

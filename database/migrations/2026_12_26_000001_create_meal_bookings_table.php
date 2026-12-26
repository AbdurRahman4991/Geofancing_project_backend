<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meal_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('meal_type_id')->constrained('meal_types')->cascadeOnDelete();
            $table->date('booking_date');
            $table->unsignedInteger('quantity');
            $table->boolean('status')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'user_id', 'meal_type_id', 'booking_date'], 'meal_bookings_unique_user_type_date');
            $table->index(['company_id', 'booking_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_bookings');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meal_booking_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'user_id']);
            $table->index(['company_id', 'is_active']);
        });

        Schema::create('meal_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('meal_menu_id')->constrained('meal_menus')->cascadeOnDelete();
            $table->date('booking_date');
            $table->string('status')->default('booked');
            $table->timestamps();

            $table->unique(['company_id', 'user_id', 'meal_menu_id']);
            $table->index(['company_id', 'booking_date', 'status']);
            $table->index(['user_id', 'booking_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_bookings');
        Schema::dropIfExists('meal_booking_subscriptions');
    }
};

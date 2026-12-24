<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meal_booking_subscriptions', function (Blueprint $table) {
            $table->foreignId('meal_type_id')
                ->nullable()
                ->after('user_id')
                ->constrained('meal_types')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('meal_booking_subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('meal_type_id');
        });
    }
};

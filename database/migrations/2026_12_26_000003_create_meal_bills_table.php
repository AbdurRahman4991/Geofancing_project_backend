<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meal_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->unsignedInteger('normal_quantity')->default(0);
            $table->unsignedInteger('vip_quantity')->default(0);
            $table->decimal('normal_unit_price', 10, 2)->default(0);
            $table->decimal('vip_unit_price', 10, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->decimal('opening_balance', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->decimal('closing_balance', 12, 2)->default(0);
            $table->string('status', 20)->default('due');
            $table->timestamps();

            $table->unique(['company_id', 'user_id', 'year', 'month'], 'meal_bills_company_user_period_unique');
            $table->index(['company_id', 'year', 'month', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_bills');
    }
};

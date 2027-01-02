<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {

         Schema::create('suppliers', function (Blueprint $table) {
            $table->id();

            // Company
            $table->foreignId('company_id')
                ->constrained('companies')
                ->cascadeOnDelete();

            // Supplier Information
            $table->string('supplier_code', 50);
            $table->string('supplier_name', 150);
            $table->string('contact_person', 150)->nullable();

            // Contact Information
            $table->string('phone', 30)->nullable();
            $table->string('alternative_phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();

            // Address
            $table->foreignId('country_hiearchy_node_id')
                ->nullable()
                ->constrained('country_hiearchy_nodes')
                ->nullOnDelete();

            $table->text('address')->nullable();
            $table->string('postal_code', 20)->nullable();

            // Business Information
            $table->string('trade_license_no', 100)->nullable();
            $table->string('bin_no', 100)->nullable();
            $table->string('tin_no', 100)->nullable();

            // Financial Information
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->decimal('credit_limit', 15, 2)->default(0);
            $table->unsignedInteger('credit_days')->default(0);

            // Bank Information
            $table->string('bank_name')->nullable();
            $table->string('bank_account_name')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->string('bank_branch')->nullable();

            // Status
            $table->enum('status', ['active', 'inactive'])
                ->default('active');

            $table->text('remarks')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(
                ['company_id', 'supplier_code'],
                'suppliers_company_code_unique'
            );

            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'supplier_name']);
        });
    
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};

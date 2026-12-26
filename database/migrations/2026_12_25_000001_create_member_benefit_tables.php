<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_benefit_programs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            // discount_percent | discount_fixed | gift
            $table->string('type', 32);
            // Percent value (e.g. 10) for percent, rupiah amount for fixed/gift.
            $table->decimal('value', 12, 2)->default(0);
            $table->decimal('max_discount', 12, 2)->nullable();
            $table->decimal('minimum_purchase', 12, 2)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('per_member_limit')->nullable();
            $table->foreignId('gift_product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->unsignedInteger('gift_quantity')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['type', 'is_active']);
        });

        Schema::create('member_benefit_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_benefit_program_id')->constrained('member_benefit_programs')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            // granted | used (discount) | delivered (gift)
            $table->string('status', 32)->default('granted');
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'status']);
            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_benefit_claims');
        Schema::dropIfExists('member_benefit_programs');
    }
};

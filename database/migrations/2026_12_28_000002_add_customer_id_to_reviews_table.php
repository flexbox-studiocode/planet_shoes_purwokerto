<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->foreignId('customer_id')
                ->nullable()
                ->after('order_id')
                ->constrained('customers')
                ->nullOnDelete();
            $table->index(['product_id', 'customer_id']);
            $table->unique(['product_id', 'order_id'], 'reviews_product_order_unique');
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropUnique('reviews_product_order_unique');
            $table->dropIndex(['product_id', 'customer_id']);
            $table->dropConstrainedForeignId('customer_id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ledger. One row per points movement; balance_after gives a full audit
        // trail from the first entry. The UNIQUE(customer_id, order_id, type)
        // constraint makes earning idempotent per order and blocks a double
        // redemption of the same order at the database level.
        Schema::create('loyalty_points_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            // earn | redeem | redeem_refund | adjust | expire
            $table->string('type', 24);
            $table->integer('points'); // signed: positive earn, negative redeem/adjust
            $table->unsignedInteger('balance_after');
            $table->unsignedBigInteger('value_cents')->default(0); // rupiah value of the movement
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['customer_id', 'order_id', 'type']);
            $table->index(['customer_id', 'created_at']);
        });

        // Singleton admin configuration (one row; seeded by migration).
        Schema::create('loyalty_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_enabled')->default(true);
            // points earned per Rp10.000 spent (default 100 → Rp10.000 = 100 poin)
            $table->unsignedInteger('earn_points_per_10000')->default(100);
            // rupiah discount per 100 points redeemed (default Rp1.000)
            $table->unsignedInteger('redeem_rupiah_per_100_points')->default(1000);
            // minimum points per redemption (default 100)
            $table->unsignedInteger('min_redeem_points')->default(100);
            // redemption cannot exceed this % of the order subtotal (default 25)
            $table->unsignedTinyInteger('max_redeem_percent')->default(25);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Seed the singleton row so reads never need a special case.
        DB::table('loyalty_settings')->insert([
            'is_enabled' => true,
            'earn_points_per_10000' => 100,
            'redeem_rupiah_per_100_points' => 1000,
            'min_redeem_points' => 100,
            'max_redeem_percent' => 25,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_points_entries');
        Schema::dropIfExists('loyalty_settings');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            if (! Schema::hasColumn('shipments', 'destination_snapshot')) {
                $table->json('destination_snapshot')->nullable()->after('origin_snapshot');
            }
            if (! Schema::hasColumn('shipments', 'actual_shipping_cost')) {
                $table->decimal('actual_shipping_cost', 12, 2)->nullable()->after('shipping_fee');
            }
        });

        if (! Schema::hasTable('shipment_api_logs')) {
            Schema::create('shipment_api_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('shipment_id')->nullable()->constrained('shipments')->cascadeOnDelete();
                $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->string('provider', 32)->default('biteship');
                $table->string('action', 64); // create_order|get_tracking|rates
                $table->string('method', 10)->default('POST');
                $table->string('endpoint', 160);
                $table->unsignedSmallInteger('http_status')->nullable();
                $table->boolean('is_success')->default(false);
                $table->unsignedInteger('duration_ms')->nullable();
                $table->json('request_payload')->nullable();
                $table->json('response_payload')->nullable();
                $table->string('error_message', 500)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['shipment_id', 'created_at']);
                $table->index(['order_id', 'created_at']);
                $table->index(['branch_id', 'is_success']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_api_logs');

        Schema::table('shipments', function (Blueprint $table) {
            if (Schema::hasColumn('shipments', 'actual_shipping_cost')) {
                $table->dropColumn('actual_shipping_cost');
            }
            if (Schema::hasColumn('shipments', 'destination_snapshot')) {
                $table->dropColumn('destination_snapshot');
            }
        });
    }
};

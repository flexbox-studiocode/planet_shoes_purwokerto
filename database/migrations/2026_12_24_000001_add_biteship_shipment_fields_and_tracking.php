<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            // External Biteship identifiers. Unique so retries/duplicate webhooks
            // cannot create a second shipment record for the same provider order.
            $table->string('biteship_order_id')->nullable()->unique();
            $table->string('tracking_id')->nullable()->unique();
            $table->string('waybill_id')->nullable();
            $table->string('courier_code', 32)->nullable();
            $table->string('courier_service_code', 64)->nullable();
            $table->string('courier_service_name')->nullable();
            $table->string('courier_name')->nullable();
            $table->string('shipping_status', 32)->nullable();
            $table->decimal('shipping_fee', 12, 2)->nullable();
            $table->string('api_environment', 16)->nullable();
            $table->json('raw_response')->nullable();
            $table->json('metadata')->nullable();
            $table->string('tracking_link')->nullable();
            $table->string('driver_name')->nullable();
            $table->string('driver_phone', 32)->nullable();
            $table->string('driver_plate_number', 32)->nullable();
            $table->string('driver_photo_url')->nullable();
            $table->timestamp('estimated_delivery_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('tracking_synced_at')->nullable();

            // Shipment creation retry state. Payment stays Paid even when
            // Biteship order creation fails; admin can retry safely.
            $table->string('creation_status', 32)->default('pending');
            $table->unsignedInteger('creation_attempts')->default(0);
            $table->string('creation_error', 500)->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('created_at_biteship')->nullable();

            $table->index('shipping_status');
            $table->index('creation_status');
        });

        Schema::create('shipment_tracking_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->string('status', 64)->nullable();
            $table->string('note')->nullable();
            $table->string('service_type', 32)->nullable();
            $table->string('location')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->index(['shipment_id', 'occurred_at']);
            $table->index('status');
        });

        Schema::create('shipping_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32)->default('biteship');
            $table->string('delivery_id')->nullable()->unique();
            $table->string('event_type', 64)->nullable();
            $table->string('biteship_order_id')->nullable();
            $table->string('courier_tracking_id')->nullable();
            $table->string('courier_waybill_id')->nullable();
            $table->string('status', 64)->nullable();
            $table->json('payload')->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->string('processing_status', 32)->default('pending');
            $table->text('processing_error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index('biteship_order_id');
            $table->index('event_type');
            $table->index('processing_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_webhook_events');

        Schema::dropIfExists('shipment_tracking_histories');

        Schema::table('shipments', function (Blueprint $table) {
            $table->dropIndex(['shipping_status']);
            $table->dropIndex(['creation_status']);
            $table->dropColumn([
                'biteship_order_id', 'tracking_id', 'waybill_id', 'courier_code',
                'courier_service_code', 'courier_service_name', 'courier_name',
                'shipping_status', 'shipping_fee', 'api_environment', 'raw_response',
                'metadata', 'tracking_link', 'driver_name', 'driver_phone',
                'driver_plate_number', 'driver_photo_url', 'estimated_delivery_at',
                'delivered_at', 'tracking_synced_at', 'creation_status',
                'creation_attempts', 'creation_error', 'last_attempt_at', 'created_at_biteship',
            ]);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('store_settings')) {
            Schema::create('store_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key', 100)->unique();
                $table->text('value')->nullable();
                $table->string('group', 48)->default('general');
                $table->string('description', 255)->nullable();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        Schema::table('complaints', function (Blueprint $table) {
            if (! Schema::hasColumn('complaints', 'order_item_id')) {
                $table->foreignId('order_item_id')->nullable()->after('order_id')->constrained('order_items')->nullOnDelete();
            }
            if (! Schema::hasColumn('complaints', 'whatsapp_consultation_notes')) {
                $table->text('whatsapp_consultation_notes')->nullable()->after('message');
            }
            if (! Schema::hasColumn('complaints', 'last_whatsapp_contact_at')) {
                $table->timestamp('last_whatsapp_contact_at')->nullable()->after('whatsapp_consultation_notes');
            }
        });

        if (! Schema::hasTable('return_policies')) {
            Schema::create('return_policies', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('scope', 24)->default('central'); // central|category|branch
                $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->boolean('allow_return')->default(true);
                $table->boolean('allow_exchange')->default(true);
                $table->unsignedSmallInteger('return_window_days')->nullable(); // null = no universal cap
                $table->boolean('require_original_packaging')->default(false);
                $table->boolean('require_purchase_proof')->default(true);
                $table->boolean('require_damage_evidence')->default(true);
                $table->text('condition_notes')->nullable();
                $table->text('legal_floor_note')->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['scope', 'is_active']);
                $table->index(['category_id', 'branch_id']);
            });
        }

        if (! Schema::hasTable('return_requests')) {
            Schema::create('return_requests', function (Blueprint $table) {
                $table->id();
                $table->string('request_number', 40)->unique();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('complaint_id')->nullable()->constrained('complaints')->nullOnDelete();
                $table->foreignId('return_policy_id')->nullable()->constrained('return_policies')->nullOnDelete();
                $table->string('type', 24)->default('return'); // return|exchange
                $table->string('status', 32)->default('requested'); // requested|under_review|approved|rejected|received|inspected|completed|cancelled
                $table->string('reason_category', 64)->default('damaged'); // damaged|wrong_item|size_exchange|defect|other
                $table->text('reason_detail');
                $table->string('packaging_condition', 64)->nullable();
                $table->text('return_instructions')->nullable();
                $table->string('return_tracking_number', 100)->nullable();
                $table->string('rejection_reason', 500)->nullable();
                $table->decimal('price_difference', 12, 2)->default(0);
                $table->string('exchange_courier', 80)->nullable();
                $table->string('exchange_tracking_number', 100)->nullable();
                $table->timestamp('exchange_shipped_at')->nullable();
                $table->decimal('manual_refund_amount', 12, 2)->nullable();
                $table->string('manual_refund_reference', 100)->nullable();
                $table->timestamp('manual_refund_at')->nullable();
                $table->text('manual_refund_note')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamp('received_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->index(['branch_id', 'status']);
                $table->index(['customer_id', 'status']);
                $table->index(['order_id', 'status']);
            });
        }

        if (! Schema::hasTable('return_items')) {
            Schema::create('return_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('return_request_id')->constrained('return_requests')->cascadeOnDelete();
                $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
                $table->unsignedInteger('quantity')->default(1);
                $table->foreignId('replacement_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
                $table->foreignId('replacement_reservation_id')->nullable()->constrained('stock_reservations')->nullOnDelete();
                $table->decimal('original_unit_price', 12, 2)->default(0);
                $table->decimal('replacement_unit_price', 12, 2)->nullable();
                $table->decimal('price_difference', 12, 2)->default(0);
                $table->boolean('is_resellable')->default(false);
                $table->timestamp('restocked_at')->nullable();
                $table->timestamps();

                $table->index(['return_request_id']);
            });
        }

        if (! Schema::hasTable('return_inspections')) {
            Schema::create('return_inspections', function (Blueprint $table) {
                $table->id();
                $table->foreignId('return_request_id')->constrained('return_requests')->cascadeOnDelete();
                $table->foreignId('inspector_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('item_condition', 64); // good_resellable|damaged|defective|incomplete
                $table->string('packaging_condition', 64); // intact|opened_good|damaged|missing
                $table->boolean('is_resellable')->default(false);
                $table->boolean('restock_approved')->default(false);
                $table->string('decision', 32); // approve_return|approve_exchange|manual_refund|reject
                $table->text('notes')->nullable();
                $table->timestamp('inspected_at')->useCurrent();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('return_inspections');
        Schema::dropIfExists('return_items');
        Schema::dropIfExists('return_requests');
        Schema::dropIfExists('return_policies');

        Schema::table('complaints', function (Blueprint $table) {
            if (Schema::hasColumn('complaints', 'order_item_id')) {
                $table->dropConstrainedForeignId('order_item_id');
            }
            foreach (['whatsapp_consultation_notes', 'last_whatsapp_contact_at'] as $col) {
                if (Schema::hasColumn('complaints', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('store_settings');
    }
};

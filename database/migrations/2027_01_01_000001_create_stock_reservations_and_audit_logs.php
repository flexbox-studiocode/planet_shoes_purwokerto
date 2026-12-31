<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('inventories', 'quantity_reserved')) {
            Schema::table('inventories', function (Blueprint $table) {
                $table->unsignedInteger('quantity_reserved')->default(0)->after('quantity_on_hand');
            });
        }

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'payment_deadline_at')) {
                $table->timestamp('payment_deadline_at')->nullable()->after('placed_at');
                $table->index(['order_status', 'payment_deadline_at']);
            }
            if (! Schema::hasColumn('orders', 'expired_at')) {
                $table->timestamp('expired_at')->nullable()->after('payment_deadline_at');
            }
            if (! Schema::hasColumn('orders', 'stock_committed_at')) {
                $table->timestamp('stock_committed_at')->nullable()->after('expired_at');
            }
        });

        if (! Schema::hasTable('stock_reservations')) {
            Schema::create('stock_reservations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
                $table->unsignedInteger('quantity');
                $table->string('status', 24)->default('reserved'); // reserved|committed|released|expired
                $table->string('source', 32)->default('order'); // order|exchange
                $table->string('reference_type', 120)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('committed_at')->nullable();
                $table->timestamp('released_at')->nullable();
                $table->string('release_reason', 255)->nullable();
                $table->timestamps();

                $table->index(['product_variant_id', 'status']);
                $table->index(['order_id', 'status']);
                $table->index(['status', 'expires_at']);
                $table->index(['reference_type', 'reference_id']);
            });
        }

        if (! Schema::hasTable('audit_logs')) {
            Schema::create('audit_logs', function (Blueprint $table) {
                $table->id();
                $table->string('actor_type', 32)->default('system'); // admin|customer|system|webhook
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->string('actor_name', 120)->nullable();
                $table->string('actor_role', 64)->nullable();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->string('action', 80);
                $table->string('auditable_type', 120)->nullable();
                $table->unsignedBigInteger('auditable_id')->nullable();
                $table->string('source', 40)->default('web'); // web|admin|api|webhook|scheduler|console
                $table->json('old_values')->nullable();
                $table->json('new_values')->nullable();
                $table->json('metadata')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['auditable_type', 'auditable_id']);
                $table->index(['action', 'created_at']);
                $table->index(['branch_id', 'created_at']);
                $table->index(['actor_type', 'actor_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('stock_reservations');

        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'stock_committed_at')) {
                $table->dropColumn('stock_committed_at');
            }
            if (Schema::hasColumn('orders', 'expired_at')) {
                $table->dropColumn('expired_at');
            }
            if (Schema::hasColumn('orders', 'payment_deadline_at')) {
                $table->dropIndex(['order_status', 'payment_deadline_at']);
                $table->dropColumn('payment_deadline_at');
            }
        });

        if (Schema::hasColumn('inventories', 'quantity_reserved')) {
            Schema::table('inventories', function (Blueprint $table) {
                $table->dropColumn('quantity_reserved');
            });
        }
    }
};

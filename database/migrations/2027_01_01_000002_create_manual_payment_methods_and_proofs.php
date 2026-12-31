<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payment_methods')) {
            Schema::create('payment_methods', function (Blueprint $table) {
                $table->id();
                $table->string('code', 48)->unique();
                $table->string('type', 24); // qris|bank_transfer
                $table->string('name', 120);
                $table->string('bank_name', 80)->nullable();
                $table->string('account_number', 80)->nullable();
                $table->string('account_holder', 120)->nullable();
                $table->string('merchant_name', 120)->nullable();
                $table->string('nmid', 80)->nullable();
                $table->string('terminal_code', 32)->nullable();
                $table->string('qris_image_path', 255)->nullable();
                $table->string('qris_image_disk', 24)->default('public_asset'); // public_asset|local
                $table->text('instructions')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('requires_proof')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['is_active', 'sort_order']);
            });
        }

        if (! Schema::hasTable('payment_proofs')) {
            Schema::create('payment_proofs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->string('uploaded_by_type', 24)->default('customer'); // customer|guest|admin
                $table->unsignedBigInteger('uploaded_by_id')->nullable();
                $table->string('storage_disk', 24)->default('local');
                $table->string('storage_path', 255);
                $table->string('original_filename', 255);
                $table->string('mime_type', 128);
                $table->unsignedBigInteger('size')->default(0);
                $table->string('status', 24)->default('submitted'); // submitted|approved|rejected
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->string('rejection_reason', 500)->nullable();
                $table->string('customer_note', 500)->nullable();
                $table->timestamps();

                $table->index(['order_id', 'created_at']);
                $table->index(['payment_id', 'status']);
                $table->index(['branch_id', 'status']);
            });
        }

        Schema::table('payments', function (Blueprint $table) {
            if (! Schema::hasColumn('payments', 'payment_method_id')) {
                $table->foreignId('payment_method_id')->nullable()->after('method')->constrained('payment_methods')->nullOnDelete();
            }
            if (! Schema::hasColumn('payments', 'method_snapshot')) {
                $table->json('method_snapshot')->nullable()->after('instructions');
            }
            if (! Schema::hasColumn('payments', 'reminder_6h_sent_at')) {
                $table->timestamp('reminder_6h_sent_at')->nullable()->after('expires_at');
            }
            if (! Schema::hasColumn('payments', 'reminder_10h_sent_at')) {
                $table->timestamp('reminder_10h_sent_at')->nullable()->after('reminder_6h_sent_at');
            }
            if (! Schema::hasColumn('payments', 'rejected_at')) {
                $table->timestamp('rejected_at')->nullable()->after('approved_at');
            }
            if (! Schema::hasColumn('payments', 'late_payment_flag')) {
                $table->boolean('late_payment_flag')->default(false)->after('rejected_at');
            }
            if (! Schema::hasColumn('payments', 'reconciled_by')) {
                $table->foreignId('reconciled_by')->nullable()->after('late_payment_flag')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('payments', 'reconciled_at')) {
                $table->timestamp('reconciled_at')->nullable()->after('reconciled_by');
            }
            if (! Schema::hasColumn('payments', 'reconciliation_note')) {
                $table->string('reconciliation_note', 500)->nullable()->after('reconciled_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            if (Schema::hasColumn('payments', 'reconciled_by')) {
                $table->dropConstrainedForeignId('reconciled_by');
            }
            if (Schema::hasColumn('payments', 'payment_method_id')) {
                $table->dropConstrainedForeignId('payment_method_id');
            }
            foreach (['method_snapshot', 'reminder_6h_sent_at', 'reminder_10h_sent_at', 'rejected_at', 'late_payment_flag', 'reconciled_at', 'reconciliation_note'] as $col) {
                if (Schema::hasColumn('payments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('payment_proofs');
        Schema::dropIfExists('payment_methods');
    }
};

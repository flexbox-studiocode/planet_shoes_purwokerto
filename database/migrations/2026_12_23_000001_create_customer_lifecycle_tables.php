<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Soft delete + audit trail for the customer-initiated account deletion flow.
        Schema::table('customers', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::create('customer_deletion_requests', function (Blueprint $table) {
            $table->id();
            // nullOnDelete: the audit row survives the permanent purge.
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            // sha256 of the original email so abuse investigations can still match
            // the account without storing the plaintext address.
            $table->string('original_email_hash', 64);
            $table->string('original_name', 100);
            $table->unsignedInteger('orders_retained_count')->default(0);
            // Permanent deletion happens after this retention window (legal/finance).
            $table->timestamp('retention_until');
            $table->timestamp('purged_at')->nullable();
            $table->timestamps();

            $table->index('retention_until');
        });

        Schema::create('customer_email_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            // One live code per customer; a resend replaces the row.
            $table->string('code_hash', 128);
            $table->timestamp('expires_at');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->unique('customer_id');
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_email_verifications');
        Schema::dropIfExists('customer_deletion_requests');
        Schema::table('customers', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};

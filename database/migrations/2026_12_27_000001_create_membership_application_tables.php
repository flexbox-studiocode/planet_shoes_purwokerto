<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Manual membership application workflow.
 *
 * Customers must explicitly apply to become a Planet Shoes member; the admin
 * verifies and approves the request. Only approved applications flip the
 * customer's membership_status to "active".
 *
 * This migration is additive and non-destructive:
 *  - it creates the membership_applications table,
 *  - normalises existing customer membership_status values to the canonical
 *    vocabulary (legacy NULL stays NULL = non member; legacy "inactive" maps
 *    to "expired"; anything else unknown goes to NULL so an account is never
 *    silently promoted).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();

            // Application reference shown to both customer and admin.
            $table->string('application_number', 40)->unique();

            // Snapshot of the applicant's data at submission time.
            $table->string('applicant_name', 255);
            $table->string('applicant_email', 254);
            $table->string('applicant_phone', 32)->nullable();

            // Customer-submitted details.
            $table->string('full_name', 255)->nullable();
            $table->string('identity_number', 64)->nullable();
            $table->string('address', 500)->nullable();
            $table->text('note')->nullable();

            // Terms accepted flag + version.
            $table->boolean('terms_accepted')->default(false);
            $table->string('terms_version', 32)->nullable();

            // Workflow.
            $table->string('status', 32)->default('pending'); // pending|approved|rejected
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rejection_reason', 500)->nullable();
            $table->string('admin_note', 500)->nullable();
            $table->timestamp('membership_starts_at')->nullable();
            $table->timestamp('membership_ends_at')->nullable();

            $table->timestamps();

            $table->index(['customer_id', 'status']);
            $table->index(['status', 'submitted_at']);
        });

        // Membership history / audit trail (approve, reject, suspend, extend).
        Schema::create('membership_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('membership_application_id')->nullable()->constrained('membership_applications')->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40); // applied|approved|rejected|suspended|reactivated|extended|expired
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32)->nullable();
            $table->timestamp('previous_starts_at')->nullable();
            $table->timestamp('previous_ends_at')->nullable();
            $table->timestamp('new_starts_at')->nullable();
            $table->timestamp('new_ends_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'created_at']);
        });

        // Normalise legacy membership_status values without promoting anyone.
        DB::table('customers')->where('membership_status', 'inactive')
            ->update(['membership_status' => 'expired']);

        DB::table('customers')
            ->whereNotNull('membership_status')
            ->whereNotIn('membership_status', ['active', 'pending', 'rejected', 'expired', 'suspended'])
            ->update(['membership_status' => null]);
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_histories');
        Schema::dropIfExists('membership_applications');
    }
};

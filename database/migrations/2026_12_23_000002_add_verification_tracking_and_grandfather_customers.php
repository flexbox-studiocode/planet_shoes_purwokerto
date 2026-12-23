<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_email_verifications', function (Blueprint $table) {
            // Server-side resend cooldown is measured from this timestamp.
            $table->timestamp('last_sent_at')->nullable()->after('consumed_at');
        });

        // Grandfather accounts created before OTP verification existed so the
        // rollout does not lock out existing customers.
        DB::table('customers')
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('customer_email_verifications', function (Blueprint $table) {
            $table->dropColumn('last_sent_at');
        });
    }
};

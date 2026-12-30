<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_email_verifications', function (Blueprint $table) {
            // Status pengiriman OTP terakhir (dilaporkan jujur ke pelanggan):
            //  - queued            : email baru masuk antrean, belum tentu terkirim
            //  - handed_to_provider: provider (Brevo) menerima request (2xx)
            //  - failed            : provider menolak / timeout / template rusak
            //  - delivered         : provider melaporkan delivery (jika tersedia)
            $table->string('delivery_status', 32)->nullable()->after('last_sent_at');
            $table->timestamp('delivery_reported_at')->nullable()->after('delivery_status');
        });
    }

    public function down(): void
    {
        Schema::table('customer_email_verifications', function (Blueprint $table) {
            $table->dropColumn(['delivery_status', 'delivery_reported_at']);
        });
    }
};

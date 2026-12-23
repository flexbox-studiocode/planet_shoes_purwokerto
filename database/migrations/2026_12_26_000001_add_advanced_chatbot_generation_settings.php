<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chatbot_settings', function (Blueprint $table) {
            $table->decimal('temperature', 3, 2)->nullable()->after('endpoint');
            $table->unsignedInteger('max_tokens')->nullable()->after('temperature');
            $table->unsignedInteger('timeout_seconds')->nullable()->after('max_tokens');
            $table->text('fallback_message')->nullable()->after('timeout_seconds');
        });
    }

    public function down(): void
    {
        Schema::table('chatbot_settings', function (Blueprint $table) {
            $table->dropColumn(['temperature', 'max_tokens', 'timeout_seconds', 'fallback_message']);
        });
    }
};

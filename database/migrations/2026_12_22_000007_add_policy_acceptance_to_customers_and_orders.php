<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['customers', 'orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->string('policy_version', 32)->nullable();
                $table->timestamp('policy_accepted_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['customers', 'orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn(['policy_version', 'policy_accepted_at']);
            });
        }
    }
};

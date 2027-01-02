<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backups', function (Blueprint $table) {
            $table->timestamp('started_at')->nullable()->after('completed_at');
            $table->unsignedInteger('processed_records')->default(0)->after('total_records');
            $table->unsignedInteger('processed_files')->default(0)->after('total_files');
            $table->unsignedBigInteger('temp_archive_size')->default(0)->after('archive_size');
            $table->unsignedBigInteger('processing_duration_ms')->nullable()->after('temp_archive_size');
        });
    }

    public function down(): void
    {
        Schema::table('backups', function (Blueprint $table) {
            $table->dropColumn([
                'started_at',
                'processed_records',
                'processed_files',
                'temp_archive_size',
                'processing_duration_ms',
            ]);
        });
    }
};

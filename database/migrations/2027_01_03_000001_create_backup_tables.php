<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('backups')) {
            Schema::create('backups', function (Blueprint $table) {
                $table->id();
                $table->string('backup_uid', 64)->unique();
                $table->string('type', 16)->default('export'); // export | import
                $table->string('filename')->nullable();
                $table->string('storage_disk', 32)->default('local');
                $table->string('storage_path', 512)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('actor_name')->default('Sistem');
                $table->string('actor_role', 64)->nullable();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->string('scope_label', 120)->default('Semua Cabang');
                $table->json('modules');
                $table->json('filters')->nullable();
                $table->string('dependency_mode', 24)->default('include'); // include | existing | strict
                $table->string('conflict_policy', 24)->nullable(); // skip | update | create_new
                $table->string('status', 24)->default('pending'); // pending | processing | completed | failed | cancelled
                $table->unsignedTinyInteger('progress')->default(0);
                $table->string('current_step')->nullable();
                $table->string('format_version', 16)->default('1.0');
                $table->unsignedInteger('total_records')->default(0);
                $table->unsignedInteger('total_files')->default(0);
                $table->unsignedBigInteger('archive_size')->default(0);
                $table->string('checksum_sha256', 64)->nullable();
                $table->json('summary')->nullable();
                $table->json('report')->nullable();
                $table->text('error_message')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('deleted_archive_at')->nullable();
                $table->foreignId('deleted_archive_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['type', 'status']);
                $table->index(['branch_id', 'created_at']);
                $table->index(['created_at']);
                $table->index(['status', 'expires_at']);
            });
        }

        if (! Schema::hasTable('backup_import_stagings')) {
            Schema::create('backup_import_stagings', function (Blueprint $table) {
                $table->id();
                $table->string('staging_uid', 64)->unique();
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->string('original_filename');
                $table->string('storage_disk', 32)->default('local');
                $table->string('storage_path', 512);
                $table->unsignedBigInteger('archive_size')->default(0);
                $table->string('checksum_sha256', 64);
                $table->json('manifest');
                $table->json('metadata')->nullable();
                $table->json('preview')->nullable();
                $table->string('status', 24)->default('validated'); // validated | processing | completed | failed | cancelled | expired
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();

                $table->index(['uploaded_by', 'status']);
                $table->index(['branch_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('backup_entity_maps')) {
            Schema::create('backup_entity_maps', function (Blueprint $table) {
                $table->id();
                $table->string('source_backup_uid', 64);
                $table->string('module', 64);
                $table->string('table_name', 64);
                $table->string('external_key', 191);
                $table->unsignedBigInteger('local_id');
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->timestamps();

                $table->unique(['table_name', 'external_key', 'branch_id'], 'backup_entity_maps_unique');
                $table->index(['source_backup_uid', 'module']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_entity_maps');
        Schema::dropIfExists('backup_import_stagings');
        Schema::dropIfExists('backups');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_editor_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('scope_key', 80)->unique();
            $table->uuid('version');
            $table->json('payload');
            $table->timestamps();
        });
        Schema::create('product_editor_draft_files', function (Blueprint $table) {
            $table->foreignId('draft_id')->constrained('product_editor_drafts')->cascadeOnDelete();
            $table->string('file_key', 32);
            $table->string('mime', 32);
            $table->longText('contents');
            $table->primary(['draft_id', 'file_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_editor_draft_files');
        Schema::dropIfExists('product_editor_drafts');
    }
};

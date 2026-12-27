<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer complaint / support ticket system.
 * Additive: creates three new tables, touches no existing data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaints', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_number', 40)->unique();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('category', 64);
            $table->string('subject', 200);
            $table->text('message');
            $table->string('status', 32)->default('open');
            $table->string('priority', 16)->default('normal');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'status']);
            $table->index(['status', 'priority']);
            $table->index('category');
            $table->index('created_at');
        });

        Schema::create('complaint_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complaint_id')->constrained('complaints')->cascadeOnDelete();
            $table->string('sender_type', 16); // customer|admin|system
            $table->unsignedBigInteger('sender_id')->nullable();
            $table->text('message');
            $table->boolean('is_internal_note')->default(false);
            $table->timestamps();

            $table->index(['complaint_id', 'is_internal_note']);
            $table->index('sender_type');
        });

        Schema::create('complaint_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complaint_id')->constrained('complaints')->cascadeOnDelete();
            $table->foreignId('complaint_message_id')->nullable()->constrained('complaint_messages')->cascadeOnDelete();
            $table->string('uploaded_by_type', 16); // customer|admin
            $table->unsignedBigInteger('uploaded_by_id')->nullable();
            $table->string('original_filename', 255);
            $table->string('stored_path', 255);
            $table->string('mime_type', 128);
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();

            $table->index('complaint_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_attachments');
        Schema::dropIfExists('complaint_messages');
        Schema::dropIfExists('complaints');
    }
};

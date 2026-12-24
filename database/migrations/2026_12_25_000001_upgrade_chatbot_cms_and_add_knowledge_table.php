<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chatbot_settings', function (Blueprint $table) {
            $table->string('display_name', 100)->nullable()->after('provider');
            $table->text('description')->nullable()->after('display_name');
            $table->string('model', 120)->nullable()->after('description');
            $table->string('endpoint', 300)->nullable()->after('model');
            $table->boolean('is_verified')->default(false)->after('is_enabled');
            $table->timestamp('last_checked_at')->nullable()->after('is_verified');
            $table->text('last_check_error')->nullable()->after('last_checked_at');
            $table->text('system_prompt')->nullable()->after('last_check_error');
            $table->text('welcome_message')->nullable()->after('system_prompt');
            $table->boolean('popup_enabled')->default(true)->after('welcome_message');
            $table->string('popup_label', 100)->nullable()->after('popup_enabled');
            $table->string('popup_greeting', 200)->nullable()->after('popup_label');
            $table->json('quick_prompts')->nullable()->after('popup_greeting');
            $table->foreignId('updated_by')->nullable()->after('quick_prompts')->constrained('users')->nullOnDelete();
        });

        Schema::table('chatbot_conversations', function (Blueprint $table) {
            $table->string('title', 160)->nullable()->after('session_id');
            $table->string('provider', 32)->nullable()->after('title');
        });

        Schema::create('chatbot_knowledge_entries', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->string('category', 32)->default('umum');
            $table->text('content');
            $table->string('keywords', 255)->nullable();
            $table->integer('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'category', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chatbot_knowledge_entries');

        Schema::table('chatbot_conversations', function (Blueprint $table) {
            $table->dropColumn(['title', 'provider']);
        });

        Schema::table('chatbot_settings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('updated_by');
            $table->dropColumn([
                'display_name',
                'description',
                'model',
                'endpoint',
                'is_verified',
                'last_checked_at',
                'last_check_error',
                'system_prompt',
                'welcome_message',
                'popup_enabled',
                'popup_label',
                'popup_greeting',
                'quick_prompts',
            ]);
        });
    }
};

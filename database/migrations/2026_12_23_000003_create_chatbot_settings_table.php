<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chatbot_settings', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32)->default('openai')->comment('Saat ini salah satu: openai, gemini, claude, deepseek');
            $table->text('encrypted_api_key')->nullable()->comment('AES-256 encryption at rest; never sent to browser');
            $table->boolean('is_enabled')->default(false);
            $table->timestamps();

            $table->unique(['provider']); // single-row config
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chatbot_settings');
    }
};

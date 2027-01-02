<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('system_activity_logs')) {
            return;
        }

        Schema::create('system_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('occurred_at')->useCurrent();
            $table->string('severity', 16)->default('info');
            $table->string('component', 64);
            $table->string('event', 120);
            $table->text('message');
            $table->string('execution_id', 80)->nullable();
            $table->string('related_type', 120)->nullable();
            $table->unsignedBigInteger('related_id')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('result', 32)->default('success');
            $table->json('context')->nullable();
            $table->timestamps();

            $table->index(['severity', 'occurred_at']);
            $table->index(['component', 'occurred_at']);
            $table->index(['event', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_activity_logs');
    }
};

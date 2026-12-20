<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            $table->string('destination_type', 32)->nullable()->after('link_url');
            $table->unsignedBigInteger('destination_id')->nullable()->after('destination_type');
            $table->index(['destination_type', 'destination_id']);
        });

        Schema::create('event_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('alt')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['event_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_images');
        Schema::table('banners', function (Blueprint $table) {
            $table->dropIndex(['destination_type', 'destination_id']);
            $table->dropColumn(['destination_type', 'destination_id']);
        });
    }
};

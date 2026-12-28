<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_applications', function (Blueprint $table) {
            $table->string('gender', 20)->nullable()->after('full_name');
            $table->date('birth_date')->nullable()->after('gender');
            $table->string('province', 100)->nullable()->after('address');
            $table->string('regency', 100)->nullable()->after('province');
            $table->string('district', 100)->nullable()->after('regency');
            $table->string('postal_code', 16)->nullable()->after('district');
            $table->unsignedInteger('registration_fee')->default(15000)->after('postal_code');
            $table->string('payment_proof_path', 255)->nullable()->after('registration_fee');
            $table->string('payment_proof_original_name', 255)->nullable()->after('payment_proof_path');
            $table->string('payment_proof_mime', 100)->nullable()->after('payment_proof_original_name');
            $table->unsignedBigInteger('payment_proof_size')->nullable()->after('payment_proof_mime');
        });
    }

    public function down(): void
    {
        Schema::table('membership_applications', function (Blueprint $table) {
            $table->dropColumn([
                'gender',
                'birth_date',
                'province',
                'regency',
                'district',
                'postal_code',
                'registration_fee',
                'payment_proof_path',
                'payment_proof_original_name',
                'payment_proof_mime',
                'payment_proof_size',
            ]);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            if (! Schema::hasColumn('branches', 'instant_open_time')) {
                $table->string('instant_open_time', 5)->nullable()->after('instant_delivery_radius_km');
            }
            if (! Schema::hasColumn('branches', 'instant_close_time')) {
                $table->string('instant_close_time', 5)->nullable()->after('instant_open_time');
            }
            if (! Schema::hasColumn('branches', 'instant_cutoff_time')) {
                $table->string('instant_cutoff_time', 5)->nullable()->after('instant_close_time');
            }
            if (! Schema::hasColumn('branches', 'instant_eta_text')) {
                $table->string('instant_eta_text', 120)->nullable()->after('instant_cutoff_time');
            }
            if (! Schema::hasColumn('branches', 'instant_config_version')) {
                $table->unsignedInteger('instant_config_version')->default(1)->after('instant_eta_text');
            }
        });

        Schema::table('shipments', function (Blueprint $table) {
            if (! Schema::hasColumn('shipments', 'assigned_courier_name')) {
                $table->string('assigned_courier_name', 120)->nullable()->after('driver_photo_url');
            }
            if (! Schema::hasColumn('shipments', 'assigned_courier_phone')) {
                $table->string('assigned_courier_phone', 32)->nullable()->after('assigned_courier_name');
            }
            if (! Schema::hasColumn('shipments', 'handover_proof_path')) {
                $table->string('handover_proof_path', 255)->nullable()->after('assigned_courier_phone');
            }
            if (! Schema::hasColumn('shipments', 'handover_proof_mime')) {
                $table->string('handover_proof_mime', 80)->nullable()->after('handover_proof_path');
            }
            if (! Schema::hasColumn('shipments', 'handover_proof_original_name')) {
                $table->string('handover_proof_original_name', 255)->nullable()->after('handover_proof_mime');
            }
            if (! Schema::hasColumn('shipments', 'handover_at')) {
                $table->timestamp('handover_at')->nullable()->after('handover_proof_original_name');
            }
        });

        Schema::table('shipment_tracking_histories', function (Blueprint $table) {
            if (! Schema::hasColumn('shipment_tracking_histories', 'actor_id')) {
                $table->foreignId('actor_id')->nullable()->after('shipment_id')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('shipment_tracking_histories', 'actor_name')) {
                $table->string('actor_name', 120)->nullable()->after('actor_id');
            }
        });

        // Data alignment: Purbalingga must NEVER have Instant Planet Shoes enabled;
        // Purwokerto keeps its verified official coordinates and default operational text.
        if (Schema::hasTable('branches')) {
            DB::table('branches')->where('slug', 'purbalingga')->update([
                'instant_delivery_enabled' => false,
            ]);

            DB::table('branches')
                ->where('slug', 'purwokerto')
                ->whereNull('instant_eta_text')
                ->update([
                    'instant_eta_text' => 'Estimasi 1–3 jam pada jam operasional toko',
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('shipment_tracking_histories', function (Blueprint $table) {
            if (Schema::hasColumn('shipment_tracking_histories', 'actor_id')) {
                $table->dropConstrainedForeignId('actor_id');
            }
            if (Schema::hasColumn('shipment_tracking_histories', 'actor_name')) {
                $table->dropColumn('actor_name');
            }
        });

        Schema::table('shipments', function (Blueprint $table) {
            $drop = array_values(array_filter([
                Schema::hasColumn('shipments', 'handover_at') ? 'handover_at' : null,
                Schema::hasColumn('shipments', 'handover_proof_original_name') ? 'handover_proof_original_name' : null,
                Schema::hasColumn('shipments', 'handover_proof_mime') ? 'handover_proof_mime' : null,
                Schema::hasColumn('shipments', 'handover_proof_path') ? 'handover_proof_path' : null,
                Schema::hasColumn('shipments', 'assigned_courier_phone') ? 'assigned_courier_phone' : null,
                Schema::hasColumn('shipments', 'assigned_courier_name') ? 'assigned_courier_name' : null,
            ]));
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });

        Schema::table('branches', function (Blueprint $table) {
            $drop = array_values(array_filter([
                Schema::hasColumn('branches', 'instant_config_version') ? 'instant_config_version' : null,
                Schema::hasColumn('branches', 'instant_eta_text') ? 'instant_eta_text' : null,
                Schema::hasColumn('branches', 'instant_cutoff_time') ? 'instant_cutoff_time' : null,
                Schema::hasColumn('branches', 'instant_close_time') ? 'instant_close_time' : null,
                Schema::hasColumn('branches', 'instant_open_time') ? 'instant_open_time' : null,
            ]));
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};

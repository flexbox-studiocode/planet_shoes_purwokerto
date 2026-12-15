<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Creates the console account. Staging/production must supply ADMIN_EMAIL and
 * ADMIN_PASSWORD; the local fallback only exists so a fresh clone is usable.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');

        if (! $email) {
            if (! app()->environment(['local', 'testing'])) {
                $this->command?->warn('ADMIN_EMAIL tidak diisi: akun admin dilewati.');

                return;
            }

            $email = 'admin@planet-shoes.test';
            $password = 'password';
        }

        if (! $password) {
            $this->command?->warn('ADMIN_PASSWORD tidak diisi: akun admin dilewati.');

            return;
        }

        $user = User::query()->firstOrNew(['email' => $email]);
        $user->name = $user->name ?: 'Admin Planet Shoes';
        $user->password = $password;
        $user->role = User::ROLE_ADMIN;
        $user->is_active = true;
        $user->save();

        if (app()->environment(['local', 'testing'])) {
            $this->command?->info("Admin: {$email} / {$password}");
        }
    }
}

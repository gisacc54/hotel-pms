<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Hotel;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The first admin (first run only), from PMS_ADMIN_* in .env. With no PMS_ADMIN_PASSWORD a random
 * password is generated and printed once — it is never logged. Idempotent: skipped when the hotel
 * already has an active admin.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $hotel = Hotel::query()->oldest('id')->first();

        if ($hotel === null) {
            $this->command?->warn('  No hotel yet — admin not created. Run HotelSeeder first.');

            return;
        }

        $hasAdmin = User::query()
            ->where('hotel_id', $hotel->id)
            ->where('is_active', true)
            ->withRole(Role::Admin)
            ->exists();

        if ($hasAdmin) {
            $this->command?->line('  An active admin already exists — skipped.');

            return;
        }

        $email = trim((string) config('pms.admin.email'));

        if ($email === '') {
            $this->command?->warn('  PMS_ADMIN_EMAIL is empty — no admin created. Set it in .env and run: php artisan db:seed --class=AdminUserSeeder');

            return;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->command?->warn("  A user with {$email} already exists — no admin created.");

            return;
        }

        $configured = (string) config('pms.admin.password');
        $password = $configured !== '' ? $configured : Str::password(20, symbols: false);

        $admin = new User;
        $admin->forceFill([
            'hotel_id' => $hotel->id,
            'name' => (string) config('pms.admin.name', 'Administrator'),
            'email' => $email,
            'password' => $password,
            'roles' => [Role::Admin],
            'is_active' => true,
            'password_changed_at' => now(),
        ])->save();

        $this->command?->info("  Admin created: {$email}");

        if ($configured === '') {
            $this->command?->warn("  Generated password (shown once, change it after logging in): {$password}");
        }
    }
}

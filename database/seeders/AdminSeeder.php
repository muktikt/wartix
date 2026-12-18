<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');

        if (!$email || !$password) {
            $this->command?->warn(
                'AdminSeeder skipped: set ADMIN_EMAIL and ADMIN_PASSWORD in the environment first.'
            );
            return;
        }

        if (strlen($password) < 12) {
            $this->command?->error('AdminSeeder skipped: ADMIN_PASSWORD must be at least 12 characters.');
            return;
        }

        // Do not overwrite an existing admin's password when seeding again.
        Admin::firstOrCreate(
            ['email' => $email],
            [
                'name'     => env('ADMIN_NAME', 'Admin Warindong'),
                'password' => Hash::make($password),
                'role'     => 'superadmin',
            ]
        );
    }
}

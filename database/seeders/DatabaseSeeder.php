<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        $user = User::firstOrCreate(
            ['email' => 'superadmin@shopessy.com'],
            [
                'name' => 'Super Admin',
                // Set SUPERADMIN_PASSWORD in .env; never ship a known default to production.
                'password' => Hash::make(env('SUPERADMIN_PASSWORD', '12345678')),
            ]
        );
        // Not mass assignable on purpose; set it explicitly.
        $user->forceFill(['is_super_admin' => true, 'email_verified_at' => $user->email_verified_at ?? now()])->save();

        $this->call(RolePermissionSeeder::class);
        $this->call(MedicineCategorySeeder::class);
        $this->call(UniversalProductSeeder::class);
    }
}

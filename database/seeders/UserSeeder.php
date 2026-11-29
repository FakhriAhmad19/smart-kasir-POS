<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserSeeder extends Seeder
{
    /** Demo accounts with the shared password "password" (development only). */
    private const DEMO_ACCOUNTS = [
        ['email' => 'owner@smartkasir.com', 'name' => 'Pemilik Toko (Owner)', 'role' => 'owner'],
        ['email' => 'admin@smartkasir.com', 'name' => 'Admin Toko', 'role' => 'admin'],
        ['email' => 'kasir@smartkasir.com', 'name' => 'Budi (Kasir)', 'role' => 'kasir'],
        ['email' => 'waiter@smartkasir.com', 'name' => 'Sari (Waiter)', 'role' => 'waiter'],
        ['email' => 'barista@smartkasir.com', 'name' => 'Dimas (Barista)', 'role' => 'barista'],
        ['email' => 'kitchen@smartkasir.com', 'name' => 'Rina (Kitchen)', 'role' => 'kitchen'],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->seedProductionOwner();

            return;
        }

        foreach (self::DEMO_ACCOUNTS as $account) {
            User::firstOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'password' => Hash::make('password'),
                    'is_active' => true,
                ]
            )->assignRole($account['role']);
        }
    }

    /**
     * A live store gets a single Owner account and no demo accounts with a
     * known password. Other staff are added by the Owner from Tim & Akses.
     */
    private function seedProductionOwner(): void
    {
        $email = config('smartkasir.owner.email');
        if (User::where('email', $email)->exists()) {
            return;
        }

        $password = config('smartkasir.owner.password') ?: Str::password(16, symbols: false);
        User::create([
            'name' => config('smartkasir.owner.name'),
            'email' => $email,
            'password' => Hash::make($password),
            'is_active' => true,
        ])->assignRole('owner');

        $this->command?->warn("Akun Owner dibuat: {$email}");
        if (! config('smartkasir.owner.password')) {
            $this->command?->warn("Kata sandi sementara: {$password}  (segera ganti di halaman Profil)");
        }
    }
}

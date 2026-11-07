<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Admin hanya bisa berasal dari seeder (tidak ada form untuk membuat admin).
        $admin = User::firstOrNew(['email' => config('statlab.admin.email')]);
        $admin->name = config('statlab.admin.name');
        $admin->role = Role::Admin;

        // Password hanya diisi saat akun baru dibuat, agar seed ulang tidak menimpa password yang sudah diganti.
        if (! $admin->exists) {
            $admin->password = config('statlab.admin.password');
        }

        $admin->save();

        // Akun researcher contoh.
        $accounts = [
            ['name' => 'Peneliti 1', 'email' => 'peneliti1@statlab.test'],
            ['name' => 'Peneliti 2', 'email' => 'peneliti2@statlab.test'],
        ];

        foreach ($accounts as $account) {
            $user = User::firstOrNew(['email' => $account['email']]);
            $user->name = $account['name'];
            $user->role = Role::Researcher;

            if (! $user->exists) {
                $user->password = 'ganti-password-ini';
            }

            $user->save();
        }
    }
}

<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['name' => 'Peneliti 1', 'email' => 'peneliti1@statlab.test'],
            ['name' => 'Peneliti 2', 'email' => 'peneliti2@statlab.test'],
        ];

        foreach ($accounts as $account) {
            User::updateOrCreate(
                ['email' => $account['email']],
                ['name' => $account['name'], 'password' => Hash::make('ganti-password-ini')]
            );
        }
    }
}
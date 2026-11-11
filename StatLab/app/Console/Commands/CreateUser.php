<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class CreateUser extends Command
{
    protected $signature = 'statlab:create-user {name : Researcher name} {email : Researcher email}';

    protected $description = 'Create a researcher account';

    public function handle(): int
    {
        $data = [
            'name' => trim($this->argument('name')),
            'email' => trim($this->argument('email')),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        if (User::where('email', $data['email'])->exists()) {
            $this->error('Email sudah terdaftar.');

            return self::FAILURE;
        }

        $password = $this->secret('Password (8 hingga 64 karakter)');

        if (! is_string($password) || strlen($password) < 8 || strlen($password) > 64) {
            $this->error('Password harus terdiri dari 8 sampai 64 karakter.');

            return self::FAILURE;
        }

        if ($password !== $this->secret('Konfirmasi password')) {
            $this->error('Konfirmasi password tidak cocok.');

            return self::FAILURE;
        }

        $user = new User;
        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->password = Hash::make($password);
        $user->role = Role::Researcher;
        $user->save();

        $this->info("Akun researcher {$user->email} berhasil dibuat.");

        return self::SUCCESS;
    }
}

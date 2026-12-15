<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class CreateUserCommand extends Command
{
    protected $signature = 'user:create {name} {email} {password} {--timezone=Asia/Jakarta}';
    protected $description = 'Buat akun pengguna Istiqomah baru dari CLI';

    public function handle(): int
    {
        $email = $this->argument('email');
        if (User::where('email', $email)->exists()) {
            $this->error("Email {$email} sudah terdaftar.");
            return self::FAILURE;
        }

        $user = User::create([
            'name' => $this->argument('name'),
            'email' => $email,
            'password' => $this->argument('password'),
            'timezone' => $this->option('timezone'),
        ]);

        $this->info("User berhasil dibuat: {$user->name} ({$user->email})");
        return self::SUCCESS;
    }
}


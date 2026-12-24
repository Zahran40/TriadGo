<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class FirstSetup extends Command
{
    protected $signature = 'app:first-setup';

    protected $description = 'Create the admin account and, if wanted, example data on a new server. Changes nothing the next time.';

    public function handle(): int
    {
        if (config('deploy.demo_data') && User::doesntExist()) {
            $this->call('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);

            // The passwords in the seeders are public (GitHub), so nobody may sign in with them here
            User::query()->update(['password' => Hash::make(Str::random(40))]);
        }

        if (User::where('role', 'admin')->exists()) {
            return self::SUCCESS;
        }

        $email = config('deploy.admin_email');
        $password = (string) config('deploy.admin_password');

        if (!$email || strlen($password) < 12) {
            $this->warn('No admin account yet: set ADMIN_EMAIL and ADMIN_PASSWORD (at least 12 characters).');

            return self::SUCCESS;
        }

        if (User::where('email', $email)->exists()) {
            $this->warn('ADMIN_EMAIL already belongs to another account. Choose a different address.');

            return self::SUCCESS;
        }

        User::create([
            'name' => 'Admin TriadGO',
            'email' => $email,
            'password' => $password,
            'phone' => '-',
            'country' => 'Indonesia',
            'role' => 'admin',
        ]);
        $this->info("Admin account created: {$email}");

        return self::SUCCESS;
    }
}

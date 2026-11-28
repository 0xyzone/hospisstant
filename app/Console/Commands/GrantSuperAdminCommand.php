<?php

namespace App\Console\Commands;

use App\Models\Hospital;
use App\Models\User;
use Database\Seeders\HospitalAndCategorySeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class GrantSuperAdminCommand extends Command
{
    protected $signature = 'hospisstant:make-super-admin {email? : Email of the user to grant Super Admin role}';

    protected $description = 'Seed default roles/hospitals if missing and assign the Super Admin role to a user';

    public function handle(): int
    {
        if (Role::query()->where('name', 'Super Admin')->doesntExist()) {
            $this->info('Seeding roles and permissions...');
            $this->call('db:seed', ['--class' => RoleAndPermissionSeeder::class, '--force' => true]);
        }

        if (Hospital::query()->count() === 0) {
            $this->info('Seeding Nepal hospitals and document categories...');
            $this->call('db:seed', ['--class' => HospitalAndCategorySeeder::class, '--force' => true]);
        }

        $email = $this->argument('email');
        $user = $email
            ? User::query()->where('email', $email)->first()
            : User::query()->orderBy('id')->first();

        if (! $user) {
            $this->error($email ? "No user found with email: {$email}" : 'No users found in the database.');

            return self::FAILURE;
        }

        $user->assignRole('Super Admin');
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $this->info("Granted 'Super Admin' role to {$user->name} ({$user->email}).");

        return self::SUCCESS;
    }
}

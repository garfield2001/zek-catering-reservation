<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(FoundationSeeder::class);

        // `php artisan db:seed` is the convenient complete setup for a local
        // developer database. Automated tests receive only the foundation path,
        // and production/staging never receive known accounts or demo data.
        if (app()->environment('local')) {
            $this->call(DevelopmentAdministratorStaffAndPackagesSeeder::class);
        }
    }
}

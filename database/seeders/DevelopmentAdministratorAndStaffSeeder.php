<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\RestrictsDevelopmentSeeder;
use Illuminate\Database\Seeder;

class DevelopmentAdministratorAndStaffSeeder extends Seeder
{
    use RestrictsDevelopmentSeeder;

    public function run(): void
    {
        $this->assertDevelopmentOrTestingEnvironment();

        $this->call([
            DevelopmentAdministratorSeeder::class,
            DevelopmentStaffSeeder::class,
        ]);
    }
}

<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\RestrictsDevelopmentSeeder;
use Illuminate\Database\Seeder;

class DevelopmentAdministratorStaffAndPackagesSeeder extends Seeder
{
    use RestrictsDevelopmentSeeder;

    public function run(): void
    {
        $this->assertDevelopmentOrTestingEnvironment();

        $this->call([
            DevelopmentAdministratorAndStaffSeeder::class,
            DevelopmentFoodCatalogSeeder::class,
            DevelopmentMainCateringPackageSeeder::class,
        ]);
    }
}

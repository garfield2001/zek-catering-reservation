<?php

namespace Tests\Feature;

use App\Models\Dish;
use App\Models\DishCategory;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DevelopmentSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_plain_database_seeder_runs_the_complete_demo_profile_in_a_local_environment_without_duplicates(): void
    {
        app()->detectEnvironment(fn () => 'local');

        try {
            $this->seed(DatabaseSeeder::class);

            $this->assertDatabaseHas('users', ['email' => 'admin@g.c', 'active' => true]);
            $this->assertDatabaseHas('users', ['email' => 'staff@g.c', 'active' => true]);
            $this->assertSame(11, DishCategory::query()->count());
            $this->assertSame(42, Dish::query()->count());
            $this->assertSame(4, Product::query()->whereIn('name', [
                'Package A', 'Package B', 'Package C', 'Package D',
            ])->whereNotNull('current_version_id')->count());

            $this->seed(DatabaseSeeder::class);

            $this->assertSame(2, User::query()->whereIn('email', ['admin@g.c', 'staff@g.c'])->count());
            $this->assertSame(11, DishCategory::query()->count());
            $this->assertSame(42, Dish::query()->count());
            $this->assertSame(4, Product::query()->whereIn('name', [
                'Package A', 'Package B', 'Package C', 'Package D',
            ])->whereNotNull('current_version_id')->count());
        } finally {
            app()->detectEnvironment(fn () => 'testing');
        }
    }

    public function test_plain_database_seeder_remains_foundation_only_during_automated_testing(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseMissing('users', ['email' => 'admin@g.c']);
        $this->assertSame(0, Dish::query()->count());
        $this->assertSame(0, Product::query()->count());
    }
}

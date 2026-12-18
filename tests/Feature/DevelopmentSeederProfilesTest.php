<?php

namespace Tests\Feature;

use App\Models\BusinessPolicy;
use App\Models\Dish;
use App\Models\DishCategory;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DevelopmentAdministratorAndStaffSeeder;
use Database\Seeders\DevelopmentAdministratorSeeder;
use Database\Seeders\DevelopmentAdministratorStaffAndPackagesSeeder;
use Database\Seeders\DevelopmentStaffSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DevelopmentSeederProfilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_foundation_seed_has_no_development_credentials_or_demo_catalog(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(2, Role::count());
        $this->assertSame(0, User::count());
        $this->assertSame(0, DishCategory::where('code', 'like', 'category_demo_%')->count());
        $this->assertSame(0, Dish::where('code', 'like', 'food_demo_%')->count());
        $this->assertSame(0, Product::whereNotNull('creation_token')->count());
        $this->assertSame(2000, BusinessPolicy::where('key', 'current')->sole()->reservation_payment_basis_points);
    }

    public function test_administrator_profile_creates_only_the_known_administrator_idempotently(): void
    {
        $this->seed(DevelopmentAdministratorSeeder::class);

        $administrator = User::query()
            ->where('email', DevelopmentAdministratorSeeder::EMAIL)
            ->sole();
        $this->assertSame('Admin Tester', $administrator->name);
        $this->assertTrue($administrator->active);
        $this->assertTrue($administrator->roles()->where('code', 'admin')->exists());
        $this->assertTrue(Hash::check(DevelopmentAdministratorSeeder::PASSWORD, $administrator->password));
        $this->assertSame(0, User::where('email', DevelopmentStaffSeeder::EMAIL)->count());
        $this->assertSame(0, DishCategory::where('code', 'like', 'category_demo_%')->count());
        $this->assertSame(0, Product::whereNotNull('creation_token')->count());

        $administrator->update(['password' => Hash::make('changed-local-password')]);
        $this->seed(DevelopmentAdministratorSeeder::class);

        $this->assertSame(1, User::where('email', DevelopmentAdministratorSeeder::EMAIL)->count());
        $this->assertTrue(Hash::check('changed-local-password', $administrator->fresh()->password));
    }

    public function test_administrator_and_staff_profile_creates_the_least_privileged_staff_account(): void
    {
        $this->seed(DevelopmentAdministratorAndStaffSeeder::class);

        $administrator = User::query()
            ->where('email', DevelopmentAdministratorSeeder::EMAIL)
            ->sole();
        $staff = User::query()
            ->where('email', DevelopmentStaffSeeder::EMAIL)
            ->sole();

        $this->assertTrue($administrator->roles()->where('code', 'admin')->exists());
        $this->assertSame('Staff Tester', $staff->name);
        $this->assertTrue($staff->active);
        $this->assertTrue($staff->roles()->where('code', 'staff')->exists());
        $this->assertTrue(Hash::check(DevelopmentStaffSeeder::PASSWORD, $staff->password));
        $this->assertTrue($staff->roles()
            ->whereHas('permissions', fn ($query) => $query->where('code', 'dashboard.view'))
            ->exists());
        $this->assertFalse($staff->roles()
            ->whereHas('permissions', fn ($query) => $query->where('code', 'catalog.view'))
            ->exists());
        $this->assertSame(0, DishCategory::where('code', 'like', 'category_demo_%')->count());
        $this->assertSame(0, Product::whereNotNull('creation_token')->count());
    }

    public function test_administrator_staff_and_packages_profile_creates_usable_published_fixtures_without_overwriting_them(): void
    {
        $this->seed(DevelopmentAdministratorStaffAndPackagesSeeder::class);

        $this->assertSame(1, User::where('email', DevelopmentAdministratorSeeder::EMAIL)->count());
        $this->assertSame(1, User::where('email', DevelopmentStaffSeeder::EMAIL)->count());
        $this->assertSame(11, DishCategory::where('code', 'like', 'category_demo_%')->count());
        $this->assertSame(42, Dish::where('code', 'like', 'food_demo_%')->count());
        $this->assertSame(4, Product::whereNotNull('creation_token')->count());
        $this->assertSame(4, Product::whereNotNull('creation_token')->whereNotNull('current_version_id')->count());

        $package = Product::where('name', 'Package A')->sole();
        $package->update(['name' => 'Locally renamed package']);
        $this->seed(DevelopmentAdministratorStaffAndPackagesSeeder::class);

        $this->assertSame('Locally renamed package', $package->fresh()->name);
        $this->assertSame(42, Dish::where('code', 'like', 'food_demo_%')->count());
        $this->assertSame(4, Product::whereNotNull('creation_token')->count());
    }

    public function test_foundation_seed_keeps_an_existing_administrator_business_policy_configuration(): void
    {
        $this->seed(DatabaseSeeder::class);
        $administrator = User::factory()->create();
        BusinessPolicy::where('key', 'current')->sole()->forceFill([
            'reservation_payment_type' => 'fixed_amount',
            'reservation_payment_amount' => 150000,
            'reservation_payment_basis_points' => null,
            'updated_by' => $administrator->id,
        ])->save();

        $this->seed(DatabaseSeeder::class);

        $policy = BusinessPolicy::where('key', 'current')->sole();
        $this->assertSame('fixed_amount', $policy->reservation_payment_type);
        $this->assertSame('150000', (string) $policy->reservation_payment_amount);
        $this->assertNull($policy->reservation_payment_basis_points);
    }

    public function test_development_profiles_refuse_non_development_environments_before_writing_records(): void
    {
        $environment = app()->environment();
        app()['env'] = 'production';

        try {
            app(DevelopmentAdministratorSeeder::class)->run();
            $this->fail('The development Administrator profile ran in production.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'Development seed profiles may run only in the local or testing environment.',
                $exception->getMessage(),
            );
        } finally {
            app()['env'] = $environment;
        }

        $this->assertSame(0, User::count());
    }
}

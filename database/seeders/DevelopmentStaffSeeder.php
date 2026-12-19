<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\Concerns\RestrictsDevelopmentSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DevelopmentStaffSeeder extends Seeder
{
    use RestrictsDevelopmentSeeder;

    public const EMAIL = 'staff@g.c';

    public const PASSWORD = 'staff123';

    public function run(): void
    {
        $this->assertDevelopmentOrTestingEnvironment();
        $this->call(FoundationSeeder::class);

        DB::transaction(function (): void {
            $staffRole = Role::query()
                ->where('code', 'staff')
                ->lockForUpdate()
                ->firstOrFail();
            $existing = User::query()
                ->where('email', self::EMAIL)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if (
                    ! $existing->active
                    || ! $existing->roles()
                        ->where('roles.id', $staffRole->id)
                        ->exists()
                ) {
                    throw new \RuntimeException(
                        'The development Staff email belongs to a different account. Resolve the conflict explicitly; this seeder will not change access or password.',
                    );
                }

                return;
            }

            $staff = User::create([
                'name' => 'Staff Tester',
                'email' => self::EMAIL,
                'password' => Hash::make(self::PASSWORD),
                'active' => true,
            ]);
            $staff->roles()->attach($staffRole);
        });
    }
}

<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\Concerns\RestrictsDevelopmentSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DevelopmentAdministratorSeeder extends Seeder
{
    use RestrictsDevelopmentSeeder;

    public const EMAIL = 'admin@g.c';

    public const PASSWORD = 'admin123';

    public function run(): void
    {
        $this->assertDevelopmentOrTestingEnvironment();
        $this->call(FoundationSeeder::class);

        DB::transaction(function (): void {
            $administratorRole = Role::query()
                ->where('code', 'admin')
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
                        ->where('roles.id', $administratorRole->id)
                        ->exists()
                ) {
                    throw new \RuntimeException(
                        'The development Administrator email belongs to a different account. Resolve the conflict explicitly; this seeder will not change access or password.',
                    );
                }

                return;
            }

            $administrator = User::create([
                'name' => 'Admin Tester',
                'email' => self::EMAIL,
                'password' => Hash::make(self::PASSWORD),
                'active' => true,
            ]);
            $administrator->roles()->attach($administratorRole);
        });
    }
}

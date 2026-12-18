<?php

namespace Database\Seeders\Concerns;

trait RestrictsDevelopmentSeeder
{
    protected function assertDevelopmentOrTestingEnvironment(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException(
                'Development seed profiles may run only in the local or testing environment.',
            );
        }
    }
}

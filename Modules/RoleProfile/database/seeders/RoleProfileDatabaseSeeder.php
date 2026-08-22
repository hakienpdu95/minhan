<?php

namespace Modules\RoleProfile\Database\Seeders;

use Illuminate\Database\Seeder;

class RoleProfileDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            JobCategorySeeder::class,
            RoleProfileTaskSeeder::class,
        ]);
    }
}

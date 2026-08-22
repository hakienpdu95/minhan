<?php

namespace Modules\CompetencyFramework\Database\Seeders;

use Illuminate\Database\Seeder;

class CompetencyFrameworkDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call([
            CompetencyFrameworkDemoSeeder::class,
        ]);
    }
}

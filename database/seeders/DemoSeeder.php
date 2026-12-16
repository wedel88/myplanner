<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException(
                'Demo data is only allowed in local and testing environments.'
            );
        }

        DB::transaction(function (): void {
            $this->call([
                DemoUsersSeeder::class,
                DemoCompanySeeder::class,
                DemoRoadmapSeeder::class,
                DemoInternshipSeeder::class,
                DemoMovingSeeder::class,
                DemoLearningSeeder::class,
                DemoSpecialProjectsSeeder::class,
            ]);
        });
    }
}

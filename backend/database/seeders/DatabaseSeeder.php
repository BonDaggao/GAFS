<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Skipping test data seeding in production.');

            return;
        }

        $this->call(TestDataSeeder::class);
    }
}

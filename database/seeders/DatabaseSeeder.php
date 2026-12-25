<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Everything a new environment needs. Demo people live in DemoSeeder. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RolesSeeder::class, SubscriptionSeeder::class, ReferenceDataSeeder::class, ContentSeeder::class]);
    }
}

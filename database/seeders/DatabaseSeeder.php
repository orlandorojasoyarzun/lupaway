<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * This can run on a real server, so it must never create accounts: only reference data.
     */
    public function run(): void
    {
        $this->call(ServiceSeeder::class);
    }
}

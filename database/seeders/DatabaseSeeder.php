<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * The seven contract roles are inserted by the M01 migration: they are fixed
     * vocabulary, not demo data. Master data runs first because the demo students
     * and lecturers point at a study programme, a curriculum, and a unit.
     */
    public function run(): void
    {
        $this->call([
            MasterDataSeeder::class,
            DemoIdentitySeeder::class,
        ]);
    }
}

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
     * vocabulary, not demo data. The permission catalogue runs first because it is
     * reference data too and depends on nothing; master data comes next because the
     * demo students and lecturers point at a study programme, a curriculum, and a unit,
     * and the course catalogue comes after it because every course hangs off a
     * curriculum.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            RolePermissionSeeder::class,
            MasterDataSeeder::class,
            CourseSeeder::class,
            DemoIdentitySeeder::class,
        ]);
    }
}

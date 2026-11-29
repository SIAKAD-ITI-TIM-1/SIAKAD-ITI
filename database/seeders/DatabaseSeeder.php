<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * The roles themselves are inserted by the M01 migration: they are fixed
     * contract vocabulary, not demo data. This only adds one invented account so
     * the sign-in page has something to authenticate against.
     */
    public function run(): void
    {
        $student = User::factory()->create([
            'user_identifier' => '1153000001',
            'user_full_name' => 'Budi Santoso',
            'user_email' => 'budi.santoso@example.test',
        ]);

        $student->roles()->attach('role_student');
    }
}

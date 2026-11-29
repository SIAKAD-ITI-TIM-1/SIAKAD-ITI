<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class M01SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_migration_inserts_the_seven_contract_roles(): void
    {
        $this->assertSame(7, Role::count());
        $this->assertSame('STUDENT', Role::find('role_student')->role_name);
    }

    public function test_a_user_keeps_its_prefixed_key_a_hashed_password_and_a_token(): void
    {
        $user = User::factory()->create(['user_identifier' => '1153009999']);

        $this->assertStringStartsWith('usr_', $user->user_id);
        $this->assertTrue(Hash::check('password', $user->user_password_hash));

        $user->roles()->attach('role_student');
        $this->assertTrue($user->roles()->where('role_name', 'STUDENT')->exists());

        // Sanctum stores the token owner as a string, so a prefixed user id fits.
        $this->assertNotSame('', $user->createToken('api')->plainTextToken);
    }
}

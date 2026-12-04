<?php

namespace Tests;

use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    /**
     * The permission catalogue and its matrix are reference data, like the roles the M01
     * migration inserts: a deployed environment fills them with `db:seed`, and the gate reads
     * rows rather than configuration. A test that reaches an endpoint needs them for the same
     * reason it needs the roles, so they are written for every test that has the tables.
     *
     * Both seeders upsert on their keys, so a test that seeds them again is doing no harm.
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (Schema::hasTable('permissions')) {
            $this->seed([PermissionSeeder::class, RolePermissionSeeder::class]);
        }
    }
}

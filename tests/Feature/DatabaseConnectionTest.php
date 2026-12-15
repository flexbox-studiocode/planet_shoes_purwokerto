<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Guards against a test run pointed at the developer's real database. The whole
 * suite uses RefreshDatabase, so connecting to the wrong schema would destroy it.
 */
class DatabaseConnectionTest extends TestCase
{
    public function test_the_suite_never_connects_to_the_primary_database(): void
    {
        $database = DB::connection()->getDatabaseName();

        $this->assertSame('planet_shoes_testing', $database);
        $this->assertNotSame('planet_shoes', $database);
    }
}

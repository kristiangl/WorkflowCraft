<?php

namespace Tests;

use App\Models\Organisation;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Tests arrange records outside a request; requests still select their own organisation.
        Organisation::useByDefault(Organisation::DEFAULT_ID);
    }

    protected function tearDown(): void
    {
        Organisation::useByDefault(null);
        parent::tearDown();
    }
}

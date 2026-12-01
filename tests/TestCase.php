<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Feature tests render Inertia pages; they must not depend on a
        // compiled frontend (public/build/manifest.json).
        $this->withoutVite();
    }
}

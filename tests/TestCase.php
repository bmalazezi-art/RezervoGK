<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Test requests otherwise carry Symfony's default "en-us" browser language; most visitors browse in Albanian.
        $this->withHeader('Accept-Language', 'sq');
    }
}

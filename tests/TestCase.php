<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // As telas são testadas sem o CSS/JS compilado (o build é conferido à parte no CI).
        $this->withoutVite();
    }
}

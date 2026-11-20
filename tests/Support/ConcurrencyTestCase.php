<?php

namespace Tests\Support;

use Illuminate\Foundation\Application;
use Tests\TestCase;

abstract class ConcurrencyTestCase extends TestCase
{
    public function createApplication(): Application
    {
        return ConcurrencyEnvironment::application();
    }
}

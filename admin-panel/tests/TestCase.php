<?php

namespace Tests;

use App\Models\AppSetting;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // AppSetting keeps its settings in memory for a few seconds within a process; every test starts with a fresh database.
        AppSetting::forgetMemo();
    }
}

<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Per-request caches kept in static properties would otherwise carry one test's agencies into the next
        \App\Support\Brand::forgetCache();
        \App\Support\AgencyPricing::forget();
        \App\Support\AgentWholesale::forget();
    }
}

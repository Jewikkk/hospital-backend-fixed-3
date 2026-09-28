<?php

namespace Tests;

use App\Services\BillingSettings;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // BillingSettings memoises into a static array that outlives the test
        // that populated it. A test that sets claim_number_format to
        // HMO-YYYY-### therefore leaked that format into every later test in
        // the same process, and the failure only showed up depending on
        // which files --filter happened to run together.
        BillingSettings::flushCache();
    }
}

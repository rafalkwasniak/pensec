<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Report documents are files on the local disk. Without this a test
        // would write into the production storage directory.
        Storage::fake('local');

        // The suite also runs beside the production .env, which holds a paid
        // key. A request no test has faked is an error, never a real call.
        Http::preventStrayRequests();
    }
}

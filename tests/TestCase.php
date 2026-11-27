<?php

declare(strict_types=1);

namespace Sendrail\Laravel\Tests;

use Sendrail\Laravel\SendrailServiceProvider;

abstract class TestCase extends \Orchestra\Testbench\TestCase
{
    protected FakeHttpClient $http;

    protected function laravel(): \Illuminate\Foundation\Application
    {
        assert($this->app !== null);

        return $this->app;
    }

    protected function getPackageProviders($app): array
    {
        return [SendrailServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('sendrail.api_key', 'sr_test_abc123');
        $app['config']->set('sendrail.webhook_secret', 'whsec_test');

        $this->http = new FakeHttpClient();
        $app->instance(SendrailServiceProvider::HTTP_CLIENT, $this->http);
    }
}

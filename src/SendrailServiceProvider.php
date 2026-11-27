<?php

declare(strict_types=1);

namespace Sendrail\Laravel;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\ServiceProvider;
use Psr\Http\Client\ClientInterface;
use Sendrail\Client;
use Sendrail\Laravel\Channels\SendrailChannel;
use Sendrail\Laravel\Http\Middleware\VerifyWebhookSignature;
use Sendrail\Webhook\Verifier;

class SendrailServiceProvider extends ServiceProvider
{
    /**
     * Container key of the PSR-18 client the SDK talks through. Bind your own
     * (e.g. a mock in tests) to replace the default Guzzle client.
     */
    public const HTTP_CLIENT = 'sendrail.http';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/sendrail.php', 'sendrail');

        $this->app->bindIf(self::HTTP_CLIENT, static function (Application $app): ClientInterface {
            $timeout = self::config($app, 'timeout');

            return new GuzzleClient([
                'timeout' => is_numeric($timeout) && $timeout > 0 ? (float) $timeout : 20.0,
                'connect_timeout' => 10.0,
            ]);
        });

        $this->app->singleton(Client::class, static function (Application $app): Client {
            $key = self::config($app, 'api_key');
            if (!is_string($key) || trim($key) === '') {
                throw new \RuntimeException('The Sendrail API key is not set. Put SENDRAIL_API_KEY into .env (config sendrail.api_key).');
            }
            $baseUrl = self::config($app, 'base_url');
            $maxRetries = self::config($app, 'max_retries');
            $http = $app->make(self::HTTP_CLIENT);
            assert($http instanceof ClientInterface);

            $factory = new HttpFactory();

            return new Client(
                trim($key),
                is_string($baseUrl) && $baseUrl !== '' ? $baseUrl : Client::DEFAULT_BASE_URL,
                $http,
                $factory,
                $factory,
                maxRetries: is_numeric($maxRetries) ? max(0, (int) $maxRetries) : 2,
            );
        });
        $this->app->alias(Client::class, 'sendrail');

        $this->app->singleton(Verifier::class, static function (Application $app): Verifier {
            $secret = self::config($app, 'webhook_secret');
            if (!is_string($secret) || $secret === '') {
                throw new \RuntimeException('The Sendrail webhook signing secret is not set. Put SENDRAIL_WEBHOOK_SECRET into .env (config sendrail.webhook_secret).');
            }

            $tolerance = self::config($app, 'webhook_tolerance');

            return new Verifier(
                $secret,
                is_numeric($tolerance) ? max(0, (int) $tolerance) : Verifier::DEFAULT_TOLERANCE,
                self::config($app, 'webhook_allow_missing_timestamp') === true,
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/sendrail.php' => $this->app->configPath('sendrail.php')], 'sendrail-config');
        }

        $router = $this->app->make('router');
        assert($router instanceof Router);
        $router->aliasMiddleware('sendrail.webhook', VerifyWebhookSignature::class);

        Notification::resolved(static function (ChannelManager $manager): void {
            $manager->extend('sendrail', fn (Application $app): SendrailChannel => $app->make(SendrailChannel::class));
        });
    }

    private static function config(Application $app, string $key): mixed
    {
        $config = $app->make('config');
        assert($config instanceof \Illuminate\Contracts\Config\Repository);

        return $config->get('sendrail.' . $key);
    }
}

<?php

declare(strict_types=1);

namespace Sendrail\Laravel\Tests;

use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\ServiceProvider;
use Sendrail\Client;
use Sendrail\Exception\PaymentRequiredException;
use Sendrail\Laravel\Facades\Sendrail;
use Sendrail\Laravel\SendrailServiceProvider;
use Sendrail\Webhook\Verifier;

final class ServiceProviderTest extends TestCase
{
    private static function property(object $object, string $name): mixed
    {
        return (new \ReflectionProperty($object, $name))->getValue($object);
    }

    public function testConfigDefaultsAreMerged(): void
    {
        self::assertSame('https://api.sendrail.cz', config('sendrail.base_url'));
        self::assertSame(20, config('sendrail.timeout'));
        self::assertSame(2, config('sendrail.max_retries'));
        self::assertSame(300, config('sendrail.webhook_tolerance'));
        self::assertFalse(config('sendrail.webhook_allow_missing_timestamp'));
    }

    public function testClientIsASingletonBuiltFromConfig(): void
    {
        config(['sendrail.base_url' => 'http://localhost:8080/', 'sendrail.max_retries' => 0]);

        $client = $this->laravel()->make(Client::class);
        self::assertSame($client, $this->laravel()->make('sendrail'));
        self::assertSame($client, Sendrail::client());
        self::assertTrue($client->isTestMode());
        self::assertTrue(Sendrail::isTestMode());
        self::assertSame('sr_test_abc123', self::property($client, 'apiKey'));
        self::assertSame('http://localhost:8080', self::property($client, 'baseUrl'));
        self::assertSame(0, self::property($client, 'maxRetries'));
        self::assertSame($this->http, self::property($client, 'httpClient'));
        self::assertInstanceOf(\GuzzleHttp\Psr7\HttpFactory::class, self::property($client, 'requestFactory'));
        self::assertInstanceOf(\GuzzleHttp\Psr7\HttpFactory::class, self::property($client, 'streamFactory'));
    }

    public function testMissingKeyIsReportedWhenTheClientIsFirstUsed(): void
    {
        config(['sendrail.api_key' => null]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('SENDRAIL_API_KEY');
        Sendrail::account()->get();
    }

    public function testDefaultHttpClientIsGuzzleWithTheConfiguredTimeout(): void
    {
        config(['sendrail.timeout' => 25]);
        $this->laravel()->forgetInstance(SendrailServiceProvider::HTTP_CLIENT);
        (new SendrailServiceProvider($this->laravel()))->register();

        $http = $this->laravel()->make(SendrailServiceProvider::HTTP_CLIENT);
        self::assertInstanceOf(GuzzleClient::class, $http);
        $options = self::property($http, 'config');
        self::assertIsArray($options);
        self::assertSame(25.0, $options['timeout']);
        self::assertSame(10.0, $options['connect_timeout']);
    }

    public function testFacadeSendsThroughTheBoundHttpClient(): void
    {
        $message = Sendrail::send('+420777123456', 'Ahoj', idempotencyKey: 'order-1042');

        self::assertSame('msg_test_1', $message['id']);
        self::assertCount(1, $this->http->requests);
        self::assertSame('https://api.sendrail.cz/v1/messages', (string) $this->http->requests[0]->getUri());
        self::assertSame('Bearer sr_test_abc123', $this->http->requests[0]->getHeaderLine('Authorization'));
        self::assertSame(['to' => '+420777123456', 'message' => 'Ahoj', 'idempotency_key' => 'order-1042'], $this->http->json());
    }

    public function testFacadeExposesEveryResource(): void
    {
        $client = Sendrail::client();

        self::assertSame($client->messages, Sendrail::messages());
        self::assertSame($client->verify, Sendrail::verify());
        self::assertSame($client->numbers, Sendrail::numbers());
        self::assertSame($client->optOuts, Sendrail::optOuts());
        self::assertSame($client->templates, Sendrail::templates());
        self::assertSame($client->account, Sendrail::account());
        self::assertSame($client->prices, Sendrail::prices());
        self::assertSame($client->inbound, Sendrail::inbound());
        self::assertSame($client->webhook, Sendrail::webhook());
    }

    public function testApiErrorsComeOutAsSdkExceptions(): void
    {
        $this->http->push(402, ['error' => ['code' => 'insufficient_credit', 'message' => 'Top up.']]);

        try {
            Sendrail::verify()->send('+420777123456');
            self::fail('No exception.');
        } catch (PaymentRequiredException $e) {
            self::assertSame('insufficient_credit', $e->errorCode);
        }
    }

    public function testVerifierNeedsTheSecret(): void
    {
        $verifier = $this->laravel()->make(Verifier::class);
        self::assertInstanceOf(Verifier::class, $verifier);
        self::assertSame(300, self::property($verifier, 'tolerance'));
        self::assertFalse(self::property($verifier, 'allowMissingTimestamp'));

        $this->laravel()->forgetInstance(Verifier::class);
        config(['sendrail.webhook_secret' => null]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('SENDRAIL_WEBHOOK_SECRET');
        $this->laravel()->make(Verifier::class);
    }

    public function testConfigCanBePublished(): void
    {
        $paths = ServiceProvider::pathsToPublish(SendrailServiceProvider::class, 'sendrail-config');

        self::assertCount(1, $paths);
        self::assertFileExists((string) array_key_first($paths));
        self::assertSame(config_path('sendrail.php'), reset($paths));
    }

    public function testPackageDiscoveryPointsAtExistingClasses(): void
    {
        /** @var array{extra: array{laravel: array{providers: list<class-string>, aliases: array<string, class-string>}}} $composer */
        $composer = json_decode((string) file_get_contents(__DIR__ . '/../composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $laravel = $composer['extra']['laravel'];

        self::assertSame([SendrailServiceProvider::class], $laravel['providers']);
        self::assertSame(['Sendrail' => Sendrail::class], $laravel['aliases']);
    }

    public function testConfigFileReadsTheEnvironment(): void
    {
        putenv('SENDRAIL_API_KEY=sr_test_from_env');
        putenv('SENDRAIL_WEBHOOK_SECRET=whsec_from_env');
        $_ENV['SENDRAIL_API_KEY'] = 'sr_test_from_env';
        $_ENV['SENDRAIL_WEBHOOK_SECRET'] = 'whsec_from_env';
        try {
            /** @var array<string, mixed> $config */
            $config = require __DIR__ . '/../config/sendrail.php';
        } finally {
            putenv('SENDRAIL_API_KEY');
            putenv('SENDRAIL_WEBHOOK_SECRET');
            unset($_ENV['SENDRAIL_API_KEY'], $_ENV['SENDRAIL_WEBHOOK_SECRET']);
        }

        self::assertSame('sr_test_from_env', $config['api_key']);
        self::assertSame('whsec_from_env', $config['webhook_secret']);
        self::assertSame('https://api.sendrail.cz', $config['base_url']);
    }
}

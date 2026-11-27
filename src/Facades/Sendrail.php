<?php

declare(strict_types=1);

namespace Sendrail\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Sendrail\Client;
use Sendrail\Resource\Account;
use Sendrail\Resource\Inbound;
use Sendrail\Resource\Messages;
use Sendrail\Resource\Numbers;
use Sendrail\Resource\OptOuts;
use Sendrail\Resource\Prices;
use Sendrail\Resource\Templates;
use Sendrail\Resource\Verify;
use Sendrail\Resource\Webhook;

/**
 * Sendrail::messages()->send('+420777123456', 'Hello', idempotencyKey: 'order-1042');
 *
 * @method static bool isTestMode()
 * @method static array<string, mixed> request(string $method, string $path, array<string, mixed> $query = [], ?array<string, mixed> $body = null, bool $safe = false)
 *
 * @see Client
 */
class Sendrail extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Client::class;
    }

    public static function client(): Client
    {
        $client = static::getFacadeRoot();
        assert($client instanceof Client);

        return $client;
    }

    /**
     * Sends a text message; shortcut for `Sendrail::messages()->send()`.
     *
     * @return array<string, mixed> the message
     */
    public static function send(string $to, string $message, ?string $idempotencyKey = null, bool $dryRun = false, bool $bulk = false): array
    {
        return static::client()->messages->send($to, $message, $idempotencyKey, $dryRun, $bulk);
    }

    public static function messages(): Messages
    {
        return static::client()->messages;
    }

    public static function verify(): Verify
    {
        return static::client()->verify;
    }

    public static function numbers(): Numbers
    {
        return static::client()->numbers;
    }

    public static function optOuts(): OptOuts
    {
        return static::client()->optOuts;
    }

    public static function templates(): Templates
    {
        return static::client()->templates;
    }

    public static function account(): Account
    {
        return static::client()->account;
    }

    public static function prices(): Prices
    {
        return static::client()->prices;
    }

    public static function inbound(): Inbound
    {
        return static::client()->inbound;
    }

    public static function webhook(): Webhook
    {
        return static::client()->webhook;
    }
}

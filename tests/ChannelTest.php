<?php

declare(strict_types=1);

namespace Sendrail\Laravel\Tests;

use Illuminate\Support\Facades\Notification;
use Sendrail\Exception\PermissionDeniedException;
use Sendrail\Laravel\Channels\SendrailChannel;
use Sendrail\Laravel\SendrailMessage;
use Sendrail\Laravel\Tests\Fixtures\Customer;
use Sendrail\Laravel\Tests\Fixtures\OrderReady;
use Sendrail\Laravel\Tests\Fixtures\WithoutToSendrail;

final class ChannelTest extends TestCase
{
    public function testStringNotificationGoesToTheRoutedNumber(): void
    {
        (new Customer())->notify(new OrderReady());

        self::assertCount(1, $this->http->requests);
        self::assertSame('POST', $this->http->requests[0]->getMethod());
        self::assertSame('https://api.sendrail.cz/v1/messages', (string) $this->http->requests[0]->getUri());
        $body = $this->http->json();
        self::assertSame('+420777123456', $body['to']);
        self::assertSame('Order 1042 is ready.', $body['message']);
        self::assertArrayNotHasKey('template', $body);
        self::assertArrayNotHasKey('dry_run', $body);
        self::assertArrayNotHasKey('type', $body);
    }

    public function testNotificationIdIsTheIdempotencyKey(): void
    {
        $notification = new OrderReady();
        $notification->id = '0b0e7a52-7b1c-4a3e-9d0a-0f6f3d1c2b4a';
        (new Customer())->notify($notification);

        self::assertSame('notification-0b0e7a52-7b1c-4a3e-9d0a-0f6f3d1c2b4a', $this->http->json()['idempotency_key']);
    }

    public function testEveryNotifiableGetsItsOwnKey(): void
    {
        Notification::send([new Customer('+420777123456'), new Customer('+420777123457')], new OrderReady());

        self::assertCount(2, $this->http->requests);
        $first = $this->http->json(0);
        $second = $this->http->json(1);
        self::assertSame('+420777123456', $first['to']);
        self::assertSame('+420777123457', $second['to']);
        self::assertIsString($first['idempotency_key']);
        self::assertStringStartsWith('notification-', $first['idempotency_key']);
        self::assertNotSame($first['idempotency_key'], $second['idempotency_key']);
    }

    public function testMessageObjectWithAllOptions(): void
    {
        $message = SendrailMessage::create('Sleva 20 %')->to('+420777999888')->idempotencyKey('campaign-7-1')->bulk()->dryRun();
        (new Customer())->notify(new OrderReady($message));

        self::assertSame(
            ['to' => '+420777999888', 'message' => 'Sleva 20 %', 'idempotency_key' => 'campaign-7-1', 'dry_run' => true, 'type' => 'bulk'],
            $this->http->json(),
        );
    }

    public function testTemplate(): void
    {
        $message = (new SendrailMessage())->template('order-ready', ['name' => 'Jana', 'order' => 1042])->idempotencyKey('k');
        (new Customer())->notify(new OrderReady($message));

        self::assertSame(
            ['to' => '+420777123456', 'template' => 'order-ready', 'variables' => ['name' => 'Jana', 'order' => 1042], 'idempotency_key' => 'k'],
            $this->http->json(),
        );
    }

    public function testChannelCanBeNamedByClass(): void
    {
        (new Customer())->notify(new OrderReady('Hi', [SendrailChannel::class]));

        self::assertCount(1, $this->http->requests);
        self::assertSame('Hi', $this->http->json()['message']);
    }

    public function testOnDemandNotification(): void
    {
        Notification::route('sendrail', '+420777555444')->notify(new OrderReady());

        self::assertSame('+420777555444', $this->http->json()['to']);
    }

    public function testNothingIsSentWithoutANumber(): void
    {
        (new Customer(null))->notify(new OrderReady());
        (new Customer(' '))->notify(new OrderReady());

        self::assertCount(0, $this->http->requests);
    }

    public function testChannelReturnsTheAnswer(): void
    {
        $answer = $this->laravel()->make(SendrailChannel::class)->send(new Customer(), new OrderReady());

        self::assertNotNull($answer);
        self::assertSame('msg_test_1', $answer['id']);
        self::assertNull($this->laravel()->make(SendrailChannel::class)->send(new Customer(null), new OrderReady()));
    }

    public function testApiErrorIsThrown(): void
    {
        $this->http->push(403, ['error' => ['code' => 'recipient_opted_out', 'message' => 'Opted out.']]);

        $this->expectException(PermissionDeniedException::class);
        (new Customer())->notify(new OrderReady());
    }

    public function testNotificationWithoutToSendrailIsAProgrammingError(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('toSendrail()');
        (new Customer())->notify(new WithoutToSendrail());
    }

    public function testWrongReturnTypeAndEmptyMessageAreProgrammingErrors(): void
    {
        foreach ([null, '', new SendrailMessage()] as $message) {
            try {
                (new Customer())->notify(new OrderReady($message));
                self::fail('No exception.');
            } catch (\LogicException $e) {
                self::assertStringContainsString('toSendrail()', $e->getMessage());
            }
        }
        self::assertCount(0, $this->http->requests);
    }
}

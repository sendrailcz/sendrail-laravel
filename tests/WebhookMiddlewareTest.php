<?php

declare(strict_types=1);

namespace Sendrail\Laravel\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Sendrail\Laravel\Http\Middleware\VerifyWebhookSignature;
use Sendrail\Webhook\Signature;
use Sendrail\Webhook\Verifier;

final class WebhookMiddlewareTest extends TestCase
{
    /** The format sent before ids and timestamps were added. */
    private const OLD_BODY = '{"event":"message.final","message":{"id":"msg_5f0c9a1e7b2d4c8a9e01","status":"sent"}}';

    protected function defineRoutes($router): void
    {
        Route::post('/webhooks/sendrail', static function (Request $request) {
            $event = VerifyWebhookSignature::event($request);

            return response()->json([
                'event_id' => $event->id,
                'timestamp' => $event->timestamp,
                'type' => $event->type,
                'id' => $event->data['id'] ?? null,
                'status' => $event->data['status'] ?? null,
            ]);
        })->middleware('sendrail.webhook');

        Route::post('/unprotected', static fn (Request $request) => VerifyWebhookSignature::event($request)->type);
    }

    private static function body(int $timestamp): string
    {
        return '{"id":"evt_msg_5f0c9a1e7b2d4c8a9e01","timestamp":' . $timestamp . ',"event":"message.final","message":{"id":"msg_5f0c9a1e7b2d4c8a9e01","status":"sent"}}';
    }

    /**
     * @return TestResponse<\Illuminate\Http\Response>|TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function hook(string $body, ?string $signature): TestResponse
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        if ($signature !== null) {
            $server['HTTP_X_SENDRAIL_SIGNATURE'] = $signature;
        }

        return $this->call('POST', '/webhooks/sendrail', [], [], [], $server, $body);
    }

    /**
     * @return TestResponse<\Illuminate\Http\Response>|TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function signed(string $body, string $secret = 'whsec_test'): TestResponse
    {
        return $this->hook($body, Signature::compute($body, $secret));
    }

    public function testSignedFreshEventPasses(): void
    {
        $now = time();

        $this->signed(self::body($now))
            ->assertOk()
            ->assertExactJson([
                'event_id' => 'evt_msg_5f0c9a1e7b2d4c8a9e01',
                'timestamp' => $now,
                'type' => 'message.final',
                'id' => 'msg_5f0c9a1e7b2d4c8a9e01',
                'status' => 'sent',
            ]);
    }

    public function testEventWithDataPasses(): void
    {
        $body = '{"id":"evt_9","timestamp":' . time() . ',"event":"optout.created","data":{"number":"+420777123456","scope":"bulk","source":"stop"}}';

        $this->signed($body)->assertOk()->assertJson(['type' => 'optout.created', 'event_id' => 'evt_9']);
    }

    public function testMissingSignatureIs401(): void
    {
        $this->hook(self::body(time()), null)->assertStatus(401);
    }

    public function testWrongSignatureIs401(): void
    {
        $body = self::body(time());

        $this->signed($body, 'another-secret')->assertStatus(401);
        $this->hook($body, hash_hmac('sha256', $body, 'whsec_test'))->assertStatus(401);
    }

    public function testChangedBodyIs401(): void
    {
        $body = self::body(time());

        $this->hook(str_replace('sent', 'failed', $body), Signature::compute($body, 'whsec_test'))->assertStatus(401);
    }

    public function testStaleEventIs401(): void
    {
        $this->signed(self::body(time() - 400))->assertStatus(401);
        $this->signed(self::body(time() + 400))->assertStatus(401);
        $this->signed(self::body(time() - 200))->assertOk();
    }

    public function testToleranceComesFromConfig(): void
    {
        config(['sendrail.webhook_tolerance' => 30]);
        $this->signed(self::body(time() - 60))->assertStatus(401);

        $this->laravel()->forgetInstance(Verifier::class);
        config(['sendrail.webhook_tolerance' => 3600]);
        $this->signed(self::body(time() - 1800))->assertOk();

        $this->laravel()->forgetInstance(Verifier::class);
        config(['sendrail.webhook_tolerance' => 0]);
        $this->signed(self::body(1000000000))->assertOk();
    }

    public function testBodyWithoutTimestampIsRefusedUnlessAllowed(): void
    {
        $this->signed(self::OLD_BODY)->assertStatus(401);

        $this->laravel()->forgetInstance(Verifier::class);
        config(['sendrail.webhook_allow_missing_timestamp' => true]);
        $this->signed(self::OLD_BODY)->assertOk()->assertJson(['event_id' => null, 'timestamp' => null, 'status' => 'sent']);
    }

    public function testSignedBodyThatIsNotAnEventIs400(): void
    {
        $this->signed('{"hello":"world"}')->assertStatus(400);
    }

    public function testWithoutConfiguredSecretNothingPasses(): void
    {
        $this->laravel()->forgetInstance(Verifier::class);
        config(['sendrail.webhook_secret' => '']);

        $this->signed(self::body(time()), '')->assertStatus(500);
    }

    public function testEventHelperNeedsTheMiddleware(): void
    {
        $this->call('POST', '/unprotected', [], [], [], [], self::body(time()))->assertStatus(500);
    }
}

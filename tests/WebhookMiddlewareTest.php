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
    private const BODY = '{"event":"message.final","message":{"id":"msg_5f0c9a1e7b2d4c8a9e01","status":"sent"}}';

    protected function defineRoutes($router): void
    {
        Route::post('/webhooks/sendrail', static function (Request $request) {
            $event = VerifyWebhookSignature::event($request);

            return response()->json(['type' => $event->type, 'id' => $event->data['id'] ?? null, 'status' => $event->data['status'] ?? null]);
        })->middleware('sendrail.webhook');

        Route::post('/unprotected', static fn (Request $request) => VerifyWebhookSignature::event($request)->type);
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

    public function testSignedEventPasses(): void
    {
        $this->hook(self::BODY, Signature::compute(self::BODY, 'whsec_test'))
            ->assertOk()
            ->assertExactJson(['type' => 'message.final', 'id' => 'msg_5f0c9a1e7b2d4c8a9e01', 'status' => 'sent']);
    }

    public function testEventWithDataPasses(): void
    {
        $body = '{"event":"optout.created","data":{"number":"+420777123456","scope":"bulk","source":"stop"}}';

        $this->hook($body, Signature::compute($body, 'whsec_test'))
            ->assertOk()
            ->assertJson(['type' => 'optout.created']);
    }

    public function testMissingSignatureIs401(): void
    {
        $this->hook(self::BODY, null)->assertStatus(401);
    }

    public function testWrongSignatureIs401(): void
    {
        $this->hook(self::BODY, Signature::compute(self::BODY, 'another-secret'))->assertStatus(401);
        $this->hook(self::BODY, hash_hmac('sha256', self::BODY, 'whsec_test'))->assertStatus(401);
    }

    public function testChangedBodyIs401(): void
    {
        $this->hook(str_replace('sent', 'failed', self::BODY), Signature::compute(self::BODY, 'whsec_test'))->assertStatus(401);
    }

    public function testSignedBodyThatIsNotAnEventIs400(): void
    {
        $this->hook('{"hello":"world"}', Signature::compute('{"hello":"world"}', 'whsec_test'))->assertStatus(400);
    }

    public function testWithoutConfiguredSecretNothingPasses(): void
    {
        $this->laravel()->forgetInstance(Verifier::class);
        config(['sendrail.webhook_secret' => '']);

        $this->hook(self::BODY, Signature::compute(self::BODY, ''))->assertStatus(500);
    }

    public function testEventHelperNeedsTheMiddleware(): void
    {
        $this->call('POST', '/unprotected', [], [], [], [], self::BODY)->assertStatus(500);
    }
}

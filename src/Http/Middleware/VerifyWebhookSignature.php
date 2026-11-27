<?php

declare(strict_types=1);

namespace Sendrail\Laravel\Http\Middleware;

use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Sendrail\Exception\InvalidWebhookPayloadException;
use Sendrail\Exception\SignatureVerificationException;
use Sendrail\Webhook\Event;
use Sendrail\Webhook\Signature;
use Sendrail\Webhook\Verifier;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Lets through only requests signed by Sendrail (`X-Sendrail-Signature`) and not older than
 * `sendrail.webhook_tolerance` seconds; alias `sendrail.webhook`.
 *
 *     Route::post('/webhooks/sendrail', SendrailWebhookController::class)->middleware('sendrail.webhook');
 *
 * The verified event is then available with `VerifyWebhookSignature::event($request)`.
 * A wrong signature or a stale timestamp answers 401, a signed body that is not an event 400.
 */
class VerifyWebhookSignature
{
    public const ATTRIBUTE = 'sendrail.event';

    /**
     * The verifier is made when a request comes, so a missing secret fails that request and nothing else.
     */
    public function __construct(protected Container $container)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $verifier = $this->container->make(Verifier::class);
        assert($verifier instanceof Verifier);

        try {
            $event = $verifier->parse($request->getContent(), $request->headers->get(Signature::HEADER));
        } catch (InvalidWebhookPayloadException $e) {
            throw new HttpException(400, 'The body is not a Sendrail event.', $e);
        } catch (SignatureVerificationException $e) {
            // the reason (wrong signature, too old) stays in the log, not in the answer
            throw new HttpException(401, 'Invalid Sendrail webhook signature.', $e);
        }

        $request->attributes->set(self::ATTRIBUTE, $event);

        return $next($request);
    }

    /**
     * The event of a request that passed this middleware.
     */
    public static function event(Request $request): Event
    {
        $event = $request->attributes->get(self::ATTRIBUTE);
        if (!$event instanceof Event) {
            throw new \LogicException('No verified Sendrail event on the request; is the sendrail.webhook middleware on the route?');
        }

        return $event;
    }
}

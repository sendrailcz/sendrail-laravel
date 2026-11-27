<?php

declare(strict_types=1);

namespace Sendrail\Laravel\Http\Middleware;

use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Sendrail\Exception\SignatureVerificationException;
use Sendrail\Webhook\Event;
use Sendrail\Webhook\Signature;
use Sendrail\Webhook\Verifier;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Lets through only requests signed by Sendrail (`X-Sendrail-Signature`), alias `sendrail.webhook`.
 *
 *     Route::post('/webhooks/sendrail', SendrailWebhookController::class)->middleware('sendrail.webhook');
 *
 * The verified event is then available with `VerifyWebhookSignature::event($request)`.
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
        $payload = $request->getContent();
        $header = $request->headers->get(Signature::HEADER);

        $verifier = $this->container->make(Verifier::class);
        assert($verifier instanceof Verifier);

        if (!$verifier->isValid($payload, $header)) {
            throw new HttpException(401, 'Invalid Sendrail webhook signature.');
        }

        try {
            $request->attributes->set(self::ATTRIBUTE, Event::fromJson($payload));
        } catch (SignatureVerificationException $e) {
            throw new HttpException(400, 'The body is not a Sendrail event.', $e);
        }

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

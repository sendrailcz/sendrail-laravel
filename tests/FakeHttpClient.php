<?php

declare(strict_types=1);

namespace Sendrail\Laravel\Tests;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Answers from a queue (a queued message by default) and remembers the requests. No network.
 */
final class FakeHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<ResponseInterface> */
    private array $queue = [];

    /**
     * @param array<mixed> $body
     */
    public function push(int $status, array $body): self
    {
        $this->queue[] = new Response($status, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));

        return $this;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;

        return array_shift($this->queue)
            ?? new Response(202, ['Content-Type' => 'application/json'], '{"id":"msg_test_1","status":"queued","to":"+420777123456"}');
    }

    /**
     * @return array<string, mixed>
     */
    public function json(int $index = 0): array
    {
        /** @var array<string, mixed> $decoded */
        $decoded = json_decode((string) $this->requests[$index]->getBody(), true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    }
}

<?php

declare(strict_types=1);

namespace Sendrail\Laravel;

/**
 * What a notification sends through the "sendrail" channel.
 *
 *     public function toSendrail(object $notifiable): SendrailMessage
 *     {
 *         return SendrailMessage::create("Order {$this->order->number} is ready.");
 *     }
 */
class SendrailMessage
{
    public ?string $content = null;

    public ?string $template = null;

    /** @var array<string, scalar|null> */
    public array $variables = [];

    public ?string $to = null;

    public ?string $idempotencyKey = null;

    public bool $bulk = false;

    public bool $dryRun = false;

    final public function __construct(?string $content = null)
    {
        $this->content = $content;
    }

    public static function create(?string $content = null): static
    {
        return new static($content);
    }

    /**
     * The text of the message.
     */
    public function content(string $content): static
    {
        $this->content = $content;
        $this->template = null;

        return $this;
    }

    /**
     * Send a stored template instead of a text.
     *
     * @param array<string, scalar|null> $variables values for the {{name}} places
     */
    public function template(string $name, array $variables = []): static
    {
        $this->template = $name;
        $this->variables = $variables;
        $this->content = null;

        return $this;
    }

    /**
     * Recipient; overrides routeNotificationForSendrail() of the notifiable.
     */
    public function to(string $number): static
    {
        $this->to = $number;

        return $this;
    }

    /**
     * Your own unique id of the message (up to 120 characters). Without it the channel uses the id
     * of the notification, so a retried queue job does not send the SMS twice.
     */
    public function idempotencyKey(string $key): static
    {
        $this->idempotencyKey = $key;

        return $this;
    }

    /**
     * Mark the message as a mass mailing (bulk price list, lowest priority).
     */
    public function bulk(bool $bulk = true): static
    {
        $this->bulk = $bulk;

        return $this;
    }

    /**
     * Check and price the message without sending or charging it.
     */
    public function dryRun(bool $dryRun = true): static
    {
        $this->dryRun = $dryRun;

        return $this;
    }
}

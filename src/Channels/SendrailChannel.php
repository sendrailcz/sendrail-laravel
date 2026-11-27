<?php

declare(strict_types=1);

namespace Sendrail\Laravel\Channels;

use Illuminate\Notifications\Notification;
use Sendrail\Client;
use Sendrail\Exception\SendrailException;
use Sendrail\Laravel\SendrailMessage;

/**
 * Notification channel "sendrail".
 *
 * The notification implements `toSendrail($notifiable)` returning a {@see SendrailMessage} or a string;
 * the notifiable implements `routeNotificationForSendrail($notification)` returning the phone number.
 */
class SendrailChannel
{
    public function __construct(protected Client $client)
    {
    }

    /**
     * @return array<string, mixed>|null the message as answered by Sendrail, null when there was nobody to send to
     *
     * @throws SendrailException
     */
    public function send(mixed $notifiable, Notification $notification): ?array
    {
        if (!method_exists($notification, 'toSendrail')) {
            throw new \LogicException($notification::class . ' is sent through the sendrail channel but has no toSendrail() method.');
        }

        $message = $notification->toSendrail($notifiable);
        if (is_string($message)) {
            $message = new SendrailMessage($message);
        }
        if (!$message instanceof SendrailMessage) {
            throw new \LogicException($notification::class . '::toSendrail() must return a ' . SendrailMessage::class . ' or a string.');
        }

        if ($message->template === null && ($message->content === null || $message->content === '')) {
            throw new \LogicException($notification::class . '::toSendrail() returned a message with neither a text nor a template.');
        }

        $to = $message->to;
        if ($to === null && is_object($notifiable) && method_exists($notifiable, 'routeNotificationFor')) {
            $route = $notifiable->routeNotificationFor('sendrail', $notification);
            $to = is_scalar($route) ? (string) $route : null;
        }
        if ($to === null || trim($to) === '') {
            return null;
        }

        // The id of a notification is unique per notifiable and survives queue retries.
        $key = $message->idempotencyKey;
        if ($key === null && is_string($notification->id) && $notification->id !== '') {
            $key = 'notification-' . $notification->id;
        }

        return $this->client->messages->create([
            'to' => $to,
            'message' => $message->template === null ? $message->content : null,
            'template' => $message->template,
            'variables' => $message->template === null ? null : $message->variables,
            'idempotency_key' => $key,
            'dry_run' => $message->dryRun,
            'type' => $message->bulk ? 'bulk' : null,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Sendrail\Laravel\Tests\Fixtures;

use Illuminate\Notifications\Notification;
use Sendrail\Laravel\SendrailMessage;

final class OrderReady extends Notification
{
    /**
     * @param SendrailMessage|string|null $message what toSendrail() returns
     * @param list<string>                $via
     */
    public function __construct(private SendrailMessage|string|null $message = 'Order 1042 is ready.', private array $via = ['sendrail'])
    {
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $this->via;
    }

    public function toSendrail(object $notifiable): SendrailMessage|string|null
    {
        return $this->message;
    }
}

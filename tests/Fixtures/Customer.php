<?php

declare(strict_types=1);

namespace Sendrail\Laravel\Tests\Fixtures;

use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;

final class Customer
{
    use Notifiable;

    public function __construct(public ?string $phone = '+420777123456')
    {
    }

    public function routeNotificationForSendrail(Notification $notification): ?string
    {
        return $this->phone;
    }

    public function getKey(): int
    {
        return 1;
    }
}

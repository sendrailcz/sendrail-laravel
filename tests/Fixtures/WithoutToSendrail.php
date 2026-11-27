<?php

declare(strict_types=1);

namespace Sendrail\Laravel\Tests\Fixtures;

use Illuminate\Notifications\Notification;

final class WithoutToSendrail extends Notification
{
    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['sendrail'];
    }
}

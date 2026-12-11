<?php

namespace App\Notifications;

use App\Services\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Email failure retries independently of the in-app notice and academic transaction. */
class WorkflowEmail extends WorkflowNotice implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function via($notifiable)
    {
        return $notifiable->active && Settings::noticeEnabled($this->title) ? ['mail'] : [];
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }
}

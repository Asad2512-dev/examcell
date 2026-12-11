<?php

namespace App\Listeners;

use App\Events\ExaminationChanged;
use App\Jobs\DiscoverExaminationAutomation;

class QueueExaminationAutomation
{
    public function handle(ExaminationChanged $event): void
    {
        if (config('automation.enabled')) {
            DiscoverExaminationAutomation::dispatch($event->examinationId)->afterCommit();
        }
    }
}

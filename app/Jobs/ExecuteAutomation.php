<?php

namespace App\Jobs;

use App\Models\AutomationRun;
use App\Services\Automation\AutomationEngine;
use App\Services\Demo\DemoDataset;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class ExecuteAutomation implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries;

    public function __construct(public int $runId)
    {
        $this->tries = max(1, (int) config('automation.tries', 3));
        $exam = AutomationRun::find($runId)?->examination;
        if ($exam && DemoDataset::examination($exam)) {
            $this->onQueue('examcell-demo');
        }
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('automation-run:'.$this->runId))->releaseAfter(30)->expireAfter(360)];
    }

    public function handle(AutomationEngine $engine): void
    {
        $engine->execute($this->runId);
    }

    public function failed(?\Throwable $error): void
    {
        app(AutomationEngine::class)->fail($this->runId);
    }
}

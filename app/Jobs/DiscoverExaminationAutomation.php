<?php

namespace App\Jobs;

use App\Models\Examination;
use App\Services\Automation\AutomationEngine;
use App\Services\Demo\DemoDataset;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DiscoverExaminationAutomation implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public int $examId)
    {
        $exam = Examination::find($examId);
        if ($exam && DemoDataset::examination($exam)) {
            $this->onQueue('examcell-demo');
        }
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(AutomationEngine $engine): void
    {
        $engine->discover($this->examId);
    }
}

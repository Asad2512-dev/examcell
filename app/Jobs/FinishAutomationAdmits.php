<?php

namespace App\Jobs;

use App\Models\AutomationRun;
use App\Services\Automation\AutomationNotices;
use App\Services\Demo\DemoDataset;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;

class FinishAutomationAdmits implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $runId)
    {
        $exam = AutomationRun::find($runId)?->examination;
        if ($exam && DemoDataset::examination($exam)) {
            $this->onQueue('examcell-demo');
        }
    }

    public function handle(): void
    {
        $run = AutomationRun::findOrFail($this->runId);
        if ($run->status !== 'waiting_batch') {
            return;
        }
        $batch = Bus::findBatch($run->batch_id);
        if (! $batch || $batch->failedJobs || $batch->cancelled() || $batch->pendingJobs) {
            return;
        }
        $run->update(['status' => 'completed', 'finished_at' => now()]);
        app(AutomationNotices::class)->admins($run->examination, 'cards-complete:'.$run->id, 'Admit card generation completed', 'Queued admit card generation has completed.');
    }
}

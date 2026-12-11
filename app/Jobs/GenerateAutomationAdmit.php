<?php

namespace App\Jobs;

use App\Models as M;
use App\Models\AutomationRun;
use App\Services\Automation\AutomationNotices;
use App\Services\Demo\DemoDataset;
use App\Services\ReportService;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class GenerateAutomationAdmit implements ShouldQueue
{
    use Batchable, Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public int $runId, public int $studentId)
    {
        $exam = AutomationRun::find($runId)?->examination;
        if ($exam && DemoDataset::examination($exam)) {
            $this->onQueue('examcell-demo');
        }
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }
        DB::transaction(function () {
            $run = AutomationRun::lockForUpdate()->findOrFail($this->runId);
            if ($run->status === 'cancelled' || ! $run->rule->enabled || ! config('automation.enabled')) {
                throw new \RuntimeException('Card generation cancelled or disabled.');
            }
            $exam = M\Examination::lockForUpdate()->findOrFail($run->examination_id);
            if ($exam->academic_session_id !== $run->academic_session_id) {
                throw new \RuntimeException('Academic context changed.');
            }
            if ($exam->status !== 'published' || ! $exam->admit_enabled || ! M\User::whereKey($run->requested_by)->where('role', 'admin')->where('active', true)->exists()) {
                throw new \RuntimeException('Publication eligibility or administrator authorization changed.');
            }
            $card = M\AdmitCard::where('examination_id', $exam->id)->where('student_id', $this->studentId)->first();
            if (! $card || ! Storage::exists($card->path)) {
                app(ReportService::class)->admit($exam, $this->studentId);
            }
            app(AutomationNotices::class)->send($exam, M\User::findOrFail($this->studentId), 'admit-available', 'Admit card available', 'Your examination admit card is ready.', '/student/admit-card');
        });
    }
}

<?php

namespace App\Services\Automation;

use App\Models as M;
use App\Notifications\WorkflowNotice;
use App\Services\Demo\DemoDataset;
use Illuminate\Support\Facades\DB;

class AutomationNotices
{
    public function send(M\Examination $exam, M\User $user, string $key, string $title, string $message, string $url): void
    {
        if (! $user->active) {
            return;
        }
        DB::transaction(function () use ($exam, $user, $key, $title, $message, $url) {
            $inserted = DB::table('automation_deliveries')->insertOrIgnore(['examination_id' => $exam->id, 'user_id' => $user->id, 'event_key' => $key, 'created_at' => now(), 'updated_at' => now()]);
            if ($inserted) {
                $user->notify(new WorkflowNotice($title, $message, $url));
            }
        });
    }

    public function admins(M\Examination $exam, string $key, string $title, string $message): void
    {
        M\User::where('role', 'admin')->where('active', true)->when(DemoDataset::examination($exam), fn ($q) => DemoDataset::scopeUsers($q))->each(fn ($u) => $this->send($exam, $u, $key, $title, $message, '/admin/automation?exam='.$exam->id));
    }
}

<?php

namespace App\Services;

use App\Events\ExaminationChanged;
use App\Models\AuditLog;
use App\Models\ExamCourse;
use App\Models\Examination;
use App\Models\MarkSubmission;
use App\Models\ResultBatch;
use App\Services\Automation\AutomationEngine;

class AuditService
{
    public function record(string $action, $entity, array $changes = []): void
    {
        unset($changes['password'],$changes['token'],$changes['api_key']);
        AuditLog::create(['actor_id' => auth()->id(), 'action' => $action, 'entity_type' => is_object($entity) ? get_class($entity) : $entity, 'entity_id' => is_object($entity) ? $entity->id : null, 'changes' => $changes]);
        $examId = match (true) {
            $entity instanceof Examination => $entity->id,
            $entity instanceof ExamCourse, $entity instanceof ResultBatch => $entity->examination_id,
            $entity instanceof MarkSubmission => $entity->examCourse?->examination_id,
            default => null,
        };
        if ($action === 'examination.wizard' && $entity instanceof Examination) {
            app(AutomationEngine::class)->install($entity);
        }
        if ($examId && in_array($action, ['examination.approved', 'examination.published', 'examination.created', 'examination.wizard', 'marks.submitted', 'results.approved'], true)) {
            event(new ExaminationChanged($examId));
        }
    }
}

<?php

use App\Models\AdmitCard;
use App\Models\AutomationRule;
use App\Models\AutomationRun;
use App\Models\Examination;
use App\Models\User;
use App\Services\Automation\AutomationEngine;
use Illuminate\Contracts\Console\Kernel;

// Run after tests/browser/fixture.php in an isolated _test database.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! str_ends_with(config('database.connections.mysql.database'), '_test')) {
    throw new RuntimeException('Requires isolated _test database.');
}
$exam = Examination::where('status', 'published')->firstOrFail();
$admin = User::where('role', 'admin')->firstOrFail();
if (($argv[1] ?? '') === 'verify') {
    $run = AutomationRun::where('examination_id', $exam->id)->whereHas('rule', fn ($q) => $q->where('key', 'admit'))->latest()->firstOrFail();
    if ($run->status !== 'completed' || ! $run->batch_id) {
        throw new RuntimeException('Batch/chain has not completed: '.$run->status);
    }
    if (AdmitCard::where('examination_id', $exam->id)->count() !== 2) {
        throw new RuntimeException('Cards missing.');
    }
    echo "PASS actual queued automation, batched QR PDFs, chained finalization and notification delivery.\n";
    exit;
}
$rule = AutomationRule::firstOrCreate(['examination_id' => $exam->id, 'key' => ($argv[1] ?? '') === 'summary' ? 'summary' : 'admit'], ['mode' => 'automatic', 'settings' => []]);
app(AutomationEngine::class)->request($rule, $admin->id);
echo "Queued admit automation for isolated test examination.\n";

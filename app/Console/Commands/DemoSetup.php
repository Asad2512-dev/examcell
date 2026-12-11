<?php

namespace App\Console\Commands;

use App\Services\Demo\DemoDataset;
use App\Services\Demo\DemoRuntime;
use App\Services\Demo\DemoSetupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DemoSetup extends Command
{
    protected $signature = 'examcell:demo-setup';

    protected $description = 'Add and execute isolated local FYP demonstration scenarios without resetting existing data';

    public function handle(DemoSetupService $demo): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Demo setup is local/testing only.');

            return self::FAILURE;
        }
        DB::connection()->getPdo();
        $lock = Cache::lock('examcell:fyp-demo-setup', 7200);
        if (! $lock->get()) {
            $this->error('Another demo setup is running.');

            return self::FAILURE;
        }
        try {
            $this->call('migrate', ['--force' => true]);
            $summary = $demo->run(fn ($message) => $this->info($message));
            if (app()->environment('local')) {
                app(DemoRuntime::class)->start();
                $this->info('Local demonstration web server, dedicated workers and scheduler are ready.');
            }
            $this->table(['Module', 'Records'], collect($summary)->map(fn ($n, $key) => [$key, $n])->all());
            $this->info(DemoDataset::loginIds() ? 'Local accounts: admin@gmail.com; teacher@gmail.com; student@gmail.com — password: 12345678' : 'Local accounts: admin@fyp.examcell.test; cs.teacher1@fyp.examcell.test; cs.a.student2@fyp.examcell.test');
            $this->info('Password for new demo accounts: FypDemo2026! (existing passwords retained)');

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}

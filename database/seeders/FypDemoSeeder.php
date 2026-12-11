<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

/** Additive, resumable demonstration seeder; performs the same real workflows as the setup command. */
class FypDemoSeeder extends Seeder
{
    public function run(): void
    {
        $exit = Artisan::call('examcell:demo-setup');
        $this->command?->line(Artisan::output());
        if ($exit !== 0) {
            throw new \RuntimeException('FYP demonstration setup did not finish. Existing records retained.');
        }
    }
}

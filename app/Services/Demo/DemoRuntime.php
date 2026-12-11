<?php

namespace App\Services\Demo;

use Illuminate\Support\Facades\Artisan;

/** Local, detached demo processes with recorded PIDs; never starts a general application worker. */
class DemoRuntime
{
    public function start(): array
    {
        if (! app()->environment('local')) {
            return [];
        }
        $directory = storage_path('app/private/fyp-demo');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        $file = $directory.'/runtime.json';
        $pids = is_file($file) ? json_decode(file_get_contents($file), true) : [];
        $commands = [
            'web' => ['serve', '--host=127.0.0.1', '--port=8000'],
            'database-worker' => ['queue:work', 'database', '--queue=examcell-demo', '--sleep=3', '--tries=3', '--timeout=360'],
            'scheduler' => ['schedule:work'],
        ];
        if (config('queue.default') === 'redis') {
            $commands['horizon'] = ['horizon'];
        }
        foreach ($commands as $name => $args) {
            $pid = (int) ($pids[$name] ?? 0);
            if ($pid > 0 && function_exists('posix_kill') && @posix_kill($pid, 0)) {
                $command = (string) shell_exec('ps -p '.$pid.' -o command=');
                if (str_contains($command, base_path('artisan'))) {
                    continue;
                }
            }
            if ($name === 'web') {
                $socket = @fsockopen('127.0.0.1', 8000, $errno, $error, 1);
                if ($socket) {
                    fclose($socket);

                    continue;
                }
            }
            if ($name === 'horizon' && empty($pids[$name]) && Artisan::call('horizon:status') === 0) {
                continue;
            }
            $output = [];
            $status = 0;
            exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(base_path('scripts/demo-runtime.php')).' '.escapeshellarg($name), $output, $status);
            $pidFile = $directory.'/'.$name.'.pid';
            $pid = is_file($pidFile) ? (int) file_get_contents($pidFile) : 0;
            if ($status !== 0 || $pid < 1) {
                throw new \RuntimeException('Unable to start local demo '.$name.'. PHP pcntl and posix are required.');
            }
            $pids[$name] = $pid;
        }
        file_put_contents($file, json_encode($pids, JSON_PRETTY_PRINT));

        return $pids;
    }
}

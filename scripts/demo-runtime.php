<?php

// Native Unix double-fork launcher; no Laravel/database connections are inherited by daemons.
$root = dirname(__DIR__);
$name = $argv[1] ?? '';
$commands = [
    'web' => ['serve', '--host=127.0.0.1', '--port=8000'],
    'database-worker' => ['queue:work', 'database', '--queue=examcell-demo', '--sleep=3', '--tries=3', '--timeout=360'],
    'scheduler' => ['schedule:work'],
    'horizon' => ['horizon'],
];
if (PHP_SAPI !== 'cli' || ! isset($commands[$name]) || ! function_exists('pcntl_fork') || ! function_exists('posix_setsid')) {
    exit(1);
}
$directory = $root.'/storage/app/private/fyp-demo';
if (! is_dir($directory)) {
    mkdir($directory, 0700, true);
}
$pidFile = $directory.'/'.$name.'.pid';
$child = pcntl_fork();
if ($child < 0) {
    exit(1);
}
if ($child > 0) {
    pcntl_waitpid($child, $status);
    exit(pcntl_wexitstatus($status));
}
if (posix_setsid() < 0) {
    exit(1);
}
$daemon = pcntl_fork();
if ($daemon < 0) {
    exit(1);
}
if ($daemon > 0) {
    file_put_contents($pidFile, (string) $daemon);
    exit(0);
}
umask(0077);
fclose(STDIN);
fclose(STDOUT);
fclose(STDERR);
$stdin = fopen('/dev/null', 'r');
$stdout = fopen($root.'/storage/logs/fyp-demo-'.$name.'.log', 'a');
$stderr = fopen($root.'/storage/logs/fyp-demo-'.$name.'.log', 'a');
chdir($root);
if ($name === 'horizon') {
    putenv('EXAMCELL_WORKER_QUEUE=examcell-demo');
}
pcntl_exec(PHP_BINARY, [$root.'/artisan', ...$commands[$name]]);
exit(1);

<?php

declare(strict_types=1);

return [

    // Only people of our own team see this page. See App\Modules\Hq.
    'path' => 'hq/queues',
    'use' => 'default',
    'prefix' => env('HORIZON_PREFIX', 'pakkabill_horizon:'),
    'middleware' => ['web', 'auth'],
    'waits' => ['redis:default' => 120],
    'trim' => ['recent' => 60, 'pending' => 60, 'completed' => 60, 'recent_failed' => 10080, 'failed' => 10080, 'monitored' => 10080],
    'fast_termination' => false,
    'memory_limit' => 128,

    'defaults' => [
        'main' => [
            'connection' => 'redis', 'queue' => ['default'], 'balance' => 'auto', 'minProcesses' => 1, 'maxProcesses' => 4, 'maxTime' => 3600, 'maxJobs' => 500, 'memory' => 512,
            // A pack or a long statement may take minutes. Always less than "retry_after" in config/queue.php.
            'timeout' => 860, 'tries' => 1, 'nice' => 0,
        ],
    ],

    'environments' => [
        'production' => ['main' => ['maxProcesses' => (int) env('QUEUE_WORKERS', 4)]],
        'staging' => ['main' => ['maxProcesses' => 2]],
        'local' => ['main' => ['maxProcesses' => 2]],
    ],

];

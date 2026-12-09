<?php

return [
    'connection' => 'database',
    'queue' => 'notifications',
    'max_attempts' => 5,
    'backoff' => [30, 120, 600, 1800],
    'lease_seconds' => 180,
    'dispatch_lease_seconds' => 180,
    'timeout' => 60,
    'batch_size' => 100,
];

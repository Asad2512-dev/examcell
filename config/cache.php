<?php

return ['default' => env('CACHE_STORE', 'file'), 'stores' => ['redis' => ['driver' => 'redis', 'connection' => 'cache', 'lock_connection' => 'default'], 'file' => ['driver' => 'file', 'path' => storage_path('framework/cache/data'), 'lock_path' => storage_path('framework/cache/data')], 'array' => ['driver' => 'array', 'serialize' => false]], 'prefix' => 'examcell_cache'];

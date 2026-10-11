<?php

return [

    /*
    |--------------------------------------------------------------------------
    | View Storage Paths
    |--------------------------------------------------------------------------
    |
    | The Vue SPA owns the whole UI, so the app has no Blade views of its own
    | and no resources/views directory. Leaving the default path in place makes
    | `artisan optimize` (view:cache) fail on deploy. Package views (Laravel's
    | exception and mail views) are registered as namespaces and still work.
    |
    */

    'paths' => [],

    /*
    |--------------------------------------------------------------------------
    | Compiled View Path
    |--------------------------------------------------------------------------
    */

    'compiled' => env(
        'VIEW_COMPILED_PATH',
        realpath(storage_path('framework/views'))
    ),

];

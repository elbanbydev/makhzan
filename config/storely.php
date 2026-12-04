<?php

declare(strict_types=1);

return [
    /*
    | Maximum size of a single stored file, in bytes (default 512 MB).
    */
    'max_upload_bytes' => (int) env('STORELY_MAX_UPLOAD_BYTES', 512 * 1024 * 1024),

    /*
    | A SpaceCapacityWarning event fires when a space's used bytes cross this
    | percent of its declared capacity.
    */
    'capacity_warning_percent' => (int) env('STORELY_CAPACITY_WARNING_PERCENT', 80),

    /*
    | Queue used by mirror and drain jobs. Null = the app's default connection.
    */
    'queue' => env('STORELY_QUEUE'),

    /*
    | Root directory for `local` driver spaces, relative to storage_path().
    */
    'local_root' => env('STORELY_LOCAL_ROOT', 'app/storely'),
];

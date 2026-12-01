<?php

declare(strict_types=1);

return [
    // true only on the separate live-demo database (D5). Demo data may be seeded there and locally, never anywhere else.
    'demo_database' => (bool) env('SCHOOLMS_DEMO_DATABASE', false),

    // Private school files (photos, documents). Never on a public disk; read only through permission checks.
    'files' => [
        // "local" = storage/app/private on the server. Later R2/S3 by switching this disk.
        'disk' => env('SCHOOLMS_FILES_DISK', 'local'),
        // Biggest upload, in kilobytes.
        'max_upload_kb' => 10240,
        // Photos are cut to a square of this many pixels and saved as WebP.
        'photo_size' => 400,
        // Bigger images are refused before they are opened (protects the server memory).
        'max_pixels' => 40_000_000,
    ],
];

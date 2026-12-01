<?php

declare(strict_types=1);

return [
    // true only on the separate live-demo database (D5). Demo data may be seeded there and locally, never anywhere else.
    'demo_database' => (bool) env('SCHOOLMS_DEMO_DATABASE', false),
];

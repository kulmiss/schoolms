<?php

declare(strict_types=1);
use Database\Seeders\DemoSeeder;

return [
    // true only on the separate live-demo database (D5). Demo data may be seeded there and locally, never anywhere else.
    'demo_database' => (bool) env('SCHOOLMS_DEMO_DATABASE', false),

    // The live demo's nightly reset (demo:reset): a fresh copy is built in this second database
    // (empty = the demo database's name + "_build"), saved as the "ready copy", then loaded.
    'demo' => [
        'build_database' => (string) env('SCHOOLMS_DEMO_BUILD_DATABASE', ''),
        'seeder' => DemoSeeder::class,
    ],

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

    // Notifications (Phase 6).
    'notifications' => [
        // Emails sent per hour at most, for all schools together (cPanel mail limits).
        'email_per_hour' => (int) env('SCHOOLMS_EMAIL_PER_HOUR', 100),
        // Deliveries handled per channel each minute.
        'batch' => 100,
        // true = nothing leaves the server (local work); deliveries are marked "not sent". Demo schools never send.
        'fake' => (bool) env('SCHOOLMS_NOTIFICATIONS_FAKE', true),
    ],

    // Alerts to SchoolMS staff (upgrade requests). Telegram is used only when both values are set.
    'platform_alerts' => [
        'telegram_bot_token' => env('SCHOOLMS_TELEGRAM_BOT_TOKEN'),
        'telegram_chat_id' => env('SCHOOLMS_TELEGRAM_CHAT_ID'),
    ],

    // The public landing page (Phase 9).
    'landing' => [
        // The live demo's own address (D5), e.g. https://demo.schoolms.app. Empty = no demo links.
        'demo_url' => (string) env('SCHOOLMS_DEMO_URL', ''),
        // On the live demo: the main site, for "Start your own school" (sign-up is closed on the demo).
        'main_url' => (string) env('SCHOOLMS_MAIN_URL', ''),
        // Real numbers only: the trust strip stays hidden until there are this many real schools.
        'trust_min_schools' => (int) env('SCHOOLMS_TRUST_MIN_SCHOOLS', 25),
    ],

    // Help and support (Phase 9): a WhatsApp number in international form, digits only
    // (e.g. 251911000000), and an email. Empty = not shown.
    'support' => [
        'whatsapp' => preg_replace('/\D+/', '', (string) env('SCHOOLMS_SUPPORT_WHATSAPP', '')),
        'email' => (string) env('SCHOOLMS_SUPPORT_EMAIL', ''),
    ],
];

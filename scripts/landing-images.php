<?php

// Turns the landing screenshots (scripts/landing-shots.mjs) into small WebP files in public/landing:
// a wide and a narrow copy of each, so phones download less. Run: php scripts/landing-images.php

declare(strict_types=1);

$from = __DIR__.'/../storage/app/landing-shots';
$to = __DIR__.'/../public/landing';
@mkdir($to, 0775, true);

foreach (glob($from.'/*.png') ?: [] as $file) {
    $name = basename($file, '.png');
    $image = imagecreatefrompng($file);

    if ($image === false) {
        fwrite(STDERR, "Cannot read $file\n");
        exit(1);
    }

    $width = imagesx($image);
    $height = imagesy($image);
    // Phone shots: 780, 390 and 260 wide; desktop shots: 1600, 800 and 560.
    $sizes = $width < 1000 ? [780, 390, 260] : [1600, 800, 560];

    foreach ($sizes as $target) {
        $small = imagescale($image, $target, (int) round($height * $target / $width), IMG_BICUBIC);
        imagewebp($small, "$to/$name-$target.webp", 80);
        printf("%s-%d.webp %d KB\n", $name, $target, (int) (filesize("$to/$name-$target.webp") / 1024));
    }
}

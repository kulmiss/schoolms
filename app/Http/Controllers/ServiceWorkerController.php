<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * Serves /sw.js with the list of built files from the Vite manifest, so the app
 * opens offline. No build plugin needed (D25).
 */
final class ServiceWorkerController extends Controller
{
    public function __invoke(): Response
    {
        $manifestPath = public_path('build/manifest.json');
        $assets = [];
        $version = 'dev';

        if (is_file($manifestPath)) {
            $raw = (string) file_get_contents($manifestPath);
            $version = substr(hash('sha256', $raw), 0, 16);
            $manifest = json_decode($raw, true);

            foreach (is_array($manifest) ? $manifest : [] as $entry) {
                // Only code and styles; fonts and images are cached when first used.
                if (is_array($entry) && is_string($entry['file'] ?? null) && preg_match('/\.(js|css)$/', $entry['file']) === 1) {
                    $assets[] = '/build/'.$entry['file'];

                    foreach ((array) ($entry['css'] ?? []) as $css) {
                        if (is_string($css)) {
                            $assets[] = '/build/'.$css;
                        }
                    }
                }
            }
        }

        $assets = array_values(array_unique($assets));
        sort($assets);

        $script = strtr((string) file_get_contents(resource_path('sw/sw.js')), [
            "'__VERSION__'" => json_encode($version, JSON_THROW_ON_ERROR),
            '__ASSETS__' => json_encode($assets, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        ]);

        return response($script, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'Service-Worker-Allowed' => '/',
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Billing\PlatformSettings;
use App\Demo\LiveDemo;
use App\Help\HelpCentre;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** The public pages next to the landing page: privacy policy, terms, robots.txt and the sitemap. */
final class PublicPagesController extends Controller
{
    /** The date the privacy policy and the terms last changed in words. */
    public const UPDATED = '5 December 2026';

    public function privacy(PlatformSettings $settings): View
    {
        return view('landing.privacy', ['company' => $settings->company(), 'updated' => self::UPDATED]);
    }

    public function terms(PlatformSettings $settings): View
    {
        return view('landing.terms', ['company' => $settings->company(), 'updated' => self::UPDATED]);
    }

    public function robots(): Response
    {
        // The live demo is never in search results (its pages copy the main site's).
        if (LiveDemo::on()) {
            return response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        $text = "User-agent: *\nAllow: /\$\nAllow: /help\nAllow: /privacy\nAllow: /terms\nDisallow: /\n\nSitemap: ".url('/sitemap.xml')."\n";

        return response($text, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function sitemap(HelpCentre $help): Response
    {
        $paths = ['/', '/help', '/privacy', '/terms'];

        foreach ($help->articles() as $article) {
            $paths[] = '/help/'.$article['slug'];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($paths as $path) {
            $xml .= '  <url><loc>'.htmlspecialchars(url($path), ENT_XML1).'</loc></url>'."\n";
        }

        return response($xml."</urlset>\n", 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Help\HelpCentre;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The public help centre: /help and /help/{article}. */
final class HelpController extends Controller
{
    public function index(HelpCentre $help): View
    {
        $byTopic = [];

        foreach ($help->articles() as $article) {
            $byTopic[$article['topic']][] = $article;
        }

        return view('landing.help.index', ['topics' => HelpCentre::TOPICS, 'byTopic' => $byTopic]);
    }

    public function show(HelpCentre $help, string $slug): View
    {
        $article = $help->find($slug) ?? throw new NotFoundHttpException;
        $related = array_values(array_filter(
            $help->articles(),
            fn (array $other): bool => $other['topic'] === $article['topic'] && $other['slug'] !== $slug,
        ));

        return view('landing.help.show', ['article' => $article, 'topic' => HelpCentre::TOPICS[$article['topic']], 'related' => $related]);
    }
}

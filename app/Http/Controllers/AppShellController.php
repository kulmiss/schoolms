<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Serves the React app for every page. Opera Mini "extreme" mode renders pages on its
 * servers without running our JavaScript, so it gets a friendly "please use Chrome" page.
 */
final class AppShellController extends Controller
{
    public function __invoke(Request $request): View
    {
        return str_contains((string) $request->userAgent(), 'Opera Mini')
            ? view('unsupported')
            : view('app');
    }
}

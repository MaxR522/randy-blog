<?php

namespace App\Http\Controllers;

use App\Support\Seo\Seo;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The privacy policy page. A controller rather than `Route::inertia()` with a closure prop: a closure in a route's
 * defaults cannot be cached by `route:cache`.
 */
class PrivacyController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('privacy', [
            'seo' => Seo::privacy()->toArray(),
        ]);
    }
}

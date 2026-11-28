<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

test('the privacy policy page is public', function () {
    $this->get(route('privacy'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('privacy'));
});

test('no route keeps a closure in its defaults, so the production route cache can be built', function () {
    $closures = collect(Route::getRoutes()->getRoutes())
        ->filter(function ($route): bool {
            $hasClosure = false;
            array_walk_recursive($route->defaults, function (mixed $value) use (&$hasClosure): void {
                $hasClosure = $hasClosure || $value instanceof Closure;
            });

            return $hasClosure;
        })
        ->map(fn ($route) => $route->uri());

    expect($closures->all())->toBe([]);
});

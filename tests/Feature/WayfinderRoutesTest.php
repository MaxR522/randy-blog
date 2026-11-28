<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

test('generated Wayfinder routes are host-relative even though APP_URL is the forced root URL', function () {
    $path = storage_path('framework/testing/wayfinder');

    // Laravel fires no `CommandStarting` while running unit tests, so the command runs in its own process, as in the image build.
    Process::path(base_path())
        ->env(['APP_ENV' => 'local', 'APP_URL' => 'http://localhost:8000'])
        ->run(['php', 'artisan', 'wayfinder:generate', '--path='.$path, '--skip-actions'])
        ->throw();

    $routes = File::get($path.'/routes/index.ts');
    File::deleteDirectory($path);

    expect($routes)->toContain("url: '/',")
        ->not->toContain('localhost');
});

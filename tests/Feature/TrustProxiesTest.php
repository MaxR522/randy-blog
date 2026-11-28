<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/_proxy-test', fn (Request $request) => [
        'ip' => $request->ip(),
        'secure' => $request->secure(),
    ])->middleware('web');
});

test('behind a trusted proxy, the client IP and https come from the forwarded headers', function () {
    config(['trustedproxy.proxies' => '172.18.0.0/16']);

    $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.2'])
        ->get('/_proxy-test', ['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'])
        ->assertJson(['ip' => '203.0.113.7', 'secure' => true]);
});

test('the forwarded headers of an untrusted caller are ignored', function () {
    config(['trustedproxy.proxies' => '172.18.0.0/16']);

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])
        ->get('/_proxy-test', ['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'])
        ->assertJson(['ip' => '198.51.100.9', 'secure' => false]);
});

test('no proxy is trusted when none is configured', function () {
    config(['trustedproxy.proxies' => null]);

    $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.2'])
        ->get('/_proxy-test', ['X-Forwarded-For' => '203.0.113.7'])
        ->assertJson(['ip' => '172.18.0.2']);
});

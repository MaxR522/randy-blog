<?php

/*
 * Proxies whose `X-Forwarded-*` headers Laravel trusts (read by the `TrustProxies` middleware). In production Traefik
 * ends TLS and forwards every request, so without it each visitor would share Traefik's IP (one rate limit for all)
 * and requests would look like plain http. Comma-separated IPs or CIDR ranges, or `*` for whichever proxy calls the
 * app: only safe while the app port is reachable from the Docker network alone, never published on the host.
 */
return [

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];

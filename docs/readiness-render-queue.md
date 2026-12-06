Run this queue on a single worker host with exactly two worker processes. Each
worker handles one scan at a time. Keep the default workers off this queue.
Use a persistent Laravel queue connection (such as database), configure the
renderer, and set the connection's retry_after above the 75-second job timeout.

Example Supervisor program (adapt PHP path, application path and service user):

    [program:readiness-render]
    command=/usr/bin/php /path/to/app/artisan queue:work database --queue=readiness-render --timeout=75
    user=www-data
    process_name=%(program_name)s_%(process_num)02d
    numprocs=2
    autostart=true
    autorestart=true
    stopwaitsecs=90

Deploy the rebuilt frontend assets alongside the PHP code. With a sync queue
connection, manual scans use the existing synchronous path. Product submissions
always enqueue on the database connection and need the readiness worker running.

## Browser measurements

With `LAUNCH_READINESS_BROWSERLESS_TOKEN`, the checker uses the Browserless v2
Function API for a single Chromium session per scan. It measures desktop and
mobile viewport widths and reports synthetic timings, axe results, overflow,
sampled obstructions, and uncaught page exceptions. Install the locked npm
dependencies on the worker host so it can read `node_modules/axe-core/axe.min.js`
when submitting the function. Missing axe source leaves the two axe checks
unmeasured. The worker does not need a local Chromium installation.

A configured `LAUNCH_READINESS_RENDERER_URL` takes precedence. Its existing
HTML-only response remains supported. To supply measurements, the renderer can
return JSON with `html` and `measurements` using the shape returned by
`scripts/launch-readiness/browser-audit.mjs`. Run custom renderers with public-only
network egress and enforce that restriction for navigations and subresources.

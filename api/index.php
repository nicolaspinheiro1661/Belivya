<?php

/*
 * Vercel entry point (vercel-php runtime): every non-static request is
 * handled by Laravel's front controller. The filesystem is read-only except
 * /tmp; caches, compiled views and logs are redirected by the environment
 * variables documented in docs/deploy.md.
 */

foreach (['/tmp/views', '/tmp/storage/framework/cache', '/tmp/storage/framework/sessions'] as $directory) {
    if (! is_dir($directory)) {
        @mkdir($directory, 0755, true);
    }
}

require __DIR__.'/../public/index.php';

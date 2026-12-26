<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/* The only file the web server runs. Everything else is in ../app. */
// Let "php -S" serve static files itself during local development.
if (PHP_SAPI === 'cli-server') {
    $f = realpath(
        __DIR__ .
            rawurldecode(
                (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH),
            ),
    );
    if (
        $f &&
        is_file($f) &&
        str_starts_with($f, __DIR__ . '/') &&
        !str_ends_with($f, '.php')
    ) {
        return false;
    }
}
require dirname(__DIR__) . '/app/boot.php';

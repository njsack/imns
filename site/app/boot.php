<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/*
 * Every request starts here: loads the code, checks the address, starts the
 * session, sets the security headers and hands over to public.php (readers) or
 * admin.php (control panel). Runs the installer while there is no account.
 */
foreach (
    [
        'lib',
        'login',
        'settings',
        'content',
        'captcha',
        'views',
        'public',
        'admin',
        'migrate',
        'history',
        'twofactor',
        'widgets',
        'mail',
        'images',
        'sessions',
        'headers',
        'downloads',
        'spam',
    ]
    as $f
) {
    require __DIR__ . "/$f.php";
}
ini_set('display_errors', '0');
set_exception_handler(function (Throwable $x) {
    error_log('IMNS: ' . $x);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!DOCTYPE html><meta charset="utf-8"><title>Server error</title>' .
        '<body style="font:14px ' .
        'Verdana,sans-serif;max-width:600px;margin:60px auto"><h1 ' .
        'style="font-size:20px">Something went wrong</h1><p>The error was ' .
        'written to the PHP error log.</p>' .
        (config('debug')
            ? '<pre style="white-space:pre-wrap">' . e($x) . '</pre>'
            : '');
});
$path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0]);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!mb_check_encoding($path, 'UTF-8')) {
    http_response_code(400);
    exit();
}
// The proxy decides by address who needs a login, so an address it could read
// differently (//x/admin, /admin/../x) is refused.
if (
    !str_starts_with("$path/", base() . '/') ||
    str_contains($path, '//') ||
    preg_match('~/\.\.?(/|$)~', $path)
) {
    http_response_code(404);
    header('Content-Type: text/plain');
    exit("Not found\n");
}
$path = '/' . trim(substr($path, strlen(base())), '/');

$installed = false;
if (config()) {
    try {
        $installed = (bool) val('SELECT 1 FROM users LIMIT 1');
    } catch (PDOException $x) {
        // 42S02: no such table, so this is a new blog
        if ($x->getCode() !== '42S02') {
            throw $x;
        }
    }
}
if (!$installed) {
    require __DIR__ . '/install.php';
    exit();
}

if ((int) setting('db_version') < DB_VERSION) {
    migrate();
}

if (
    !in_array($path, ['/feed.xml', '/sitemap.xml', '/robots.txt'], true) ||
    (on('offline') && isset($_COOKIE['imns_login']))
) {
    start_session();
    resume_login();
    mail_check();
}
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
$cap = CAPTCHA_HOSTS[setting('captcha')][4] ?? '';
header(
    "Content-Security-Policy: default-src 'self'; script-src 'self' $cap; " .
        "style-src 'self' 'unsafe-inline' $cap; img-src 'self' data: " .
        "https:; connect-src 'self' $cap; frame-src 'self' $cap; " .
        "object-src 'none'; base-uri 'self'; form-action 'self'; " .
        "frame-ancestors 'self'",
);
$panel = $path === '/admin' || str_starts_with($path, '/admin/');
if ($panel && external_auth()) {
    external_login();
}
if ($method === 'POST') {
    check_csrf();
}
if ($panel) {
    admin_route(trim(substr($path, 6), '/'), $method);
} else {
    public_route($path, $method);
}

<?php
declare(strict_types=1);
foreach (['lib', 'settings', 'content', 'captcha', 'views', 'public', 'admin', 'migrate', 'history', 'twofactor', 'widgets'] as $f) require __DIR__ . "/$f.php";
ini_set('display_errors', '0');
set_exception_handler(function (Throwable $x) {
    error_log('IMNS: ' . $x);
    if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=utf-8'); }
    echo '<!DOCTYPE html><meta charset="utf-8"><title>Server error</title><body style="font:14px Verdana,sans-serif;max-width:600px;margin:60px auto"><h1 style="font-size:20px">Something went wrong</h1><p>The error was written to the PHP error log.</p>' . (config('debug') ? '<pre style="white-space:pre-wrap">' . e($x) . '</pre>' : '');
});
$path = '/' . trim(substr(rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH)), strlen(base())), '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!mb_check_encoding($path, 'UTF-8')) { http_response_code(400); exit; }

$installed = false;
if (config()) $installed = (bool)val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='users'") && val('SELECT COUNT(*) FROM users');
if (!$installed) { require __DIR__ . '/install.php'; exit; }

if ((int)setting('db_version') < DB_VERSION) migrate();

if (!in_array($path, ['/feed.xml', '/sitemap.xml', '/robots.txt'], true) || (on('offline') && isset($_COOKIE['imns']))) start_session();
header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: SAMEORIGIN'); header('Referrer-Policy: strict-origin-when-cross-origin');
$cap = CAPTCHA_HOSTS[setting('captcha')][4] ?? '';
header("Content-Security-Policy: default-src 'self'; script-src 'self' $cap; style-src 'self' 'unsafe-inline' $cap; img-src 'self' data: https:; connect-src 'self' $cap; frame-src 'self' $cap; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
if ($method === 'POST') check_csrf();
if ($path === '/admin' || str_starts_with($path, '/admin/')) admin_route(trim(substr($path, 6), '/'), $method);
else public_route($path, $method);

<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/* Core helpers: database, settings, sessions, URLs, dates. */

const IMNS_VERSION = '2.3.2';
define('ROOT', dirname(__DIR__));
define('CONFIG_FILE', ROOT . '/config.php');
define('UPLOADS', ROOT . '/public/uploads');

/** A value from config.php, or all of them. */
function config(?string $k = null): mixed {
    static $c = null;
    $c ??= is_file(CONFIG_FILE) ? require CONFIG_FILE : [];
    return $k === null ? $c : $c[$k] ?? null;
}

/**
 * Opens the database. The installer uses it to try the details someone entered.
 */
function connect(array $c): PDO {
    $dsn = !empty($c['db_socket'])
        ? "mysql:unix_socket={$c['db_socket']}"
        : "mysql:host={$c['db_host']};port=" . (int) ($c['db_port'] ?? 3306);
    $pdo = new PDO(
        "$dsn;dbname={$c['db_name']};charset=utf8mb4",
        $c['db_user'],
        $c['db_pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ],
    );
    $pdo->exec(
        "SET time_zone='+00:00', " .
            "sql_mode='STRICT_TRANS_TABLES,NO_ZERO_DATE," .
            "NO_ENGINE_SUBSTITUTION'",
    );
    return $pdo;
}

/** The database connection, opened when it is first needed. */
function db(): PDO {
    static $p = null;
    return $p ??= connect(config());
}

/**
 * Runs a query. Values go in $a, never in the SQL. row(), rows() and val() read
 * the result.
 */
function q(string $sql, array $a = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($a);
    return $s;
}

/** The first row, or null. */
function row(string $sql, array $a = []): ?array {
    return q($sql, $a)->fetch() ?: null;
}

/** All rows. */
function rows(string $sql, array $a = []): array {
    return q($sql, $a)->fetchAll();
}

/** The first value of the first row, or false. */
function val(string $sql, array $a = []): mixed {
    return q($sql, $a)->fetchColumn();
}

/** Adds a row and returns its id. $d is column => value. */
function insert(string $t, array $d): int {
    $k = array_keys($d);
    q(
        "INSERT INTO $t (" .
            implode(',', $k) .
            ') VALUES (' .
            implode(',', array_fill(0, count($k), '?')) .
            ')',
        array_values($d),
    );
    return (int) db()->lastInsertId();
}

/** Changes the row with this id. */
function update(string $t, int $id, array $d): void {
    q(
        "UPDATE $t SET " .
            implode(',', array_map(fn($k) => "$k=?", array_keys($d))) .
            ' WHERE id=?',
        [...array_values($d), $id],
    );
}

/* ---- Settings ---- */
/** An option from the control panel, or its default. */
function setting(string $k): string {
    global $settingsCache;
    $settingsCache ??= array_column(
        rows('SELECT name, value FROM settings'),
        'value',
        'name',
    );
    return $settingsCache[$k] ?? (setting_defaults()[$k] ?? '');
}

/** Is this option on? */
function on(string $k): bool {
    return setting($k) === '1';
}

/** An option as a number, kept within limits. */
function num(string $k, int $min = 0, int $max = 100000): int {
    return max($min, min($max, (int) setting($k)));
}

/** Stores an option. */
function save_setting(string $k, string $v): void {
    global $settingsCache;
    q('REPLACE INTO settings (name, value) VALUES (?, ?)', [$k, $v]);
    if ($settingsCache !== null) {
        $settingsCache[$k] = $v;
    }
}

/* ---- Output and URLs ---- */
/** Escapes text for HTML. Everything that is printed goes through here. */
function e(mixed $s): string {
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** The folder the blog runs in, or nothing when it has its own domain. */
function base(): string {
    static $b = null;
    return $b ??=
        basename($_SERVER['SCRIPT_NAME'] ?? '') === 'index.php'
            ? rtrim(
                str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])),
                '/',
            )
            : '';
}

/** A link within the blog. $qs adds a query and leaves out empty values. */
function url(string $p = '/', array $qs = []): string {
    $qs = array_filter($qs, fn($v) => $v !== null && $v !== '');
    return base() . $p . ($qs ? '?' . http_build_query($qs) : '');
}

/** A link with the domain, for emails, the feed and search engines. */
function full_url(string $p = '/'): string {
    return rtrim(setting('site_url'), '/') . $p;
}

/**
 * A link to a style or script. The number at the end makes browsers fetch it
 * again after a change.
 */
function asset(string $f): string {
    return url("/assets/$f", [
        'v' => @filemtime(ROOT . "/public/assets/$f") ?: null,
    ]);
}

/** The link to a post or page. */
function post_url(array $p): string {
    return url(
        (($p['type'] ?? 'post') === 'page' ? '/' : '/post/') . $p['slug'],
    );
}

/** Sends the browser to another address, then stops. */
function redirect(string $to): never {
    header('Location: ' . $to, true, 303);
    exit();
}

/** A value from the address, always as text. */
function get(string $k): string {
    return is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
}

/** A value from a form, always as text. */
function post(string $k): string {
    return is_string($_POST[$k] ?? null)
        ? trim(str_replace("\r\n", "\n", $_POST[$k]))
        : '';
}

/** A list from a form, such as ticked boxes. */
function post_list(string $k): array {
    return array_filter((array) ($_POST[$k] ?? []), 'is_string');
}

/** Shortens text to $n characters. */
function cut(string $s, int $n): string {
    return mb_substr($s, 0, $n);
}

/** Turns a title into the last part of an address. */
function slugify(string $s): string {
    $t = function_exists('transliterator_transliterate')
        ? transliterator_transliterate('Any-Latin; Latin-ASCII', $s)
        : @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    return trim(
        substr(
            preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $t)),
            0,
            80,
        ),
        '-',
    ) ?:
        'item';
}

/**
 * The same, with a number added when another one has it. $id is the row that
 * may keep its own.
 */
function unique_slug(string $table, string $want, int $id = 0): string {
    $s = $base = slugify($want);
    // Pages live at the top level, so they must not take the name of a built-in
    // address.
    $taken = fn($s) => $table === 'posts' &&
        in_array(
            $s,
            [
                'admin',
                'assets',
                'uploads',
                'post',
                'posts',
                'page',
                'category',
                'tag',
                'widget',
                'comment',
                'follow',
                'vote',
                'index',
            ],
            true,
        );
    for (
        $i = 2;
        $taken($s) ||
        val("SELECT 1 FROM $table WHERE slug=? AND id<>?", [$s, $id]);
        $i++
    ) {
        $s = "$base-$i";
    }
    return $s;
}

/* ---- Dates: stored in UTC, shown in the site's time zone ---- */
/** The time zone from the settings. */
function tz(): DateTimeZone {
    static $z = null;
    if (!$z) {
        try {
            $z = new DateTimeZone(setting('timezone'));
        } catch (Exception) {
            $z = new DateTimeZone('UTC');
        }
    }
    return $z;
}

/** The current time as it is stored: UTC. $offset is in seconds. */
function now(int $offset = 0): string {
    return gmdate('Y-m-d H:i:s', time() + $offset);
}

/**
 * Shows a stored time in the site's time zone. day() and when() use the formats
 * from the settings.
 */
function fmt(?string $utc, string $f): string {
    return $utc
        ? (new DateTime($utc, new DateTimeZone('UTC')))
            ->setTimezone(tz())
            ->format($f)
        : '';
}

/** Date and time. */
function when(?string $utc): string {
    return fmt($utc, setting('date_format') . ', ' . setting('time_format'));
}

/** Date only. */
function day(?string $utc): string {
    return fmt($utc, setting('date_format'));
}

/** A date someone entered, ready to store. Null when it makes no sense. */
function to_utc(string $local): ?string {
    try {
        return $local === ''
            ? null
            : (new DateTime($local, tz()))
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d H:i:s');
    } catch (Exception) {
        return null;
    }
}

/* ---- Session and CSRF ---- */
/** Did the reader come in over HTTPS, directly or through a proxy? */
function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

/**
 * The installer starts before the database exists, so it uses PHP's own files.
 */
function start_session(bool $files = false): void {
    if (!$files) {
        session_set_save_handler(new DbSessions(), true);
    }
    session_name('imns');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => base() . '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => is_https(),
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

/** The token that proves a form came from this blog. */
function csrf(): string {
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(20));
}

/** The token as a hidden field. Every form needs it. */
function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . csrf() . '">';
}

/** Refuses a form without the right token. */
function check_csrf(): void {
    $want = $_SESSION['csrf'] ?? '';
    $got = post('csrf') ?: (string) ($_SERVER['HTTP_X_CSRF'] ?? '');
    if ($want === '' || !hash_equals($want, $got)) {
        fail(
            419,
            'Your session expired. Go back, reload the page and try again.',
        );
    }
}

/** A message for the top of the next page. */
function flash(string $m, string $kind = 'ok'): void {
    $_SESSION['flash'][] = [$kind, $m];
}

/** The address of the visitor. */
function ip(): string {
    return $_SERVER['REMOTE_ADDR'] ?? '';
}

/**
 * Tells visitors apart without storing who they are. $salt keeps the uses
 * apart.
 */
function visitor(string $salt = ''): string {
    return hash_hmac(
        'sha256',
        ip() . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '') . '|' . $salt,
        (string) config('app_key'),
    );
}

/**
 * One home or server usually has a whole IPv6 /64, so that counts as one
 * address.
 */
function ip_net(): string {
    $b = (string) @inet_pton(ip());
    if (strlen($b) !== 16) {
        return ip();
    }
    return str_starts_with($b, str_repeat("\0", 10) . "\xff\xff")
        ? (string) inet_ntop(substr($b, 12))
        : bin2hex(substr($b, 0, 8));
}

/** A scrambled form of the visitor's network, to count failed logins. */
function ip_key(): string {
    return hash_hmac('sha256', ip_net(), (string) config('app_key'));
}

/** Stops with a message. A missing page is looked up in the redirects first. */
function fail(int $code, string $msg): never {
    global $path, $method;
    if (
        $code === 404 &&
        $method === 'GET' &&
        !str_starts_with($path, '/admin')
    ) {
        try_redirect($path);
    }
    http_response_code($code);
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        header('Content-Type: application/json');
        exit(json_encode(['error' => $msg]));
    }
    $title = $code === 404 ? 'Not found' : 'Message from the board';
    page(
        $title,
        '<div class="box"><div class="cat">' .
            e($title) .
            '</div><div class="a1 post"><p>' .
            e($msg) .
            '</p><p><a href="' .
            e(url('/')) .
            '">Back to the front page</a></p></div></div>',
        ['side' => false],
    );
    exit();
}

/** Page numbers. $link makes the address for a number. */
function pager(int $page, int $pages, callable $link): string {
    if ($pages < 2) {
        return '';
    }
    $h =
        '<nav class="pages" aria-label="Pages">' .
        "<span>Page $page of $pages</span>";
    if ($page > 1) {
        $h .=
            '<a href="' .
            e($link($page - 1)) .
            '" aria-label="Previous page">&lt;</a>';
    }
    foreach (range(1, $pages) as $i) {
        if ($i === 1 || $i === $pages || abs($i - $page) < 3) {
            $h .=
                '<a href="' .
                e($link($i)) .
                '"' .
                ($i === $page ? ' aria-current="page"' : '') .
                ">$i</a>";
        } elseif (abs($i - $page) === 3) {
            $h .= '<span>...</span>';
        }
    }
    if ($page < $pages) {
        $h .=
            '<a href="' .
            e($link($page + 1)) .
            '" aria-label="Next page">&gt;</a>';
    }
    return $h . '</nav>';
}

/** Reads lines like "Label | value". */
function pairs(string $text): array {
    /* "Label | value" lines */ $o = [];
    foreach (explode("\n", $text) as $l) {
        if (str_contains($l, '|')) {
            [$a, $b] = array_map('trim', explode('|', $l, 2));
            if ($a !== '' && $b !== '') {
                $o[] = [$a, $b];
            }
        }
    }
    return $o;
}

/** A link someone entered. Anything that is not a normal link becomes "#". */
function safe_link(string $u): string {
    if (preg_match('~^/(?![/\\\\])~', $u)) {
        return url($u);
    }
    return preg_match('~^(https?://|mailto:|#)~i', $u) ? $u : '#';
}

/**
 * Every upload passes here. Takes hidden details out and returns [tmp path,
 * extension, mime, width, height], or an error string.
 */
function check_image(?array $f, int $maxBytes): array|string {
    if (!$f || is_array($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) {
        return 'Choose an image first.';
    }
    if (
        in_array(
            $f['error'],
            [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE],
            true,
        ) ||
        $f['size'] > $maxBytes
    ) {
        return 'That image is too large. The limit is ' .
            round(
                min($maxBytes, ini_bytes('upload_max_filesize')) / 1048576,
                1,
            ) .
            ' MB.';
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        return 'The upload did not finish. Try again.';
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext =
        [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ][$mime] ?? null;
    $size = $ext ? @getimagesize($f['tmp_name']) : false;
    if (!$size) {
        return 'Use a JPG, PNG, GIF or WebP image.';
    }
    if ($size[0] * $size[1] > 40_000_000) {
        return 'That image has too many pixels. Keep it under 40 megapixels.';
    }
    if (clean_image($f['tmp_name']) === null) {
        return 'That image looks damaged. Open it in an image editor, ' .
            'save it again and upload that.';
    }
    return [$f['tmp_name'], $ext, $mime, $size[0], $size[1]];
}

/** A size from php.ini in bytes. */
function ini_bytes(string $k): int {
    $v = trim((string) ini_get($k));
    return (int) $v *
        (['g' => 1 << 30, 'm' => 1 << 20, 'k' => 1024][
            strtolower(substr($v, -1))
        ] ??
            1);
}

<?php
declare(strict_types=1);
/* Core helpers: database, settings, sessions, URLs, dates. */

const IMNS_VERSION = '1.2.0';
define('ROOT', dirname(__DIR__));
define('CONFIG_FILE', ROOT . '/config.php');
define('UPLOADS', ROOT . '/public/uploads');

function config(?string $k = null): mixed {
    static $c = null;
    $c ??= is_file(CONFIG_FILE) ? require CONFIG_FILE : [];
    return $k === null ? $c : ($c[$k] ?? null);
}
function connect(array $c): PDO {
    $dsn = !empty($c['db_socket']) ? "mysql:unix_socket={$c['db_socket']}" : "mysql:host={$c['db_host']};port=" . (int)($c['db_port'] ?? 3306);
    $pdo = new PDO("$dsn;dbname={$c['db_name']};charset=utf8mb4", $c['db_user'], $c['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
    $pdo->exec("SET time_zone='+00:00', sql_mode='STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'");
    return $pdo;
}
function db(): PDO { static $p = null; return $p ??= connect(config()); }
function q(string $sql, array $a = []): PDOStatement { $s = db()->prepare($sql); $s->execute($a); return $s; }
function row(string $sql, array $a = []): ?array { return q($sql, $a)->fetch() ?: null; }
function rows(string $sql, array $a = []): array { return q($sql, $a)->fetchAll(); }
function val(string $sql, array $a = []): mixed { return q($sql, $a)->fetchColumn(); }
function insert(string $t, array $d): int {
    $k = array_keys($d);
    q("INSERT INTO $t (" . implode(',', $k) . ') VALUES (' . implode(',', array_fill(0, count($k), '?')) . ')', array_values($d));
    return (int)db()->lastInsertId();
}
function update(string $t, int $id, array $d): void {
    q("UPDATE $t SET " . implode(',', array_map(fn($k) => "$k=?", array_keys($d))) . ' WHERE id=?', [...array_values($d), $id]);
}

/* ---- Settings ---- */
function setting(string $k): string {
    global $settingsCache;
    $settingsCache ??= array_column(rows('SELECT name, value FROM settings'), 'value', 'name');
    return $settingsCache[$k] ?? setting_defaults()[$k] ?? '';
}
function on(string $k): bool { return setting($k) === '1'; }
function num(string $k, int $min = 0, int $max = 100000): int { return max($min, min($max, (int)setting($k))); }
function save_setting(string $k, string $v): void {
    global $settingsCache;
    q('REPLACE INTO settings (name, value) VALUES (?, ?)', [$k, $v]);
    if ($settingsCache !== null) $settingsCache[$k] = $v;
}

/* ---- Output and URLs ---- */
function e(mixed $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function base(): string {
    static $b = null;
    return $b ??= basename($_SERVER['SCRIPT_NAME'] ?? '') === 'index.php' ? rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') : '';
}
function url(string $p = '/', array $qs = []): string {
    $qs = array_filter($qs, fn($v) => $v !== null && $v !== '');
    return base() . $p . ($qs ? '?' . http_build_query($qs) : '');
}
function full_url(string $p = '/'): string { return rtrim(setting('site_url'), '/') . $p; }
function asset(string $f): string { return url("/assets/$f", ['v' => @filemtime(ROOT . "/public/assets/$f") ?: null]); }
function post_url(array $p): string { return url((($p['type'] ?? 'post') === 'page' ? '/' : '/post/') . $p['slug']); }
function redirect(string $to): never { header('Location: ' . $to, true, 303); exit; }
function get(string $k): string { return is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : ''; }
function post(string $k): string { return is_string($_POST[$k] ?? null) ? trim(str_replace("\r\n", "\n", $_POST[$k])) : ''; }
function post_list(string $k): array { return array_filter((array)($_POST[$k] ?? []), 'is_string'); }
function cut(string $s, int $n): string { return mb_substr($s, 0, $n); }
function slugify(string $s): string {
    $t = function_exists('transliterator_transliterate') ? transliterator_transliterate('Any-Latin; Latin-ASCII', $s) : @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    return trim(substr(preg_replace('/[^a-z0-9]+/', '-', strtolower((string)$t)), 0, 80), '-') ?: 'item';
}
function unique_slug(string $table, string $want, int $id = 0): string {
    $s = $base = slugify($want);
    // Pages live at the top level, so they must not take the name of a built-in address.
    $taken = fn($s) => $table === 'posts' && in_array($s, ['admin', 'assets', 'uploads', 'post', 'posts', 'page', 'category', 'tag', 'widget', 'comment', 'vote', 'index'], true);
    for ($i = 2; $taken($s) || val("SELECT 1 FROM $table WHERE slug=? AND id<>?", [$s, $id]); $i++) $s = "$base-$i";
    return $s;
}

/* ---- Dates: stored in UTC, shown in the site's time zone ---- */
function tz(): DateTimeZone { static $z = null; if (!$z) { try { $z = new DateTimeZone(setting('timezone')); } catch (Exception) { $z = new DateTimeZone('UTC'); } } return $z; }
function now(int $offset = 0): string { return gmdate('Y-m-d H:i:s', time() + $offset); }
function fmt(?string $utc, string $f): string { return $utc ? (new DateTime($utc, new DateTimeZone('UTC')))->setTimezone(tz())->format($f) : ''; }
function when(?string $utc): string { return fmt($utc, setting('date_format') . ', ' . setting('time_format')); }
function day(?string $utc): string { return fmt($utc, setting('date_format')); }
function to_utc(string $local): ?string { try { return $local === '' ? null : (new DateTime($local, tz()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'); } catch (Exception) { return null; } }

/* ---- Session, CSRF, login ---- */
function is_https(): bool { return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'; }
function start_session(): void {
    session_name('imns');
    session_set_cookie_params(['lifetime' => 0, 'path' => base() . '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => is_https()]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(20)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function check_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '-', post('csrf') ?: ($_SERVER['HTTP_X_CSRF'] ?? ''))) fail(419, 'Your session expired. Go back, reload the page and try again.');
}
function flash(string $m, string $kind = 'ok'): void { $_SESSION['flash'][] = [$kind, $m]; }
function ip(): string { return $_SERVER['REMOTE_ADDR'] ?? ''; }
function visitor(string $salt = ''): string { return hash_hmac('sha256', ip() . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '') . '|' . $salt, (string)config('app_key')); }
function ip_key(): string { return hash_hmac('sha256', ip(), (string)config('app_key')); }
function user(): ?array {
    static $u = false;
    if ($u === false) {
        $u = empty($_SESSION['uid']) ? null : row('SELECT * FROM users WHERE id=?', [$_SESSION['uid']]);
        if ($u && !hash_equals($_SESSION['pw'] ?? '', login_print($u))) $u = null;
    }
    return $u;
}
/** Changing the password or two-factor login changes this, which logs out every other session. */
function login_print(array $u): string { return substr(hash('sha256', $u['password'] . $u['totp_secret']), 0, 20); }
function log_in(array $u): void { session_regenerate_id(true); $_SESSION['uid'] = $u['id']; $_SESSION['pw'] = login_print($u); unset($_SESSION['csrf'], $_SESSION['twofa']); }
function owner(): array { static $o = null; return $o ??= row('SELECT * FROM users ORDER BY id LIMIT 1'); }

function fail(int $code, string $msg): never {
    global $path, $method;
    if ($code === 404 && $method === 'GET' && !str_starts_with($path, '/admin')) try_redirect($path);
    http_response_code($code);
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) { header('Content-Type: application/json'); exit(json_encode(['error' => $msg])); }
    $title = $code === 404 ? 'Not found' : 'Message from the board';
    page($title, '<div class="box"><div class="cat">' . e($title) . '</div><div class="a1 post"><p>' . e($msg) . '</p><p><a href="' . e(url('/')) . '">Back to the front page</a></p></div></div>', ['side' => false]);
    exit;
}
function pager(int $page, int $pages, callable $link): string {
    if ($pages < 2) return '';
    $h = "<nav class=\"pages\" aria-label=\"Pages\"><span>Page $page of $pages</span>";
    if ($page > 1) $h .= '<a href="' . e($link($page - 1)) . '" aria-label="Previous page">&lt;</a>';
    foreach (range(1, $pages) as $i) {
        if ($i === 1 || $i === $pages || abs($i - $page) < 3) $h .= '<a href="' . e($link($i)) . '"' . ($i === $page ? ' aria-current="page"' : '') . ">$i</a>";
        elseif (abs($i - $page) === 3) $h .= '<span>...</span>';
    }
    if ($page < $pages) $h .= '<a href="' . e($link($page + 1)) . '" aria-label="Next page">&gt;</a>';
    return $h . '</nav>';
}
function pairs(string $text): array { /* "Label | value" lines */
    $o = [];
    foreach (explode("\n", $text) as $l) if (str_contains($l, '|')) { [$a, $b] = array_map('trim', explode('|', $l, 2)); if ($a !== '' && $b !== '') $o[] = [$a, $b]; }
    return $o;
}
function safe_link(string $u): string {
    if (preg_match('~^/(?![/\\\\])~', $u)) return url($u);
    return preg_match('~^(https?://|mailto:|#)~i', $u) ? $u : '#';
}
/** Validate an uploaded image and return [tmp path, extension, mime, width, height], or an error string. */
function check_image(?array $f, int $maxBytes): array|string {
    if (!$f || is_array($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) return 'Choose an image first.';
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > $maxBytes) return 'That image is too large. The limit is ' . round(min($maxBytes, ini_bytes('upload_max_filesize')) / 1048576, 1) . ' MB.';
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return 'The upload did not finish. Try again.';
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'][$mime] ?? null;
    $size = $ext ? @getimagesize($f['tmp_name']) : false;
    if (!$size) return 'Use a JPG, PNG, GIF or WebP image.';
    if ($size[0] * $size[1] > 40_000_000) return 'That image has too many pixels. Keep it under 40 megapixels.';
    return [$f['tmp_name'], $ext, $mime, $size[0], $size[1]];
}
function ini_bytes(string $k): int { $v = trim((string)ini_get($k)); return (int)$v * (['g' => 1 << 30, 'm' => 1 << 20, 'k' => 1024][strtolower(substr($v, -1))] ?? 1); }

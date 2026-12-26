<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/*
 * Who is logged in. Logins are kept in the database, because PHP deletes idle
 * sessions after a while and a restart clears them.
 * With external login, a proxy such as Caddy with Authelia names the user in
 * the Remote-User header.
 */

/** Who is logged in, or null. */
function user(): ?array {
    global $userCache;
    if ($userCache === null) {
        $userCache = empty($_SESSION['uid'])
            ? false
            : row('SELECT * FROM users WHERE id=?', [$_SESSION['uid']]) ??
                false;
    }
    return $userCache ?: null;
}

/** The first account: the owner of the blog. */
function owner(): array {
    static $o = null;
    return $o ??= row('SELECT * FROM users ORDER BY id LIMIT 1');
}

/**
 * Changing the password or two-factor login changes this, which logs out every
 * other device.
 */
function login_print(array $u): string {
    return substr(hash('sha256', $u['password'] . $u['totp_secret']), 0, 20);
}

/** The login cookie, if it looks like one of ours. */
function login_token(): string {
    $t = $_COOKIE['imns_login'] ?? '';
    return is_string($t) && preg_match('/^[0-9a-f]{64}$/', $t) ? $t : '';
}

/**
 * Seconds a login lasts without a visit. "Until I close the browser" still ends
 * after a day.
 */
function login_life(): int {
    return max(1, (int) setting('login_days')) * 86400;
}

/** Sets the login cookie, or removes it when $t is empty. */
function login_cookie(string $t): void {
    $days = (int) setting('login_days');
    setcookie('imns_login', $t, [
        'expires' => $t === '' ? 1 : ($days ? time() + login_life() : 0),
        'path' => base() . '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => is_https(),
    ]);
    if ($t === '') {
        unset($_COOKIE['imns_login']);
    } else {
        $_COOKIE['imns_login'] = $t;
    }
}

/**
 * The form token follows the login, so a page left open for hours can still be
 * saved.
 */
function use_login(int $uid, string $t): void {
    session_regenerate_id(true);
    $_SESSION['uid'] = $uid;
    $_SESSION['csrf'] = hash_hmac(
        'sha256',
        "csrf|$t",
        (string) config('app_key'),
    );
    unset($_SESSION['twofa']);
    $GLOBALS['userCache'] = null;
}

/**
 * Starts a login on this device. The database keeps only a hash of the token.
 */
function log_in(array $u): void {
    q('DELETE FROM logins WHERE token=? OR seen_at<?', [
        hash('sha256', login_token()),
        now(-login_life()),
    ]);
    $t = bin2hex(random_bytes(32));
    insert('logins', [
        'token' => hash('sha256', $t),
        'user_id' => $u['id'],
        'print' => login_print($u),
        'seen_at' => now(),
    ]);
    login_cookie($t);
    use_login((int) $u['id'], $t);
}

/** Ends the login on this device. */
function log_out(): void {
    if (login_token() !== '') {
        q('DELETE FROM logins WHERE token=?', [hash('sha256', login_token())]);
    }
    if (isset($_COOKIE['imns_login'])) {
        login_cookie('');
    }
    $_SESSION = [];
    session_regenerate_id(true);
    $GLOBALS['userCache'] = null;
}

/** Runs on every request, right after the session starts. */
function resume_login(): void {
    $t = login_token();
    $r =
        $t === ''
            ? null
            : row(
                'SELECT l.print, l.seen_at, u.id, u.password, ' .
                    'u.totp_secret FROM logins l JOIN users u ON ' .
                    'u.id=l.user_id WHERE l.token=? AND l.seen_at>?',
                [hash('sha256', $t), now(-login_life())],
            );
    if (!$r || !hash_equals($r['print'], login_print($r))) {
        if (isset($_COOKIE['imns_login']) || !empty($_SESSION['uid'])) {
            log_out();
        }
        return;
    }
    if ((int) ($_SESSION['uid'] ?? 0) !== (int) $r['id']) {
        use_login((int) $r['id'], $t);
    }
    if ($r['seen_at'] < now(-3600)) {
        q('UPDATE logins SET seen_at=? WHERE token=?', [
            now(),
            hash('sha256', $t),
        ]);
        login_cookie($t);
    }
}

/* ---- External login ---- */
/**
 * The user the proxy vouches for. Only true under /admin: elsewhere a visitor
 * can send this header themselves.
 */
function proxy_user(): string {
    $u = $_SERVER['HTTP_REMOTE_USER'] ?? '';
    return is_string($u) ? trim($u) : '';
}

/** 'auth' => 'internal' in config.php always brings the IMNS login back. */
function external_auth(): bool {
    return config('auth') !== 'internal' && setting('auth_mode') === 'external';
}

/**
 * Checked on every control panel request, so logging out of the proxy closes
 * the panel too.
 */
function external_login(): void {
    $want = setting('auth_user');
    if ($want === '' || !hash_equals($want, proxy_user())) {
        error_log('IMNS: external login refused from ' . ip());
        log_out();
        fail(
            403,
            proxy_user() === ''
                ? 'This control panel uses external login, but the proxy ' .
                    'did not say who you are. Check the proxy, or add ' .
                    "'auth' => 'internal' to config.php to use the IMNS " .
                    'login.'
                : 'You are logged in to the proxy as a user who cannot ' .
                    'open this control panel.',
        );
    }
    if (!user()) {
        log_in(owner());
        mail_new_login();
    }
}

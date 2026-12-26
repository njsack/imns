<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/* Time-based one-time codes (RFC 6238) and recovery codes. */

/** The way authenticator apps want the secret written. */
function base32(string $bin): string {
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    $o = '';
    foreach (str_split($bin) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    foreach (str_split($bits, 5) as $b) {
        $o .= $a[bindec(str_pad($b, 5, '0'))];
    }
    return $o;
}

/** The 6-digit code for a 30-second step. */
function totp_at(string $secret, int $step): string {
    $h = hash_hmac('sha1', pack('J', $step), $secret, true);
    $o = ord($h[19]) & 15;
    return str_pad(
        (string) ((unpack('N', substr($h, $o, 4))[1] & 0x7fffffff) % 1000000),
        6,
        '0',
        STR_PAD_LEFT,
    );
}

/**
 * The time step a code belongs to, allowing 30 seconds of clock drift each way,
 * or 0.
 */
function totp_step(string $secret, string $code): int {
    $found = 0;
    $now = intdiv(time(), 30);
    foreach ([$now - 1, $now, $now + 1] as $s) {
        if (hash_equals(totp_at($secret, $s), $code)) {
            $found = $s;
        }
    }
    return $found;
}
/*
 * The secret is stored encrypted with app_key, so a leaked database dump does
 * not give it away.
 */
function seal(string $s): string {
    $iv = random_bytes(12);
    $c = openssl_encrypt(
        $s,
        'aes-256-gcm',
        hash('sha256', 'totp|' . config('app_key'), true),
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
    );
    return base64_encode($iv . $tag . $c);
}

/** Reads what seal() made. Empty when the app_key is another one. */
function unseal(string $s): string {
    $b = (string) base64_decode($s);
    return strlen($b) < 29
        ? ''
        : (string) openssl_decrypt(
            substr($b, 28),
            'aes-256-gcm',
            hash('sha256', 'totp|' . config('app_key'), true),
            OPENSSL_RAW_DATA,
            substr($b, 0, 12),
            substr($b, 12, 16),
        );
}

/** Check a 6-digit code or a recovery code. Each one works a single time. */
function second_factor_ok(array $u, string $in): bool {
    $in = strtolower(preg_replace('/[\s-]+/', '', $in));
    if (preg_match('/^\d{6}$/', $in)) {
        $sec = unseal($u['totp_secret']);
        $s = $sec === '' ? 0 : totp_step($sec, $in);
        return $s &&
            q('UPDATE users SET totp_last=? WHERE id=? AND totp_last<?', [
                $s,
                $u['id'],
                $s,
            ])->rowCount() === 1;
    }
    $left = $keep = json_decode($u['recovery_codes'], true) ?: [];
    $h = recovery_hash($in);
    foreach ($left as $i => $x) {
        if (hash_equals($x, $h)) {
            unset($keep[$i]);
        }
    }
    if (count($keep) === count($left)) {
        return false;
    }
    return q(
        'UPDATE users SET recovery_codes=? WHERE id=? AND recovery_codes=?',
        [json_encode(array_values($keep)), $u['id'], $u['recovery_codes']],
    )->rowCount() === 1;
}

/** Recovery codes are stored like this, never as they are. */
function recovery_hash(string $c): string {
    return hash_hmac('sha256', $c, (string) config('app_key'));
}

/** Makes ten new codes and forgets the old ones. They can be shown only now. */
function new_recovery_codes(int $uid): array {
    $codes = [];
    $abc = 'abcdefghjkmnpqrstuvwxyz23456789';
    for ($i = 0; $i < 10; $i++) {
        $c = '';
        for ($k = 0; $k < 10; $k++) {
            $c .= $abc[random_int(0, strlen($abc) - 1)];
        }
        $codes[] = $c;
    }
    update('users', $uid, [
        'recovery_codes' => json_encode(array_map('recovery_hash', $codes)),
    ]);
    return array_map(fn($c) => substr($c, 0, 5) . '-' . substr($c, 5), $codes);
}

/** Turns two-factor login on or off, and makes new recovery codes. */
function security_page(bool $w): void {
    $u = user();
    $on = $u['totp_secret'] !== '';
    $err = [];
    $id = (int) $u['id'];
    if ($w) {
        $do = post('do');
        $pw = password_verify((string) ($_POST['pass'] ?? ''), $u['password']);
        if (
            (int) val(
                'SELECT COUNT(*) FROM login_attempts WHERE visitor=? ' .
                    'AND tried_at>?',
                [twofa_key($id), now(-900)],
            ) >= 10
        ) {
            $err[] = 'Too many wrong tries. Wait 15 minutes and try again.';
        } elseif (!$pw) {
            insert('login_attempts', [
                'visitor' => twofa_key($id),
                'tried_at' => now(),
            ]);
            $err[] = 'That is not your current password.';
        } elseif ($do === 'on' && !$on) {
            $sec = (string) base64_decode($_SESSION['totp_new'] ?? '');
            $s =
                $sec === ''
                    ? 0
                    : totp_step($sec, preg_replace('/\s+/', '', post('code')));
            if (!$s) {
                $err[] =
                    'That code did not match. Check that your phone ' .
                    'and this server agree on the time, then enter a ' .
                    'fresh code. Server time: ' .
                    fmt(now(), 'H:i:s') .
                    '.';
            } else {
                update('users', $id, [
                    'totp_secret' => seal($sec),
                    'totp_last' => $s,
                ]);
                unset($_SESSION['totp_new']);
                $_SESSION['codes'] = new_recovery_codes($id);
                log_in(row('SELECT * FROM users WHERE id=?', [$id]));
                mail_security('Two-factor login was turned on.');
                flash(
                    'Two-factor login is on. Other devices have been ' .
                        'logged out.',
                );
                redirect(url('/admin/security'));
            }
        } elseif ($on && !second_factor_ok($u, post('code'))) {
            insert('login_attempts', [
                'visitor' => twofa_key($id),
                'tried_at' => now(),
            ]);
            $err[] =
                'That code did not match, or it was already used. Wait ' .
                'for the next one.';
        } elseif ($on && $do === 'codes') {
            $_SESSION['codes'] = new_recovery_codes($id);
            mail_security('New recovery codes were made.');
            flash('New recovery codes made. The old ones no longer work.');
            redirect(url('/admin/security'));
        } elseif ($on && $do === 'off') {
            update('users', $id, [
                'totp_secret' => '',
                'totp_last' => 0,
                'recovery_codes' => '',
            ]);
            log_in(row('SELECT * FROM users WHERE id=?', [$id]));
            mail_security('Two-factor login was turned off.');
            flash('Two-factor login is off.', 'warn');
            redirect(url('/admin/security'));
        }
    }
    $pass = field(
        'pass',
        'Current password',
        '<input id="f_pass" type="password" name="pass" ' .
            'autocomplete="current-password" required>',
    );
    $code = fn($help) => field(
        'code',
        'Code',
        text_in(
            'code',
            '',
            'maxlength="20" autocomplete="one-time-code" ' .
                'autocapitalize="off" spellcheck="false" required',
        ),
        $help,
    );
    $h = '';
    if ($codes = $_SESSION['codes'] ?? null) {
        unset($_SESSION['codes']);
        $h .= box(
            'Your recovery codes',
            '<div class="a1"><p>Save these somewhere safe, such as a ' .
                'password manager. Each one logs you in once if you lose ' .
                'your phone. <b>They are shown only this one time.</b></p>' .
                '<pre class="codes" id="codes">' .
                implode("\n", $codes) .
                '</pre><p><button type="button" class="btn" ' .
                'data-copytext="codes">Copy codes</button></p></div>',
            '',
            true,
        );
    }
    if ($on) {
        $n = count(json_decode(user_fresh($id)['recovery_codes'], true) ?: []);
        $h .= form(
            'Two-factor login',
            '<div class="a1"><p><b>On.</b> Logging in needs your ' .
                'password and a code from your authenticator app. You have ' .
                $n .
                ' recovery code' .
                ($n === 1 ? '' : 's') .
                ' left.</p></div>' .
                $pass .
                $code('From your app, or a recovery code.') .
                '<input type="hidden" name="do" value="codes">',
            'Make new recovery codes',
            '<span class="sp"></span><button class="btn red" name="do" ' .
                'value="off" data-sure="Turn off two-factor login? Only ' .
                'your password will protect the panel.">Turn off</button>',
        );
    } else {
        $_SESSION['totp_new'] ??= base64_encode(random_bytes(20));
        $s = base32(base64_decode($_SESSION['totp_new']));
        $site = str_replace(':', '', setting('site_name'));
        $uri =
            'otpauth://totp/' .
            rawurlencode($site) .
            ':' .
            rawurlencode($u['username']) .
            "?secret=$s&issuer=" .
            rawurlencode($site);
        $h .= form(
            'Turn on two-factor login',
            '<div class="a2">After this, logging in needs your ' .
                'password and a 6-digit code from an app such as Aegis, ' .
                '2FAS, Google Authenticator or your password manager.</div>' .
                '<div class="a1 qrrow"><div class="qr" data-qr="' .
                e($uri) .
                '" role="img" aria-label="QR code for your ' .
                'authenticator app"></div><div><p><b>1. Scan this with ' .
                'your app.</b></p><p>On this device already? <a href="' .
                e($uri) .
                '">Open in an app</a>, or type this key:</p><p><code ' .
                'class="key">' .
                trim(chunk_split($s, 4, ' ')) .
                '</code></p><p><b>2. Enter the code it shows</b> along ' .
                'with your password below.</p></div></div>' .
                $code('Six digits.') .
                $pass .
                '<input type="hidden" name="do" value="on">',
            'Turn on',
        );
    }
    cp('Two-factor login', errors($err) . $h, [
        'js' => ['qrcode.js', 'admin.js'],
    ]);
}

/** The account as it is in the database right now. */
function user_fresh(int $id): array {
    return row('SELECT * FROM users WHERE id=?', [$id]);
}

/** Counts wrong codes per account, whatever address they come from. */
function twofa_key(int $uid): string {
    return hash_hmac('sha256', "2fa|$uid", (string) config('app_key'));
}

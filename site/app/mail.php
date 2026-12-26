<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/*
 * All email: sending through a provider or directly, the queue, and every
 * message the blog sends.
 * Messages are queued, then sent after the page has gone out, so a slow mail
 * server never keeps a reader waiting.
 */

/** Is email set up? */
function mail_ready(): bool {
    return setting('mail_from') !== '' &&
        (setting('mail_mode') === 'internal' ||
            (setting('mail_mode') === 'smtp' && setting('smtp_host') !== ''));
}

/**
 * Known mail providers: name, server, port, encryption, username when it is the
 * same for everyone, and where to find the rest.
 */
function mail_providers(): array {
    $o = fn(
        string $n,
        string $h,
        string $hint,
        string $u = '',
        int $p = 587,
        string $s = 'starttls',
    ) => [
        'name' => $n,
        'host' => $h,
        'port' => (string) $p,
        'secure' => $s,
        'user' => $u,
        'hint' => $hint,
    ];
    return [
        'custom' => $o(
            'Other, or your own server',
            '',
            'Fill in the details your mail provider gives you.',
        ),
        'sendgrid' => $o(
            'SendGrid',
            'smtp.sendgrid.net',
            'The username is the word apikey for everyone. The ' .
                'password is an API key that may send mail. For an EU ' .
                'subuser, change the server to smtp.eu.sendgrid.net.',
            'apikey',
        ),
        'mailgun' => $o(
            'Mailgun',
            'smtp.mailgun.org',
            'Use the SMTP username and password of your sending ' .
                'domain, such as postmaster@mg.example.com. They are not ' .
                'your login or an API key. Pick the EU entry if your ' .
                'domain is in the EU region.',
        ),
        'mailgun_eu' => $o(
            'Mailgun (EU region)',
            'smtp.eu.mailgun.org',
            'Use the SMTP username and password of your sending ' .
                'domain, such as postmaster@mg.example.com. They are not ' .
                'your login or an API key.',
        ),
        'ses' => $o(
            'Amazon SES',
            'email-smtp.us-east-1.amazonaws.com',
            'Change us-east-1 in the server name to your own region. ' .
                'Create SMTP credentials in the SES console; normal AWS ' .
                'access keys do not work.',
        ),
        'brevo' => $o(
            'Brevo',
            'smtp-relay.brevo.com',
            'The username is the login shown under SMTP & API in your ' .
                'Brevo settings. The password is an SMTP key, not an API ' .
                'key.',
        ),
        'postmark' => $o(
            'Postmark',
            'smtp.postmarkapp.com',
            'Create an SMTP token: its access key is the username and ' .
                'its secret key the password. SMTP has to be turned on for ' .
                'the server in Postmark.',
        ),
        'mailjet' => $o(
            'Mailjet',
            'in-v3.mailjet.com',
            'The username is your API key and the password is your secret key.',
        ),
        'resend' => $o(
            'Resend',
            'smtp.resend.com',
            'The username is the word resend for everyone. The ' .
                'password is an API key.',
            'resend',
        ),
        'smtp2go' => $o(
            'SMTP2GO',
            'mail.smtp2go.com',
            'Use a username and password from Sending > SMTP Users. If ' .
                'port 587 is blocked, try 2525.',
        ),
        'gmail' => $o(
            'Gmail',
            'smtp.gmail.com',
            'The username is your full Gmail address. The password is ' .
                'an app password, which needs 2-Step Verification on your ' .
                'Google account.',
        ),
        'fastmail' => $o(
            'Fastmail',
            'smtp.fastmail.com',
            'The username is your full Fastmail address. The password ' .
                'is an app password from Privacy & Security.',
            '',
            465,
            'tls',
        ),
        'proton' => $o(
            'Proton Mail',
            'smtp.protonmail.ch',
            'Needs a paid plan and an address on your own domain. That ' .
                'address is the username, and the password is an SMTP ' .
                'token made for it.',
        ),
    ];
}

/* ---- Sending ---- */
/**
 * Send one message now. Throws RuntimeException with a reason that can be shown
 * to the owner.
 */
function mail_send(
    string $to,
    string $subject,
    string $body,
    string $stopUrl = '',
): void {
    $from = setting('mail_from');
    if (!mail_ready()) {
        throw new RuntimeException(
            'Pick how email is sent and fill in the "Send from" address first.',
        );
    }
    foreach ([$to, $from] as $a) {
        if (!filter_var($a, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException("$a is not a valid email address.");
        }
    }
    if (setting('mail_mode') === 'smtp') {
        smtp_talk(
            [
                'host' => setting('smtp_host'),
                'addr' => setting('smtp_host'),
                'port' => num('smtp_port', 1, 65535),
                'secure' => setting('smtp_secure'),
                'user' => setting('smtp_user'),
            ],
            $to,
            $from,
            $subject,
            $body,
            $stopUrl,
        );
        return;
    }
    // Internal: straight to the mail server of whoever gets it. Try the next
    // one only while nothing was handed over yet.
    $last = null;
    foreach (
        mail_hosts(substr((string) strrchr($to, '@'), 1))
        as [$host, $addr, $port]
    ) {
        foreach (['maybe', 'none'] as $sec) {
            try {
                smtp_talk(
                    [
                        'host' => $host,
                        'addr' => $addr,
                        'port' => $port,
                        'secure' => $sec,
                        'user' => '',
                    ],
                    $to,
                    $from,
                    $subject,
                    $body,
                    $stopUrl,
                );
                return;
            } catch (RuntimeException $x) {
                $last = $x;
                if (
                    !preg_match(
                        '/^(Could not connect|Encryption|The mail ' .
                            'server stopped|The connection)/',
                        $x->getMessage(),
                    ) ||
                    str_contains($x->getMessage(), 'to the message')
                ) {
                    throw $x;
                }
                // only broken encryption is worth a second try at the same
                // server
                if (!str_starts_with($x->getMessage(), 'Encryption')) {
                    break;
                }
            }
        }
    }
    throw $last ??
        new RuntimeException('No mail server was found for that address.');
}

/**
 * The servers that take mail for a domain, best first: [name, address, port].
 * Private addresses are left out, because readers choose the domain.
 */
function mail_hosts(string $domain): array {
    // a stand-in for testing
    if (config('mail_direct')) {
        [$h, $p] = explode(':', (string) config('mail_direct'));
        return [[$h, $h, (int) $p]];
    }
    $mx = @dns_get_record("$domain.", DNS_MX);
    if ($mx === false) {
        throw new RuntimeException(
            "Could not look up the mail server for $domain. Try again later.",
        );
    }
    usort($mx, fn($a, $b) => $a['pri'] <=> $b['pri']);
    $names = array_column($mx, 'target') ?: [$domain];
    $o = [];
    if (array_filter($names, fn($n) => trim($n, '.') !== '') === []) {
        throw new RuntimeException("$domain does not accept email.");
    }
    foreach (array_slice($names, 0, 3) as $n) {
        foreach (
            array_slice(@gethostbynamel(rtrim($n, '.') . '.') ?: [], 0, 1)
            as $ip
        ) {
            if (
                filter_var(
                    $ip,
                    FILTER_VALIDATE_IP,
                    FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE,
                )
            ) {
                $o[] = [rtrim($n, '.'), $ip, 25];
            }
        }
    }
    return $o ?:
        throw new RuntimeException("No mail server was found for $domain.");
}

/**
 * One SMTP conversation. secure: tls, starttls, none, or maybe (encrypt if
 * offered, as mail servers do among themselves; their certificates often do not
 * match).
 */
function smtp_talk(
    array $c,
    string $to,
    string $from,
    string $subject,
    string $body,
    string $stopUrl,
): void {
    ['host' => $host, 'port' => $port, 'secure' => $sec, 'user' => $user] = $c;
    $strict = $sec !== 'maybe';
    $direct = setting('mail_mode') === 'internal';
    if ($user !== '' && $sec === 'none') {
        throw new RuntimeException(
            'A username needs an encrypted connection, or the password ' .
                'would be sent in the open.',
        );
    }
    $ctx = stream_context_create([
        'ssl' => [
            'verify_peer' => $strict,
            'verify_peer_name' => $strict,
            'peer_name' => $host,
            'SNI_enabled' => true,
        ],
    ]);
    // keeps PHP's own reason for a failed connection
    $why = '';
    set_error_handler(function (int $n, string $m) use (&$why): bool {
        $why = $m;
        return true;
    });
    $s = false;
    try {
        $s = stream_socket_client(
            ($sec === 'tls' ? 'tls' : 'tcp') . "://{$c['addr']}:$port",
            $no,
            $msg,
            $direct ? 6 : 8,
            STREAM_CLIENT_CONNECT,
            $ctx,
        );
        if (!$s) {
            throw new RuntimeException(
                "Could not connect to $host on port $port. " .
                    ($direct
                        ? 'Many home and cloud connections block ' .
                            'outgoing port 25. Ask your provider to open ' .
                            'it, or switch to external sending.'
                        : smtp_hint($msg . ' ' . $why, $sec)),
            );
        }
        stream_set_timeout($s, 10);
        $say = function (?string $line, int $want, string $step) use (
            $s,
        ): string {
            if ($line !== null) {
                for ($d = "$line\r\n"; $d !== ''; $d = substr($d, $w)) {
                    if (!($w = fwrite($s, $d))) {
                        throw new RuntimeException(
                            "The connection dropped $step.",
                        );
                    }
                }
            }
            $all = '';
            do {
                $r = fgets($s, 2048);
                if ($r === false) {
                    throw new RuntimeException(
                        "The mail server stopped answering $step.",
                    );
                }
                $all .= $r;
                if (strlen($all) > 65536) {
                    throw new RuntimeException(
                        'The mail server sent an answer that makes no sense.',
                    );
                }
            } while (($r[3] ?? '') === '-');
            if ((int) $r !== $want && !($want === 250 && (int) $r === 251)) {
                throw new RuntimeException(
                    "The mail server said no $step: " .
                        cut(
                            trim(
                                (string) preg_replace(
                                    '/[^\x20-\x7e]+/',
                                    ' ',
                                    $all,
                                ),
                            ),
                            300,
                        ),
                );
            }
            return $all;
        };
        $me = preg_match('~^https?://([a-z0-9.-]+)~i', setting('site_url'), $m)
            ? $m[1]
            : 'localhost';
        $say(null, 220, 'when connecting');
        $can = $say("EHLO $me", 250, 'when connecting');
        $offers = (bool) preg_match('/^250[ -]STARTTLS\b/mi', $can);
        if ($sec === 'starttls' || ($sec === 'maybe' && $offers)) {
            if (!$offers) {
                throw new RuntimeException(
                    'This server does not offer STARTTLS on this port. ' .
                        'Try "TLS from the start" with port 465.',
                );
            }
            $say('STARTTLS', 220, 'when starting encryption');
            if (
                stream_socket_enable_crypto(
                    $s,
                    true,
                    STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT |
                        STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
                ) !== true
            ) {
                throw new RuntimeException(
                    'Encryption could not be started. ' . smtp_hint($why, $sec),
                );
            }
            $can = $say("EHLO $me", 250, 'after starting encryption');
        }
        if ($user !== '') {
            $pass = unseal(setting('smtp_pass'));
            $ways = preg_match('/^250[ -]AUTH[ =](.*)$/mi', $can, $m)
                ? strtoupper($m[1])
                : '';
            if ($pass === '') {
                throw new RuntimeException(
                    'Enter the password for the mail server.',
                );
            }
            if (preg_match('/\bPLAIN\b/', $ways)) {
                $say(
                    'AUTH PLAIN ' . base64_encode("\0$user\0$pass"),
                    235,
                    'to the username and password',
                );
            } elseif (preg_match('/\bLOGIN\b/', $ways)) {
                $say('AUTH LOGIN', 334, 'to logging in');
                $say(base64_encode($user), 334, 'to the username');
                $say(base64_encode($pass), 235, 'to the username and password');
            } else {
                throw new RuntimeException(
                    'This server does not accept a username and ' .
                        'password in a way IMNS knows.',
                );
            }
        }
        $say("MAIL FROM:<$from>", 250, 'to the "Send from" address');
        $say("RCPT TO:<$to>", 250, "to sending to $to");
        $say('DATA', 354, 'to the message');
        $say(
            mail_text($to, $from, $subject, $body, $stopUrl, $me) . "\r\n.",
            250,
            'to the message',
        );
        @fwrite($s, "QUIT\r\n");
    } finally {
        restore_error_handler();
        if (is_resource($s)) {
            fclose($s);
        }
    }
}

/** What to check when a mail server cannot be reached. */
function smtp_hint(string $why, string $sec): string {
    if (
        stripos($why, 'certificate') !== false ||
        stripos($why, 'did not match') !== false
    ) {
        return 'Its certificate could not be verified. Use the exact server ' .
            'name your mail provider gives you.';
    }
    if (
        stripos($why, 'getaddrinfo') !== false ||
        stripos($why, 'name or service') !== false
    ) {
        return 'That server name does not exist. Check the spelling.';
    }
    if (stripos($why, 'refused') !== false) {
        return 'Nothing answers there. Check the port.';
    }
    if (stripos($why, 'timed out') !== false) {
        return 'It took too long. Your host or provider may block outgoing ' .
            'mail on this port.';
    }
    return $sec === 'tls'
        ? 'Check the server name, the port (usually 465) and the encryption.'
        : 'Check the server name, the port (usually 587) and the encryption.';
}

/**
 * The whole message. The body is base64, so no line in it can be mistaken for
 * an SMTP command.
 */
function mail_text(
    string $to,
    string $from,
    string $subject,
    string $body,
    string $stopUrl,
    string $me,
): string {
    $w = function (string $s): string {
        // RFC 2047, cut between characters
        $s = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $s));
        if (
            preg_match('/^[\x20-\x7e]{0,60}$/', $s) &&
            !str_contains($s, '=?')
        ) {
            return $s;
        }
        return implode(
            "\r\n ",
            array_map(
                fn($p) => '=?UTF-8?B?' . base64_encode($p) . '?=',
                mb_str_split($s, 10),
            ),
        );
    };
    $name = $w(setting('site_name'));
    if (!str_starts_with($name, '=?')) {
        $name = '"' . addcslashes($name, '"\\') . '"';
    }
    $h = [
        'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
        "From: $name <$from>",
        "To: <$to>",
        'Subject: ' . $w($subject),
        'Message-ID: <' . bin2hex(random_bytes(16)) . "@$me>",
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=utf-8',
        'Content-Transfer-Encoding: base64',
        'Auto-Submitted: auto-generated',
    ];
    if ($stopUrl !== '') {
        $h[] = "List-Unsubscribe: <$stopUrl>";
    }
    return implode("\r\n", $h) .
        "\r\n\r\n" .
        rtrim(
            chunk_split(
                base64_encode(
                    str_replace("\n", "\r\n", str_replace("\r\n", "\n", $body)),
                ),
            ),
        );
}

/* ---- Queue ---- */
/**
 * $kind groups messages so some can be limited. $stopUrl is the reader's link
 * to stop them.
 */
function mail_queue(
    string $kind,
    string $to,
    string $subject,
    string $body,
    string $stopUrl = '',
): void {
    if (!mail_ready() || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return;
    }
    insert('mails', [
        'kind' => $kind,
        'recipient' => $to,
        'subject' => cut($subject, 250),
        'body' => $body,
        'stop_url' => $stopUrl,
        'status' => 'queued',
        'next_at' => now(),
        'created_at' => now(),
    ]);
    mail_later();
}

/** Empties the queue after this page has gone out. */
function mail_later(): void {
    static $set = false;
    if (!$set) {
        $set = true;
        register_shutdown_function('mail_run');
    }
}

/** On every page view: is a message waiting for another try? */
function mail_check(): void {
    if (
        mail_ready() &&
        val(
            "SELECT 1 FROM mails WHERE status='queued' AND next_at<=? LIMIT 1",
            [now()],
        )
    ) {
        mail_later();
    }
}

/**
 * Sends what is waiting, one request at a time. A failed message is tried again
 * after 5 minutes, 1 hour and 6 hours.
 */
function mail_run(): void {
    try {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        // another request is already sending
        if (!val("SELECT GET_LOCK('imns_mail', 0)")) {
            return;
        }
        $end = time() + 40;
        while (
            time() < $end &&
            ($m = row(
                "SELECT * FROM mails WHERE status='queued' AND " .
                    'next_at<=? ORDER BY id LIMIT 1',
                [now()],
            ))
        ) {
            $id = (int) $m['id'];
            $n = (int) $m['tries'] + 1;
            $wait = [1 => 300, 2 => 3600, 3 => 21600][$n] ?? 0;
            // Counted before sending: if the server dies halfway, the message
            // waits instead of going out over and over.
            update('mails', $id, [
                'tries' => $n,
                'next_at' => now($wait ?: 86400),
            ]);
            try {
                mail_send(
                    $m['recipient'],
                    $m['subject'],
                    $m['body'],
                    $m['stop_url'],
                );
                update('mails', $id, [
                    'status' => 'sent',
                    'error' => '',
                    'body' => '',
                    'stop_url' => '',
                    'sent_at' => now(),
                ]);
            } catch (RuntimeException $x) {
                error_log('IMNS: email not sent: ' . $x->getMessage());
                update('mails', $id, [
                    'status' => $wait ? 'queued' : 'failed',
                    'error' => cut($x->getMessage(), 500),
                ]);
                // the server is down, so the rest can wait too
                if (
                    setting('mail_mode') === 'smtp' &&
                    preg_match(
                        '/^(Could not connect|Encryption|The mail ' .
                            'server stopped|The connection)/',
                        $x->getMessage(),
                    )
                ) {
                    break;
                }
            }
        }
        q('DELETE FROM mails WHERE created_at<?', [now(-14 * 86400)]);
        q('DELETE FROM follows WHERE confirmed=0 AND created_at<?', [
            now(-30 * 86400),
        ]);
        q("SELECT RELEASE_LOCK('imns_mail')")->fetchAll();
    } catch (Throwable $x) {
        error_log('IMNS: email queue: ' . $x);
    }
}

/* ---- Messages to the owner ---- */
/** A message to the owner. */
function mail_owner(string $kind, string $subject, string $body): void {
    mail_queue(
        $kind,
        setting('admin_email'),
        '[' . setting('site_name') . "] $subject",
        $body,
    );
}

/** When, from where and with which browser, for messages about logins. */
function mail_where(): string {
    return "\n\nWhen: " .
        when(now()) .
        "\nAddress: " .
        ip() .
        "\nBrowser: " .
        cut(
            (string) preg_replace(
                '/[^\x20-\x7e]/',
                '',
                $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
            ),
            200,
        );
}

/** Tells the owner about a new login. */
function mail_new_login(): void {
    if (on('notify_login')) {
        mail_owner(
            'login',
            'New login',
            'Someone logged in to the control panel. If this was not ' .
                'you, change your password now.' .
                mail_where(),
        );
    }
}

/**
 * $what is a whole sentence. Goes to $to as well when the notification address
 * itself was changed.
 */
function mail_security(string $what, string $to = ''): void {
    if (!on('notify_security')) {
        return;
    }
    $b =
        "$what\n\nIf this was not you, log in and check your settings: " .
        full_url('/admin') .
        mail_where();
    mail_owner('security', 'Security notice', $b);
    if ($to !== '' && $to !== setting('admin_email')) {
        mail_queue(
            'security',
            $to,
            '[' . setting('site_name') . '] Security notice',
            $b,
        );
    }
}

/**
 * The last notice before email changes: sent right away, with the settings that
 * still work.
 */
function mail_last(string $what): void {
    if (
        !on('notify_security') ||
        !mail_ready() ||
        setting('admin_email') === ''
    ) {
        return;
    }
    $s = '[' . setting('site_name') . '] Security notice';
    $to = setting('admin_email');
    $err = '';
    try {
        mail_send(
            $to,
            $s,
            "$what\n\nIf this was not you, log in and check your settings: " .
                full_url('/admin') .
                mail_where(),
        );
    } catch (RuntimeException $x) {
        $err = cut($x->getMessage(), 500);
    }
    insert('mails', [
        'kind' => 'security',
        'recipient' => $to,
        'subject' => cut($s, 250),
        'body' => '',
        'status' => $err === '' ? 'sent' : 'failed',
        'tries' => 1,
        'error' => $err,
        'next_at' => now(),
        'created_at' => now(),
        'sent_at' => $err === '' ? now() : null,
    ]);
}

/** At most one an hour, so someone guessing passwords cannot fill the inbox. */
function mail_lockout(): void {
    if (
        on('notify_security') &&
        !val(
            "SELECT 1 FROM mails WHERE kind='lockout' AND created_at>? LIMIT 1",
            [now(-3600)],
        )
    ) {
        mail_owner(
            'lockout',
            'Too many failed logins',
            'Someone entered the wrong login details too many times ' .
                'and is locked out for 15 minutes. You get at most one of ' .
                'these an hour.' .
                mail_where(),
        );
    }
}

/** Tells the owner about a comment, as chosen under Email. Never about spam. */
function mail_new_comment(array $c, array $p): void {
    $want = setting('notify');
    if (
        $c['user_id'] ||
        $c['status'] === 'spam' ||
        !($want === '1' || ($want === 'pending' && $c['status'] === 'pending'))
    ) {
        return;
    }
    $held = $c['status'] === 'pending';
    mail_owner(
        'comment',
        ($held ? 'Comment waiting: ' : 'New comment: ') . $p['title'],
        "{$c['author']} wrote" .
            ($held ? ', and it is waiting for your approval' : '') .
            ":\n\n{$c['body']}\n\n" .
            ($held ? 'Review it: ' : 'Edit or remove it: ') .
            full_url("/admin/comments/{$c['id']}") .
            ($held
                ? ''
                : "\nSee it on the blog: " .
                    full_url(
                        ($p['type'] === 'page' ? '/' : '/post/') . $p['slug'],
                    ) .
                    "#c{$c['id']}"),
    );
}

/* ---- Following a post ---- */
/** Can readers ask for an email about replies? */
function follow_on(): bool {
    return on('follow_on') && mail_ready();
}

/** Proves that a link in an email is ours. */
function follow_key(array $f): string {
    return hash_hmac(
        'sha256',
        "follow|{$f['id']}|{$f['email']}",
        (string) config('app_key'),
    );
}

/** The reader's own link to confirm or stop. */
function follow_url(array $f): string {
    return full_url("/follow?id={$f['id']}&key=" . follow_key($f));
}

/**
 * Remembers the wish. The confirmation goes out once the comment is approved,
 * so spam never triggers one.
 * Asking again after a day sends a new one, in case the first got lost.
 */
function follow_ask(int $post, string $email): void {
    q(
        'INSERT INTO follows (post_id, email, confirmed, asked, ' .
            'created_at) VALUES (?,?,0,0,?) ON DUPLICATE KEY UPDATE ' .
            'asked=IF(confirmed=0 AND created_at<?, 0, asked), ' .
            'created_at=IF(confirmed=0 AND created_at<?, ?, created_at)',
        [$post, mb_strtolower($email), now(), now(-86400), now(-86400), now()],
    );
}

/**
 * Call after comments may have been approved. Each comment is announced a
 * single time.
 */
function comments_approved(array $ids): void {
    foreach (array_map('intval', $ids) as $id) {
        if (
            q(
                'UPDATE comments SET announced=1 WHERE id=? AND ' .
                    "announced=0 AND status='approved'",
                [$id],
            )->rowCount() !== 1 ||
            !follow_on()
        ) {
            continue;
        }
        $c = row(
            'SELECT c.*, p.title, p.slug, p.type FROM comments c JOIN ' .
                'posts p ON p.id=c.post_id WHERE c.id=? AND ' .
                "p.comment_mode<>'hidden' AND " .
                live('p', ''),
            [$id],
        );
        if (!$c || !on('comments_show')) {
            continue;
        }
        $url = full_url(($c['type'] === 'page' ? '/' : '/post/') . $c['slug']);
        $site = setting('site_name');
        $f =
            $c['email'] === ''
                ? null
                : row(
                    'SELECT * FROM follows WHERE post_id=? AND email=? ' .
                        'AND confirmed=0 AND asked=0',
                    [$c['post_id'], mb_strtolower($c['email'])],
                );
        if ($f) {
            update('follows', (int) $f['id'], ['asked' => 1]);
            mail_queue(
                'confirm',
                $f['email'],
                "Confirm: new replies on {$c['title']}",
                "Your comment on \"{$c['title']}\" is up, and you asked " .
                    "for an email when someone replies.\n\nConfirm it " .
                    'here: ' .
                    follow_url($f) .
                    "\n\nIf you did not ask for this, ignore this " .
                    "message and you will not hear from us again.\n\n$site",
            );
        }
        foreach (
            rows(
                'SELECT * FROM follows WHERE post_id=? AND confirmed=1 ' .
                    'AND email<>?',
                [$c['post_id'], mb_strtolower($c['email'])],
            )
            as $f
        ) {
            mail_queue(
                'reply',
                $f['email'],
                "New reply: {$c['title']}",
                "{$c['author']} replied to \"{$c['title']}\":\n\n" .
                    "{$c['body']}\n\nRead it: $url#c$id\n\n" .
                    'To stop these emails: ' .
                    follow_url($f) .
                    "\n\n$site",
                follow_url($f),
            );
        }
    }
}

/**
 * The page behind the links in those emails. Opening it changes nothing,
 * because mail scanners open links too.
 */
function follow_page(string $method): void {
    $f = row(
        'SELECT f.*, p.title, p.slug, p.type FROM follows f JOIN posts ' .
            'p ON p.id=f.post_id WHERE f.id=?',
        [(int) get('id')],
    );
    if (!$f || !hash_equals(follow_key($f), get('key'))) {
        fail(
            404,
            'This link no longer works. You may have stopped these ' .
                'emails already.',
        );
    }
    if ($method === 'POST') {
        $do = post('do');
        if ($do === 'yes') {
            update('follows', (int) $f['id'], ['confirmed' => 1]);
            flash('Done. You will get an email when someone replies.');
        } elseif ($do === 'stop') {
            q('DELETE FROM follows WHERE id=?', [$f['id']]);
            flash('Done. No more emails about this post.');
        } elseif ($do === 'all') {
            q('DELETE FROM follows WHERE email=?', [$f['email']]);
            flash('Done. No more emails about any post.');
        }
        redirect(post_url($f));
    }
    $b = fn(
        $v,
        $l,
        $c = '',
    ) => "<button class=\"btn$c\" name=\"do\" value=\"$v\">$l</button>";
    page(
        'Email about replies',
        '<form class="box" method="post"><div class="cat"><h2>Email ' .
            'about replies</h2></div>' .
            csrf_field() .
            '<div class="a1 post"><p>' .
            ($f['confirmed']
                ? 'You get an email when someone replies to'
                : 'Get an email when someone replies to') .
            ' <b>' .
            e($f['title']) .
            '</b>' .
            ($f['confirmed'] ? '.' : '?') .
            '</p></div><div class="a2 act">' .
            ($f['confirmed']
                ? $b('all', 'Stop for every post', ' alt') .
                    $b('stop', 'Stop for this post')
                : $b('stop', 'No thanks', ' alt') .
                    $b('yes', 'Yes, email me')) .
            '</div></form>',
        ['side' => false, 'noindex' => true],
    );
}

/* ---- Control panel ---- */
/** Sends a test message right away and shows the answer. */
function mail_test(): void {
    $to = setting('admin_email');
    if ($to === '') {
        flash('Fill in "Send notices to" and save first.', 'warn');
        return;
    }
    try {
        mail_send(
            $to,
            '[' . setting('site_name') . '] Test message',
            "This is a test from your blog. Email is working.\n\n" .
                full_url('/'),
        );
        flash(
            (setting('mail_mode') === 'internal'
                ? 'The receiving server'
                : 'The mail server') .
                " accepted the test. Look for it at $to, and check the " .
                'spam folder too.',
        );
    } catch (RuntimeException $x) {
        flash($x->getMessage(), 'warn');
    }
}

/** The rest of the Email page: a test, help and recent messages. */
function mail_panel(): string {
    $h =
        '<form class="box" method="post"><div class="cat"><h2>Try ' .
        'it</h2></div>' .
        csrf_field() .
        '<input type="hidden" name="do" value="test"><div class="a1">' .
        (mail_ready()
            ? '<p class="s dim">Uses the saved settings, so save your ' .
                'changes first.</p><button class="btn">Send a test ' .
                'message</button>'
            : 'Email is off. Pick how it is sent, fill in the rest and save.') .
        '</div></form>';
    if (setting('mail_mode') === 'internal') {
        $h .= box(
            'Before internal sending works',
            '<div class="a1 post"><p>IMNS hands each message straight ' .
                'to the mail server of whoever gets it. Mail servers are ' .
                'picky about strangers, so without these your messages end ' .
                'up in spam or are refused:</p><ul><li><b>Outgoing port ' .
                '25.</b> Most home and many cloud connections block it. ' .
                'The test above tells you.</li><li><b>An SPF record</b> in ' .
                'the DNS of <b>' .
                e(
                    substr((string) strrchr(setting('mail_from'), '@'), 1) ?:
                    'your domain',
                ) .
                '</b>, as a TXT record: <code>v=spf1 ip4:203.0.113.5 ' .
                '~all</code> with the public address of your server. ' .
                'If there already is one, add the ip4 part to it.</li>' .
                '<li><b>Reverse DNS</b> for that address, pointing at ' .
                'your domain. Whoever runs your connection sets ' .
                'this.</li></ul><p>If one of these is out of reach, ' .
                'use external sending.</p></div>',
            '',
            true,
        );
    }
    $kinds = [
        'comment' => 'Comment notice',
        'login' => 'Login notice',
        'security' => 'Security notice',
        'lockout' => 'Lockout notice',
        'confirm' => 'Reader: confirm',
        'reply' => 'Reader: new reply',
    ];
    $r = rows('SELECT * FROM mails ORDER BY id DESC LIMIT 15');
    if (!$r) {
        return $h;
    }
    $t = '';
    foreach ($r as $m) {
        $t .=
            '<tr><td class="nw">' .
            e(when($m['created_at'])) .
            '</td><td>' .
            e($kinds[$m['kind']] ?? $m['kind']) .
            '</td><td>' .
            e($m['recipient']) .
            '</td><td>' .
            e(
                [
                    'sent' => 'Sent',
                    'failed' => 'Gave up',
                    'queued' => $m['tries']
                        ? 'Trying again ' . when($m['next_at'])
                        : 'Waiting',
                ][$m['status']],
            ) .
            ($m['error'] !== ''
                ? '<br><span class="dim">' . e($m['error']) . '</span>'
                : '') .
            '</td></tr>';
    }
    return $h .
        box(
            'Recent messages',
            '<div class="scroll"><table class="grid"><tr><th>Date</th>' .
                '<th>Message</th><th>To</th><th>Status</th></tr>' .
                $t .
                '</table></div><div class="a2 s dim">Kept for two ' .
                'weeks. The text of a message is erased once it is ' .
                'sent.</div>',
            '',
            true,
        );
}

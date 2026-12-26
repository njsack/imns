<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/*
 * The spam filter: every comment from a reader gets points, and the reasons are
 * kept with it. It learns only from what the owner decides.
 */

// this many points is spam; half of it waits for approval
const SPAM_LIMITS = ['low' => 90, 'normal' => 70, 'high' => 50];
// of each kind, before the learned words count
const SPAM_EXAMPLES = 15;
const SPAM_PHRASES =
    '~\b(?:(?:casinos?|viagra|cialis|forex|backlinks?|seo ' .
    '(?:service|expert|agency)s?|payday loans?|quick loans?|sports ' .
    'betting|online betting|escort (?:service|girl)s?|essay writing|write ' .
    'my essay|replica watches|weight loss|cbd (?:oil|gummies)|porn|make ' .
    'money online|crypto investment|investment platform|binary ' .
    'options|recover(?:y of)? (?:your |my )?(?:lost|stolen) ' .
    '(?:funds|crypto|bitcoin))\b|(?:whatsapp|telegram) ?(?:me\b|:|\+|@))~iu';
// everyone links to these
const SPAM_SHARED = [
    'github.com',
    'gitlab.com',
    'youtube.com',
    'youtu.be',
    'wikipedia.org',
    'stackoverflow.com',
    'google.com',
    'reddit.com',
    'medium.com',
];

/* ---- What a comment says ---- */
/**
 * Without code: people post all sorts of code here, and its links do not work.
 * Quotes stay in, or spam could hide in one.
 */
function spam_text(string $s): string {
    return swap('~\[code(?:=[\w+#-]+)?\].*?\[/code\]~is', fn() => ' ', $s);
}

/** The sites a text links to. */
function spam_links(string $s): array {
    preg_match_all('~(?:https?://|\bwww\.)([^\s\[\]/"\'<>?#:]+)~i', $s, $m);
    return array_map(
        fn($h) => preg_replace('/^www\./', '', mb_strtolower($h)),
        $m[1] ?? [],
    );
}

/**
 * The words the filter learns from. Email addresses are left out, so they are
 * never stored a second time.
 */
function spam_words(array $c): array {
    $s = spam_text($c['body']);
    $out = [];
    foreach (spam_links($s) as $h) {
        $out['url:' . cut($h, 60)] = 1;
    }
    $s = swap(
        '~\S+@\S+|(?:https?://|www\.)\S+|\[/?[a-z]+[^\]]{0,80}\]~i',
        fn() => ' ',
        $s,
    );
    foreach (['' => $s, 'name:' => $c['author']] as $p => $t) {
        if (
            preg_match_all(
                "/\p{L}[\p{L}\p{M}\p{N}'-]{2,29}/u",
                mb_strtolower($t),
                $m,
            )
        ) {
            foreach ($m[0] as $w) {
                if (count($out) >= 300) {
                    break;
                }
                $out[$p . $w] = 1;
            }
        }
    }
    return array_map('strval', array_keys($out));
}

/* ---- Learning ---- */
/** How many comments the filter has learned from: [spam, good]. */
function spam_examples(): array {
    $r = row(
        "SELECT COALESCE(SUM(learned='spam'),0) spam, " .
            "COALESCE(SUM(learned='ham'),0) ham FROM spam_seen",
    );
    return [(int) $r['spam'], (int) $r['ham']];
}

/**
 * Files a comment under 'spam' or 'ham', or takes it back with ''. The words of
 * an earlier decision are always taken out first.
 */
function spam_teach(array $c, string $to): void {
    if ($c['user_id']) {
        return;
    }
    $was = (string) val('SELECT learned FROM spam_seen WHERE comment_id=?', [
        $c['id'],
    ]);
    if ($was === $to) {
        return;
    }
    $ws = spam_words($c);
    $in = implode(',', array_fill(0, max(1, count($ws)), '?'));
    if ($was !== '') {
        // somebody else was faster
        if (
            !q('DELETE FROM spam_seen WHERE comment_id=? AND learned=?', [
                $c['id'],
                $was,
            ])->rowCount()
        ) {
            return;
        }
        if ($ws) {
            q(
                "UPDATE spam_words SET $was=IF($was>0,$was-1,0) WHERE " .
                    "word IN ($in)",
                $ws,
            );
        }
    }
    if (
        $to === '' ||
        !q(
            'INSERT IGNORE INTO spam_seen (comment_id, learned, ip, ' .
                'email, at) VALUES (?,?,?,?,?)',
            [$c['id'], $to, $c['ip'], mb_strtolower($c['email']), now()],
        )->rowCount()
    ) {
        return;
    }
    if ($ws) {
        q(
            "INSERT INTO spam_words (word, $to) VALUES " .
                implode(',', array_fill(0, count($ws), '(?,1)')) .
                " ON DUPLICATE KEY UPDATE $to=$to+1",
            $ws,
        );
    }
}

/** The owner decided about these comments. $to is their new status. */
function spam_decide(array $ids, string $to): void {
    $wrong = [];
    foreach ($ids as $id) {
        if (
            $c = row(
                'SELECT c.*, p.slug, p.type FROM comments c JOIN posts ' .
                    'p ON p.id=c.post_id WHERE c.id=?',
                [(int) $id],
            )
        ) {
            $k = ['approved' => 'ham', 'spam' => 'spam'][$to] ?? '';
            spam_teach($c, $k);
            if (
                $k !== '' &&
                $c['akismet'] !== '' &&
                $c['akismet'] !== $k &&
                akismet_on()
            ) {
                $wrong[] = [$k, $c];
                update('comments', (int) $id, ['akismet' => $k]);
            }
        }
    }
    if ($wrong) {
        register_shutdown_function(function () use ($wrong) {
            // tell Akismet about its mistakes, once the owner has the page
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            foreach (array_slice($wrong, 0, 10) as [$k, $c]) {
                if (
                    akismet(
                        "submit-$k",
                        akismet_comment($c, $c['ip'], $c['agent'], $c),
                    )[0] !== 200
                ) {
                    error_log('IMNS: a correction did not reach Akismet');
                }
            }
        });
    }
}

/**
 * How likely these words are spam, from 0 to 1. Null while there are too few
 * examples.
 */
function spam_chance(array $words): ?float {
    [$s, $h] = spam_examples();
    if (min($s, $h) < SPAM_EXAMPLES || !$words) {
        return null;
    }
    $far = [];
    foreach (
        rows(
            'SELECT * FROM spam_words WHERE word IN (' .
                implode(',', array_fill(0, count($words), '?')) .
                ')',
            $words,
        )
        as $r
    ) {
        $a = min(1, $r['spam'] / $s);
        $b = min(1, $r['ham'] / $h);
        $n = $r['spam'] + $r['ham'];
        if (!$n || $a + $b <= 0) {
            continue;
        }
        // a word seen once says little
        $far[] = (0.5 + ($n * $a) / ($a + $b)) / (1 + $n);
    }
    usort($far, fn($x, $y) => abs($y - 0.5) <=> abs($x - 0.5));
    $l = 0.0;
    foreach (array_slice($far, 0, 15) as $p) {
        if (abs($p - 0.5) > 0.1) {
            $l += log($p / (1 - $p));
        }
    }
    return 1 / (1 + exp(-max(-30, min(30, $l))));
}

/* ---- Outside services, both off until the owner turns them on ---- */
/**
 * Asks an outside service. Returns [status, answer, headers], and waits 4
 * seconds at most.
 */
function spam_http(string $url, ?array $data = null): array {
    $http_response_header = [];
    $o = [
        'timeout' => 4,
        'ignore_errors' => true,
        'follow_location' => 0,
        'header' => 'User-Agent: IMNS/' . IMNS_VERSION . "\r\n",
    ];
    if ($data !== null) {
        $o['method'] = 'POST';
        $o['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n";
        $o['content'] = http_build_query($data);
    }
    $b = @file_get_contents(
        $url,
        false,
        stream_context_create(['http' => $o]),
        0,
        100000,
    );
    $code = 0;
    foreach ($http_response_header as $l) {
        if (preg_match('~^HTTP/\S+ (\d{3})~', $l, $m)) {
            $code = (int) $m[1];
        }
    }
    return [$code, trim((string) $b), implode("\n", $http_response_header)];
}

/** Is Akismet on, with a key? */
function akismet_on(): bool {
    return on('akismet') && setting('akismet_key') !== '';
}

/** config.php can point both services at a stand-in for testing. */
function akismet(string $call, array $d, string $key = ''): array {
    return spam_http(
        (config('spam_api') ?? 'https://rest.akismet.com') . "/1.1/$call",
        [
            'api_key' => $key ?: unseal(setting('akismet_key')),
            'blog' => setting('site_url'),
        ] + $d,
    );
}

/** What Akismet gets to see of a comment. */
function akismet_comment(
    array $c,
    string $ip,
    string $agent,
    array $post,
): array {
    return [
        'user_ip' => $ip,
        'user_agent' => $agent,
        'permalink' => full_url(
            (($post['type'] ?? 'post') === 'page' ? '/' : '/post/') .
                $post['slug'],
        ),
        'comment_type' => 'comment',
        'comment_author' => $c['author'],
        'comment_author_email' => $c['email'],
        'comment_content' => $c['body'],
    ];
}

/**
 * How sure StopForumSpam is, in percent, or null when it did not answer. The
 * email only leaves as a hash.
 */
function sfs_check(string $ip, string $email): ?float {
    $q = array_filter([
        'ip' =>
            filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
            ) || config('spam_api')
                ? $ip
                : '',
        'emailhash' => $email === '' ? '' : md5(mb_strtolower($email)),
    ]);
    if (!$q) {
        return 0.0;
    }
    [$code, $b] = spam_http(
        (config('spam_api') ?? 'https://api.stopforumspam.org') .
            '/api?json&confidence&' .
            http_build_query($q),
    );
    $j = json_decode($b, true);
    if ($code !== 200 || !is_array($j) || empty($j['success'])) {
        return null;
    }
    $j = array_change_key_case($j);
    return max(
        array_map(
            fn($k) => is_array($j[$k] ?? null) && !empty($j[$k]['appears'])
                ? (float) ($j[$k]['confidence'] ?? 0)
                : 0.0,
            ['ip', 'emailhash'],
        ),
    );
}

/* ---- The decision ---- */
/**
 * Points and reasons for a comment. 'wait' means a service did not answer, so
 * the owner should look.
 */
function spam_check(
    array $c,
    array $post,
    bool $known,
    bool $test = false,
): array {
    $s = spam_text($c['body']);
    $links = spam_links($s);
    $n = count($links);
    $r = [];
    $wait = false;
    $ak = '';
    $add = function (int $p, string $why) use (&$r) {
        $r[] = [$p, $why];
    };
    if ($n > 2) {
        $add(min(40, 10 * $n - 10), "$n links");
    }
    if (
        $n &&
        mb_strlen(
            trim(
                swap(
                    '~\[/?[a-z]+[^\]]{0,300}\]|(?:https?://|www\.)\S+~i',
                    fn() => ' ',
                    $s,
                ),
            ),
        ) < 20
    ) {
        $add(30, 'little more than a link');
    }
    if (
        preg_match(
            '~https?:|www\.|\.(com|net|org|info|shop|xyz|top|online|site)\b~i',
            $c['author'],
        )
    ) {
        $add(40, 'a web address as the name');
    }
    if (preg_match('~<a\s[^>]*href~i', $s)) {
        $add(25, 'links written as HTML');
    }
    if (
        $n &&
        preg_match(
            '~\b(great|nice|amazing|awesome|wonderful|excellent|' .
                'fantastic) ' .
                '(post|article|blog|site|website|content|' .
                'information)\b|\bkeep up the (good|great) work\b~i',
            $s,
        )
    ) {
        $add(15, 'praise with a link');
    }
    if (preg_match_all(SPAM_PHRASES, $s . ' ' . $c['author'], $m)) {
        $w = array_unique(array_map('mb_strtolower', $m[0]));
        $add(
            min(60, 25 * count($w)),
            'typical spam words: ' . implode(', ', array_slice($w, 0, 4)),
        );
    }
    foreach (array_diff(array_unique($links), SPAM_SHARED) as $h) {
        if (
            val('SELECT 1 FROM spam_words WHERE word=? AND spam>0 AND ham=0', [
                'url:' . cut($h, 60),
            ])
        ) {
            $add(50, "links to $h, like spam you marked");
            break;
        }
    }
    if (
        !$test &&
        val(
            'SELECT 1 FROM comments WHERE body=? AND user_id IS NULL ' .
                'AND id>(SELECT COALESCE(MAX(id),0)-2000 FROM comments) ' .
                'LIMIT 1',
            [$c['body']],
        )
    ) {
        $add(40, 'the same text was posted before');
    }
    if (
        val(
            "SELECT 1 FROM spam_seen WHERE learned='spam' AND at>? AND " .
                "((ip<>'' AND ip=?) OR (email<>'' AND email=?)) LIMIT 1",
            [now(-90 * 86400), $c['ip'], mb_strtolower($c['email'])],
        )
    ) {
        $add(40, 'the same sender as spam you marked');
    }
    $p = spam_chance(spam_words($c));
    if ($p !== null && $p > 0.8) {
        $add($p > 0.97 ? 45 : 25, 'similar to spam you marked');
    } elseif ($p !== null && $p < 0.1) {
        $add(-20, 'similar to comments you approved');
    }
    if ($known) {
        $add(-30, 'you approved this reader before');
    }
    // by reference: the services add points later
    $sum = function () use (&$r) {
        return max(0, min(100, (int) array_sum(array_column($r, 0))));
    };
    $limit = SPAM_LIMITS[setting('spam_level')] ?? 1000;
    if ($sum() < $limit || $test) {
        // clear spam is not worth telling anybody about
        if (on('sfs')) {
            $f = sfs_check($c['ip'], $c['email']);
            if ($f === null) {
                $wait = true;
                $add(0, 'StopForumSpam did not answer');
            } elseif ($f >= 25) {
                $add(
                    $f >= 75 ? 50 : 30,
                    'known to StopForumSpam (' . round($f) . '% sure)',
                );
            }
        }
        if (akismet_on() && ($sum() < $limit || $test)) {
            [$code, $b, $h] = akismet(
                'comment-check',
                akismet_comment($c, $c['ip'], $c['agent'], $post) + [
                        'blog_charset' => 'UTF-8',
                        'referrer' => (string) ($_SERVER['HTTP_REFERER'] ?? ''),
                    ] +
                    ($test ? ['is_test' => '1'] : []),
            );
            if ($code === 200 && ($b === 'true' || $b === 'false')) {
                $ak = $b === 'true' ? 'spam' : 'ham';
                if ($b === 'true') {
                    $add(
                        stripos($h, 'x-akismet-pro-tip: discard') !== false
                            ? 100
                            : 75,
                        'Akismet says it is spam',
                    );
                }
            } else {
                $wait = true;
                $add(
                    0,
                    $b === 'invalid'
                        ? 'Akismet refused your key'
                        : 'Akismet did not answer',
                );
            }
        }
    }
    usort($r, fn($a, $b) => abs($b[0]) <=> abs($a[0]));
    return [
        'score' => $sum(),
        'why' => cut(implode(', ', array_column($r, 1)), 500),
        'wait' => $wait,
        'akismet' => $ak,
        'spam' => $sum() >= $limit,
        'hold' => $wait || $sum() >= $limit / 2,
    ];
}

/** The score and its reasons, for the control panel. */
function spam_note(array $c): string {
    return $c['score'] === null
        ? ''
        : 'Spam score ' .
                (int) $c['score'] .
                ($c['why'] !== '' ? ': ' . $c['why'] : '');
}

/** Tells readers who else sees what they send. */
function spam_notice(): string {
    if (setting('spam_level') === 'off') {
        return '';
    }
    $h = '';
    if (akismet_on()) {
        $h .=
            'Your comment, name, email and IP address are checked for ' .
            'spam by <a href="https://akismet.com/privacy/" ' .
            'rel="noopener">Akismet</a>. ';
    }
    if (on('sfs')) {
        $h .=
            'Your IP address and a scrambled form of your email are ' .
            'checked with <a href="https://www.stopforumspam.com/" ' .
            'rel="noopener">StopForumSpam</a>.';
    }
    return $h === '' ? '' : '<p class="s dim">' . trim($h) . '</p>';
}

/* ---- Control panel ---- */
/** The buttons on the spam page: start over, or try the filter on a text. */
function spam_action(string $do): void {
    if ($do === 'forget') {
        q('DELETE FROM spam_words');
        q('DELETE FROM spam_seen');
        flash(
            'The filter starts over. It learns again from what you ' .
                'approve and mark as spam.',
        );
        redirect(url('/admin/settings/spam'));
    }
    $_SESSION['spamtry'] = [
        'author' => cut(post('author'), 40),
        'email' => cut(post('email'), 190),
        'body' => cut(post('body'), 5000),
    ];
    redirect(url('/admin/settings/spam') . '#try');
}

/** The rest of the spam page: what the filter learned, and a form to try it. */
function spam_panel(): string {
    [$s, $h] = spam_examples();
    $tile = fn($v, $l) => '<div class="a1"><b>' . $v . '</b>' . $l . '</div>';
    $left = SPAM_EXAMPLES - min($s, $h);
    $month = row(
        "SELECT COALESCE(SUM(status='spam'),0) spam, COUNT(*) n FROM " .
            'comments WHERE user_id IS NULL AND created_at>?',
        [now(-30 * 86400)],
    );
    $out = box(
        'What it has learned',
        '<div class="tiles">' .
            $tile(number_format($s), 'Spam you marked') .
            $tile(number_format($h), 'Comments you approved') .
            $tile(
                number_format((int) $month['spam']),
                'Spam of ' .
                    number_format((int) $month['n']) .
                    ' comments, 30 days',
            ) .
            '</div><form class="a2 s" method="post">' .
            csrf_field() .
            ($left > 0
                ? 'It compares comments with your earlier decisions once ' .
                    'it has ' .
                    SPAM_EXAMPLES .
                    ' examples of each kind. Until then it uses links, ' .
                    'wording and senders.'
                : 'It compares every new comment with your earlier ' .
                    'decisions.') .
            ' It never learns from its own guesses, so confirm the ' .
            'spam it caught: tick it in the Spam tab and choose ' .
            'Confirm as spam.' .
            ($s + $h
                ? '<p><button class="btn" name="do" value="forget" ' .
                    'data-sure="Forget everything the filter has learned? ' .
                    'Your comments stay as they are.">Start over</button>' .
                    '</p>'
                : '') .
            '</form>',
        '',
        true,
    );
    $t = $_SESSION['spamtry'] ?? null;
    unset($_SESSION['spamtry']);
    $res = '';
    if ($t) {
        $r = spam_check(
            $t + [
                'ip' => ip(),
                'agent' => (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
            ],
            row('SELECT slug, type FROM posts ORDER BY id LIMIT 1') ?? [
                'slug' => '',
            ],
            false,
            true,
        );
        $res =
            '<div class="a1"><b>' .
            (setting('spam_level') === 'off'
                ? 'The filter is off.'
                : ($r['spam']
                    ? 'This would go to spam.'
                    : ($r['hold']
                        ? 'This would wait for your approval.'
                        : 'This passes the filter.'))) .
            '</b><br>Spam score ' .
            $r['score'] .
            ($r['why'] !== '' ? ': ' . e($r['why']) : ', nothing suspicious') .
            '.</div>';
    }
    $sv = array_filter([
        on('sfs') ? 'StopForumSpam' : '',
        akismet_on() ? 'Akismet' : '',
    ]);
    return $out .
        '<form class="box" id="try" method="post"><div class="cat">' .
        '<h2>Try a comment</h2></div>' .
        csrf_field() .
        '<input type="hidden" name="do" value="try">' .
        $res .
        field(
            'author',
            'Name',
            text_in('author', $t['author'] ?? '', 'maxlength="40"'),
        ) .
        field(
            'email',
            'Email',
            text_in('email', $t['email'] ?? '', 'maxlength="190"'),
        ) .
        field(
            'body',
            'Message',
            area_in('body', $t['body'] ?? '', 4),
            'Nothing is posted or learned.' .
                ($sv
                    ? ' It is sent to ' .
                        implode(' and ', $sv) .
                        ' with your own IP address.'
                    : ''),
        ) .
        '<div class="head act2"><button class="btn">Check it</button>' .
        '</div></form>';
}

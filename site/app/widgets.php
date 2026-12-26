<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/*
 * Sidebar widgets: the built-in boxes plus custom HTML, GitHub projects, tag
 * clouds and link lists.
 */

// name, where its content is managed, note shown when it has nothing to display
const BUILTIN_WIDGETS = [
    'about' => ['About', '/admin/profile', ''],
    'cats' => ['Categories', '/admin/categories', ''],
    'recent' => [
        'Recent comments',
        '/admin/comments',
        'Hidden while comments are turned off.',
    ],
    'poll' => [
        'Poll',
        '/admin/polls',
        'Hidden until a poll is set to show in the sidebar.',
    ],
    'cal' => ['Calendar', '/admin/settings/general', ''],
    'tags' => [
        'Tags',
        '/admin/posts',
        'Hidden until a published post has tags.',
    ],
];
const CUSTOM_WIDGETS = [
    'github' => [
        'GitHub projects',
        'Your repositories with their latest release, stars and language.',
    ],
    'cloud' => ['Tag cloud', 'Tags sized by how often you use them.'],
    'links' => ['Links', 'A list of links with optional notes and headings.'],
    'html' => ['Custom HTML', 'Anything you like, including ad code.'],
];
const HTML_MODES = [
    'plain' => 'Plain HTML, no scripts',
    'frame' => 'Scripts in a sealed-off frame',
    'page' => 'Scripts with full access to the page',
];
const WIDGET_DEFAULTS = [
    'html' => ['code' => '', 'mode' => 'plain', 'box' => '1'],
    'github' => [
        'source' => '',
        'count' => '5',
        'sort' => 'pushed',
        'desc' => '1',
        'hours' => '1',
    ],
    'cloud' => ['count' => '30', 'sort' => 'name'],
    'links' => ['links' => '', 'new' => '0'],
];
const LANG_COLORS = [
    'PHP' => '#4F5D95',
    'JavaScript' => '#f1e05a',
    'TypeScript' => '#3178c6',
    'Python' => '#3572A5',
    'Shell' => '#89e051',
    'HTML' => '#e34c26',
    'CSS' => '#663399',
    'Go' => '#00ADD8',
    'Rust' => '#dea584',
    'C' => '#777777',
    'C++' => '#f34b7d',
    'C#' => '#178600',
    'Java' => '#b07219',
    'Ruby' => '#c02d28',
    'Perl' => '#0298c3',
    'Lua' => '#4050b0',
    'Dockerfile' => '#384d54',
    'Makefile' => '#427819',
    'Vue' => '#41b883',
    'Svelte' => '#ff3e00',
    'Kotlin' => '#A97BFF',
    'Swift' => '#F05138',
    'Nix' => '#7e7eff',
    'PowerShell' => '#012456',
    'Vim Script' => '#199f4b',
    'HCL' => '#844FBA',
    'Jinja' => '#a52a22',
    'Astro' => '#ff5a03',
];

/** A widget's options, with the defaults filled in. */
function widget_config(array $w): array {
    $c = json_decode($w['config'], true);
    return (is_array($c) ? $c : []) + (WIDGET_DEFAULTS[$w['type']] ?? []);
}

/** A widget's title, or the name of its type. */
function widget_name(array $w): string {
    return $w['title'] !== ''
        ? $w['title']
        : BUILTIN_WIDGETS[$w['type']][0] ??
                (CUSTOM_WIDGETS[$w['type']][0] ?? $w['type']);
}

/** Its id on the page, for links in the menu bar. */
function widget_anchor(array $w): string {
    return isset(BUILTIN_WIDGETS[$w['type']]) ? $w['type'] : 'w' . $w['id'];
}

/** Every widget that is on, in order. */
function sidebar(): string {
    $h = '';
    foreach (
        rows('SELECT * FROM widgets WHERE enabled=1 ORDER BY position, id')
        as $w
    ) {
        $h .= widget_html($w);
    }
    return $h;
}

/** One widget. Empty when it has nothing to show. */
function widget_html(array $w, bool $preview = false): string {
    $c = widget_config($w);
    $id = widget_anchor($w);
    $title = widget_name($w);
    $body = match ($w['type']) {
        'about' => side_about(),
        'cats' => side_cats(),
        'recent' => side_recent(),
        'poll' => side_poll(),
        'cal' => side_cal(),
        'tags' => side_tags(),
        'github' => github_html($w, $c),
        'cloud' => cloud_html($c),
        'links' => links_html($c),
        'html' => custom_html($w, $c, $preview),
        default => '',
    };
    if ($body === '' || isset(BUILTIN_WIDGETS[$w['type']])) {
        return $body;
    }
    if ($w['type'] === 'html' && $c['box'] !== '1') {
        return '<section class="bare" id="' .
            $id .
            '" aria-label="' .
            e($title) .
            '">' .
            $body .
            '</section>';
    }
    return box($title, $body, $id);
}

/* ---- Custom HTML ---- */
/**
 * Your own HTML, in one of three modes. Scripts with full access never run for
 * a logged-in user.
 */
function custom_html(array $w, array $c, bool $preview): string {
    if (trim($c['code']) === '') {
        return '';
    }
    $wrap = fn($h) => $c['box'] === '1'
        ? '<div class="a1 wh">' . $h . '</div>'
        : '<div class="wh">' . $h . '</div>';
    if ($c['mode'] === 'frame') {
        return $wrap(
            '<iframe class="wf" src="' .
                e(
                    url('/widget/' . $w['id'], [
                        'v' => substr(md5($c['code']), 0, 8),
                    ]),
                ) .
                '" title="' .
                e(widget_name($w)) .
                '" sandbox="allow-scripts allow-popups ' .
                'allow-popups-to-escape-sandbox allow-forms" ' .
                'loading="lazy" ' .
                'referrerpolicy="strict-origin-when-cross-origin">' .
                '</iframe>',
        );
    }
    if ($c['mode'] === 'page') {
        // Outside scripts could act as whoever is logged in, so they only ever
        // run for visitors.
        // With external login the proxy logs the owner in by itself, so such a
        // script could open the control panel. Then it does not run at all.
        if (external_auth()) {
            return $preview || user()
                ? $wrap(
                    '<p class="dim s">Not running: code with full ' .
                        'access is off while external login is on, because ' .
                        'it could open your control panel. Use the ' .
                        'sealed-off frame instead.</p>',
                )
                : '';
        }
        if ($preview || user()) {
            return $wrap(
                '<p class="dim s">Only visitors see this. It never ' .
                    'runs while you are logged in, to protect your control ' .
                    'panel and to avoid counting your own clicks.</p>',
            );
        }
        return $wrap(
            preg_replace(
                '~<script(?=[\s>])~i',
                '<script nonce="' . page_nonce() . '"',
                $c['code'],
            ),
        );
    }
    return $wrap($c['code']);
}

/**
 * Calling this switches the page to a policy that runs scripts carrying the
 * nonce, and whatever those load.
 */
function page_nonce(): string {
    return $GLOBALS['pageNonce'] ??= rtrim(
        strtr(base64_encode(random_bytes(18)), '+/', '-_'),
        '=',
    );
}

/** The looser Content Security Policy for a page with such a script. */
function nonce_policy(string $n): string {
    return "default-src 'self'; script-src 'nonce-$n' 'unsafe-inline' " .
        "'unsafe-eval' 'strict-dynamic' https: http:; style-src 'self' " .
        "'unsafe-inline' https:; img-src 'self' data: https:; font-src " .
        "'self' data: https:; connect-src 'self' https:; frame-src 'self' " .
        "https:; media-src https:; object-src 'none'; base-uri 'none'; " .
        "form-action 'self'; frame-ancestors 'self'";
}

/**
 * The document inside a sealed-off frame. The sandbox gives it no access to the
 * blog's cookies or pages.
 */
function widget_frame(int $id): void {
    $w = row("SELECT * FROM widgets WHERE id=? AND type='html'", [$id]);
    $c = $w ? widget_config($w) : [];
    if (!$w || $c['mode'] !== 'frame' || (!$w['enabled'] && !user())) {
        http_response_code(404);
        header('Content-Type: text/plain');
        echo 'Not found';
        return;
    }
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex');
    header('Cache-Control: private, max-age=300');
    header_remove('Pragma');
    header_remove('Expires');
    header(
        'Content-Security-Policy: sandbox allow-scripts allow-popups ' .
            'allow-popups-to-escape-sandbox allow-forms; default-src ' .
            "https: data: blob: 'unsafe-inline' 'unsafe-eval'; object-src " .
            "'none'; frame-ancestors 'self'",
    );
    $s =
        ['light' => 'light', 'dark' => 'dark'][setting('theme')] ??
        'light dark';
    echo '<!DOCTYPE html><html style="color-scheme:' .
        $s .
        '"><head><meta charset="utf-8">' .
        '<meta name="viewport" content="width=device-width,initial-scale=1">' .
        '<base target="_blank"><style>' .
        'body{margin:0;font:12px/1.5 Verdana,Geneva,sans-serif;' .
        'overflow-wrap:break-word}' .
        'img{max-width:100%;height:auto}' .
        '</style></head><body><div id="imns-w">' .
        $c['code'] .
        '</div><script>(function(){' .
        'var d=document.getElementById("imns-w"),s=function(){' .
        'parent.postMessage({imnsHeight:' .
        'Math.ceil(d.getBoundingClientRect().height)},"*")};' .
        'new ResizeObserver(s).observe(d);addEventListener("load",s);s()' .
        '})()</script></body></html>';
}

/* ---- Links ---- */
/** One per line: Name | address | note. A line starting with # is a heading. */
function link_lines(string $text, array &$bad = []): array {
    $o = [];
    foreach (explode("\n", $text) as $l) {
        $l = trim($l);
        if ($l === '') {
            continue;
        }
        if ($l[0] === '#') {
            $o[] = ['head' => trim(ltrim($l, '# '))];
            continue;
        }
        [$n, $u, $note] = array_pad(
            array_map('trim', explode('|', $l, 3)),
            3,
            '',
        );
        if (preg_match('~^[a-z0-9-]+(\.[a-z0-9-]+)+(/|$)~i', $u)) {
            $u = "https://$u";
        }
        if (
            $n === '' ||
            !preg_match('~^(/(?![/\\\\])|https?://[^/\s]|mailto:.)\S*$~i', $u)
        ) {
            $bad[] = $l;
            continue;
        }
        $o[] = ['name' => $n, 'url' => $u, 'note' => $note];
    }
    return $o;
}

/** A list of links. */
function links_html(array $c): string {
    $h = '';
    foreach (link_lines($c['links']) as $l) {
        $h .= isset($l['head'])
            ? '<li class="head">' . e($l['head']) . '</li>'
            : '<li class="a1"><a href="' .
                e(safe_link($l['url'])) .
                '"' .
                ($c['new'] === '1' ? ' target="_blank"' : '') .
                ' rel="noopener">' .
                e($l['name']) .
                '</a>' .
                ($l['note'] !== ''
                    ? '<br><span class="dim">' . e($l['note']) . '</span>'
                    : '') .
                '</li>';
    }
    return $h === '' ? '' : "<ul class=\"rows\">$h</ul>";
}

/* ---- Tag cloud ---- */
/** Tags, larger the more posts they have. */
function cloud_html(array $c): string {
    $r = rows(
        'SELECT t.slug, MIN(t.name) name, COUNT(*) n FROM post_tags t ' .
            'JOIN posts p ON p.id=t.post_id WHERE ' .
            live('p') .
            ' GROUP BY t.slug ORDER BY n DESC, t.slug LIMIT ' .
            max(1, min(100, (int) $c['count'])),
    );
    if (!$r) {
        return '';
    }
    $n = array_column($r, 'n');
    $lo = log(min($n));
    $span = log(max($n)) - $lo;
    if ($c['sort'] === 'name') {
        usort($r, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    }
    $h = '';
    foreach ($r as $t) {
        $k = $span > 0 ? (log($t['n']) - $lo) / $span : 0.35;
        $h .=
            '<li><a class="t' .
            (int) round($k * 5) .
            '" href="' .
            e(url('/tag/' . $t['slug'])) .
            '" title="' .
            $t['n'] .
            ' post' .
            ((int) $t['n'] === 1 ? '' : 's') .
            '">' .
            e($t['name']) .
            '</a></li>';
    }
    return "<ul class=\"a1 cloud\">$h</ul>";
}

/* ---- GitHub ---- */
/**
 * The source field holds a user or organization name, or one owner/repo per
 * line.
 */
function github_source(string $s): array {
    $repos = [];
    $user = '';
    foreach (preg_split('/[\s,]+/', $s, -1, PREG_SPLIT_NO_EMPTY) as $x) {
        $x = trim(
            preg_replace('~^(https?://)?(www\.)?github\.com/~i', '', $x),
            '/',
        );
        $x = preg_replace('~\.git$~', '', $x);
        if (
            preg_match(
                '~^([a-z0-9](?:[a-z0-9-]{0,38}))/([\w.-]{1,100})$~i',
                $x,
            ) &&
            !preg_match('~/\.{1,2}$~', $x)
        ) {
            $repos[] = $x;
        } elseif (preg_match('~^[a-z0-9][a-z0-9-]{0,38}$~i', $x)) {
            $user = $user ?: $x;
        } else {
            return ['bad' => $x];
        }
    }
    return [
        'user' => $repos ? '' : $user,
        'repos' => array_slice(array_unique($repos), 0, 10),
    ];
}

/** Asks GitHub for something. */
function github_get(string $path): array {
    $http_response_header = [];
    $ctx = stream_context_create([
        'http' => [
            'timeout' => 5,
            'ignore_errors' => true,
            'max_redirects' => 3,
            'header' =>
                "User-Agent: IMNS-blog\r\nAccept: " .
                "application/vnd.github+json\r\nX-GitHub-Api-Version: " .
                "2022-11-28\r\n",
        ],
    ]);
    $body = @file_get_contents(
        (config('github_api') ?? 'https://api.github.com') . $path,
        false,
        $ctx,
        0,
        2_000_000,
    );
    $code = 0;
    foreach ($http_response_header as $l) {
        if (preg_match('~^HTTP/\S+ (\d{3})~', $l, $m)) {
            $code = (int) $m[1];
        }
    }
    $j = $body === false ? null : json_decode($body, true);
    return [$code, is_array($j) ? $j : null];
}

/** What a failed answer from GitHub means. */
function github_why(int $code, string $what): string {
    return match (true) {
        $code === 404 => "GitHub has no public $what.",
        $code === 403 || $code === 429
            => 'GitHub is limiting requests from this server right now. ' .
            'It will be tried again later.',
        default
            => 'GitHub could not be reached. It will be tried again later.',
    };
}

/**
 * What is kept about a repository. $rel is the release known so far, for when
 * GitHub does not answer.
 */
function github_item(array $r, ?array $rel): ?array {
    $full = (string) ($r['full_name'] ?? '');
    if (!preg_match('~^[\w.-]+/[\w.-]+$~', $full)) {
        return null;
    }
    [$code, $j] = github_get("/repos/$full/releases/latest");
    if ($code === 200 && $j) {
        $rel = [
            'tag' => cut((string) ($j['tag_name'] ?? ''), 40),
            'at' => (string) ($j['published_at'] ?? ''),
        ];
    } elseif ($code === 404) {
        $rel = null;
    }
    $lic = (string) ($r['license']['spdx_id'] ?? '');
    return [
        'archived' => !empty($r['archived']),
        'license' => $lic === 'NOASSERTION' ? '' : cut($lic, 40),
        'full' => $full,
        'name' => cut((string) ($r['name'] ?? $full), 100),
        'desc' => cut((string) ($r['description'] ?? ''), 200),
        'lang' => cut((string) ($r['language'] ?? ''), 40),
        'stars' => (int) ($r['stargazers_count'] ?? 0),
        'pushed' => (string) ($r['pushed_at'] ?? ''),
        'rel' => $rel,
    ];
}

/** Language, stars and age, as small print. */
function github_facts(array $r): string {
    $rel = $r['rel'] ?? null;
    return ($r['lang'] !== ''
        ? '<span><i style="background:' .
            (LANG_COLORS[$r['lang']] ?? '#8a93a8') .
            '"></i>' .
            e($r['lang']) .
            '</span>'
        : '') .
        ($r['stars']
            ? '<span title="' .
                number_format($r['stars']) .
                ' stars"><svg viewBox="0 0 16 16" aria-hidden="true">' .
                '<path d="M8 1l2.100 4.500 4.900.600-3.600 3.400.900 ' .
                '4.900L8 12l-4.300 2.400.900-4.900L1 ' .
                '6.100l4.900-.600z"/></svg>' .
                ($r['stars'] >= 1000
                    ? round($r['stars'] / 1000, 1) . 'k'
                    : $r['stars']) .
                '</span>'
            : '') .
        '<span>' .
        e(
            $rel
                ? 'Released ' . ago($rel['at'])
                : 'Updated ' . ago($r['pushed']),
        ) .
        '</span>';
}

/**
 * Fetch fresh data and store it. Returns an error message, or '' if all went
 * well. Old data is kept when GitHub is unreachable.
 */
function github_refresh(array $w): string {
    $c = widget_config($w);
    $src = github_source($c['source']);
    $n = max(1, min(10, (int) $c['count']));
    $old = json_decode((string) $w['cache'], true);
    $old = is_array($old) ? $old : ['items' => []];
    $err = '';
    $repos = [];
    if ($src['user'] ?? '') {
        [$code, $j] = github_get(
            '/users/' .
                $src['user'] .
                '/repos?type=owner&sort=pushed&per_page=100',
        );
        if ($code !== 200 || $j === null) {
            $err = github_why($code, 'account named ' . $src['user']);
        } else {
            $repos = array_values(
                array_filter(
                    $j,
                    fn($r) => is_array($r) &&
                        empty($r['fork']) &&
                        empty($r['archived']) &&
                        empty($r['private']),
                ),
            );
            if ($c['sort'] === 'stars') {
                usort(
                    $repos,
                    fn($a, $b) => ($b['stargazers_count'] ?? 0) <=>
                        ($a['stargazers_count'] ?? 0),
                );
            }
            if ($c['sort'] === 'name') {
                usort(
                    $repos,
                    fn($a, $b) => strcasecmp(
                        (string) ($a['name'] ?? ''),
                        (string) ($b['name'] ?? ''),
                    ),
                );
            }
            $repos = array_slice($repos, 0, $n);
            if (!$repos) {
                $err =
                    $src['user'] . ' has no public repositories of their own.';
            }
        }
    } else {
        foreach (array_slice($src['repos'] ?? [], 0, $n) as $r) {
            [$code, $j] = github_get("/repos/$r");
            if ($code === 200 && $j && empty($j['private'])) {
                $repos[] = $j;
            } else {
                $err = github_why($code, "repository named $r");
                if ($code !== 404) {
                    break;
                }
            }
        }
    }
    $items = [];
    $prev = array_column($old['items'], null, 'full');
    foreach ($repos as $r) {
        if ($i = github_item($r, $prev[$r['full_name'] ?? '']['rel'] ?? null)) {
            $items[] = $i;
        }
    }
    $keep = $err !== '' && !$items;
    $hours = max(1, min(24, (int) $c['hours']));
    update('widgets', (int) $w['id'], [
        'cache' => json_encode(
            [
                'user' => $src['user'] ?? '',
                'items' => $keep ? $old['items'] : $items,
                'error' => $err,
            ],
            JSON_INVALID_UTF8_SUBSTITUTE,
        ),
        'refresh_after' => now($err === '' ? $hours * 3600 : 900),
    ]);
    return $err;
}

/** "3 days ago". */
function ago(string $iso): string {
    $t = strtotime($iso);
    if (!$t) {
        return '';
    }
    $d = max(0, time() - $t);
    foreach (
        [
            31536000 => 'year',
            2592000 => 'month',
            604800 => 'week',
            86400 => 'day',
            3600 => 'hour',
        ]
        as $s => $u
    ) {
        if ($d >= $s) {
            $n = intdiv($d, $s);
            return "$n $u" . ($n === 1 ? '' : 's') . ' ago';
        }
    }
    return 'just now';
}

/** The list of GitHub projects. */
function github_html(array $w, array $c): string {
    // Readers always get the stored copy. When it is old, it is refreshed after
    // their page has been sent.
    if (
        $w['refresh_after'] <= now() &&
        $c['source'] !== '' &&
        q(
            'UPDATE widgets SET refresh_after=? WHERE id=? AND ' .
                'refresh_after<=?',
            [now(600), $w['id'], now()],
        )->rowCount()
    ) {
        register_shutdown_function(function () use ($w) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            try {
                github_refresh($w);
            } catch (Throwable $x) {
                error_log('IMNS: GitHub widget: ' . $x->getMessage());
            }
        });
    }
    $d = json_decode((string) $w['cache'], true);
    if (empty($d['items'])) {
        return '';
    }
    $h = '';
    foreach ($d['items'] as $r) {
        $rel = $r['rel'] ?? null;
        $link = 'https://github.com/' . $r['full'];
        $new = $rel && strtotime($rel['at']) > time() - 14 * 86400;
        $h .=
            '<li class="a1 gh"><a class="ghn" href="' .
            e($link) .
            '" rel="noopener">' .
            e($r['name']) .
            '</a>' .
            ($rel && $rel['tag'] !== ''
                ? '<a class="ver' .
                    ($new ? ' new' : '') .
                    '" href="' .
                    e($link . '/releases/tag/' . rawurlencode($rel['tag'])) .
                    '" rel="noopener" title="Latest release">' .
                    e($rel['tag']) .
                    '</a>'
                : '') .
            ($c['desc'] === '1' && $r['desc'] !== ''
                ? '<p>' . e($r['desc']) . '</p>'
                : '') .
            '<div class="ghm">' .
            github_facts($r) .
            '</div></li>';
    }
    return "<ul class=\"rows\">$h</ul>" .
        (!empty($d['user'])
            ? '<div class="a2"><a href="https://github.com/' .
                e($d['user']) .
                '" rel="noopener">More on GitHub</a></div>'
            : '');
}

/* ---- Control panel ---- */
/** Why a widget does not show right now, for the control panel. */
function widget_note(array $w): string {
    if (isset(BUILTIN_WIDGETS[$w['type']])) {
        return BUILTIN_WIDGETS[$w['type']][2] !== '' && widget_html($w) === ''
            ? BUILTIN_WIDGETS[$w['type']][2]
            : '';
    }
    $c = widget_config($w);
    if ($w['type'] === 'github') {
        $d = json_decode((string) $w['cache'], true);
        return $d['error'] ?? '' ?:
            (empty($d['items'])
                ? 'Hidden until projects have been loaded.'
                : '');
    }
    if ($w['type'] === 'cloud' && cloud_html($c) === '') {
        return 'Hidden until a published post has tags.';
    }
    if (
        ($w['type'] === 'links' && links_html($c) === '') ||
        ($w['type'] === 'html' && trim($c['code']) === '')
    ) {
        return 'Hidden because it is empty.';
    }
    if ($w['type'] === 'html' && $c['mode'] === 'page' && external_auth()) {
        return 'Not running, because external login is on. ' .
            'Use the sealed-off frame instead.';
    }
    return $w['type'] === 'html' ? HTML_MODES[$c['mode']] : '';
}

/** The sidebar: order, on or off, and new widgets. */
function widgets_page(bool $w): void {
    if ($w) {
        $all = array_map(
            'intval',
            array_column(rows('SELECT id FROM widgets'), 'id'),
        );
        $pos = [];
        foreach ((array) ($_POST['w'] ?? []) as $id => $v) {
            if (in_array((int) $id, $all, true) && is_array($v)) {
                $pos[(int) $id] = [(int) ($v['pos'] ?? 0), !empty($v['on'])];
            }
        }
        uasort($pos, fn($a, $b) => $a[0] <=> $b[0]);
        $i = 0;
        foreach ($pos as $id => [, $on]) {
            update('widgets', $id, [
                'position' => ++$i,
                'enabled' => (int) $on,
            ]);
        }
        flash('Sidebar saved.');
        redirect(url('/admin/widgets'));
    }
    $h = '';
    foreach (rows('SELECT * FROM widgets ORDER BY position, id') as $i => $x) {
        $n = "w[{$x['id']}]";
        $name = e(widget_name($x));
        $built = BUILTIN_WIDGETS[$x['type']] ?? null;
        $note = widget_note($x);
        $h .=
            '<div class="a1 wrow' .
            ($x['enabled'] ? '' : ' gone') .
            '"><input class="num" type="number" min="0" name="' .
            $n .
            '[pos]" value="' .
            ($i + 1) .
            '" aria-label="Order of ' .
            $name .
            '"><span class="mv"><button type="button" class="btn" ' .
            'data-up aria-label="Move ' .
            $name .
            ' up">&#9650;</button><button type="button" class="btn" ' .
            'data-down aria-label="Move ' .
            $name .
            ' down">&#9660;</button></span>' .
            '<div class="wn"><b>' .
            $name .
            '</b><br><small class="dim">' .
            e(
                $built
                    ? 'Built in'
                    : ($x['title'] !== ''
                        ? CUSTOM_WIDGETS[$x['type']][0]
                        : 'Added by you'),
            ) .
            ($note !== '' ? '. ' . e($note) : '') .
            '</small></div><label class="yn"><input type="checkbox" name="' .
            $n .
            '[on]" value="1"' .
            ($x['enabled'] ? ' checked' : '') .
            ' data-on> Show</label><a class="btn" href="' .
            e(url($built ? $built[1] : '/admin/widgets/' . $x['id'])) .
            '">' .
            ($built ? 'Content' : 'Edit') .
            '</a></div>';
    }
    $add = '';
    foreach (CUSTOM_WIDGETS as $k => [$l, $d]) {
        $add .=
            '<a class="a1" href="' .
            e(url('/admin/widgets/new', ['type' => $k])) .
            '"><b>' .
            e($l) .
            '</b><span>' .
            e($d) .
            '</span></a>';
    }
    cp(
        'Sidebar',
        form(
            'Sidebar widgets',
            '<div class="a2 s">Readers see these from top to bottom. ' .
                'Untick Show to hide one without losing it.</div><div ' .
                'class="rows" id="worder">' .
                $h .
                '</div>',
            'Save sidebar',
            '<span class="s">Moves and ticks take effect when you save.</span>',
        ) . box('Add a widget', "<div class=\"wadd\">$add</div>", '', true),
    );
}

/** One widget. */
function widget_edit(int $id, bool $save): void {
    $type = get('type');
    $w = $id
        ? row('SELECT * FROM widgets WHERE id=?', [$id])
        : (isset(CUSTOM_WIDGETS[$type])
            ? [
                'id' => 0,
                'type' => $type,
                'title' => '',
                'config' => '{}',
                'enabled' => 1,
                'cache' => null,
                'refresh_after' => now(),
            ]
            : null);
    if (!$w || !isset(CUSTOM_WIDGETS[$w['type']])) {
        fail(404, 'That widget does not exist.');
    }
    $type = $w['type'];
    $c = widget_config($w);
    $err = [];
    if ($save) {
        if (post('do') === 'delete' && $id) {
            q('DELETE FROM widgets WHERE id=?', [$id]);
            save_nav(
                array_values(
                    array_filter(nav_items(), fn($i) => $i[1] !== "#w$id"),
                ) ?:
                nav_items(),
            );
            flash('Widget deleted.');
            redirect(url('/admin/widgets'));
        }
        $num = fn($k, $lo, $hi) => (string) max($lo, min($hi, (int) post($k)));
        $yes = fn($k) => post($k) === '1' ? '1' : '0';
        $one = fn($k, $o) => in_array(post($k), $o, true) ? post($k) : $o[0];
        $c = match ($type) {
            'html' => [
                'code' => post('code'),
                'mode' => $one('mode', array_keys(HTML_MODES)),
                'box' => $yes('box'),
            ],
            'github' => [
                'source' => post('source'),
                'count' => $num('count', 1, 10),
                'sort' => $one('sort', ['pushed', 'stars', 'name']),
                'desc' => $yes('desc'),
                'hours' => $num('hours', 1, 24),
            ],
            'cloud' => [
                'count' => $num('count', 1, 100),
                'sort' => $one('sort', ['name', 'count']),
            ],
            'links' => ['links' => post('links'), 'new' => $yes('new')],
        };
        if ($type === 'links') {
            $bad = [];
            if (!link_lines($c['links'], $bad) && !$bad) {
                $err[] = 'Add at least one link.';
            }
            foreach ($bad as $b) {
                $err[] =
                    'This line needs a name and an address: ' . cut($b, 80);
            }
        }
        if ($type === 'github') {
            $s = github_source($c['source']);
            if (isset($s['bad'])) {
                $err[] =
                    'This is not a GitHub name or repository: ' .
                    cut($s['bad'], 80);
            } elseif (!$s['user'] && !$s['repos']) {
                $err[] = 'Enter a GitHub name, or one repository per line.';
            }
        }
        if ($type === 'html' && trim($c['code']) === '') {
            $err[] = 'Paste some HTML first.';
        }
        if (
            $type === 'html' &&
            $c['mode'] === 'plain' &&
            stripos($c['code'], '<script') !== false
        ) {
            flash(
                'Your code has a script in it, which "Plain HTML" ' .
                    'blocks. Pick one of the script options if it needs to ' .
                    'run.',
                'warn',
            );
        }
        $w =
            [
                'title' => cut(post('title'), 80),
                'config' => json_encode($c, JSON_INVALID_UTF8_SUBSTITUTE),
                'enabled' => (int) (post('enabled') === '1'),
            ] + $w;
        if (!$err) {
            $d = [
                'title' => $w['title'],
                'config' => $w['config'],
                'enabled' => $w['enabled'],
            ];
            if ($id) {
                update('widgets', $id, $d);
            } else {
                $id = insert(
                    'widgets',
                    $d + [
                        'type' => $type,
                        'position' =>
                            1 + (int) val('SELECT MAX(position) FROM widgets'),
                        'refresh_after' => now(),
                    ],
                );
            }
            flash('Widget saved.');
            if (
                $type === 'github' &&
                ($e = github_refresh(
                    row('SELECT * FROM widgets WHERE id=?', [$id]),
                )) !== ''
            ) {
                flash($e, 'warn');
            }
            redirect(url("/admin/widgets/$id"));
        }
    }
    $name = CUSTOM_WIDGETS[$type][0];
    $f =
        field(
            'title',
            'Title',
            text_in(
                'title',
                $w['title'],
                'maxlength="80" placeholder="' . e($name) . '"',
            ),
        ) .
        field(
            'enabled',
            'Show in the sidebar',
            bool_in('enabled', (bool) $w['enabled']),
        );
    $f .= match ($type) {
        'html' => field(
            'code',
            'HTML',
            '<textarea id="f_code" name="code" rows="10" class="mono" ' .
                'spellcheck="false">' .
                e($c['code']) .
                '</textarea>',
            'Paste your code exactly as you were given it.',
        ) .
            field(
                'mode',
                'Scripts',
                implode(
                    '',
                    array_map(
                        fn(
                            $k,
                            $l,
                            $d,
                        ) => '<label class="opt"><input type="radio" ' .
                            'name="mode" value="' .
                            $k .
                            '"' .
                            ($c['mode'] === $k ? ' checked' : '') .
                            '><span><b>' .
                            e($l) .
                            '</b><br><small class="dim">' .
                            e($d) .
                            '</small></span></label>',
                        array_keys(HTML_MODES),
                        HTML_MODES,
                        [
                            'Text, images and links. Safest.',
                            'For badges, counters, embeds and most ad ' .
                            'networks. The code cannot see or change ' .
                            'the rest of your blog.',
                            'For Google AdSense, which does not allow ' .
                            'frames. The code can read and change ' .
                            'every page a visitor opens, so only use ' .
                            'it for companies you trust. It never runs ' .
                            'while you are logged in, and not at all ' .
                            'with external login.',
                        ],
                    ),
                ),
            ) .
            field(
                'box',
                'Show title bar and border',
                bool_in('box', $c['box'] === '1'),
                'Choose no for a banner that should stand on its own.',
            ),
        'github' => field(
            'source',
            'Projects',
            area_in('source', $c['source'], 4),
            'Your GitHub name to pick projects automatically, or one ' .
                'owner/repository per line to choose them yourself. Only ' .
                'public ones can be shown.',
        ) .
            field(
                'count',
                'How many',
                text_in(
                    'count',
                    $c['count'],
                    'type="number" min="1" max="10" class="num"',
                ),
                'Up to 10.',
            ) .
            field(
                'sort',
                'Order',
                select_in('sort', $c['sort'], [
                    'pushed' => 'Recently updated first',
                    'stars' => 'Most stars first',
                    'name' => 'By name',
                ]),
                'Used with a GitHub name. A list keeps your own order.',
            ) .
            field(
                'desc',
                'Show descriptions',
                bool_in('desc', $c['desc'] === '1'),
            ) .
            field(
                'hours',
                'Check GitHub every',
                text_in(
                    'hours',
                    $c['hours'],
                    'type="number" min="1" max="24" class="num"',
                ) . ' hours',
                'Readers get a stored copy, so GitHub never slows your ' .
                    'pages down.',
            ),
        'cloud' => field(
            'count',
            'How many tags',
            text_in(
                'count',
                $c['count'],
                'type="number" min="1" max="100" class="num"',
            ),
        ) .
            field(
                'sort',
                'Order',
                select_in('sort', $c['sort'], [
                    'name' => 'By name',
                    'count' => 'Most used first',
                ]),
            ),
        'links' => field(
            'links',
            'Links',
            area_in('links', $c['links'], 8),
            'One per line: Name | address | note. The note is ' .
                'optional. Start a line with # to make it a heading.',
        ) .
            field(
                'new',
                'Open in a new tab',
                bool_in('new', $c['new'] === '1'),
            ),
    };
    $prev =
        $id && !$err
            ? widget_html(row('SELECT * FROM widgets WHERE id=?', [$id]), true)
            : '';
    cp(
        $id ? 'Edit widget' : 'New widget',
        errors($err) .
            form(
                $name,
                $f,
                'Save widget',
                $id ? '<span class="sp"></span>' . del_btn('this widget') : '',
            ) .
            ($id && !$err
                ? '<div class="wprev"><h2>Preview</h2>' .
                    ($prev ?:
                        '<p class="dim s">' .
                            e(widget_note($w) ?: 'Nothing to show yet.') .
                            '</p>') .
                    '</div>'
                : ''),
        [
            'crumb' => [
                ['Control panel', url('/admin')],
                ['Sidebar', url('/admin/widgets')],
            ],
        ],
    );
}

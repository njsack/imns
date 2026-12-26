<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/* Page frame, sidebar boxes and shared pieces of the board layout. */

/**
 * Menu bar links, stored one per line as: Label | link, with | new at the end
 * for links that open a new tab.
 */
function nav_items(): array {
    return array_map(function ($x) {
        $new = str_ends_with($x[1], ' | new');
        return [$x[0], $new ? substr($x[1], 0, -6) : $x[1], $new];
    }, pairs(setting('nav_menu')));
}

/**
 * Which menu link is the current page: its index, and whether it is that page
 * or only the section it belongs to.
 */
function nav_here(array $items): array {
    $p = $GLOBALS['path'];
    $own = fn($h) => str_starts_with($h, full_url('/'))
        ? substr($h, strlen(full_url('')))
        : $h;
    foreach ($items as $i => [, $h]) {
        if ($h[0] !== '#' && (rtrim($own($h), '/') ?: '/') === $p) {
            return [$i, 'page'];
        }
    }
    if (preg_match('~^/(post|category|tag)/~', $p)) {
        foreach ($items as $i => [, $h]) {
            if (rtrim($own($h), '/') === '/posts') {
                return [$i, 'true'];
            }
        }
    }
    return [-1, ''];
}

/**
 * The outside of the menu bar. The links sit in .ml, which slides sideways on
 * phones.
 */
function menu_class(): string {
    return 'menu m-' .
        (isset(MENU_STYLES[setting('menu_style')])
            ? setting('menu_style')
            : 'classic');
}

/** The folder icon. 'hot' makes it orange. */
function folder(string $c = ''): string {
    return '<svg class="fold ' .
        $c .
        '" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 6q0-2 ' .
        '2-2h5l2 3h9q2 0 2 2v9q0 2-2 2H4q-2 0-2-2z" stroke="#1f2f57"/>' .
        '<path d="M3 10h18" stroke="#fff" stroke-opacity=".7"/></svg>';
}

/**
 * The box everything sits in: a title bar and a body. $h makes the title a
 * heading.
 */
function box(
    string $title,
    string $body,
    string $id = '',
    bool $h = false,
): string {
    return '<section class="box"' .
        ($id ? " id=\"$id\"" : '') .
        '><div class="cat">' .
        ($h ? '<h2>' . e($title) . '</h2>' : e($title)) .
        "</div>$body</section>";
}

/**
 * The line above the header. Plain text plus [b], [i] and [url=...]. Gone for a
 * reader who closed it, until the message changes.
 */
function notice(): string {
    $t = trim(setting('notice_text'));
    if (!on('notice_on') || $t === '') {
        return '';
    }
    $id = substr(hash('sha256', $t), 0, 16);
    if (($_COOKIE['imns_notice'] ?? '') === $id) {
        return '';
    }
    $h = swap(
        '~\[url=([^\]\s]+)\](.*?)\[/url\]~is',
        fn($m) => '<a href="' .
            e(safe_link(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5))) .
            '">' .
            $m[2] .
            '</a>',
        e($t),
    );
    foreach (['b', 'i'] as $c) {
        $h = swap("~\[$c\](.*?)\[/$c\]~is", fn($m) => "<$c>$m[1]</$c>", $h);
    }
    // slides in once per visit, not on every page
    $new = ($_SESSION['notice'] ?? '') !== $id;
    $_SESSION['notice'] = $id;
    return '<div id="notice"' .
        ($new ? ' class="in"' : '') .
        ' role="region" aria-label="Notice"><div><p>' .
        $h .
        '</p><button type="button" class="min" data-notice="' .
        $id .
        '" aria-label="Close this notice" hidden>&times;</button></div></div>' .
        "\n";
}

/**
 * $o: h1, crumb [[label,url]], desc, canonical, side (bool), menu and tabs
 * (control panel html), robots
 */
function page(string $title, string $main, array $o = []): void {
    $admin = isset($o['menu']);
    $u = user();
    $site = setting('site_name');
    $style = setting('header_style');
    $theme = setting('theme');
    $q = get('q');
    $withSide = !$admin && ($o['side'] ?? true);
    $side = $withSide ? sidebar() : '';
    // set when a widget needs outside scripts
    $nonce = $GLOBALS['pageNonce'] ?? '';
    $ns = $nonce !== '' ? ' nonce="' . $nonce . '"' : '';
    if ($nonce !== '') {
        header('Content-Security-Policy: ' . nonce_policy($nonce));
    }
    header('Content-Type: text/html; charset=utf-8');
    $flash = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    $desc = $o['desc'] ?? (setting('description') ?: setting('tagline'));
    ?><!DOCTYPE html>
<html lang="en"<?= $theme !== 'auto' ? ' data-theme="' . e($theme) . '"' : '' ?>
<?= $admin ? ' class="panel"' : '' ?> data-scheme="<?= e(setting('scheme')) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e(
    $title === $site ? $site . ' - ' . setting('tagline') : "$title - $site",
) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<?php if ($admin || on('noindex') || !empty($o['noindex'])): ?>
<meta name="robots" content="noindex">
<?php endif; ?>
<?php if (!empty($o['canonical'])): ?>
<?php $canon = e(full_url($o['canonical'])); ?>
<link rel="canonical" href="<?= $canon ?>">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= $canon ?>">
<?php endif; ?>
<?php if (on('feed_on')): ?>
<link rel="alternate" type="application/rss+xml" title="<?= e($site) ?>"
 href="<?= e(url('/feed.xml')) ?>">
<?php endif; ?>
<?php
$css = ['style.css'];
if (($style !== 'art' && isset(header_arts()[$style])) || !empty($o['heads'])) {
    $css[] = 'headers.css';
}
if ($admin || $withSide) {
    $css[] = 'widgets.css';
}
if ($admin) {
    $css[] = 'admin.css';
}
?>
<?php foreach ($css as $c): ?>
<link rel="stylesheet" href="<?= e(asset($c)) ?>">
<?php endforeach; ?>
</head>
<body data-base="<?= e(base()) ?>" data-csrf="<?= csrf() ?>">
<?= $admin ? '' : notice() ?><div id="page">
<?php
$file = $style === 'image' ? setting('banner_file') : '';
$banner =
    $file === ''
        ? ''
        : ' style="background-image:url(\'' . e(url("/uploads/$file")) . '\')"';
?>
<header id="top"<?= $banner ?>>
<?= header_art($style) ?>

<a href="<?= e(url('/')) ?>"><?= e($site) ?></a>
<p><?= e(setting('tagline')) ?></p>
</header>
<nav class="<?= menu_class() .
    (!$admin && on('menu_sticky') ? ' stick' : '') ?>"
 aria-label="<?= $admin ? 'Control panel' : 'Main' ?>"><?php
if ($admin) {
    echo $o['tabs'];
} else {
    echo '<div class="ml">';
    $items = nav_items();
    [$cur, $as] = nav_here($items);
    foreach ($items as $i => [$l, $h, $new]) {
        // A page without the sidebar has no boxes to jump to.
        $box = ($o['side'] ?? true) === false ? url('/') . $h : $h;
        echo '<a' .
            ($i === $cur ? " aria-current=\"$as\"" : '') .
            ' href="' .
            e($h[0] === '#' ? $box : safe_link($h)) .
            '"' .
            ($new ? ' target="_blank" rel="noopener"' : '') .
            '>' .
            e($l) .
            '</a>';
    }
    echo '</div>';
    if (on('menu_search')) {
        echo '<form class="mq" action="' .
            e(url('/posts')) .
            '" role="search"><input name="q" type="search" value="' .
            e($q) .
            '" placeholder="Search posts" aria-label="Search posts">' .
            '<button class="btn">Go</button></form>';
    }
}
?></nav>
<?php foreach ($flash as [$k, $m]): ?>
<div class="box msg <?= e($k) ?>" role="status">
<div class="a1"><?= e($m) ?></div></div>
<?php endforeach; ?>
<div class="box<?= !$admin && on('menu_search') ? ' nofind' : '' ?>" id="crumb">
<div class="a1"><small><a href="<?= e(url('/')) ?>"><?= e($site) ?></a><?php
foreach ($o['crumb'] ?? [] as [$l, $h]) {
    echo ' &gt; <a href="' . e($h) . '">' . e($l) . '</a>';
}
?></small><h1><?= e($o['h1'] ?? $title) ?></h1></div>
<?php if ($admin): ?>
<div class="a2 s welcome">Welcome, <b><?= e($u['display_name']) ?></b>.<form
 method="post" action="<?= e(url('/admin/logout')) ?>"><?= csrf_field() ?>
<a href="<?= e(url('/')) ?>">View site</a>
<button class="linkish">Log out</button></form></div>
<?php else: ?>
<form class="a2 s" id="find" action="<?= e(url('/posts')) ?>">
<label for="q"><b>Search posts</b></label>
<div class="frow"><input id="q" name="q" type="search" value="<?= e($q) ?>"
 placeholder="bash, systemd..."><button class="btn">Go</button></div></form>
<?php endif; ?>
</div>
<?php if ($admin): ?>
<div id="cols" class="cp">
<aside id="cpmenu"><?= $o['menu'] ?></aside>
<main><?= $main ?></main></div>
<?php elseif ($withSide): ?>
<div id="cols">
<main><?= $main ?></main>
<aside><?= $side ?></aside></div>
<?php else: ?>
<main><?= $main ?></main>
<?php endif; ?>
<?php
if ($withSide && on('show_online')) {
    echo online_box();
}
// "+02:00" becomes "+2", and GMT itself shows nothing after it.
$off = str_replace(':00', '', (new DateTime('now', tz()))->format('P'));
$zone =
    ltrim($off, '+') === '00'
        ? ''
        : ' ' . preg_replace('/^([+-])0?/', '$1', $off);
?>
<footer><span>All times are GMT<?= e($zone) ?>. The time now is
<?= e(fmt(now(), setting('time_format'))) ?>.</span>
<span><?= e(setting('footer_text')) ?></span>
<span><?php if ($u && !$admin): ?>
<a href="<?= e(url('/admin')) ?>">Control panel</a> -
<?php endif; ?>
<a href="<?= e(url('/posts')) ?>">Archive</a> -
<?php if (on('feed_on')): ?>
<a href="<?= e(url('/feed.xml')) ?>">RSS</a> -
<?php endif; ?>
<a href="#top">Top</a></span></footer>
</div>
<?php
$js = [];
if (str_contains($main, '<pre') || !empty($o['hl'])) {
    $js[] = 'hljs/highlight.min.js';
}
$js[] = 'site.js';
if (str_contains($side . $main, 'class="wf"')) {
    $js[] = 'widgets.js';
}
if (!$admin && on('snow')) {
    $js[] = 'snow.js';
}
?>
<?php foreach ([...$js, ...$o['js'] ?? []] as $j): ?>
<script<?= $ns ?> src="<?= e(asset($j)) ?>"></script>
<?php endforeach; ?>
</body></html><?php
}

/* ---- Sidebar ---- */
/**
 * These six are the built-in sidebar boxes. widget_html() calls them. An empty
 * answer means there is nothing to show.
 */
function side_about(): string {
    $o = owner();
    return box(
        'About',
        '<div class="a1 about">' .
            avatar_user($o) .
            '<div><b>' .
            e($o['display_name']) .
            '</b>' .
            ($o['location'] !== ''
                ? '<br><span class="dim">' . e($o['location']) . '</span>'
                : '') .
            '</div>' .
            ($o['bio'] ? '<p>' . nl2br(e($o['bio'])) . '</p>' : '') .
            '</div>',
        'about',
    );
}

function side_cats(): string {
    $cur = $GLOBALS['curCat'] ?? null;
    $r = rows(
        'SELECT c.name, c.slug, c.description, COUNT(p.id) n FROM ' .
            'categories c LEFT JOIN posts p ON p.category_id=c.id AND ' .
            live('p') .
            ' GROUP BY c.id, c.name, c.slug, c.description, c.position ' .
            'ORDER BY c.position, c.name',
    );
    $h =
        '<a class="a1' .
        ($cur === '' ? ' on' : '') .
        '" href="' .
        e(url('/posts')) .
        '">' .
        folder($cur === '' ? 'hot' : '') .
        'All posts<span>' .
        post_count() .
        '</span></a>';
    foreach ($r as $c) {
        $h .=
            '<a class="a1' .
            ($cur === $c['slug'] ? ' on' : '') .
            '" title="' .
            e($c['description']) .
            '" href="' .
            e(url('/category/' . $c['slug'])) .
            '">' .
            folder($cur === $c['slug'] ? 'hot' : '') .
            e($c['name']) .
            "<span>{$c['n']}</span></a>";
    }
    return box('Categories', "<div class=\"rows catl\">$h</div>", 'cats');
}

function side_recent(): string {
    if (!on('comments_show')) {
        return '';
    }
    // STRAIGHT_JOIN starts with the newest comments. Left to itself the
    // database reads every comment first.
    $r = rows(
        'SELECT c.id, c.author, c.created_at, p.title, p.slug, p.type ' .
            'FROM comments c STRAIGHT_JOIN posts p ON p.id=c.post_id WHERE ' .
            "c.status='approved' AND p.comment_mode<>'hidden' AND " .
            live('p', '') .
            ' ORDER BY c.created_at DESC, c.id DESC LIMIT 5',
    );
    $h = '';
    foreach ($r as $i => $c) {
        $h .=
            '<li class="' .
            ($i % 2 ? 'a2' : 'a1') .
            '"><b>' .
            e($c['author']) .
            '</b> on <a href="' .
            e(post_url($c) . '#c' . $c['id']) .
            '">' .
            e($c['title']) .
            '</a><br><span class="dim">' .
            e(when($c['created_at'])) .
            '</span></li>';
    }
    return box(
        'Recent comments',
        '<ul class="rows">' .
            ($h ?: '<li class="a1">No comments yet.</li>') .
            '</ul>',
        'recent',
    );
}

function side_tags(): string {
    $r = rows(
        'SELECT t.slug, MIN(t.name) name, COUNT(*) n FROM post_tags t ' .
            'JOIN posts p ON p.id=t.post_id WHERE ' .
            live('p') .
            ' GROUP BY t.slug ORDER BY n DESC, t.slug LIMIT 30',
    );
    if (!$r) {
        return '';
    }
    usort($r, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    return box(
        'Tags',
        '<div class="a1 tags">' .
            implode(
                ' ',
                array_map(
                    fn($t) => '<a href="' .
                        e(url('/tag/' . $t['slug'])) .
                        '">' .
                        e($t['name']) .
                        "</a> ({$t['n']})",
                    $r,
                ),
            ) .
            '</div>',
        'tags',
    );
}

function side_cal(): string {
    $m = preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', get('cal'))
        ? get('cal')
        : (new DateTime('now', tz()))->format('Y-m');
    $first = new DateTime("$m-01", tz());
    $next = (clone $first)->modify('+1 month');
    $prev = (clone $first)->modify('-1 month');
    $u = fn(DateTime $d) => (clone $d)
        ->setTimezone(new DateTimeZone('UTC'))
        ->format('Y-m-d H:i:s');
    $has = [];
    foreach (
        rows(
            'SELECT p.published_at, p.title FROM posts p WHERE ' .
                live('p') .
                ' AND p.published_at>=? AND p.published_at<?',
            [$u($first), $u($next)],
        )
        as $p
    ) {
        $has[(int) fmt($p['published_at'], 'j')][] = $p['title'];
    }
    $ws = num('week_start', 0, 1);
    $off = ((int) $first->format('w') - $ws + 7) % 7;
    $len = (int) $first->format('t');
    $days = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];
    if ($ws) {
        $days[] = array_shift($days);
    }
    $h = '<table><tr><th>' . implode('</th><th>', $days) . '</th></tr>';
    $today = (new DateTime('now', tz()))->format('Y-m-j');
    for ($i = 0; $i < $off + $len; $i += 7) {
        $h .= '<tr>';
        for ($k = 0; $k < 7; $k++) {
            $d = $i + $k - $off + 1;
            $ok = $d >= 1 && $d <= $len;
            $h .=
                '<td' .
                ($ok && "$m-$d" === $today ? ' class="today"' : '') .
                '>' .
                (!$ok
                    ? ''
                    : (isset($has[$d])
                        ? '<a title="' .
                            e(implode(', ', $has[$d])) .
                            '" href="' .
                            e(
                                url('/posts', [
                                    'date' => sprintf('%s-%02d', $m, $d),
                                ]),
                            ) .
                            "\">$d</a>"
                        : $d)) .
                '</td>';
        }
        $h .= '</tr>';
    }
    $here = url($GLOBALS['path'] ?? '/');
    $qs = array_diff_key($_GET, ['cal' => 1]);
    $lnk = fn($d, $t, $l) => '<a rel="nofollow" aria-label="' .
        $l .
        '" href="' .
        e(
            $here .
                '?' .
                http_build_query($qs + ['cal' => $d->format('Y-m')]) .
                '#cal',
        ) .
        "\">$t</a>";
    return box(
        $first->format('F Y'),
        "<div class=\"a1\">$h</table><div class=\"calnav\">" .
            $lnk($prev, '&lt; ' . $prev->format('M'), 'Previous month') .
            ($next <= new DateTime()
                ? $lnk($next, $next->format('M') . ' &gt;', 'Next month')
                : '<span></span>') .
            '</div></div>',
        'cal',
    );
}

/* ---- Polls ---- */
/** A poll with its options. */
function get_poll(int $id): ?array {
    $p = row('SELECT * FROM polls WHERE id=?', [$id]);
    if ($p) {
        $p['options'] = rows(
            'SELECT * FROM poll_options WHERE poll_id=? ORDER BY position, id',
            [$id],
        );
    }
    return $p;
}

function side_poll(): string {
    $id = val(
        'SELECT id FROM polls WHERE in_sidebar=1 ORDER BY id DESC LIMIT 1',
    );
    return $id ? box('Poll', poll_html(get_poll((int) $id), 's'), 'poll') : '';
}

/** Has this visitor voted? */
function has_voted(int $id): bool {
    return isset($_COOKIE["imns_poll_$id"]) ||
        val('SELECT 1 FROM poll_votes WHERE poll_id=? AND voter=?', [
            $id,
            visitor("poll$id"),
        ]);
}

/**
 * A poll: the form, or the results after a vote. $where tells the sidebar and a
 * post apart.
 */
function poll_html(array $p, string $where): string {
    $id = (int) $p['id'];
    $closed = $p['closes_at'] && $p['closes_at'] <= now();
    $voted = has_voted($id);
    $h = '<div class="a2"><b>' . e($p['question']) . '</b></div>';
    if (!$closed && !$voted && get('results') !== (string) $id) {
        $h .=
            '<form class="a1 pollf" method="post" action="' .
            e(url('/vote')) .
            '">' .
            csrf_field() .
            '<input type="hidden" name="poll" value="' .
            $id .
            '"><input type="hidden" name="back" value="' .
            e($GLOBALS['path'] ?? '/') .
            '">';
        foreach ($p['options'] as $o) {
            $h .=
                '<label><input type="' .
                ($p['multiple'] ? 'checkbox' : 'radio') .
                "\" name=\"choice[]\" value=\"{$o['id']}\">" .
                e($o['label']) .
                '</label>';
        }
        return $h .
            '<div class="frow"><button class="btn">Vote</button> <a ' .
            'rel="nofollow" href="' .
            e(url($GLOBALS['path'] ?? '/', ['results' => $id])) .
            '#poll">Results</a></div></form>';
    }
    $sum = array_sum(array_column($p['options'], 'votes'));
    $h .= '<div class="a1">';
    $mine = array_map(
        'intval',
        explode('.', (string) ($_COOKIE["imns_poll_$id"] ?? '')),
    );
    foreach ($p['options'] as $o) {
        $w = $sum ? round(($o['votes'] / $sum) * 100) : 0;
        $l = e($o['label']);
        if (in_array((int) $o['id'], $mine, true)) {
            $l = "<b>$l</b>";
        }
        $h .=
            "<div class=\"pb\">$l: {$o['votes']} ($w%)" .
            "<i style=\"width:$w%\"></i></div>";
    }
    return $h .
        "<b>Total votes: $sum</b>" .
        ($closed
            ? '<br><span class="dim">This poll is closed.</span>'
            : ($voted
                ? ''
                : '<br><a href="' .
                    e(url($GLOBALS['path'] ?? '/')) .
                    '#poll">Vote</a>')) .
        '</div>';
}

/* ---- Who's online ---- */
/**
 * Crawlers by the name they give themselves. Only names from this list are ever
 * shown, never what the visitor sent.
 */
const CRAWLERS = [
    'Googlebot' => 'Googlebot',
    'GoogleOther' => 'GoogleOther',
    'bingbot' => 'Bingbot',
    'DuckDuckBot' => 'DuckDuckBot',
    'YandexBot' => 'YandexBot',
    'Baiduspider' => 'Baiduspider',
    'Applebot' => 'Applebot',
    'Slurp' => 'Yahoo Slurp',
    'Qwant' => 'Qwantbot',
    'SeznamBot' => 'SeznamBot',
    'PetalBot' => 'PetalBot',
    'GPTBot' => 'GPTBot',
    'OAI-SearchBot' => 'OAI-SearchBot',
    'ChatGPT-User' => 'ChatGPT',
    'ClaudeBot' => 'ClaudeBot',
    'Claude-' => 'Claude',
    'Perplexity' => 'PerplexityBot',
    'Amazonbot' => 'Amazonbot',
    'Bytespider' => 'Bytespider',
    'meta-external' => 'Meta crawler',
    'CCBot' => 'Common Crawl',
    'archive.org_bot' => 'Internet Archive',
    'AhrefsBot' => 'AhrefsBot',
    'SemrushBot' => 'SemrushBot',
    'MJ12bot' => 'MJ12bot',
    'DotBot' => 'DotBot',
    'facebookexternalhit' => 'Facebook preview',
    'Discordbot' => 'Discord preview',
    'Slackbot' => 'Slack preview',
    'TelegramBot' => 'Telegram preview',
    'Twitterbot' => 'X preview',
    'LinkedInBot' => 'LinkedIn preview',
    'WhatsApp' => 'WhatsApp preview',
    'Mastodon' => 'Mastodon preview',
    'UptimeRobot' => 'UptimeRobot',
    'curl/' => 'curl',
    'Wget' => 'Wget',
    'python' => 'A Python script',
    'Go-http-client' => 'A Go program',
];
/** The name of a crawler, or nothing for a person. */
function crawler(string $ua): string {
    foreach (CRAWLERS as $k => $n) {
        if (stripos($ua, $k) !== false) {
            return $n;
        }
    }
    // Cubot is a phone
    return trim($ua) === '' ||
        preg_match('/(?<!cu)bot\b|crawl|spider|monitor/i', $ua)
        ? 'Unknown crawler'
        : '';
}

/**
 * Notes who is here, at most once a minute for the same reader. A crawler takes
 * one row however many addresses it uses.
 */
function track(): void {
    $bot = user() ? '' : crawler($_SERVER['HTTP_USER_AGENT'] ?? '');
    $who = $bot !== '' ? hash('sha256', "bot|$bot") : visitor('online');
    $uid = user()['id'] ?? null;
    $was = row('SELECT user_id FROM online WHERE visitor=? AND seen>?', [
        $who,
        now(-60),
    ]);
    if ($was && $was['user_id'] === $uid) {
        return;
    }
    q('REPLACE INTO online (visitor, user_id, seen, bot) VALUES (?,?,?,?)', [
        $who,
        $uid,
        now(),
        $bot,
    ]);
    if (random_int(1, 20) === 1) {
        q('DELETE FROM online WHERE seen<?', [now(-86400)]);
    }
}

/**
 * A nickname for a guest. It changes every day and says nothing about who they
 * are.
 */
function guest_name(string $visitor, array $taken): string {
    $a = [
        'Sleepy',
        'Curious',
        'Idle',
        'Forked',
        'Verbose',
        'Quiet',
        'Recursive',
        'Mounted',
        'Static',
        'Patched',
        'Rootless',
        'Nested',
        'Portable',
        'Cached',
        'Threaded',
        'Compiled',
        'Detached',
        'Stable',
        'Lazy',
        'Atomic',
        'Buffered',
        'Headless',
        'Hardened',
        'Upstream',
    ];
    $b = [
        'Daemon',
        'Kernel',
        'Process',
        'Penguin',
        'Shell',
        'Pipe',
        'Socket',
        'Inode',
        'Cron Job',
        'Symlink',
        'Tarball',
        'Makefile',
        'Semicolon',
        'Pointer',
        'Packet',
        'Terminal',
        'Regex',
        'Commit',
        'Mutex',
        'Semaphore',
        'Swapfile',
        'Hashbang',
        'Runlevel',
        'Module',
    ];
    $n = hexdec(
        substr(
            hash_hmac(
                'sha256',
                "$visitor|" . substr(now(), 0, 10),
                (string) config('app_key'),
            ),
            0,
            8,
        ),
    );
    for ($i = 0; $i < 576; $i++) {
        $k = ($n + $i) % 576;
        $name = $a[intdiv($k, 24)] . ' ' . $b[$k % 24];
        if (!in_array($name, $taken, true)) {
            break;
        }
    }
    return $name;
}

/** Who is online, at the bottom of the page. */
function online_box(): string {
    $on = rows(
        'SELECT o.visitor, o.user_id, u.display_name FROM online o ' .
            'LEFT JOIN users u ON u.id=o.user_id WHERE o.seen>? AND ' .
            "o.bot='' ORDER BY o.visitor",
        [now(-900)],
    );
    $m = array_unique(array_filter(array_column($on, 'display_name')));
    $g = count(array_filter($on, fn($x) => !$x['user_id']));
    $n = count($m) + $g;
    $lines = $m
        ? [
            '<b class="adm">' .
            implode('</b>, <b class="adm">', array_map('e', $m)) .
            '</b>',
        ]
        : [];
    if (on('online_names') && $g) {
        $me = user() ? '' : visitor('online');
        $ids = array_column(
            array_filter($on, fn($x) => !$x['user_id']),
            'visitor',
        );
        // yours first, so it stays the same and is always listed
        if (in_array($me, $ids, true)) {
            $ids = array_merge([$me], array_diff($ids, [$me]));
        }
        $names = $h = [];
        foreach (array_slice($ids, 0, 20) as $v) {
            $names[] = $w = guest_name($v, $names);
            $h[] = $v === $me ? "<b>$w</b> (you)" : $w;
        }
        $lines[] =
            'Guests: ' .
            implode(', ', $h) .
            ($g > 20 ? ' and ' . number_format($g - 20) . ' more' : '');
    }
    if (!$lines) {
        $lines[] = 'No members online right now.';
    }
    if (
        on('online_bots') &&
        ($bots = rows(
            "SELECT bot, seen FROM online WHERE bot<>'' AND seen>? " .
                'ORDER BY seen DESC',
            [now(-86400)],
        ))
    ) {
        $lines[] =
            'Crawlers in the last day: ' .
            implode(
                ', ',
                array_map(
                    fn($x) => e($x['bot']) .
                        ($x['seen'] > now(-900) ? ' (here now)' : ''),
                    $bots,
                ),
            );
    }
    if ($n > (int) setting('online_max')) {
        save_setting('online_max', (string) $n);
        save_setting('online_max_at', now());
    }
    $pc = post_count();
    $cc = val("SELECT COUNT(*) FROM comments WHERE status='approved'");
    // the newest commenter, and how many there are
    $new = row(
        'SELECT author, COUNT(*) OVER () n FROM comments WHERE ' .
            "status='approved' AND user_id IS NULL GROUP BY author " .
            'ORDER BY MIN(id) DESC LIMIT 1',
    );
    $s = fn($n, $w) => number_format((int) $n) .
        " $w" .
        ((int) $n === 1 ? '' : 's');
    return '<section class="box" id="online"><div class="cat">What\'s going ' .
        'on?</div><div class="head">Currently active: ' .
        $n .
        ' (' .
        $s(count($m), 'member') .
        ' and ' .
        $s($g, 'guest') .
        ')</div><div class="row"><div class="a2"><svg viewBox="0 0 24 ' .
        '24" aria-hidden="true"><path fill="#6d86b7" stroke="#1f2f57" ' .
        'd="M3 21c0-7 4-9 9-9s9 2 9 9z"/><circle cx="12" cy="8" r="5" ' .
        'fill="#ff9a4a" stroke="#1f2f57"/></svg></div><div class="a1">' .
        (setting('online_max_at')
            ? 'Most users ever online was ' .
                e(setting('online_max')) .
                ', on ' .
                e(fmt(setting('online_max_at'), setting('date_format'))) .
                ' at ' .
                e(fmt(setting('online_max_at'), setting('time_format'))) .
                '.<br>'
            : '') .
        implode('<br>', $lines) .
        '</div></div><div class="head">Blog statistics</div><div ' .
        'class="row"><div class="a2"><svg viewBox="0 0 24 24" ' .
        'aria-hidden="true"><path fill="#6d86b7" stroke="#1f2f57" ' .
        'd="M3 12h5v9H3zM16 8h5v13h-5z"/><path fill="#ff9a4a" ' .
        'stroke="#1f2f57" d="M9.500 3h5v18h-5z"/></svg></div><div ' .
        'class="a1">Posts: ' .
        number_format((int) $pc) .
        ', Comments: ' .
        number_format((int) $cc) .
        ', Commenters: ' .
        number_format((int) ($new['n'] ?? 0)) .
        ($new
            ? '<br>Welcome to our newest commenter, <b>' .
                e($new['author']) .
                '</b>'
            : '') .
        '</div></div></section>';
}

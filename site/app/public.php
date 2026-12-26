<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/* Everything readers can reach. */

/**
 * SQL for "readers can see this". Pages are left out unless $type is '' (both)
 * or 'page'.
 */
function live(string $a, string $type = 'post'): string {
    return ($type ? "$a.type='$type' AND " : '') .
        "$a.status='published' AND $a.published_at<='" .
        now() .
        "'";
}

/** How many posts readers can see. Several boxes show it, so it is kept. */
function post_count(): int {
    static $n = null;
    return $n ??= (int) val('SELECT COUNT(*) FROM posts p WHERE ' . live('p'));
}

const POST_COLS =
    'p.*, c.name cat, c.slug cat_slug, (SELECT COUNT(*) FROM comments k ' .
    "WHERE k.post_id=p.id AND k.status='approved') replies";
/**
 * Posts or pages with their category and number of replies. $tail is the order
 * and limit.
 */
function post_rows(string $where, array $a, string $tail): array {
    return rows(
        'SELECT ' .
            POST_COLS .
            ' FROM posts p LEFT JOIN categories c ON ' .
            "c.id=p.category_id WHERE $where $tail",
        $a,
    );
}

/** Opens the right page for an address, or the offline message. */
function public_route(string $path, string $method): void {
    if ($path === '/captcha.png') {
        captcha_png();
    }
    if (on('offline') && !user() && !($path === '/robots.txt')) {
        http_response_code(503);
        header('Retry-After: 3600');
        if (str_ends_with($path, '.xml')) {
            header('Content-Type: text/plain; charset=utf-8');
            echo setting('offline_message');
            return;
        }
        page(
            'Offline',
            '<div class="box"><div class="cat">Message from the ' .
                'board</div><div class="a1 post"><p>' .
                nl2br(e(setting('offline_message'))) .
                '</p></div></div>',
            ['side' => false],
        );
        return;
    }
    if ($method === 'POST' && $path !== '/follow') {
        match ($path) {
            '/comment' => add_comment(),
            '/comment/preview' => preview_comment(),
            '/vote' => add_vote(),
            default => fail(404, 'That page does not exist.'),
        };
        return;
    }
    if ($path === '/follow') {
        follow_page($method);
        return;
    }
    if (preg_match('~^/download/([a-z0-9-]+)$~', $path, $m)) {
        send_file($m[1], $method);
    }
    if (preg_match('~^/widget/(\d+)$~', $path, $m)) {
        widget_frame((int) $m[1]);
        return;
    }
    if (preg_match('~^/post/([a-z0-9-]+)$~', $path, $m)) {
        visit();
        show_post($m[1]);
        return;
    }
    if (preg_match('~^/category/([a-z0-9-]+)$~', $path, $m)) {
        visit();
        show_list(['cat' => $m[1]]);
        return;
    }
    if (preg_match('~^/tag/([a-z0-9-]+)$~', $path, $m)) {
        visit();
        show_list(['tag' => $m[1]]);
        return;
    }
    match ($path) {
        '/' => (function () {
            visit();
            home();
        })(),
        '/posts' => (function () {
            visit();
            show_list([]);
        })(),
        '/feed.xml' => feed(),
        '/sitemap.xml' => sitemap(),
        '/robots.txt' => robots(),
        default => preg_match('~^/([a-z0-9-]+)$~', $path, $m)
            ? (function () use ($m) {
                visit();
                show_page($m[1]);
            })()
            : fail(
                404,
                'That page does not exist. It may have been moved or removed.',
            ),
    };
}

/**
 * Every page for readers starts here. It notes who is here, and lets the
 * browser keep the page, so that Back shows it at once. Not when you are logged
 * in, or when the page may hold the name and email of someone who commented. A
 * captcha question only works on the page that was opened last.
 */
function visit(): void {
    track();
    if (
        !user() &&
        empty($_SESSION['guest']) &&
        empty($_SESSION['draft']) &&
        captcha_type() !== 'question'
    ) {
        header('Cache-Control: private, no-cache');
        header_remove('Pragma');
        header_remove('Expires');
    }
}

/* ---- Pages ---- */
/** The front page: full posts, then the list of all posts. */
function home(): void {
    $GLOBALS['curCat'] = '';
    $posts = post_rows(
        live('p'),
        [],
        'ORDER BY p.sticky DESC, p.published_at DESC LIMIT ' .
            num('home_full', 0, 20),
    );
    $h = '';
    foreach ($posts as $p) {
        $h .=
            post_box($p, true) .
            (on('home_stats') ? comment_stats($p, true) : '');
    }
    if (!$posts && num('home_full')) {
        $h =
            '<div class="box"><div class="cat">Nothing here yet</div>' .
            '<div class="a1 post"><p>The first post is on its way.</p>' .
            '</div></div>';
    }
    page(setting('site_name'), $h . list_box([], 'All posts'), [
        'h1' => 'Latest entries',
        'canonical' => '/',
    ]);
}

/**
 * One post with its comments. The owner also sees drafts and scheduled posts.
 */
function show_post(string $slug): void {
    $p =
        post_rows(
            "p.type='post' AND p.slug=?" . (user() ? '' : ' AND ' . live('p')),
            [$slug],
            '',
        )[0] ?? null;
    if (!$p) {
        fail(404, 'That post does not exist, or it has been taken down.');
    }
    $GLOBALS['curCat'] = $p['cat_slug'];
    if (!user() && empty($_SESSION['seen'][$p['id']])) {
        q('UPDATE posts SET views=views+1 WHERE id=?', [$p['id']]);
        $_SESSION['seen'][$p['id']] = 1;
    }
    $isLive = $p['status'] === 'published' && $p['published_at'] <= now();
    $older = row(
        'SELECT title, slug FROM posts p WHERE ' .
            live('p') .
            ' AND p.published_at<? ORDER BY p.published_at DESC LIMIT 1',
        [$p['published_at']],
    );
    $newer = row(
        'SELECT title, slug FROM posts p WHERE ' .
            live('p') .
            ' AND p.published_at>? ORDER BY p.published_at LIMIT 1',
        [$p['published_at']],
    );
    $h = $isLive
        ? ''
        : '<div class="box msg warn"><div class="a1">Only you can see ' .
            'this: it is ' .
            ($p['status'] === 'draft'
                ? 'a draft.'
                : 'scheduled for ' . e(when($p['published_at'])) . '.') .
            '</div></div>';
    $h .=
        post_box($p, false) .
        (on('post_stats') ? comment_stats($p, false) : '');
    if ($older || $newer) {
        $h .=
            '<div class="box pn"><div class="a1">' .
            ($older
                ? '<small>Older</small><br><a href="' .
                    e(post_url($older)) .
                    '">' .
                    e($older['title']) .
                    '</a>'
                : '') .
            '</div><div class="a1">' .
            ($newer
                ? '<small>Newer</small><br><a href="' .
                    e(post_url($newer)) .
                    '">' .
                    e($newer['title']) .
                    '</a>'
                : '') .
            '</div></div>';
    }
    page($p['title'], $h . comments_box($p), [
        'crumb' => $p['cat']
            ? [[$p['cat'], url('/category/' . $p['cat_slug'])]]
            : [],
        'desc' => excerpt_of($p),
        'canonical' => '/post/' . $p['slug'],
        'noindex' => !$isLive,
    ]);
}

/** One page, with what its template adds. */
function show_page(string $slug): void {
    $p =
        post_rows(
            "p.type='page' AND p.slug=?" .
                (user() ? '' : ' AND ' . live('p', 'page')),
            [$slug],
            '',
        )[0] ?? null;
    if (!$p) {
        fail(
            404,
            'That page does not exist. It may have been moved or removed.',
        );
    }
    if (!user() && empty($_SESSION['seen'][$p['id']])) {
        q('UPDATE posts SET views=views+1 WHERE id=?', [$p['id']]);
        $_SESSION['seen'][$p['id']] = 1;
    }
    $isLive = $p['status'] === 'published';
    $h = $isLive
        ? ''
        : '<div class="box msg warn"><div class="a1">Only you can see ' .
            'this: it is a draft.</div></div>';
    $tpl = $p['template'];
    if ($tpl === 'standard' || trim($p['body']) !== '') {
        $h .=
            '<article class="box" id="post' .
            $p['id'] .
            '"><div class="cat"><h2>' .
            e($p['title']) .
            '</h2></div><div class="a1 post">' .
            render_post($p['body']) .
            '</div>' .
            (user() || $p['edited_at']
                ? '<div class="a2 act"><span class="dim">' .
                    ($p['edited_at']
                        ? 'Last edited ' . e(day($p['edited_at']))
                        : '') .
                    '</span>' .
                    (user()
                        ? '<a class="btn" href="' .
                            e(url('/admin/pages/' . $p['id'])) .
                            '">Edit</a>'
                        : '') .
                    '</div>'
                : '') .
            '</article>';
    } elseif (user()) {
        $h .=
            '<div class="box"><div class="a2 act"><a class="btn" href="' .
            e(url('/admin/pages/' . $p['id'])) .
            '">Edit</a></div></div>';
    }
    $h .= match ($tpl) {
        'downloads' => downloads_box($p),
        'archive' => archive_box($p),
        default => '',
    };
    page($p['title'], $h . comments_box($p), [
        'desc' => excerpt_of($p),
        'canonical' => '/' . $p['slug'],
        'noindex' => !$isLive,
    ]);
}

/** A list of posts: all, one category, one tag, one day or a search. */
function show_list(array $f): void {
    $title = 'All posts';
    $canon = '/posts';
    if (isset($f['cat'])) {
        $c =
            row('SELECT * FROM categories WHERE slug=?', [$f['cat']]) ??
            fail(404, 'That category does not exist.');
        $title = $c['name'];
        $GLOBALS['curCat'] = $f['cat'];
        $canon = '/category/' . $f['cat'];
    } elseif (isset($f['tag'])) {
        $n =
            val('SELECT name FROM post_tags WHERE slug=? LIMIT 1', [
                $f['tag'],
            ]) ?:
            fail(404, 'No posts have that tag.');
        $title = "Tagged: $n";
        $canon = '/tag/' . $f['tag'];
    } else {
        $GLOBALS['curCat'] = '';
    }
    if (get('q') !== '') {
        $f['q'] = cut(get('q'), 100);
        $title = 'Search results: ' . $f['q'];
    }
    if (preg_match('/^\d{4}-\d\d-\d\d$/', get('date')) && to_utc(get('date'))) {
        $f['date'] = get('date');
        $title = 'Posts from ' . day(to_utc($f['date']));
    }
    page($title, list_box($f, $title), [
        'canonical' => $canon,
        'noindex' => isset($f['q']),
    ]);
}

/* ---- Pieces ---- */
/** A post. On the front page it stops at the "read more" line. */
function post_box(array $p, bool $home): string {
    static $us = [];
    $u = $us[$p['user_id']] ??= row('SELECT * FROM users WHERE id=?', [
        $p['user_id'],
    ]);
    $n = post_count();
    $body = $p['body'];
    $more = '';
    if ($home && ($cut = strpos($body, '<hr class="more">')) !== false) {
        $body = substr($body, 0, $cut);
        $more =
            '<p><a class="btn" href="' .
            e(post_url($p)) .
            '#more">Read the rest</a></p>';
    }
    $tags = rows(
        'SELECT name, slug FROM post_tags WHERE post_id=? ORDER BY name',
        [$p['id']],
    );
    $st = comment_state($p);
    $plain = excerpt_of($p, 140);
    return '<article class="box" id="post' .
        $p['id'] .
        '"><div class="cat"><span>' .
        ($p['sticky'] ? 'Sticky: ' : '') .
        e($p['cat'] ?? 'Uncategorized') .
        '</span></div>' .
        '<div class="head"><time datetime="' .
        e(str_replace(' ', 'T', $p['published_at'])) .
        'Z">' .
        e(when($p['published_at'])) .
        '</time><a href="' .
        e(post_url($p)) .
        '">#' .
        $p['id'] .
        '</a></div>' .
        '<div class="a2 who">' .
        avatar_user($u) .
        '<div class="n"><b>' .
        e($u['display_name']) .
        '</b><br><small>' .
        e($u['title']) .
        '</small><div class="rep" aria-hidden="true">' .
        str_repeat('<i></i>', (int) $u['rep']) .
        '</div></div><div class="st">Join date: ' .
        e(fmt($u['created_at'], 'M Y')) .
        ($u['location'] !== '' ? '<br>Location: ' . e($u['location']) : '') .
        "<br>Posts: $n</div></div>" .
        '<div class="a1 post"><h2><a href="' .
        e(post_url($p)) .
        '">' .
        e($p['title']) .
        '</a></h2>' .
        render_post($body) .
        $more .
        ($tags
            ? '<p class="s tags">Tags: ' .
                implode(
                    ', ',
                    array_map(
                        fn($t) => '<a href="' .
                            e(url('/tag/' . $t['slug'])) .
                            '">' .
                            e($t['name']) .
                            '</a>',
                        $tags,
                    ),
                ) .
                '</p>'
            : '') .
        ($p['show_sig'] && $u['signature']
            ? '<div class="sig">' . render_comment($u['signature']) . '</div>'
            : '') .
        '</div>' .
        '<div class="a2 act"><span class="dim">' .
        ($p['edited_at']
            ? 'Last edited ' .
                e(day($p['edited_at'])) .
                ' at ' .
                e(fmt($p['edited_at'], setting('time_format')))
            : '') .
        '</span>' .
        (user()
            ? '<a class="btn" href="' .
                e(url('/admin/posts/' . $p['id'])) .
                '">Edit</a>'
            : '') .
        ($st['show']
            ? '<a class="btn" href="' .
                e($home ? post_url($p) : '') .
                '#comments">Comments (' .
                $p['replies'] .
                ')</a>'
            : '') .
        ($st['open']
            ? '<a class="btn" href="' .
                e(post_url($p)) .
                '#reply" data-quote data-who="' .
                e($u['display_name']) .
                '" data-text="' .
                e($plain) .
                '">Quote</a>'
            : '') .
        '</div></article>';
}

/** Do comments show on this post, are they open, and if not, why? */
function comment_state(array $p): array {
    $show = on('comments_show') && $p['comment_mode'] !== 'hidden';
    $days = num('close_days');
    $why = '';
    if (!on('comments_on') || $p['comment_mode'] === 'closed') {
        $why = 'Comments are closed.';
    } elseif (
        $p['comment_mode'] === 'default' &&
        $days &&
        $p['published_at'] < now(-86400 * $days)
    ) {
        $why = "Comments close after $days days.";
    } elseif ($p['status'] !== 'published' || $p['published_at'] > now()) {
        $why = 'Comments open when this post is published.';
    }
    return ['show' => $show, 'open' => $show && $why === '', 'why' => $why];
}

/** The title under a commenter's name, by number of comments. */
function rank(int $n): string {
    return $n >= 20 ? 'Senior member' : ($n >= 5 ? 'Member' : 'New member');
}

/** The comments readers can see. The stats and the list share them. */
function post_comments(int $id): array {
    static $c = [];
    return $c[$id] ??= rows(
        "SELECT * FROM comments WHERE post_id=? AND status='approved' " .
            'ORDER BY id',
        [$id],
    );
}

/** The comments on a post, and the reply form. */
function comments_box(array $p): string {
    $st = comment_state($p);
    if (!$st['show']) {
        return '';
    }
    $cs = post_comments((int) $p['id']);
    $counts = $cs
        ? array_column(
            rows(
                'SELECT author, COUNT(*) n FROM comments WHERE ' .
                    "status='approved' AND author IN (" .
                    implode(',', array_fill(0, count($cs), '?')) .
                    ') GROUP BY author',
                array_column($cs, 'author'),
            ),
            'n',
            'author',
        )
        : [];
    $h = '';
    $title = owner()['title'];
    foreach ($cs as $i => $c) {
        $h .=
            '<div class="head" id="c' .
            $c['id'] .
            '"><span>' .
            e(when($c['created_at'])) .
            '</span><a href="' .
            e(post_url($p)) .
            '#c' .
            $c['id'] .
            '">#' .
            ($i + 1) .
            '</a></div><div class="a2 row">' .
            avatar_comment($c) .
            '<div><b>' .
            e($c['author']) .
            '</b><br><small class="dim">' .
            e(
                $c['user_id']
                    ? $title
                    : rank((int) ($counts[$c['author']] ?? 1)),
            ) .
            '</small></div><span class="sp"></span>' .
            (user()
                ? '<a class="s" href="' .
                    e(url('/admin/comments/' . $c['id'])) .
                    '">Edit</a>'
                : '') .
            ($st['open']
                ? '<button type="button" class="btn" data-quote data-who="' .
                    e($c['author']) .
                    '" data-text="' .
                    e(
                        trim(
                            preg_replace(
                                '~\[quote.*?\[/quote\]~is',
                                '',
                                $c['body'],
                            ) ?? $c['body'],
                        ),
                    ) .
                    '">Quote</button>'
                : '') .
            '</div><div class="a1 post">' .
            render_comment($c['body']) .
            '</div>';
    }
    if (!$cs) {
        $h =
            '<div class="a1">No comments yet.' .
            ($st['open'] ? ' Be the first to reply.' : '') .
            '</div>';
    }
    return '<section class="box" id="comments"><div class="cat"><h2>Comments' .
        ($cs ? ' (' . count($cs) . ')' : '') .
        '</h2></div><div class="rows cm">' .
        $h .
        '</div>' .
        ($st['open']
            ? reply_form($p)
            : '<div class="a2 s">' . e($st['why']) . '</div>') .
        '</section>';
}

/**
 * How much was said, and what was said last. On the post's own page the
 * comments follow, so it needs no buttons there.
 */
function comment_stats(array $p, bool $home): string {
    $st = comment_state($p);
    if (
        !$st['show'] ||
        !(on('stats_numbers') || on('stats_latest') || on('stats_active'))
    ) {
        return '';
    }
    $cs = post_comments((int) $p['id']);
    $reply = $st['open']
        ? '<a class="btn" href="' . e(post_url($p)) . '#reply">Reply</a>'
        : '';
    if (!$cs) {
        return $home && $st['open']
            ? box(
                'Comment stats',
                '<div class="a1 cstart"><span>No comments yet. Be the ' .
                    'first to reply.</span>' .
                    $reply .
                    '</div>',
            )
            : '';
    }
    $by = $face = [];
    foreach ($cs as $c) {
        $by[$c['author']] = ($by[$c['author']] ?? 0) + 1;
        $face[$c['author']] = $c;
    }
    arsort($by);
    $n = count($cs);
    $max = max($by);
    $last = end($cs);
    $words = (int) preg_match_all(
        '/\S+/u',
        implode(' ', array_column($cs, 'body')),
    );
    $week = count(
        array_filter($cs, fn($c) => $c['created_at'] > now(-7 * 86400)),
    );
    $tile = fn($v, $l) => '<div class="a1"><b>' . $v . '</b>' . $l . '</div>';
    $h = !on('stats_numbers')
        ? ''
        : '<div class="ctiles">' .
            $tile(number_format($n), $n === 1 ? 'comment' : 'comments') .
            $tile(
                number_format(count($by)),
                count($by) === 1 ? 'person' : 'people',
            ) .
            $tile(number_format($week), 'this week') .
            $tile(number_format($words), $words === 1 ? 'word' : 'words') .
            '</div>';
    $top = '';
    foreach (array_slice($by, 0, 4, true) as $a => $k) {
        $top .=
            '<li>' .
            avatar_comment($face[$a]) .
            '<div><b>' .
            e($a) .
            '</b><i style="width:' .
            round(($k / $max) * 100) .
            '%"></i></div><span>' .
            $k .
            '</span></li>';
    }
    $said = trim(
        preg_replace(
            [
                '~\[quote\b.*?\[/quote\]~is',
                '~\[code\b.*?\[/code\]~is',
                '~\[/?[a-z]+(?:=[^\]]*)?\]~i',
                '/\s+/u',
            ],
            ['', '(code)', '', ' '],
            $last['body'],
        ) ?? '',
    );
    $pair =
        (on('stats_active')
            ? '<div class="a2"><h3>Most active</h3><ul class="ctop">' .
                $top .
                '</ul></div>'
            : '') .
        (!on('stats_latest')
            ? ''
            : '<div class="a2"><h3>Latest reply</h3><p><b>' .
                e($last['author']) .
                '</b> <span class="dim">' .
                e(when($last['created_at'])) .
                '</span></p>' .
                ($said !== ''
                    ? '<p class="csaid">' .
                        e(
                            mb_strlen($said) > 140
                                ? rtrim(cut($said, 140)) . '...'
                                : $said,
                        ) .
                        '</p>'
                    : '') .
                '<a href="' .
                e(post_url($p)) .
                '#c' .
                $last['id'] .
                '">Read this reply</a></div>');
    if ($pair !== '') {
        $h .= "<div class=\"cpair\">$pair</div>";
    }
    return box(
        'Comment stats',
        $h .
            ($home
                ? '<div class="a1 act"><a class="btn" href="' .
                    e(post_url($p)) .
                    '#comments">Read the comments</a>' .
                    $reply .
                    '</div>'
                : ''),
    );
}

/** The form to write a comment. */
function reply_form(array $p): string {
    $u = user();
    $d = $_SESSION['draft'][$p['id']] ?? [];
    unset($_SESSION['draft'][$p['id']]);
    $g = $_SESSION['guest'] ?? [];
    $_SESSION['form_at'] = time();
    $tags = '';
    foreach (custom_tags() as $t) {
        if ($t['in_comments']) {
            $tags .=
                '<button type="button" data-t="' .
                e($t['tag']) .
                '" title="' .
                e($t['label']) .
                '">' .
                e($t['tag']) .
                '</button>';
        }
    }
    $opts = '';
    foreach (LANGS as $k => $l) {
        $opts .= '<option value="' . $k . '">' . e($l) . '</option>';
    }
    return '<div class="head">Quick reply</div><form class="a2" id="reply" ' .
        'method="post" action="' .
        e(url('/comment')) .
        '">' .
        csrf_field() .
        '<input type="hidden" name="post" value="' .
        $p['id'] .
        '">' .
        (!empty($d['error'])
            ? '<p class="err" role="alert">' . e($d['error']) . '</p>'
            : '') .
        ($u
            ? '<p class="s">Replying as <b>' .
                e($u['display_name']) .
                '</b></p>'
            : '<div class="two"><p><label for="nick">Name</label><input ' .
                'id="nick" name="author" maxlength="40" ' .
                'autocomplete="name" required value="' .
                e($d['author'] ?? ($g['author'] ?? '')) .
                '"></p><p><label for="mail">Email (never shown' .
                (on('require_email') ? '' : ', optional') .
                ')</label><input id="mail" name="email" type="email" ' .
                'maxlength="190" autocomplete="email"' .
                (on('require_email') ? ' required' : '') .
                ' value="' .
                e($d['email'] ?? ($g['email'] ?? '')) .
                '"></p></div><p class="hp" aria-hidden="true">' .
                '<label>Leave this empty <input name="website" ' .
                'tabindex="-1" autocomplete="off"></label></p>') .
        '<div id="bar" role="group" aria-label="Formatting"><button ' .
        'type="button" data-t="b" aria-label="Bold"><b>B</b></button>' .
        '<button type="button" data-t="i" aria-label="Italic"><i>I</i>' .
        '</button><button type="button" data-t="u" ' .
        'aria-label="Underline"><u>U</u></button><button type="button" ' .
        'data-t="quote">Quote</button><button type="button" ' .
        'data-t="url">Link</button><button type="button" ' .
        'data-t="code">Code</button><select id="clang" ' .
        'aria-label="Code language">' .
        $opts .
        '</select>' .
        $tags .
        '</div>' .
        '<label for="msg">Message</label><textarea id="msg" ' .
        'name="body" required maxlength="' .
        num('max_length', 100, 60000) .
        '">' .
        e($d['body'] ?? '') .
        '</textarea><div id="pv" class="a1 post" role="region" ' .
        'aria-label="Preview" hidden></div>' .
        (!$u && follow_on()
            ? '<p><label class="yn"><input type="checkbox" name="follow" ' .
                'value="1"' .
                (!empty($d['follow']) ? ' checked' : '') .
                '> Email me when someone replies</label></p>'
            : '') .
        ($u ? '' : captcha_field() . spam_notice()) .
        '<div class="frow"><button class="btn">Post reply</button>' .
        '<button type="button" class="btn alt" id="pvb" ' .
        'aria-expanded="false" aria-controls="pv" data-hl="' .
        e(asset('hljs/highlight.min.js')) .
        '" hidden>Preview</button></div></form>';
}

/** The table of posts, with sorting and page numbers. $f holds the filters. */
function list_box(array $f, string $title): string {
    global $path;
    $sorts = [
        'title' => 'p.title',
        'date' => 'p.published_at',
        'replies' => 'replies',
        'views' => 'p.views',
    ];
    $s = isset($sorts[get('sort')]) ? get('sort') : 'date';
    $dir =
        get('dir') === 'asc' || ($s === 'title' && get('dir') !== 'desc')
            ? 'asc'
            : 'desc';
    // searches cover pages too
    $w = live('p', isset($f['q']) ? '' : 'post');
    $a = [];
    if (isset($f['cat'])) {
        $w .= ' AND c.slug=?';
        $a[] = $f['cat'];
    }
    if (isset($f['tag'])) {
        $w .=
            ' AND EXISTS (SELECT 1 FROM post_tags t WHERE ' .
            't.post_id=p.id AND t.slug=?)';
        $a[] = $f['tag'];
    }
    foreach (
        preg_split('/\s+/', $f['q'] ?? '', 8, PREG_SPLIT_NO_EMPTY)
        as $word
    ) {
        $w .=
            ' AND (p.title LIKE ? OR p.body LIKE ? OR EXISTS (SELECT 1 ' .
            'FROM post_tags t WHERE t.post_id=p.id AND t.name LIKE ?) ' .
            'OR (p.template=\'downloads\' AND EXISTS (SELECT 1 FROM ' .
            'downloads d WHERE d.post_id=p.id AND d.shown=1 AND ' .
            '(d.name LIKE ? OR d.body LIKE ?))))';
        $l = '%' . addcslashes($word, '%_\\') . '%';
        array_push($a, $l, $l, $l, $l, $l);
    }
    if (isset($f['date'])) {
        $w .= ' AND p.published_at>=? AND p.published_at<?';
        array_push($a, to_utc($f['date']), to_utc($f['date'] . ' +1 day'));
    }
    if (isset($f['from'])) {
        $w .= ' AND p.published_at>=?';
        $a[] = to_utc($f['from']);
    }
    if (isset($f['to'])) {
        $w .= ' AND p.published_at<?';
        $a[] = to_utc($f['to'] . ' +1 day');
    }
    $total = (int) val(
        'SELECT COUNT(*) FROM posts p LEFT JOIN categories c ON ' .
            "c.id=p.category_id WHERE $w",
        $a,
    );
    $per = num('list_size', 1, 100);
    $pages = max(1, (int) ceil($total / $per));
    $pg = max(1, min($pages, (int) get('page')));
    $r = post_rows(
        $w,
        $a,
        'ORDER BY ' .
            ($s === 'date' ? 'p.sticky DESC, ' : '') .
            "{$sorts[$s]} $dir, p.id DESC LIMIT $per OFFSET " .
            ($pg - 1) * $per,
    );
    $lp = $path === '/' ? '/posts' : $path;
    $keep = [
        'q' => $f['q'] ?? null,
        'date' => $f['date'] ?? null,
        'from' => $f['from'] ?? null,
        'to' => $f['to'] ?? null,
    ];
    $th = function ($k, $l) use ($s, $dir, $lp, $keep) {
        $nd =
            $s === $k
                ? ($dir === 'asc'
                    ? 'desc'
                    : 'asc')
                : ($k === 'title'
                    ? 'asc'
                    : 'desc');
        return '<th' .
            ($s === $k ? ' aria-sort="' . $dir . 'ending"' : '') .
            '><a rel="nofollow" href="' .
            e(url($lp, $keep + ['sort' => $k, 'dir' => $nd])) .
            "\">$l</a></th>";
    };
    $h =
        '<table><thead><tr><th></th>' .
        $th('title', 'Post') .
        $th('date', 'Date') .
        (on('comments_show') ? $th('replies', 'Replies') : '') .
        $th('views', 'Views') .
        '</tr></thead><tbody>';
    $hot = num('hot_replies', 1);
    foreach ($r as $p) {
        $h .=
            '<tr><td><button type="button" class="fbtn" data-pv ' .
            'aria-expanded="false" aria-label="Preview ' .
            e($p['title']) .
            '">' .
            folder($p['replies'] >= $hot ? 'hot' : '') .
            '</button></td><td><a href="' .
            e(post_url($p)) .
            '">' .
            ($p['sticky'] ? '<b>Sticky:</b> ' : '') .
            e($p['title']) .
            '</a><br><span class="dim">' .
            e($p['type'] === 'page' ? 'Page' : $p['cat'] ?? 'Uncategorized') .
            '</span></td><td>' .
            e(day($p['published_at'])) .
            '</td>' .
            (on('comments_show') ? "<td>{$p['replies']}</td>" : '') .
            '<td>' .
            number_format((int) $p['views']) .
            '</td></tr><tr class="pv" hidden><td colspan="5">' .
            e(excerpt_of($p)) .
            ' <a href="' .
            e(post_url($p)) .
            '">Read the post</a></td></tr>';
    }
    if (!$r) {
        $h .=
            '<tr class="pv"><td colspan="5">No posts match. Try ' .
            'another word or category.</td></tr>';
    }
    $h .=
        '</tbody></table><div class="a2 foot"><span>' .
        $total .
        ' post' .
        ($total === 1 ? '' : 's') .
        '. Click a folder for a preview; orange ones have ' .
        $hot .
        ' or more replies.</span>' .
        pager(
            $pg,
            $pages,
            fn($n) => url(
                $lp,
                $keep + [
                    'sort' => get('sort'),
                    'dir' => get('dir'),
                    'page' => $n,
                ],
            ),
        ) .
        '</div>';
    return '<section class="box" id="archive"><div class="cat"><h2>' .
        e($title) .
        "</h2></div>$h</section>";
}

/* ---- Actions ---- */
/** Shows a comment as it will look. Nothing is stored. */
function preview_comment(): never {
    $p =
        row('SELECT * FROM posts WHERE id=?', [(int) post('post')]) ??
        fail(404, 'That post does not exist.');
    if (!comment_state($p)['open']) {
        fail(403, 'Comments are closed on this post.');
    }
    if (mb_strlen(post('body')) > num('max_length', 100, 60000)) {
        fail(
            422,
            'Keep it under ' . num('max_length', 100, 60000) . ' characters.',
        );
    }
    json_out(['html' => render_comment(post('body'))]);
}

/**
 * Takes a new comment through every check, stores it and tells whoever should
 * know.
 */
function add_comment(): never {
    $p =
        row('SELECT * FROM posts WHERE id=?', [(int) post('post')]) ??
        fail(404, 'That post does not exist.');
    if (!comment_state($p)['open']) {
        fail(403, 'Comments are closed on this post.');
    }
    $u = user();
    $body = post('body');
    $author = $u
        ? $u['display_name']
        : preg_replace('/[\s\p{C}]+/u', ' ', post('author'));
    $email = $u ? $u['email'] : post('email');
    $bad = function (string $m) use ($p, $author, $email, $body): never {
        $_SESSION['draft'][$p['id']] = [
            'error' => $m,
            'author' => cut((string) $author, 40),
            'email' => cut($email, 190),
            'body' => cut($body, 60000),
            'follow' => post('follow') === '1',
        ];
        redirect(post_url($p) . '#reply');
    };
    $status = 'approved';
    if (!$u) {
        // bots get a polite nothing
        if (post('website') !== '') {
            flash('Thanks. Your comment is waiting for approval.');
            redirect(post_url($p) . '#comments');
        }
        $o = owner();
        $cap = captcha_ok();
        if ($cap !== true) {
            $bad($cap);
        }
        if (time() - (int) ($_SESSION['form_at'] ?? time()) < 3) {
            $bad('That was very fast. Wait a few seconds and post again.');
        }
        if (
            $author === null ||
            trim($author) === '' ||
            mb_strlen($author) > 40
        ) {
            $bad('Enter a name of up to 40 characters.');
        }
        if (
            $email === ''
                ? on('require_email')
                : !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            $bad('Enter a valid email address.');
        }
        if (
            in_array(
                mb_strtolower($author),
                [
                    mb_strtolower($o['display_name']),
                    mb_strtolower($o['username']),
                ],
                true,
            ) ||
            ($email !== '' && strcasecmp($email, $o['email']) === 0)
        ) {
            $bad(
                'That name or email belongs to the author of this ' .
                    'blog. Pick another.',
            );
        }
        $_SESSION['guest'] = ['author' => $author, 'email' => $email];
        if (
            val('SELECT 1 FROM comments WHERE ip=? AND created_at>?', [
                ip(),
                now(-num('flood_seconds', 0, 86400)),
            ])
        ) {
            $bad(
                'Please wait ' .
                    num('flood_seconds') .
                    ' seconds between comments.',
            );
        }
        // The email alone proves nothing, so the browser has to be the one that
        // wrote before.
        $seen = $_COOKIE['imns_reader'] ?? '';
        if (!is_string($seen) || !preg_match('/^[0-9a-f]{40}$/', $seen)) {
            $seen = bin2hex(random_bytes(20));
        }
        $browser = hash('sha256', $seen);
        $known =
            $email !== '' &&
            val(
                'SELECT 1 FROM comments WHERE email=? AND browser=? ' .
                    "AND status='approved' LIMIT 1",
                [$email, $browser],
            );
    }
    if (!mb_check_encoding($body, 'UTF-8')) {
        $bad('That message has characters that cannot be read. Type it again.');
    }
    if ($body === '') {
        $bad('Write a message first.');
    }
    if (mb_strlen($body) > num('max_length', 100, 60000)) {
        $bad('Keep it under ' . num('max_length', 100, 60000) . ' characters.');
    }
    if (
        val('SELECT 1 FROM comments WHERE post_id=? AND author=? AND body=?', [
            $p['id'],
            $author,
            $body,
        ])
    ) {
        $bad('You already posted that.');
    }
    if (!$u) {
        // last, so that nothing is sent to a service for a comment that is
        // refused anyway
        if (
            setting('moderation') === 'all' ||
            (setting('moderation') === 'first' && !$known) ||
            count(spam_links(spam_text($body))) > num('max_links', 0)
        ) {
            $status = 'pending';
        }
        foreach (
            array_filter(
                array_map('trim', explode("\n", setting('blocked_words'))),
            )
            as $w
        ) {
            if (
                mb_stripos("$author\n$email\n$body", $w) !== false ||
                $w === ip()
            ) {
                $status = 'spam';
                $sp = [
                    'score' => 100,
                    'why' => cut("contains \"$w\", which you blocked", 500),
                ];
                break;
            }
        }
        if ($status !== 'spam' && setting('spam_level') !== 'off') {
            $agent = cut(
                mb_scrub((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')),
                255,
            );
            $r = spam_check(
                [
                    'author' => $author,
                    'email' => $email,
                    'body' => $body,
                    'ip' => ip(),
                    'agent' => $agent,
                ],
                $p,
                (bool) $known,
            );
            if ($r['spam']) {
                $status = 'spam';
            } elseif ($r['hold']) {
                $status = 'pending';
            }
            // Akismet wants the browser again when it was wrong
            $sp = [
                'score' => $r['score'],
                'why' => $r['why'],
                'akismet' => $r['akismet'],
                'agent' => $r['akismet'] === '' ? '' : $agent,
            ];
        }
    }
    $id = insert(
        'comments',
        [
            'post_id' => $p['id'],
            'user_id' => $u['id'] ?? null,
            'author' => $author,
            'email' => $email,
            'body' => $body,
            'status' => $status,
            'ip' => ip(),
            'created_at' => now(),
            'browser' => $browser ?? '',
        ] +
            ($sp ?? []),
    );
    if (!$u) {
        setcookie('imns_reader', $seen, [
            'expires' => time() + 31536000,
            'path' => base() . '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => is_https(),
        ]);
    }
    if (
        !$u &&
        $status !== 'spam' &&
        post('follow') === '1' &&
        $email !== '' &&
        follow_on()
    ) {
        follow_ask((int) $p['id'], $email);
    }
    mail_new_comment(
        [
            'id' => $id,
            'user_id' => $u['id'] ?? null,
            'author' => $author,
            'body' => $body,
            'status' => $status,
        ],
        $p,
    );
    comments_approved([$id]);
    if ($status === 'approved') {
        flash('Your comment was posted.');
        redirect(post_url($p) . "#c$id");
    }
    flash('Thanks. Your comment is waiting for approval.');
    redirect(post_url($p) . '#comments');
}

/** Takes a vote in a poll, once per visitor. */
function add_vote(): never {
    $p = get_poll((int) post('poll')) ?? fail(404, 'That poll does not exist.');
    $id = (int) $p['id'];
    $back = preg_match('~^/((post|category|tag)/)?[a-z0-9-]*$~', post('back'))
        ? post('back')
        : '/';
    $pick = array_values(
        array_unique(
            array_intersect(
                array_map('intval', post_list('choice')),
                array_map('intval', array_column($p['options'], 'id')),
            ),
        ),
    );
    if (!$p['multiple']) {
        $pick = array_slice($pick, 0, 1);
    }
    if ($p['closes_at'] && $p['closes_at'] <= now()) {
        flash('That poll is closed.', 'warn');
    } elseif (!$pick) {
        flash('Pick an option first.', 'warn');
    } elseif (has_voted($id)) {
        flash('You have already voted in this poll.', 'warn');
    } else {
        $net = hash_hmac(
            'sha256',
            "poll$id|" . ip_net(),
            (string) config('app_key'),
        );
        db()->beginTransaction();
        q('SELECT id FROM polls WHERE id=? FOR UPDATE', [$id])->fetchAll();
        // A few votes per network leaves room for a household or an office, but
        // not for one person changing browsers.
        if (
            !user() &&
            val('SELECT COUNT(*) FROM poll_votes WHERE poll_id=? AND net=?', [
                $id,
                $net,
            ]) >= 3
        ) {
            db()->commit();
            flash(
                'There have been several votes from your network ' .
                    'already, so this one was not counted.',
                'warn',
            );
            redirect(url($back) . '#poll');
        }
        if (
            q(
                'INSERT IGNORE INTO poll_votes (poll_id, voter, net, ' .
                    'created_at) VALUES (?,?,?,?)',
                [$id, visitor("poll$id"), $net, now()],
            )->rowCount()
        ) {
            foreach ($pick as $o) {
                q('UPDATE poll_options SET votes=votes+1 WHERE id=?', [$o]);
            }
        }
        db()->commit();
        setcookie("imns_poll_$id", implode('.', $pick), [
            'expires' => time() + 31536000,
            'path' => base() . '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => is_https(),
        ]);
        flash('Thanks for voting.');
    }
    redirect(url($back) . '#poll');
}

/* ---- Feed, sitemap, robots ---- */
/** Adds the domain to links and images, because feed readers need it. */
function absolute(string $html): string {
    return preg_replace(
        '~(href|src)="/(?!/)~',
        '$1="' .
            e(
                preg_replace(
                    '~^(https?://[^/]+).*~',
                    '$1',
                    setting('site_url'),
                ),
            ) .
            '/',
        $html,
    );
}

/** The RSS feed. */
function feed(): void {
    if (!on('feed_on')) {
        http_response_code(404);
        exit();
    }
    header('Content-Type: application/rss+xml; charset=utf-8');
    $x = fn($s) => htmlspecialchars(
        preg_replace(
            '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}' .
                '\x{10000}-\x{10FFFF}]/u',
            '',
            (string) $s,
        ),
        ENT_XML1 | ENT_QUOTES,
        'UTF-8',
    );
    echo '<?xml version="1.0" encoding="UTF-8"?>' .
        "\n" .
        '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">' .
        '<channel><title>' .
        $x(setting('site_name')) .
        '</title><link>' .
        $x(full_url('/')) .
        '</link><description>' .
        $x(setting('description') ?: setting('tagline')) .
        '</description><atom:link href="' .
        $x(full_url('/feed.xml')) .
        '" rel="self" type="application/rss+xml"/>';
    foreach (
        post_rows(
            live('p'),
            [],
            'ORDER BY p.published_at DESC LIMIT ' . num('feed_count', 1, 100),
        )
        as $p
    ) {
        $body = on('feed_full')
            ? absolute(
                render_post(preg_replace('~\[poll=\d+\]~', '', $p['body'])),
            )
            : e(excerpt_of($p, 400));
        echo '<item><title>' .
            $x($p['title']) .
            '</title><link>' .
            $x(full_url('/post/' . $p['slug'])) .
            '</link><guid isPermaLink="false">post-' .
            $p['id'] .
            '</guid><pubDate>' .
            gmdate(DATE_RSS, strtotime($p['published_at'] . ' UTC')) .
            '</pubDate>' .
            ($p['cat'] ? '<category>' . $x($p['cat']) . '</category>' : '') .
            '<description>' .
            $x($body) .
            '</description></item>';
    }
    echo '</channel></rss>';
}

/** The list of addresses for search engines. */
function sitemap(): void {
    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' .
        "\n" .
        '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' .
        '<url><loc>' .
        e(full_url('/')) .
        '</loc></url>';
    foreach (
        rows(
            'SELECT slug, type, COALESCE(edited_at, published_at) t ' .
                'FROM posts p WHERE ' .
                live('p', '') .
                ' ORDER BY published_at DESC LIMIT 50000',
        )
        as $p
    ) {
        echo '<url><loc>' .
            e(full_url(($p['type'] === 'page' ? '/' : '/post/') . $p['slug'])) .
            '</loc><lastmod>' .
            substr($p['t'], 0, 10) .
            '</lastmod></url>';
    }
    echo '</urlset>';
}

/** Which parts search engines should skip. */
function robots(): void {
    header('Content-Type: text/plain');
    echo "User-agent: *\n" .
        (on('noindex')
            ? "Disallow: /\n"
            : 'Disallow: ' .
                url('/admin') .
                "\nDisallow: " .
                url('/download/') .
                "\nSitemap: " .
                full_url('/sitemap.xml') .
                "\n");
}

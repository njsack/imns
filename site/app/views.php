<?php
declare(strict_types=1);
/* Page frame, sidebar boxes and shared pieces of the board layout. */

/** Menu bar links, stored one per line as: Label | link, with | new at the end for links that open a new tab. */
function nav_items(): array {
    return array_map(function ($x) { $new = str_ends_with($x[1], ' | new'); return [$x[0], $new ? substr($x[1], 0, -6) : $x[1], $new]; }, pairs(setting('nav_menu')));
}
function folder(string $c = ''): string { return '<svg class="fold ' . $c . '" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 6q0-2 2-2h5l2 3h9q2 0 2 2v9q0 2-2 2H4q-2 0-2-2z" stroke="#1f2f57"/><path d="M3 10h18" stroke="#fff" stroke-opacity=".7"/></svg>'; }
function box(string $title, string $body, string $id = '', bool $h = false): string {
    return '<section class="box"' . ($id ? " id=\"$id\"" : '') . '><div class="cat">' . ($h ? '<h2>' . e($title) . '</h2>' : e($title)) . "</div>$body</section>";
}
function header_art(): string { return <<<'S'
<svg viewBox="0 0 520 128" aria-hidden="true">
 <defs><linearGradient id="ha" x2="0" y2="1"><stop stop-color="#4a5876"/><stop offset="1" stop-color="#1b2338"/></linearGradient><linearGradient id="hb" x2="0" y2="1"><stop stop-color="#1a2136"/><stop offset="1" stop-color="#0b0f1b"/></linearGradient><linearGradient id="hc" x2="0" y2="1"><stop stop-color="#f2f5fb"/><stop offset="1" stop-color="#a3b0cb"/></linearGradient></defs>
 <g fill="none" stroke="#fff" stroke-opacity=".28" stroke-width="3"><path d="M0 104H70L100 74H190M30 128L66 92H118L150 60H200M120 128L140 108H205M360 60H384M360 88H384"/></g>
 <g fill="none" stroke="#fff" stroke-opacity=".7" stroke-width="3"><circle cx="100" cy="74" r="4"/><circle cx="150" cy="60" r="4"/></g>
 <path fill="#00000040" d="M204 118h166l10 10H214zM388 118h112l12 10H398z"/>
 <rect x="200" y="14" width="164" height="106" rx="6" fill="url(#hb)" stroke="#dbe4f8" stroke-width="2"/><path d="M200 32V20q0-6 6-6h152q6 0 6 6v12z" fill="url(#hc)"/>
 <g><circle cx="212" cy="23" r="4" fill="#e2592c"/><circle cx="225" cy="23" r="4" fill="#e8b13a"/><circle cx="238" cy="23" r="4" fill="#46b552"/></g>
 <g fill="none" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"><path stroke="#6fe08b" d="M214 46l9 7-9 7"/><path stroke="#c9d6f2" d="M234 53h44M288 53h18M214 74h30M254 74h62M214 90h52"/><path stroke="#ff9a4a" d="M276 90h26"/><path stroke="#6fe08b" d="M214 101l7 5-7 5"/></g><rect class="cur" x="231" y="100" width="9" height="13" fill="#c9d6f2"/>
 <g transform="translate(384 10)"><rect width="116" height="110" rx="5" fill="#10172a" stroke="#dbe4f8" stroke-width="2"/>
  <g fill="url(#ha)" stroke="#0a0e1a"><path d="M8 8h100v21H8zM8 33h100v21H8zM8 58h100v21H8zM8 83h100v19H8z"/></g>
  <g stroke="#0a0e1a" stroke-width="3"><path d="M50 13v11M57 13v11M64 13v11M71 13v11M78 13v11M50 38v11M57 38v11M64 38v11M71 38v11M78 38v11M50 63v11M57 63v11M64 63v11M71 63v11M78 63v11M50 88v9M57 88v9M64 88v9M71 88v9M78 88v9"/></g>
  <g fill="#6fe08b"><circle cx="18" cy="18" r="3.500"/><circle cx="18" cy="43" r="3.500"/><circle cx="18" cy="68" r="3.500"/><circle cx="18" cy="92" r="3.500"/><circle cx="30" cy="43" r="3.500"/></g><g fill="#ff8a3c"><circle cx="30" cy="18" r="3.500"/><circle cx="30" cy="68" r="3.500"/><circle cx="30" cy="92" r="3.500"/></g>
  <g fill="#8d9bb8"><path d="M88 12h14v13H88zM88 37h14v13H88zM88 62h14v13H88zM88 86h14v12H88z"/></g></g>
</svg>
S; }

/** $o: h1, crumb [[label,url]], desc, canonical, side (bool), menu (admin sidebar html), robots */
function page(string $title, string $main, array $o = []): void {
    $admin = isset($o['menu']); $u = user(); $site = setting('site_name'); $style = setting('header_style');
    $theme = setting('theme'); $q = get('q');
    header('Content-Type: text/html; charset=utf-8');
    $flash = $_SESSION['flash'] ?? []; unset($_SESSION['flash']);
    $desc = $o['desc'] ?? (setting('description') ?: setting('tagline'));
    ?><!DOCTYPE html>
<html lang="en"<?= $theme !== 'auto' ? ' data-theme="' . e($theme) . '"' : '' ?> data-scheme="<?= e(setting('scheme')) ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title === $site ? $site . ' - ' . setting('tagline') : "$title - $site") ?></title>
<meta name="description" content="<?= e($desc) ?>">
<?php if ($admin || on('noindex') || !empty($o['noindex'])): ?><meta name="robots" content="noindex">
<?php endif; if (!empty($o['canonical'])): ?><link rel="canonical" href="<?= e(full_url($o['canonical'])) ?>">
<meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e($desc) ?>"><meta property="og:url" content="<?= e(full_url($o['canonical'])) ?>">
<?php endif; if (on('feed_on')): ?><link rel="alternate" type="application/rss+xml" title="<?= e($site) ?>" href="<?= e(url('/feed.xml')) ?>">
<?php endif ?>
<link rel="stylesheet" href="<?= e(asset('style.css')) ?>">
<?php if ($admin): ?><link rel="stylesheet" href="<?= e(asset('admin.css')) ?>">
<?php endif ?>
</head>
<body data-base="<?= e(base()) ?>" data-csrf="<?= csrf() ?>">
<div id="page">
<header id="top"<?php if ($style === 'image' && setting('banner_file') !== ''): ?> style="background-image:url('<?= e(url('/uploads/' . setting('banner_file'))) ?>')"<?php endif ?>>
<?= $style === 'art' ? header_art() : '' ?>
<a href="<?= e(url('/')) ?>"><?= e($site) ?></a><p><?= e(setting('tagline')) ?></p>
</header>
<nav class="menu" aria-label="Main"><?php
    foreach (nav_items() as [$l, $h, $new]) echo '<a href="' . e($h[0] === '#' ? ($admin || ($o['side'] ?? true) === false ? url('/') . $h : $h) : safe_link($h)) . '"' . ($new ? ' target="_blank" rel="noopener"' : '') . '>' . e($l) . '</a>';
    if ($u && !$admin) echo '<a href="' . e(url('/admin')) . '">Control panel</a>'; ?></nav>
<?php if ($flash): foreach ($flash as [$k, $m]): ?><div class="box msg <?= e($k) ?>" role="status"><div class="a1"><?= e($m) ?></div></div>
<?php endforeach; endif ?>
<div class="box" id="crumb">
 <div class="a1"><small><a href="<?= e(url('/')) ?>"><?= e($site) ?></a><?php foreach ($o['crumb'] ?? [] as [$l, $h]) echo ' &gt; <a href="' . e($h) . '">' . e($l) . '</a>'; ?></small><h1><?= e($o['h1'] ?? $title) ?></h1></div>
<?php if ($admin): ?> <div class="a2 s welcome">Welcome, <b><?= e($u['display_name']) ?></b>.<form method="post" action="<?= e(url('/admin/logout')) ?>"><?= csrf_field() ?><a href="<?= e(url('/')) ?>">View site</a> <a class="tomenu" href="#cpmenu">Panel menu</a> <button class="linkish">Log out</button></form></div>
<?php else: ?> <form class="a2 s" id="find" action="<?= e(url('/posts')) ?>"><label for="q"><b>Search posts</b></label><div class="frow"><input id="q" name="q" type="search" value="<?= e($q) ?>" placeholder="bash, systemd..."><button class="btn">Go</button></div></form>
<?php endif ?>
</div>
<?php if ($admin): ?><div id="cols" class="cp"><aside id="cpmenu"><?= $o['menu'] ?></aside><main><?= $main ?></main></div>
<?php elseif ($o['side'] ?? true): ?><div id="cols"><main><?= $main ?></main><aside><?= sidebar() ?></aside></div>
<?php else: ?><main><?= $main ?></main>
<?php endif;
    if (!$admin && ($o['side'] ?? true) && on('show_online')) echo online_box();
    $off = (new DateTime('now', tz()))->format('P'); ?>
<footer><span>All times are GMT <?= e(ltrim(str_replace(':00', '', $off), '+') === '00' ? '' : preg_replace('/^([+-])0?/', '$1', str_replace(':00', '', $off))) ?>. The time now is <?= e(fmt(now(), setting('time_format'))) ?>.</span><span><?= e(setting('footer_text')) ?></span><span><a href="<?= e(url('/posts')) ?>">Archive</a> - <?php if (on('feed_on')): ?><a href="<?= e(url('/feed.xml')) ?>">RSS</a> - <?php endif ?><a href="#top">Top</a></span></footer>
</div>
<?php if (str_contains($main, '<pre') || !empty($o['hl'])): ?><script src="<?= e(asset('hljs/highlight.min.js')) ?>"></script>
<?php endif ?><script src="<?= e(asset('site.js')) ?>"></script>
<?php foreach ($o['js'] ?? [] as $j): ?><script src="<?= e(asset($j)) ?>"></script>
<?php endforeach ?>
</body></html><?php
}

/* ---- Sidebar ---- */
function sidebar(): string {
    $h = '';
    foreach (array_filter(explode(',', setting('sidebar'))) as $b) $h .= match ($b) {
        'about' => side_about(), 'cats' => side_cats(), 'recent' => side_recent(), 'poll' => side_poll(), 'cal' => side_cal(), 'tags' => side_tags(),
        'links' => ($l = pairs(setting('links'))) ? box('Links', '<ul class="rows">' . implode('', array_map(fn($x) => '<li class="a1"><a href="' . e(safe_link($x[1])) . '">' . e($x[0]) . '</a></li>', $l)) . '</ul>', 'links') : '',
        'custom' => setting('custom_html') !== '' ? box(setting('custom_title') ?: 'Notes', '<div class="a1">' . setting('custom_html') . '</div>', 'custom') : '',
        default => '' };
    return $h;
}
function side_about(): string {
    $o = owner();
    return box('About', '<div class="a1 about">' . avatar_user($o) . '<div><b>' . e($o['display_name']) . '</b>' . ($o['location'] !== '' ? '<br><span class="dim">' . e($o['location']) . '</span>' : '') . '</div>' . ($o['bio'] ? '<p>' . nl2br(e($o['bio'])) . '</p>' : '') . '</div>', 'about');
}
function side_cats(): string {
    $cur = $GLOBALS['curCat'] ?? null;
    $r = rows('SELECT c.name, c.slug, c.description, COUNT(p.id) n FROM categories c LEFT JOIN posts p ON p.category_id=c.id AND ' . live('p') . ' GROUP BY c.id, c.name, c.slug, c.description, c.position ORDER BY c.position, c.name');
    $h = '<a class="a1' . ($cur === '' ? ' on' : '') . '" href="' . e(url('/posts')) . '">' . folder($cur === '' ? 'hot' : '') . 'All posts<span>' . val('SELECT COUNT(*) FROM posts p WHERE ' . live('p')) . '</span></a>';
    foreach ($r as $c) $h .= '<a class="a1' . ($cur === $c['slug'] ? ' on' : '') . '" title="' . e($c['description']) . '" href="' . e(url('/category/' . $c['slug'])) . '">' . folder($cur === $c['slug'] ? 'hot' : '') . e($c['name']) . "<span>{$c['n']}</span></a>";
    return box('Categories', "<div class=\"rows catl\">$h</div>", 'cats');
}
function side_recent(): string {
    if (!on('comments_show')) return '';
    $r = rows("SELECT c.id, c.author, c.created_at, p.title, p.slug, p.type FROM comments c JOIN posts p ON p.id=c.post_id WHERE c.status='approved' AND p.comment_mode<>'hidden' AND " . live('p', '') . ' ORDER BY c.created_at DESC, c.id DESC LIMIT 5');
    $h = ''; foreach ($r as $i => $c) $h .= '<li class="' . ($i % 2 ? 'a2' : 'a1') . '"><b>' . e($c['author']) . '</b> on <a href="' . e(post_url($c) . '#c' . $c['id']) . '">' . e($c['title']) . '</a><br><span class="dim">' . e(when($c['created_at'])) . '</span></li>';
    return box('Recent comments', '<ul class="rows">' . ($h ?: '<li class="a1">No comments yet.</li>') . '</ul>', 'recent');
}
function side_tags(): string {
    $r = rows('SELECT t.slug, MIN(t.name) name, COUNT(*) n FROM post_tags t JOIN posts p ON p.id=t.post_id WHERE ' . live('p') . ' GROUP BY t.slug ORDER BY n DESC, t.slug LIMIT 30');
    if (!$r) return '';
    usort($r, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    return box('Tags', '<div class="a1 tags">' . implode(' ', array_map(fn($t) => '<a href="' . e(url('/tag/' . $t['slug'])) . '">' . e($t['name']) . "</a> ({$t['n']})", $r)) . '</div>', 'tags');
}
function side_cal(): string {
    $m = preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', get('cal')) ? get('cal') : (new DateTime('now', tz()))->format('Y-m');
    $first = new DateTime("$m-01", tz()); $next = (clone $first)->modify('+1 month'); $prev = (clone $first)->modify('-1 month');
    $u = fn(DateTime $d) => (clone $d)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $has = []; foreach (rows('SELECT p.published_at, p.title FROM posts p WHERE ' . live('p') . ' AND p.published_at>=? AND p.published_at<?', [$u($first), $u($next)]) as $p) $has[(int)fmt($p['published_at'], 'j')][] = $p['title'];
    $ws = num('week_start', 0, 1); $off = ((int)$first->format('w') - $ws + 7) % 7; $len = (int)$first->format('t');
    $days = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa']; if ($ws) $days[] = array_shift($days);
    $h = '<table><tr><th>' . implode('</th><th>', $days) . '</th></tr>'; $today = (new DateTime('now', tz()))->format('Y-m-j');
    for ($i = 0; $i < $off + $len; $i += 7) {
        $h .= '<tr>';
        for ($k = 0; $k < 7; $k++) { $d = $i + $k - $off + 1; $ok = $d >= 1 && $d <= $len;
            $h .= '<td' . ($ok && "$m-$d" === $today ? ' class="today"' : '') . '>' . (!$ok ? '' : (isset($has[$d]) ? '<a title="' . e(implode(', ', $has[$d])) . '" href="' . e(url('/posts', ['date' => sprintf('%s-%02d', $m, $d)])) . "\">$d</a>" : $d)) . '</td>'; }
        $h .= '</tr>';
    }
    $here = url($GLOBALS['path'] ?? '/'); $qs = array_diff_key($_GET, ['cal' => 1]);
    $lnk = fn($d, $t, $l) => '<a rel="nofollow" aria-label="' . $l . '" href="' . e($here . '?' . http_build_query($qs + ['cal' => $d->format('Y-m')]) . '#cal') . "\">$t</a>";
    return box($first->format('F Y'), "<div class=\"a1\">$h</table><div class=\"calnav\">" . $lnk($prev, '&lt; ' . $prev->format('M'), 'Previous month') . ($next <= new DateTime() ? $lnk($next, $next->format('M') . ' &gt;', 'Next month') : '<span></span>') . '</div></div>', 'cal');
}

/* ---- Polls ---- */
function get_poll(int $id): ?array {
    $p = row('SELECT * FROM polls WHERE id=?', [$id]);
    if ($p) $p['options'] = rows('SELECT * FROM poll_options WHERE poll_id=? ORDER BY position, id', [$id]);
    return $p;
}
function side_poll(): string {
    $id = val('SELECT id FROM polls WHERE in_sidebar=1 ORDER BY id DESC LIMIT 1');
    return $id ? box('Poll', poll_html(get_poll((int)$id), 's'), 'poll') : '';
}
function has_voted(int $id): bool { return isset($_COOKIE["imns_poll_$id"]) || val('SELECT 1 FROM poll_votes WHERE poll_id=? AND voter=?', [$id, visitor("poll$id")]); }
function poll_html(array $p, string $where): string {
    $id = (int)$p['id']; $closed = $p['closes_at'] && $p['closes_at'] <= now(); $voted = has_voted($id);
    $h = '<div class="a2"><b>' . e($p['question']) . '</b></div>';
    if (!$closed && !$voted && get('results') !== (string)$id) {
        $h .= '<form class="a1 pollf" method="post" action="' . e(url('/vote')) . '">' . csrf_field() . '<input type="hidden" name="poll" value="' . $id . '"><input type="hidden" name="back" value="' . e($GLOBALS['path'] ?? '/') . '">';
        foreach ($p['options'] as $o) $h .= '<label><input type="' . ($p['multiple'] ? 'checkbox' : 'radio') . "\" name=\"choice[]\" value=\"{$o['id']}\">" . e($o['label']) . '</label>';
        return $h . '<div class="frow"><button class="btn">Vote</button> <a rel="nofollow" href="' . e(url($GLOBALS['path'] ?? '/', ['results' => $id])) . '#poll">Results</a></div></form>';
    }
    $sum = array_sum(array_column($p['options'], 'votes')); $h .= '<div class="a1">';
    $mine = array_map('intval', explode('.', (string)($_COOKIE["imns_poll_$id"] ?? '')));
    foreach ($p['options'] as $o) { $w = $sum ? round($o['votes'] / $sum * 100) : 0; $l = e($o['label']); if (in_array((int)$o['id'], $mine, true)) $l = "<b>$l</b>"; $h .= "<div class=\"pb\">$l: {$o['votes']} ($w%)<i style=\"width:$w%\"></i></div>"; }
    return $h . "<b>Total votes: $sum</b>" . ($closed ? '<br><span class="dim">This poll is closed.</span>' : ($voted ? '' : '<br><a href="' . e(url($GLOBALS['path'] ?? '/')) . '#poll">Vote</a>')) . '</div>';
}

/* ---- Who's online ---- */
function track(): void {
    if (preg_match('/bot|crawl|spider|slurp|curl|wget|python|monitor/i', $_SERVER['HTTP_USER_AGENT'] ?? 'bot')) return;
    q('REPLACE INTO online (visitor, user_id, seen) VALUES (?,?,?)', [visitor('online'), user()['id'] ?? null, now()]);
    if (random_int(1, 20) === 1) q('DELETE FROM online WHERE seen<?', [now(-86400)]);
}
function online_box(): string {
    $on = rows('SELECT o.user_id, u.display_name FROM online o LEFT JOIN users u ON u.id=o.user_id WHERE o.seen>?', [now(-900)]);
    $m = array_unique(array_filter(array_column($on, 'display_name'))); $g = count(array_filter($on, fn($x) => !$x['user_id'])); $n = count($m) + $g;
    if ($n > (int)setting('online_max')) { save_setting('online_max', (string)$n); save_setting('online_max_at', now()); }
    $pc = val('SELECT COUNT(*) FROM posts p WHERE ' . live('p')); $cc = val("SELECT COUNT(*) FROM comments WHERE status='approved'");
    $who = val("SELECT COUNT(DISTINCT author) FROM comments WHERE status='approved' AND user_id IS NULL");
    $new = val("SELECT author FROM comments WHERE status='approved' AND user_id IS NULL GROUP BY author ORDER BY MIN(id) DESC LIMIT 1");
    $s = fn($n, $w) => number_format((int)$n) . " $w" . ((int)$n === 1 ? '' : 's');
    return '<section class="box" id="online"><div class="cat">What\'s going on?</div><div class="head">Currently active: ' . $n . ' (' . $s(count($m), 'member') . ' and ' . $s($g, 'guest') . ')</div><div class="row"><div class="a2"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#6d86b7" stroke="#1f2f57" d="M3 21c0-7 4-9 9-9s9 2 9 9z"/><circle cx="12" cy="8" r="5" fill="#ff9a4a" stroke="#1f2f57"/></svg></div><div class="a1">'
        . (setting('online_max_at') ? 'Most users ever online was ' . e(setting('online_max')) . ', on ' . e(fmt(setting('online_max_at'), setting('date_format'))) . ' at ' . e(fmt(setting('online_max_at'), setting('time_format'))) . '.<br>' : '') . ($m ? '<b class="adm">' . implode('</b>, <b class="adm">', array_map('e', $m)) . '</b>' : 'No members online right now.')
        . '</div></div><div class="head">Blog statistics</div><div class="row"><div class="a2"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#6d86b7" stroke="#1f2f57" d="M3 12h5v9H3zM16 8h5v13h-5z"/><path fill="#ff9a4a" stroke="#1f2f57" d="M9.500 3h5v18h-5z"/></svg></div><div class="a1">Posts: ' . number_format((int)$pc) . ', Comments: ' . number_format((int)$cc) . ', Commenters: ' . number_format((int)$who) . ($new ? '<br>Welcome to our newest commenter, <b>' . e($new) . '</b>' : '') . '</div></div></section>';
}

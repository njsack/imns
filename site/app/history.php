<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/* Revision history and redirects. */

/**
 * Keep a version of a post or page. Returns quietly if nothing changed since
 * the last one.
 */
function add_revision(
    int $id,
    array $p,
    string $note = '',
    ?string $at = null,
): void {
    $l = row(
        'SELECT * FROM revisions WHERE post_id=? ORDER BY id DESC LIMIT 1',
        [$id],
    );
    if (
        $l &&
        $l['title'] === $p['title'] &&
        $l['body'] === $p['body'] &&
        $l['excerpt'] === $p['excerpt']
    ) {
        return;
    }
    insert('revisions', [
        'post_id' => $id,
        'title' => $p['title'],
        'body' => $p['body'],
        'excerpt' => $p['excerpt'],
        'note' => $note,
        'created_at' => $at ?? now(),
    ]);
    if ($keep = num('revisions_keep')) {
        $cut = val(
            'SELECT id FROM revisions WHERE post_id=? ORDER BY id DESC ' .
                'LIMIT 1 OFFSET ' .
                max(1, $keep),
            [$id],
        );
        if ($cut) {
            q('DELETE FROM revisions WHERE post_id=? AND id<=?', [$id, $cut]);
        }
    }
}

/** Line-by-line differences: [[' ' | '-' | '+', text], ...] */
function diff_lines(array $a, array $b): array {
    $pre = [];
    $post = [];
    while ($a && $b && $a[0] === $b[0]) {
        $pre[] = [' ', array_shift($a)];
        array_shift($b);
    }
    while ($a && $b && end($a) === end($b)) {
        array_unshift($post, [' ', array_pop($a)]);
        array_pop($b);
    }
    $n = count($a);
    $m = count($b);
    $mid = [];
    if ($n * $m > 2_000_000) {
        foreach ($a as $x) {
            $mid[] = ['-', $x];
        }
        foreach ($b as $x) {
            $mid[] = ['+', $x];
        }
        return [...$pre, ...$mid, ...$post];
    }
    $t = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
    for ($i = $n - 1; $i >= 0; $i--) {
        for ($j = $m - 1; $j >= 0; $j--) {
            $t[$i][$j] =
                $a[$i] === $b[$j]
                    ? $t[$i + 1][$j + 1] + 1
                    : max($t[$i + 1][$j], $t[$i][$j + 1]);
        }
    }
    for ($i = $j = 0; $i < $n || $j < $m; ) {
        if ($i < $n && $j < $m && $a[$i] === $b[$j]) {
            $mid[] = [' ', $a[$i++]];
            $j++;
        } elseif ($i < $n && ($j >= $m || $t[$i + 1][$j] >= $t[$i][$j + 1])) {
            $mid[] = ['-', $a[$i++]];
        } else {
            $mid[] = ['+', $b[$j++]];
        }
    }
    return [...$pre, ...$mid, ...$post];
}

/** A version as lines of text, so two of them can be compared. */
function rev_lines(array $r): array {
    return [
        'Title: ' . $r['title'],
        'Summary: ' . $r['excerpt'],
        '',
        ...explode(
            "\n",
            preg_replace(
                '~(</(?:li|tr|thead|tbody)>|<(?:ul|ol|table|thead|' .
                    'tbody|blockquote[^>]*)>|<br>)(?=[^\n])~',
                "$1\n",
                $r['body'],
            ),
        ),
    ];
}

/** How many words are in some HTML. */
function words(string $html): int {
    return preg_match_all('/\S+/u', strip_tags(str_replace('<', ' <', $html)));
}

/** The versions of a post or page: compare them, or bring one back. */
function history_page(int $id, bool $w): void {
    $p =
        row('SELECT * FROM posts WHERE id=?', [$id]) ??
        fail(404, 'That post does not exist.');
    $kind = $p['type'];
    $base = "/admin/{$kind}s/$id";
    if ($w) {
        $r =
            row('SELECT * FROM revisions WHERE id=? AND post_id=?', [
                (int) post('v'),
                $id,
            ]) ?? fail(404, 'That version no longer exists.');
        // in case the current text was never recorded
        add_revision($id, $p);
        $d = [
            'title' => $r['title'],
            'body' => $r['body'],
            'excerpt' => $r['excerpt'],
        ];
        if ($p['status'] === 'published' && $p['published_at'] <= now()) {
            $d['edited_at'] = now();
        }
        update('posts', $id, $d);
        add_revision($id, $d, 'Restored from ' . when($r['created_at']));
        $_SESSION['saved_post'] = 1;
        flash(
            'That version is back. The one it replaced is still in the ' .
                'history.',
        );
        redirect(url($base));
    }
    $rs = rows('SELECT * FROM revisions WHERE post_id=? ORDER BY id DESC', [
        $id,
    ]);
    $n = count($rs);
    $by = array_column($rs, null, 'id');
    $v = (int) get('v');
    if (!isset($by[$v])) {
        $v = (int) ($rs[0]['id'] ?? 0);
    }
    $mode = get('with') === 'current' ? 'current' : 'previous';
    $out = '';
    if ($v) {
        $i = array_search(
            $v,
            array_map('intval', array_column($rs, 'id')),
            true,
        );
        $cur = $rs[$i];
        [$a, $b, $what] =
            $mode === 'current'
                ? [
                    $cur,
                    $p,
                    'What changed between ' .
                    when($cur['created_at']) .
                    ' and now',
                ]
                : [
                    $rs[$i + 1] ?? null,
                    $cur,
                    isset($rs[$i + 1])
                        ? 'What changed on ' . when($cur['created_at'])
                        : 'First recorded version, ' . when($cur['created_at']),
                ];
        $rowsD = $a
            ? diff_lines(rev_lines($a), rev_lines($b))
            : array_map(fn($l) => [' ', $l], rev_lines($b));
        $changed = array_keys(array_filter($rowsD, fn($d) => $d[0] !== ' '));
        $h = '';
        $gap = false;
        foreach ($rowsD as $k => [$c, $t]) {
            if (
                $a &&
                $c === ' ' &&
                !array_filter(
                    [-3, -2, -1, 1, 2, 3],
                    fn($o) => isset($rowsD[$k + $o]) &&
                        $rowsD[$k + $o][0] !== ' ',
                )
            ) {
                if (!$gap) {
                    $h .= '<span class="gap">...</span>';
                }
                $gap = true;
                continue;
            }
            $gap = false;
            $h .=
                ['-' => '<del>- ', '+' => '<ins>+ ', ' ' => '<span>  '][$c] .
                e($t) .
                ['-' => '</del>', '+' => '</ins>', ' ' => '</span>'][$c];
        }
        $out .=
            '<div class="diffv">' .
            box(
                $what,
                ($a && !$changed
                    ? '<div class="a1">These two versions are the same.</div>'
                    : "<pre class=\"diff\" tabindex=\"0\">$h</pre>") .
                    '<details class="a1"><summary>Preview this ' .
                    'version</summary><div class="post"><h2>' .
                    e($cur['title']) .
                    '</h2>' .
                    render_post($cur['body']) .
                    '</div></details>',
                '',
                true,
            ) .
            '</div>';
    }
    $h =
        '<table class="grid revs"><tr><th>Saved</th><th>Words</th>' .
        '<th>Compare</th><th>Restore</th></tr>';
    foreach ($rs as $i => $r) {
        $h .=
            '<tr' .
            ((int) $r['id'] === $v ? ' class="cur"' : '') .
            '><td><b>' .
            e(when($r['created_at'])) .
            '</b>' .
            ($i === 0 ? '<br><span class="dim">Current version</span>' : '') .
            ($r['note'] !== ''
                ? '<br><span class="dim">' . e($r['note']) . '</span>'
                : '') .
            '</td><td>' .
            words($r['body']) .
            '</td><td><a href="' .
            e(url("$base/history", ['v' => $r['id']])) .
            '">Changes made</a>' .
            ($i
                ? '<br><a href="' .
                    e(
                        url("$base/history", [
                            'v' => $r['id'],
                            'with' => 'current',
                        ]),
                    ) .
                    '">Compare with now</a>'
                : '') .
            '</td><td>' .
            ($i
                ? '<form method="post">' .
                    csrf_field() .
                    '<button class="btn" name="v" value="' .
                    $r['id'] .
                    '" data-sure="Bring back this version? The current ' .
                    'one stays in the history.">Restore</button></form>'
                : '') .
            '</td></tr>';
    }
    $keep = num('revisions_keep');
    $main = box(
        'Versions of "' . $p['title'] . '"',
        $n
            ? "$h</table>" .
                '<div class="a2 s dim">' .
                ($keep
                    ? "The newest $keep versions are kept. Change that " .
                        'under Site options &gt; General.'
                    : 'Every version is kept.') .
                '</div>'
            : '<div class="a1">No versions yet. One is recorded each ' .
                'time you save a change.</div>',
        '',
        true,
    );
    cp('History', $main . $out, [
        'hl' => true,
        'crumb' => [
            ['Control panel', url('/admin')],
            [$kind === 'page' ? 'Pages' : 'Posts', url("/admin/{$kind}s")],
            [$p['title'], url($base)],
        ],
    ]);
}

/* ---- Redirects ---- */
/**
 * Called when nothing answers an address. Sends the reader on if a redirect
 * exists.
 */
function try_redirect(string $path): void {
    $r = row('SELECT * FROM redirects WHERE path=?', [cut($path, 190)]);
    if (!$r) {
        return;
    }
    if ($r['post_id']) {
        $p = row('SELECT * FROM posts p WHERE id=? AND ' . live('p', ''), [
            $r['post_id'],
        ]);
        if (!$p) {
            return;
        }
        $to = post_url($p);
    } else {
        $to = $r['target'][0] === '/' ? url($r['target']) : $r['target'];
    }
    q('UPDATE redirects SET hits=hits+1 WHERE id=?', [$r['id']]);
    header('Cache-Control: max-age=3600');
    header('Location: ' . $to, true, 301);
    exit();
}

/**
 * An address of ours changed: forward the old one, and fix menu links and
 * redirects that pointed at it.
 */
function moved(
    string $old,
    string $new,
    ?int $post = null,
    bool $public = true,
): void {
    if ($old === $new) {
        return;
    }
    q('DELETE FROM redirects WHERE path=?', [$new]);
    if ($public) {
        q(
            'REPLACE INTO redirects (path, post_id, target, ' .
                'created_at) VALUES (?,?,?,?)',
            [$old, $post, $post ? '' : $new, now()],
        );
    }
    q('UPDATE redirects SET target=? WHERE target=? AND post_id IS NULL', [
        $new,
        $old,
    ]);
    save_nav(
        array_map(
            fn($i) => $i[1] === $old ? [$i[0], $new, $i[2]] : $i,
            nav_items(),
        ),
    );
}

/** Saves the menu bar links. Never saves an empty menu. */
function save_nav(array $items): void {
    $v = implode(
        "\n",
        array_map(fn($i) => "$i[0] | $i[1]" . ($i[2] ? ' | new' : ''), $items),
    );
    if ($v !== '' && $v !== setting('nav_menu')) {
        save_setting('nav_menu', $v);
    }
}

/** The list of redirects and a form to add one. */
function redirects_page(bool $w): void {
    $err = [];
    $from = $to = '';
    if ($w) {
        if (post('do') === 'delete') {
            q('DELETE FROM redirects WHERE id=?', [(int) post('id')]);
            flash('Redirect deleted.');
            redirect(url('/admin/redirects'));
        }
        $from = post('from');
        $to = post('to');
        // a full old address was pasted
        if (preg_match('~^https?://[^/]+(/.*)?$~i', $from, $m)) {
            $from = $m[1] ?? '/';
        }
        $path =
            '/' .
            trim(
                rawurldecode((string) preg_replace('/[?#].*$/', '', $from)),
                '/',
            );
        if (
            $path === '/' ||
            mb_strlen($path) > 190 ||
            !mb_check_encoding($path, 'UTF-8')
        ) {
            $err[] = 'Enter the old address, such as /2019/05/my-post.html.';
        } elseif (preg_match('~^/(admin|assets|uploads)(/|$)~', $path)) {
            $err[] =
                'Addresses under /admin, /assets and /uploads cannot ' .
                'be redirected.';
        }
        if (!preg_match('~^(/(?![/\\\\])|https?://[^/])\S*$~i', $to)) {
            $err[] = 'The new address should start with / or https://.';
        }
        if (!$err) {
            for ($t = $to, $i = 0; $i < 20 && $t[0] === '/'; $i++) {
                $t = rtrim(preg_replace('/[?#].*$/', '', $t), '/') ?: '/';
                if (strcasecmp($t, $path) === 0) {
                    $err[] = 'That would send readers in a circle.';
                    break;
                }
                $t =
                    (string) val(
                        'SELECT target FROM redirects WHERE path=? AND ' .
                            'post_id IS NULL',
                        [$t],
                    ) ?:
                    'end';
            }
        }
        if (!$err) {
            q(
                'REPLACE INTO redirects (path, target, created_at) ' .
                    'VALUES (?,?,?)',
                [$path, cut($to, 500), now()],
            );
            flash('Redirect saved.');
            redirect(url('/admin/redirects'));
        }
    }
    $pages = max(
        1,
        (int) ceil((int) val('SELECT COUNT(*) FROM redirects') / 50),
    );
    $pg = max(1, min($pages, (int) get('page')));
    $h =
        '<table class="grid redir"><tr><th>Old address</th><th>Goes ' .
        'to</th><th>Used</th><th>Delete</th></tr>';
    $rs = rows(
        'SELECT r.*, p.slug, p.type, p.title FROM redirects r LEFT ' .
            'JOIN posts p ON p.id=r.post_id ORDER BY r.id DESC LIMIT 50 ' .
            'OFFSET ' .
            ($pg - 1) * 50,
    );
    foreach ($rs as $r) {
        $t = $r['post_id']
            ? substr(post_url($r), strlen(base()))
            : $r['target'];
        $h .=
            '<tr><td>' .
            e($r['path']) .
            ($r['post_id']
                ? '<br><span class="dim">Made automatically</span>'
                : '') .
            '</td><td><a href="' .
            e($t[0] === '/' ? url($t) : $t) .
            '">' .
            e($t) .
            '</a></td><td>' .
            number_format((int) $r['hits']) .
            '</td><td><form method="post">' .
            csrf_field() .
            '<input type="hidden" name="id" value="' .
            $r['id'] .
            '">' .
            del_btn('this redirect') .
            '</form></td></tr>';
    }
    cp(
        'Redirects',
        errors($err) .
            form(
                'Add a redirect',
                '<div class="a2 s">When you change the address of a ' .
                    'post, page or category, the old one is forwarded by ' .
                    'itself. Add your own here, for example when moving ' .
                    'posts from another blog.</div>' .
                    field(
                        'from',
                        'Old address',
                        text_in(
                            'from',
                            $from,
                            'maxlength="300" ' .
                                'placeholder="/2019/05/my-post.html" ' .
                                'autocapitalize="off" required',
                        ),
                        'Only used when nothing else on the site answers it.',
                    ) .
                    field(
                        'to',
                        'New address',
                        text_in(
                            'to',
                            $to,
                            'maxlength="500" ' .
                                'placeholder="/post/my-post or ' .
                                'https://..." autocapitalize="off" required',
                        ),
                    ),
                'Add redirect',
            ) .
            box(
                'Redirects',
                $rs
                    ? "$h</table>" .
                        ($pages > 1
                            ? '<div class="a2 foot"><span></span>' .
                                pager(
                                    $pg,
                                    $pages,
                                    fn($n) => url('/admin/redirects', [
                                        'page' => $n,
                                    ]),
                                ) .
                                '</div>'
                            : '')
                    : '<div class="a1">No redirects yet.</div>',
                '',
                true,
            ),
    );
}

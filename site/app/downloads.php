<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/*
 * Page templates, the files readers can download with their statistics, and the
 * entries on a Downloads page.
 */

const TEMPLATES = [
    'standard' => 'Standard',
    'downloads' => 'Downloads',
    'archive' => 'Archive',
];
// stored under random names; readers only get them through send_file()
const FILES = UPLOADS . '/files';
// request_terminate_timeout in php/fpm.conf cuts off downloads that take longer
// than 15 minutes
const FILE_MAX = 100 << 20;
// each one holds a PHP worker, and the blog needs the others
const DOWNLOADS_AT_ONCE = 4;

/** A size people can read, such as "1.4 MB". */
function bytes(int|float $n): string {
    foreach (['GB' => 1 << 30, 'MB' => 1 << 20, 'KB' => 1024] as $u => $s) {
        if ($n >= $s) {
            return round($n / $s, $n >= 10 * $s ? 0 : 1) . " $u";
        }
    }
    return (int) $n . ' bytes';
}

/** A number with its word, such as "1 download" or "3 downloads". */
function count_of(int $n, string $what): string {
    return number_format($n) . " $what" . ($n === 1 ? '' : 's');
}

/* ---- Sending a file, and counting it ---- */
/**
 * curl and wget are how people here download things, so only the other crawlers
 * count as bots.
 */
function download_bot(): bool {
    return !in_array(
        crawler($_SERVER['HTTP_USER_AGENT'] ?? ''),
        ['', 'curl', 'Wget'],
        true,
    );
}

/** Adds to the file's totals and to those of today. */
function count_download(int $id, int $bytes, int $done, int $bot): void {
    q(
        'UPDATE files SET downloads=downloads+?, bots=bots+?, ' .
            'bytes=bytes+? WHERE id=?',
        [$done, $bot, $bytes, $id],
    );
    // The day is the one on the site's clock, because it is only ever shown and
    // never compared with a time.
    q(
        'INSERT INTO file_days (file_id, day, downloads, bots, bytes) ' .
            'VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE ' .
            'downloads=downloads+VALUES(downloads), ' .
            'bots=bots+VALUES(bots), bytes=bytes+VALUES(bytes)',
        [$id, fmt(now(), 'Y-m-d'), $done, $bot, $bytes],
    );
}

/**
 * The part of the file a "Range" header asks for: [first, last], or null when
 * it asks for something that is not there.
 */
function byte_range(string $h, int $size, bool $same): ?array {
    // several parts at once: send it all
    if (
        !$same ||
        !preg_match('/^bytes=(\d{0,15})-(\d{0,15})$/', $h, $m) ||
        ($m[1] === '' && $m[2] === '')
    ) {
        return [0, $size - 1];
    }
    if ($m[1] === '') {
        return (int) $m[2] ? [max(0, $size - (int) $m[2]), $size - 1] : null;
    }
    $to = $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);
    return (int) $m[1] > $to ? null : [(int) $m[1], $to];
}

/**
 * Sends a file to a reader and counts it. The only way to a file, because the
 * web server refuses the folder itself.
 */
function send_file(string $slug, string $method): never {
    $f = row('SELECT * FROM files WHERE slug=?', [$slug]);
    $u = user();
    $path = $f ? FILES . '/' . basename($f['file']) : '';
    if (!$f || (!$f['public'] && !$u)) {
        fail(404, 'That file does not exist, or it is no longer offered.');
    }
    $in = @fopen($path, 'rb');
    if (!$in) {
        error_log("IMNS: the file for download $slug is missing");
        fail(404, 'That file is missing. Please tell the owner of this blog.');
    }
    $size = (int) $f['size'];
    $tag = '"' . substr($f['sha256'], 0, 32) . '"';
    $h = fn($k) => is_string($_SERVER[$k] ?? null) ? $_SERVER[$k] : '';
    $r = byte_range(
        $h('HTTP_RANGE'),
        $size,
        $h('HTTP_IF_RANGE') === '' || $h('HTTP_IF_RANGE') === $tag,
    );
    if ($r === null) {
        http_response_code(416);
        header("Content-Range: bytes */$size");
        exit();
    }
    if ($method !== 'HEAD') {
        // given back when the connection closes
        for ($i = 0, $free = false; $i < DOWNLOADS_AT_ONCE && !$free; $i++) {
            $free = (bool) val('SELECT GET_LOCK(?, 0)', ["imns_download_$i"]);
        }
        if (!$free) {
            header('Retry-After: 20');
            fail(
                503,
                'Several files are being downloaded right now. Try ' .
                    'again in a moment.',
            );
        }
    }
    session_write_close();
    while (ob_get_level()) {
        ob_end_clean();
    }
    [$from, $to] = $r;
    $left = max(0, $to - $from + 1);
    foreach (['Pragma', 'Expires'] as $k) {
        header_remove($k);
    }
    if ($left < $size) {
        http_response_code(206);
        header("Content-Range: bytes $from-$to/$size");
    }
    header('Content-Type: application/octet-stream');
    header("Content-Length: $left");
    header('Accept-Ranges: bytes');
    header("ETag: $tag");
    header('Cache-Control: private, no-cache');
    header('X-Robots-Tag: noindex');
    header('Content-Security-Policy: sandbox; default-src \'none\'');
    header(
        'Content-Disposition: attachment; filename="' .
            preg_replace('/[^\w.() -]/', '_', $f['name']) .
            '"; filename*=UTF-8\'\'' .
            rawurlencode($f['name']),
    );
    if ($method === 'HEAD') {
        exit();
    }
    ignore_user_abort(true);
    set_time_limit(0);
    fseek($in, $from);
    $id = (int) $f['id'];
    $bot = download_bot();
    $sent = 0;
    $at = time();
    while (
        $left > 0 &&
        !connection_aborted() &&
        ($b = fread($in, min($left, 262144))) !== false &&
        $b !== ''
    ) {
        echo $b;
        flush();
        $left -= strlen($b);
        $sent += strlen($b);
        // a request that is cut off still counts what it sent
        if (!$u && time() - $at >= 5) {
            count_download($id, $sent, 0, 0);
            $sent = 0;
            $at = time();
        }
    }
    // Whoever gets the last byte has the file, so a download that was resumed
    // counts once.
    $done = $left === 0 && !connection_aborted() && $to === $size - 1;
    if (!$u) {
        count_download(
            $id,
            $sent,
            (int) ($done && !$bot),
            (int) ($done && $bot),
        );
    }
    exit();
}

/* ---- Files in the control panel ---- */
/**
 * Moves an uploaded file into place, as a new one or as the next version of
 * file $id. Returns its id, or an error string.
 */
function store_file(
    string $tmp,
    string $name,
    int $id,
    bool $public,
): int|string {
    $size = (int) @filesize($tmp);
    $name = file_name($name);
    if (!$size) {
        return 'That file is empty.';
    }
    if ($size > FILE_MAX) {
        return 'That file is too large. The limit is ' . bytes(FILE_MAX) . '.';
    }
    $old = $id ? row('SELECT * FROM files WHERE id=?', [$id]) : null;
    if ($id && !$old) {
        return 'That file no longer exists.';
    }
    $n = bin2hex(random_bytes(16)) . '.bin';
    if (!@rename($tmp, FILES . "/$n")) {
        return 'The file could not be saved. Check that public/uploads is ' .
            'writable.';
    }
    @chmod(FILES . "/$n", 0644);
    $d = [
        'file' => $n,
        'size' => $size,
        'sha256' => hash_file('sha256', FILES . "/$n"),
        'updated_at' => now(),
    ];
    if ($old) {
        update('files', $id, $d + ['name' => $name]);
        @unlink(FILES . '/' . basename($old['file']));
        return $id;
    }
    return insert(
        'files',
        $d + [
            'name' => $name,
            'slug' => unique_slug(
                'files',
                preg_replace('/\.[^.]{1,8}$/', '', $name),
            ),
            'public' => (int) $public,
            'created_at' => now(),
        ],
    );
}

/** A name that is safe to save under on any system. */
function file_name(string $s): string {
    $s = trim(
        (string) preg_replace(
            '~[\x00-\x1f\x7f/\\\\:*?"<>|]+~u',
            '-',
            mb_scrub($s),
        ),
        ' .-',
    );
    return $s === ''
        ? 'file'
        : (mb_strlen($s) > 150
            ? cut($s, 130) . mb_substr($s, -20)
            : $s);
}

/**
 * Makes the folder for files if it is missing, closed to the web server. False
 * when that fails.
 */
function files_ready(): bool {
    return is_dir(FILES) ||
        (@mkdir(FILES, 0755) &&
            @file_put_contents(FILES . '/.htaccess', "Require all denied\n") !==
                false);
}

/**
 * Files come in pieces, so PHP's upload limit does not matter. The browser is
 * told how much has arrived and carries on from there.
 */
function upload_piece(): never {
    if (!files_ready()) {
        fail(
            500,
            'The file could not be saved. Check that public/uploads is ' .
                'writable.',
        );
    }
    $key = post('key');
    $at = (int) post('at');
    $all = (int) post('size');
    $f = $_FILES['piece'] ?? null;
    if (
        !preg_match('/^[0-9a-f]{32}$/', $key) ||
        $at < 0 ||
        !$f ||
        is_array($f['error']) ||
        $f['error'] !== UPLOAD_ERR_OK ||
        !is_uploaded_file($f['tmp_name'])
    ) {
        fail(422, 'The upload did not arrive in full. Try again.');
    }
    if ($all < 1 || $all > FILE_MAX) {
        fail(
            422,
            'That file is too large. The limit is ' . bytes(FILE_MAX) . '.',
        );
    }
    foreach (glob(FILES . '/*.part') ?: [] as $x) {
        if (@filemtime($x) < time() - 86400) {
            @unlink($x);
        }
    }
    if (
        $at === 0 &&
        ($free = @disk_free_space(FILES)) !== false &&
        $free < $all + (200 << 20)
    ) {
        fail(
            507,
            'There is not enough space left on the server for that file.',
        );
    }
    $part =
        FILES .
        '/' .
        hash_hmac(
            'sha256',
            user()['id'] . "|$key",
            (string) config('app_key'),
        ) .
        '.part';
    $out = @fopen($part, 'cb');
    if (!$out || !flock($out, LOCK_EX)) {
        fail(
            500,
            'The file could not be saved. Check that public/uploads is ' .
                'writable.',
        );
    }
    clearstatcache();
    $have = (int) filesize($part);
    if ($have === $at) {
        fseek($out, $have);
        $have += (int) stream_copy_to_stream(fopen($f['tmp_name'], 'rb'), $out);
        fflush($out);
    }
    flock($out, LOCK_UN);
    fclose($out);
    if ($have < $all) {
        json_out(['have' => $have]);
    }
    clearstatcache();
    if ($have > $all) {
        @unlink($part);
        fail(422, 'The file changed while it was being uploaded. Try again.');
    }
    $id = (int) post('id');
    $r = store_file($part, post('name'), $id, post('public') === '1');
    if (is_string($r)) {
        @unlink($part);
        fail(422, $r);
    }
    flash(
        $id
            ? 'The new version is up. Its link and statistics stay the same.'
            : 'File uploaded. Describe it here if you like.',
    );
    json_out(['go' => url("/admin/files/$r")]);
}

/**
 * One upload form for a new file and for a new version. Without JavaScript it
 * is an ordinary upload with PHP's own limit.
 */
function upload_form(
    string $title,
    int $id,
    string $fields,
    string $button,
): string {
    $piece = max(
        65536,
        min(
            4 << 20,
            ini_bytes('upload_max_filesize'),
            ini_bytes('post_max_size') - 65536,
        ),
    );
    return '<form class="box" method="post" enctype="multipart/form-data" ' .
        'data-pieces="' .
        $piece .
        '" data-max="' .
        FILE_MAX .
        '" action="' .
        e(url('/admin/files')) .
        '"><div class="cat"><h2>' .
        e($title) .
        '</h2></div>' .
        csrf_field() .
        '<input type="hidden" name="id" value="' .
        $id .
        '">' .
        field(
            'file',
            'File',
            '<input id="f_file" type="file" name="file" required><div ' .
                'class="upbar" hidden><progress max="100" value="0" ' .
                'aria-label="Upload progress"></progress> <span ' .
                'role="status"></span></div>',
            'Any type, up to ' . bytes(FILE_MAX) . '.',
        ) .
        $fields .
        '<div class="head act2"><button class="btn">' .
        e($button) .
        '</button></div></form>';
}

/**
 * 30 days as columns, with the same numbers in a table below. Bandwidth has its
 * own chart because it has its own scale.
 */
function days_chart(int $id = 0): string {
    $r = array_column(
        rows(
            'SELECT day, SUM(downloads) downloads, SUM(bots) bots, ' .
                'SUM(bytes) bytes FROM file_days WHERE day>? ' .
                ($id ? 'AND file_id=? ' : '') .
                'GROUP BY day',
            $id
                ? [fmt(now(-30 * 86400), 'Y-m-d'), $id]
                : [fmt(now(-30 * 86400), 'Y-m-d')],
        ),
        null,
        'day',
    );
    if (!$r) {
        return '<div class="a1">No downloads in the last 30 days.</div>';
    }
    $days = [];
    for ($i = 29, $t = new DateTime('today', tz()); $i >= 0; $i--) {
        $d = (clone $t)->modify("-$i days");
        $days[$d->format('Y-m-d')] = $d;
    }
    $col = function (string $k, string $title, callable $f) use ($r, $days) {
        $max = max(
            1,
            ...array_map(fn($d) => (int) ($r[$d][$k] ?? 0), array_keys($days)),
        );
        $h = '';
        foreach ($days as $d => $t) {
            $v = (int) ($r[$d][$k] ?? 0);
            $h .=
                '<li tabindex="0" data-tip="' .
                e($t->format('M j') . ': ' . $f($v)) .
                '"><i style="height:' .
                ($v ? max(2, round(($v / $max) * 100, 1)) : 0) .
                '%"></i></li>';
        }
        $ends = array_values($days);
        return '<figure class="a1 days"><figcaption><b>' .
            $title .
            '</b><span class="dim">Busiest day: ' .
            e($f($max)) .
            '</span></figcaption><ul>' .
            $h .
            '</ul><div class="dim"><span>' .
            $ends[0]->format('M j') .
            '</span><span>Today</span></div></figure>';
    };
    $t = '';
    foreach (array_reverse($days, true) as $d => $x) {
        if (isset($r[$d])) {
            $t .=
                '<tr><td>' .
                e($x->format(setting('date_format'))) .
                '</td><td>' .
                number_format((int) $r[$d]['downloads']) .
                '</td><td>' .
                bytes((int) $r[$d]['bytes']) .
                '</td><td>' .
                number_format((int) $r[$d]['bots']) .
                '</td></tr>';
        }
    }
    return '<div class="dayp">' .
        $col(
            'downloads',
            'Downloads per day',
            fn($v) => count_of($v, 'download'),
        ) .
        $col('bytes', 'Bandwidth per day', 'bytes') .
        '</div><details class="a2 s"><summary>Show as a table</summary>' .
        '<table class="grid"><tr><th>Day</th><th>Downloads</th>' .
        '<th>Bandwidth</th><th>By crawlers</th></tr>' .
        $t .
        '</table></details>';
}

/** The list of files, with their statistics and a form to add one. */
function files_page(bool $w): void {
    if ($w) {
        // an upload from a browser without JavaScript
        $f = $_FILES['file'] ?? null;
        $id = (int) post('id');
        $r = !files_ready()
            ? 'The file could not be saved. Check that public/uploads is ' .
                'writable.'
            : (!$f ||
            is_array($f['error']) ||
            $f['error'] === UPLOAD_ERR_NO_FILE
                ? 'Choose a file first.'
                : ($f['error'] !== UPLOAD_ERR_OK ||
                !is_uploaded_file($f['tmp_name'])
                    ? 'The upload did not finish. Without JavaScript the ' .
                        'limit is ' .
                        bytes(ini_bytes('upload_max_filesize')) .
                        '.'
                    : store_file(
                        $f['tmp_name'],
                        (string) $f['name'],
                        $id,
                        post('public') === '1',
                    )));
        flash(
            is_string($r)
                ? $r
                : ($id
                    ? 'The new version is up.'
                    : 'File uploaded.'),
            is_string($r) ? 'warn' : 'ok',
        );
        redirect(url(is_string($r) ? '/admin/files' : "/admin/files/$r"));
    }
    $sum = row(
        'SELECT COUNT(*) n, COALESCE(SUM(downloads),0) d, ' .
            'COALESCE(SUM(bytes),0) b, COALESCE(SUM(size),0) s FROM files',
    );
    $m = (int) val('SELECT COALESCE(SUM(bytes),0) FROM file_days WHERE day>?', [
        fmt(now(-30 * 86400), 'Y-m-d'),
    ]);
    $tile = fn($v, $l) => '<div class="a1"><b>' . $v . '</b>' . $l . '</div>';
    $sorts = [
        'new' => 'updated_at DESC',
        'name' => 'name',
        'downloads' => 'downloads DESC',
        'bytes' => 'bytes DESC',
    ];
    $s = isset($sorts[get('sort')]) ? get('sort') : 'new';
    $pages = max(1, (int) ceil($sum['n'] / 50));
    $pg = max(1, min($pages, (int) get('page')));
    $th = fn($k, $l) => '<th><a href="' .
        e(url('/admin/files', ['sort' => $k])) .
        '"' .
        ($s === $k ? ' aria-current="true"' : '') .
        ">$l</a></th>";
    $h =
        '<table class="grid filel"><tr>' .
        $th('name', 'File') .
        '<th>Size</th>' .
        $th('downloads', 'Downloads') .
        $th('bytes', 'Bandwidth') .
        '<th>Link</th></tr>';
    $rs = rows(
        "SELECT * FROM files ORDER BY {$sorts[$s]}, id DESC LIMIT 50 OFFSET " .
            ($pg - 1) * 50,
    );
    foreach ($rs as $f) {
        $h .=
            '<tr><td><a href="' .
            e(url('/admin/files/' . $f['id'])) .
            '"><b>' .
            e($f['name']) .
            '</b></a>' .
            ($f['public'] ? '' : ' <span class="dim">(hidden)</span>') .
            ($f['note'] !== ''
                ? '<br><span class="dim">' . e($f['note']) . '</span>'
                : '') .
            '</td><td class="nw">' .
            bytes((int) $f['size']) .
            '</td><td>' .
            number_format((int) $f['downloads']) .
            '</td><td class="nw">' .
            bytes((int) $f['bytes']) .
            '</td><td><button type="button" class="btn" data-copy="' .
            e(url('/download/' . $f['slug'])) .
            '">Copy</button></td></tr>';
    }
    cp(
        'Files',
        ($rs
            ? box(
                'Statistics',
                '<div class="tiles">' .
                    $tile(number_format((int) $sum['d']), 'Downloads') .
                    $tile(bytes((int) $sum['b']), 'Bandwidth, all time') .
                    $tile(bytes($m), 'Bandwidth, 30 days') .
                    $tile(
                        bytes((int) $sum['s']),
                        'Space used by ' . count_of((int) $sum['n'], 'file'),
                    ) .
                    '</div>' .
                    days_chart(),
                '',
                true,
            )
            : '') .
            upload_form(
                'Add a file',
                0,
                field(
                    'public',
                    'Readers can download it',
                    bool_in('public', true),
                    'You can change this later.',
                ),
                'Upload',
            ) .
            box(
                'Files',
                $rs
                    ? "$h</table>" .
                        ($pages > 1
                            ? '<div class="a2 foot"><span></span>' .
                                pager(
                                    $pg,
                                    $pages,
                                    fn($n) => url('/admin/files', [
                                        'sort' => get('sort'),
                                        'page' => $n,
                                    ]),
                                ) .
                                '</div>'
                            : '') .
                        '<div class="a2 s dim">Put a file on a ' .
                        'Downloads page, or paste its link into a ' .
                        'post. Your own downloads are not counted. ' .
                        'Crawlers are counted apart, but their traffic ' .
                        'is part of the bandwidth.</div>'
                    : '<div class="a1">No files yet.</div>',
                '',
                true,
            ),
    );
}

/** One file: its details, statistics and a form to replace it. */
function file_edit(int $id, bool $w): void {
    $f =
        row('SELECT * FROM files WHERE id=?', [$id]) ??
        fail(404, 'That file does not exist.');
    if ($w) {
        if (post('do') === 'delete') {
            q('DELETE FROM files WHERE id=?', [$id]);
            @unlink(FILES . '/' . basename($f['file']));
            flash('File deleted.');
            redirect(url('/admin/files'));
        }
        if (post('do') === 'reset') {
            q('DELETE FROM file_days WHERE file_id=?', [$id]);
            update('files', $id, ['downloads' => 0, 'bots' => 0, 'bytes' => 0]);
            flash('The counters are back to zero.');
            redirect(url("/admin/files/$id"));
        }
        update('files', $id, [
            'name' =>
                post('name') === '' ? $f['name'] : file_name(post('name')),
            'note' => cut(post('note'), 255),
            'public' => (int) (post('public') === '1'),
        ]);
        flash('File saved.');
        redirect(url("/admin/files/$id"));
    }
    $link = url('/download/' . $f['slug']);
    $used = rows(
        'SELECT d.id, d.name, d.post_id, p.title FROM downloads d JOIN ' .
            'posts p ON p.id=d.post_id WHERE d.file_id=? ORDER BY d.name',
        [$id],
    );
    $in = rows('SELECT id, type, title FROM posts WHERE body LIKE ? LIMIT 20', [
        '%/download/' . $f['slug'] . '"%',
    ]);
    $l = array_merge(
        array_map(
            fn($d) => '<a href="' .
                e(url("/admin/pages/{$d['post_id']}/entries/{$d['id']}")) .
                '">' .
                e($d['name']) .
                '</a> on ' .
                e($d['title']),
            $used,
        ),
        array_map(
            fn($p) => '<a href="' .
                e(url("/admin/{$p['type']}s/{$p['id']}")) .
                '">' .
                e($p['title']) .
                '</a>',
            $in,
        ),
    );
    $tile = fn($v, $t) => '<div class="a1"><b>' . $v . '</b>' . $t . '</div>';
    cp(
        $f['name'],
        form(
            'File',
            field(
                'name',
                'Name',
                text_in('name', $f['name'], 'maxlength="150" required'),
                'What readers save it as.',
            ) .
                field(
                    'note',
                    'Note',
                    text_in('note', $f['note'], 'maxlength="255"'),
                    'Only you see this.',
                ) .
                field(
                    'public',
                    'Readers can download it',
                    bool_in('public', (bool) $f['public']),
                    'If not, the link only works for you.',
                ) .
                field(
                    'link',
                    'Link',
                    '<div class="slugr"><input id="f_link" value="' .
                        e(full_url('/download/' . $f['slug'])) .
                        '" readonly><button type="button" class="btn" ' .
                        'data-copy="' .
                        e($link) .
                        '">Copy</button></div>',
                    'Stays the same when you rename or replace the file.',
                ) .
                '<div class="f"><div class="a2"><b>Details</b></div>' .
                '<div class="a1 s">' .
                bytes((int) $f['size']) .
                ', uploaded ' .
                e(when($f['updated_at'])) .
                '<br>SHA-256: <code>' .
                e($f['sha256']) .
                '</code><br>' .
                ($l
                    ? 'Used in ' . implode(', ', $l)
                    : 'Not used on a page yet.') .
                '</div></div>',
            'Save changes',
            '<a class="btn" href="' .
                e($link) .
                '">Download</a><span class="sp"></span>' .
                del_btn(
                    'this file' .
                        ($l
                            ? ', which is used in ' .
                                count_of(count($l), 'place')
                            : '') .
                        ' and its statistics',
                ),
        ) .
            box(
                'Statistics',
                '<div class="tiles">' .
                    $tile(number_format((int) $f['downloads']), 'Downloads') .
                    $tile(bytes((int) $f['bytes']), 'Bandwidth') .
                    $tile(number_format((int) $f['bots']), 'By crawlers') .
                    '</div>' .
                    days_chart($id) .
                    '<form class="a2" method="post">' .
                    csrf_field() .
                    '<button class="btn" name="do" value="reset" ' .
                    'data-sure="Set the counters of this file back to ' .
                    'zero? This cannot be undone.">Reset ' .
                    'counters</button></form>',
                '',
                true,
            ) .
            upload_form(
                'Replace with a new version',
                $id,
                '',
                'Upload new version',
            ),
        [
            'crumb' => [
                ['Control panel', url('/admin')],
                ['Files', url('/admin/files')],
            ],
        ],
    );
}

/* ---- Entries on a Downloads page ---- */
/**
 * Brings the GitHub details of one entry up to date. Returns an error message,
 * or ''.
 */
function entry_refresh(array $d): string {
    $old = json_decode((string) $d['gh'], true);
    [$code, $j] = github_get('/repos/' . $d['repo']);
    $err = '';
    if ($code === 200 && $j && empty($j['private'])) {
        $old = github_item($j, $old['rel'] ?? null) ?? $old;
    } else {
        $err = github_why($code, 'repository named ' . $d['repo']);
    }
    if ($code === 404) {
        $old = null;
    }
    update('downloads', (int) $d['id'], [
        'gh' => $old ? json_encode($old, JSON_INVALID_UTF8_SUBSTITUTE) : null,
        'gh_after' => now($err === '' ? 6 * 3600 : 3600),
    ]);
    return $err;
}

/**
 * Readers always get the stored details. A few old ones are refreshed after the
 * page has been sent, well within GitHub's 60 calls an hour.
 */
function entries_refresh(array $ds): void {
    $ds = array_slice(
        array_filter(
            $ds,
            fn($d) => $d['repo'] !== '' && $d['gh_after'] <= now(),
        ),
        0,
        4,
    );
    if (!$ds) {
        return;
    }
    $ds = array_filter(
        $ds,
        fn($d) => q(
            'UPDATE downloads SET gh_after=? WHERE id=? AND gh_after<=?',
            [now(600), $d['id'], now()],
        )->rowCount(),
    );
    if (!$ds) {
        return;
    }
    register_shutdown_function(function () use ($ds) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        try {
            foreach ($ds as $d) {
                entry_refresh($d);
            }
        } catch (Throwable $x) {
            error_log('IMNS: GitHub details: ' . $x->getMessage());
        }
    });
}

/** "Linux, macOS" as a list. */
function platforms(string $s): array {
    return array_values(
        array_filter(array_map('trim', explode(',', $s)), fn($x) => $x !== ''),
    );
}

/** One entry as readers see it. */
function entry_html(array $d): string {
    $g = json_decode((string) $d['gh'], true);
    $gl = $d['repo'] !== '' ? 'https://github.com/' . $d['repo'] : '';
    $out = ' rel="noopener"';
    $lic = $d['license'] !== '' ? $d['license'] : $g['license'] ?? '';
    $r = (int) $d['rating'];
    $meta = array_filter([
        $r
            ? '<span class="stars" role="img" aria-label="' .
                $r .
                ' out of 5">' .
                str_repeat('&#9733;', $r) .
                '<span>' .
                str_repeat('&#9733;', 5 - $r) .
                '</span></span>'
            : '',
        $d['platform'] !== ''
            ? '<span>' . e(implode(', ', platforms($d['platform']))) . '</span>'
            : '',
        $lic !== '' ? '<span>' . e($lic) . '</span>' : '',
    ]);
    $ver =
        $g && !empty($g['rel']['tag'])
            ? '<a class="ver' .
                (strtotime($g['rel']['at']) > time() - 14 * 86400
                    ? ' new'
                    : '') .
                '" href="' .
                e("$gl/releases/tag/" . rawurlencode($g['rel']['tag'])) .
                '" rel="noopener" title="Latest release">' .
                e($g['rel']['tag']) .
                '</a>'
            : '';
    $file = $d['slug'] !== null && ($d['public'] || user());
    return '<article class="dl" id="d' .
        $d['id'] .
        '"><div class="head"><h2>' .
        e($d['name']) .
        '</h2>' .
        ($d['label'] !== '' ? '<span>' . e($d['label']) . '</span>' : '') .
        '</div>' .
        '<div class="a1 dlb">' .
        ($d['image'] !== null
            ? '<a href="' .
                e(url('/uploads/' . $d['image'])) .
                '"><img src="' .
                e(url('/uploads/' . $d['image'])) .
                '" alt="Picture of ' .
                e($d['name']) .
                '" width="' .
                (int) $d['width'] .
                '" height="' .
                (int) $d['height'] .
                '" loading="lazy"></a>'
            : '') .
        '<div class="post">' .
        ($meta ? '<p class="dlm">' . implode('', $meta) . '</p>' : '') .
        ($d['body'] !== '' ? render_comment($d['body']) : '') .
        ($file
            ? '<details class="s"><summary>Checksum</summary>SHA-256: <code>' .
                e($d['sha256']) .
                '</code></details>'
            : '') .
        '</div></div>' .
        '<div class="a2 act">' .
        ($g
            ? '<div class="ghm">' .
                $ver .
                github_facts($g) .
                (!empty($g['archived'])
                    ? '<b class="arch">No longer maintained</b>'
                    : '') .
                '</div>'
            : '') .
        '<span class="sp"></span>' .
        (user()
            ? '<a class="s" href="' .
                e(url("/admin/pages/{$d['post_id']}/entries/{$d['id']}")) .
                '">Edit</a>'
            : '') .
        ($gl !== ''
            ? '<a class="btn alt" href="' . e($gl) . "\"$out>GitHub</a>"
            : '') .
        ($d['url'] !== ''
            ? '<a class="btn alt" href="' .
                e(safe_link($d['url'])) .
                "\"$out>Website</a>"
            : '') .
        ($file
            ? '<a class="btn go" rel="nofollow" href="' .
                e(url('/download/' . $d['slug'])) .
                '">Download (' .
                bytes((int) $d['size']) .
                ')</a>'
            : '') .
        ($file && on('dl_counts') && $d['got']
            ? '<small class="dlc dim">Downloaded ' .
                count_of((int) $d['got'], 'time') .
                '</small>'
            : '') .
        '</div></article>';
}

/**
 * The entries of a page with their file and picture. $all includes hidden ones.
 */
function entry_rows(int $post, bool $all = false): array {
    return rows(
        'SELECT d.*, f.slug, f.size, f.sha256, f.public, f.downloads ' .
            'got, m.file image, m.width, m.height FROM downloads d LEFT ' .
            'JOIN files f ON f.id=d.file_id LEFT JOIN media m ON ' .
            'm.id=d.media_id WHERE d.post_id=?' .
            ($all ? '' : ' AND d.shown=1') .
            ' ORDER BY d.position, d.id',
        [$post],
    );
}

/** What a Downloads page shows: filters, then the entries by category. */
function downloads_box(array $p): string {
    $all = entry_rows((int) $p['id']);
    entries_refresh($all);
    $here = url('/' . $p['slug']);
    $groups = array_values(
        array_unique(
            array_filter(array_column($all, 'category'), fn($g) => $g !== ''),
        ),
    );
    $on = array_values(
        array_unique(
            array_merge(
                ...array_map(
                    fn($d) => platforms($d['platform']),
                    $all ?: [['platform' => '']],
                ),
            ),
        ),
    );
    sort($on, SORT_NATURAL | SORT_FLAG_CASE);
    $g = in_array(get('category'), $groups, true) ? get('category') : '';
    $o = in_array(get('platform'), $on, true) ? get('platform') : '';
    $ds = array_filter(
        $all,
        fn($d) => ($g === '' || $d['category'] === $g) &&
            ($o === '' || in_array($o, platforms($d['platform']), true)),
    );
    $sel = fn($k, $l, $v, $os) => count($os) < 2
        ? ''
        : "<label>$l<select name=\"$k\"><option value=\"\">All</option>" .
            implode(
                '',
                array_map(
                    fn($x) => '<option' .
                        ($x === $v ? ' selected' : '') .
                        '>' .
                        e($x) .
                        '</option>',
                    $os,
                ),
            ) .
            '</select></label>';
    $f =
        $sel('category', 'Category', $g, $groups) .
        $sel('platform', 'Platform', $o, $on);
    $h = '';
    if ($f !== '') {
        $h .=
            '<form class="box narrow" action="' .
            e($here) .
            '"><div class="a2">' .
            $f .
            '<button class="btn">Show</button>' .
            ($g . $o !== ''
                ? '<a class="s" href="' . e($here) . '">Show all</a>'
                : '') .
            '</div></form>';
    }
    $by = [];
    foreach ($ds as $d) {
        $by[$d['category']][] = entry_html($d);
    }
    foreach ($by as $n => $es) {
        $h .=
            '<section class="box dls"><div class="cat">' .
            e((string) $n !== '' ? $n : ($groups ? 'Other' : $p['title'])) .
            '</div>' .
            implode('', $es) .
            '</section>';
    }
    return $h .
        ($ds
            ? ''
            : box(
                $p['title'],
                '<div class="a1">' .
                    ($all
                        ? 'Nothing matches. Pick another category or platform.'
                        : 'Nothing here yet. Check back soon.') .
                    '</div>',
            ));
}

/** The list on the page's own screen in the control panel. */
function entries_box(int $post): string {
    $h = '';
    foreach (entry_rows($post, true) as $i => $d) {
        $n = "w[{$d['id']}]";
        $name = e($d['name']);
        $note = array_filter([
            $d['category'],
            $d['label'],
            $d['repo'] !== '' ? 'GitHub' : '',
            $d['slug'] !== null ? count_of((int) $d['got'], 'download') : '',
        ]);
        $h .=
            '<div class="a1 wrow' .
            ($d['shown'] ? '' : ' gone') .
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
            ' down">&#9660;</button></span><div class="wn"><b>' .
            $name .
            '</b><br><small class="dim">' .
            e(implode(', ', $note)) .
            '</small></div><label class="yn"><input type="checkbox" name="' .
            $n .
            '[on]" value="1"' .
            ($d['shown'] ? ' checked' : '') .
            ' data-on> Show</label><a class="btn" href="' .
            e(url("/admin/pages/$post/entries/{$d['id']}")) .
            '">Edit</a></div>';
    }
    $add =
        '<a class="btn' .
        ($h === '' ? '' : ' go') .
        '" href="' .
        e(url("/admin/pages/$post/entries/new")) .
        '">Add an entry</a>';
    return '<form class="box" id="entries" method="post" action="' .
        e(url("/admin/pages/$post/entries")) .
        '"><div class="cat"><h2>Entries on this page</h2></div>' .
        csrf_field() .
        ($h === ''
            ? '<div class="a1">Nothing here yet. An entry can be a tool ' .
                'you recommend, a file to download, or both.</div>'
            : '<div class="rows" id="worder">' . $h . '</div>') .
        '<div class="head act2">' .
        $add .
        ($h === '' ? '' : '<button class="btn">Save order</button>') .
        '</div></form>';
}

/** Saves the order of the entries and which ones show. */
function entries_save(int $post): never {
    $ids = array_map(
        'intval',
        array_column(
            rows('SELECT id FROM downloads WHERE post_id=?', [$post]),
            'id',
        ),
    );
    $pos = [];
    foreach ((array) ($_POST['w'] ?? []) as $id => $v) {
        if (in_array((int) $id, $ids, true) && is_array($v)) {
            $pos[(int) $id] = [(int) ($v['pos'] ?? 0), !empty($v['on'])];
        }
    }
    uasort($pos, fn($a, $b) => $a[0] <=> $b[0]);
    $i = 0;
    foreach ($pos as $id => [, $on]) {
        update('downloads', $id, ['position' => ++$i, 'shown' => (int) $on]);
    }
    flash('Order saved.');
    redirect(url("/admin/pages/$post"));
}

/** One entry: name, review, links, file and picture. */
function entry_edit(int $post, int $id, bool $w): void {
    $p =
        row("SELECT * FROM posts WHERE id=? AND type='page'", [$post]) ??
        fail(404, 'That page does not exist.');
    $back = url("/admin/pages/$post");
    $err = [];
    $d = $id
        ? row('SELECT * FROM downloads WHERE id=? AND post_id=?', [
                $id,
                $post,
            ]) ?? fail(404, 'That entry does not exist.')
        : [
            'name' => '',
            'url' => '',
            'repo' => '',
            'file_id' => (int) get('file') ?: null,
            'media_id' => null,
            'body' => '',
            'rating' => 0,
            'label' => '',
            'category' => '',
            'platform' => '',
            'license' => '',
            'shown' => 1,
        ];
    if ($w) {
        if (post('do') === 'delete' && $id) {
            q('DELETE FROM downloads WHERE id=?', [$id]);
            flash('Entry deleted. Its file and picture are still there.');
            redirect($back);
        }
        $was = $d['repo'];
        $u = post('url');
        if (preg_match('~^[a-z0-9-]+(\.[a-z0-9-]+)+(/|$)~i', $u)) {
            $u = "https://$u";
        }
        $one = fn($k, $n) => cut(
            (string) preg_replace('/\s+/u', ' ', post($k)),
            $n,
        );
        $has = fn($t, $k) => ($x = (int) post($k)) &&
        val("SELECT 1 FROM $t WHERE id=?", [$x])
            ? $x
            : null;
        $d = [
            'name' => $one('name', 120),
            'url' => cut($u, 500),
            'repo' => post('repo'),
            'file_id' => $has('files', 'file_id'),
            'media_id' => $has('media', 'media_id'),
            'body' => cut(post('body'), 20000),
            'rating' => max(0, min(5, (int) post('rating'))),
            'label' => $one('label', 40),
            'category' => $one('category', 60),
            'platform' => cut(
                implode(', ', platforms($one('platform', 120))),
                120,
            ),
            'license' => $one('license', 60),
            'shown' => (int) (post('shown') === '1'),
        ];
        if ($d['name'] === '') {
            $err[] = 'Give the entry a name.';
        }
        if (
            $u !== '' &&
            !preg_match('~^(/(?![/\\\\])|https?://[^/\s])\S*$~i', $u)
        ) {
            $err[] = 'The website should start with https://.';
        }
        if ($d['repo'] !== '') {
            $s = github_source($d['repo']);
            if (count($s['repos'] ?? []) === 1) {
                $d['repo'] = $s['repos'][0];
            } else {
                $err[] =
                    'Enter one GitHub repository, such as owner/name ' .
                    'or its address.';
            }
        }
        if (
            !$err &&
            ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !==
                UPLOAD_ERR_NO_FILE
        ) {
            $m = store_media($_FILES['image']);
            if (is_string($m)) {
                $err[] = $m;
            } else {
                $d['media_id'] = (int) val('SELECT MAX(id) FROM media');
            }
        }
        if (!$err) {
            if ($d['repo'] !== $was) {
                $d += ['gh' => null, 'gh_after' => now()];
            }
            if ($id) {
                update('downloads', $id, $d);
            } else {
                $id = insert(
                    'downloads',
                    $d + [
                        'post_id' => $post,
                        'position' =>
                            1 +
                            (int) val(
                                'SELECT COALESCE(MAX(position),0) FROM ' .
                                    'downloads WHERE post_id=?',
                                [$post],
                            ),
                        'created_at' => now(),
                    ],
                );
            }
            flash('Entry saved.');
            if (
                $d['repo'] !== '' &&
                $d['repo'] !== $was &&
                ($m = entry_refresh(['id' => $id, 'gh' => null] + $d)) !== ''
            ) {
                flash($m, 'warn');
            }
            redirect($back);
        }
    }
    $seen = fn($c) => array_column(
        rows(
            "SELECT DISTINCT $c v FROM downloads WHERE $c<>'' ORDER BY v " .
                'LIMIT 50',
        ),
        'v',
    );
    $list = fn($k, $vs) => '<datalist id="l_' .
        $k .
        '">' .
        implode(
            '',
            array_map(fn($v) => '<option value="' . e($v) . '">', $vs),
        ) .
        '</datalist>';
    $files =
        ['' => 'No file'] +
        array_map(
            fn($f) => $f['name'] .
                ' (' .
                bytes((int) $f['size']) .
                ')' .
                ($f['public'] ? '' : ', hidden'),
            array_column(
                rows(
                    'SELECT id, name, size, public FROM files ORDER BY ' .
                        'name LIMIT 500',
                ),
                null,
                'id',
            ),
        );
    $pics =
        ['' => 'No picture'] +
        array_column(
            rows(
                'SELECT id, original FROM media ORDER BY id=? DESC, id ' .
                    'DESC LIMIT 100',
                [(int) $d['media_id']],
            ),
            'original',
            'id',
        );
    $name = $id ? 'Edit entry' : 'New entry';
    $h =
        field(
            'name',
            'Name',
            text_in('name', $d['name'], 'maxlength="120" required'),
        ) .
        field(
            'body',
            'Your review',
            area_in('body', $d['body'], 8),
            'What it does and why you like it. BB codes such as [b], ' .
                '[url=https://...] and [code=bash] work here.',
        ) .
        field(
            'rating',
            'Rating',
            select_in('rating', (string) $d['rating'], [
                '0' => 'No rating',
                '5' => '5 stars',
                '4' => '4 stars',
                '3' => '3 stars',
                '2' => '2 stars',
                '1' => '1 star',
            ]),
        ) .
        field(
            'url',
            'Website',
            text_in(
                'url',
                $d['url'],
                'maxlength="500" placeholder="https://example.com"',
            ),
        ) .
        field(
            'repo',
            'GitHub repository',
            text_in(
                'repo',
                $d['repo'],
                'maxlength="200" placeholder="owner/name" autocapitalize="off"',
            ),
            'Adds stars, the latest release and whether it is still ' .
                'maintained. Kept up to date by itself.',
        ) .
        field(
            'file_id',
            'File',
            select_in('file_id', (string) $d['file_id'], $files),
            'Adds a Download button. Upload files under Content > Files first.',
        ) .
        field(
            'media_id',
            'Picture',
            select_in('media_id', (string) $d['media_id'], $pics) .
                '<p class="s">Or upload one: <input type="file" ' .
                'name="image" ' .
                'accept="image/jpeg,image/png,image/gif,image/webp" ' .
                'aria-label="Upload a picture"></p>',
            'A logo or screenshot from your images.',
        ) .
        field(
            'label',
            'Label',
            text_in('label', $d['label'], 'maxlength="40" list="l_label"') .
                $list(
                    'label',
                    array_unique([
                        ...$seen('label'),
                        'Daily driver',
                        'Worth a look',
                        'Retired',
                    ]),
                ),
            'A short tag next to the name.',
        ) .
        field(
            'category',
            'Category',
            text_in(
                'category',
                $d['category'],
                'maxlength="60" list="l_category"',
            ) . $list('category', $seen('category')),
            'Entries are grouped by this, such as Backup or Monitoring.',
        ) .
        field(
            'platform',
            'Platforms',
            text_in(
                'platform',
                $d['platform'],
                'maxlength="120" placeholder="Linux, macOS"',
            ),
            'Separate with commas.',
        ) .
        field(
            'license',
            'License',
            text_in('license', $d['license'], 'maxlength="60"'),
            'Taken from GitHub if blank.',
        ) .
        field(
            'shown',
            'Show it on the page',
            bool_in('shown', (bool) $d['shown']),
        );
    cp(
        $name,
        errors($err) .
            form(
                $name,
                $h,
                'Save entry',
                '<a class="btn" href="' .
                    e($back) .
                    '">Cancel</a>' .
                    ($id
                        ? '<span class="sp"></span>' . del_btn('this entry')
                        : ''),
                true,
            ),
        [
            'crumb' => [
                ['Control panel', url('/admin')],
                ['Pages', url('/admin/pages')],
                [$p['title'], $back],
            ],
        ],
    );
}

/* ---- Archive page ---- */
/**
 * What an Archive page shows: dates and years to pick from, then the post list.
 */
function archive_box(array $p): string {
    $day = fn($k) => preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', get($k), $m) &&
    (int) $m[1] > 0 &&
    checkdate((int) $m[2], (int) $m[3], (int) $m[1])
        ? get($k)
        : '';
    $from = $day('from');
    $to = $day('to');
    if ($from !== '' && $to !== '' && $from > $to) {
        [$from, $to] = [$to, $from];
    }
    $here = '/' . $p['slug'];
    $in = fn(
        $k,
        $l,
        $v,
    ) => "<label>$l<input type=\"date\" name=\"$k\" value=\"$v\"></label>";
    $years = array_count_values(
        array_map(
            fn($x) => fmt($x['published_at'], 'Y'),
            rows('SELECT published_at FROM posts p WHERE ' . live('p')),
        ),
    );
    krsort($years);
    $y = '';
    foreach ($years as $n => $c) {
        $y .=
            '<a href="' .
            e(url($here, ['from' => "$n-01-01", 'to' => "$n-12-31"])) .
            '"' .
            ($from === "$n-01-01" && $to === "$n-12-31"
                ? ' aria-current="true"'
                : '') .
            ">$n</a> ($c) ";
    }
    $title =
        $from === '' && $to === ''
            ? $p['title']
            : 'Posts ' .
                ($from !== '' && $to !== ''
                    ? 'from ' . day(to_utc($from)) . ' to ' . day(to_utc($to))
                    : ($from !== ''
                        ? 'since ' . day(to_utc($from))
                        : 'up to ' . day(to_utc($to))));
    return '<form class="box narrow" action="' .
        e(url($here)) .
        '"><div class="a2">' .
        $in('from', 'From', $from) .
        $in('to', 'To', $to) .
        '<button class="btn">Show</button>' .
        ($from . $to !== ''
            ? '<a class="s" href="' . e(url($here)) . '">Show all</a>'
            : '') .
        '</div>' .
        ($y !== '' ? '<div class="a1 tags s">Years: ' . $y . '</div>' : '') .
        '</form>' .
        list_box(array_filter(['from' => $from, 'to' => $to]), $title);
}

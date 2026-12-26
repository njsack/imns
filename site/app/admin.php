<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/* The control panel. Every page here needs a login. */

/**
 * Opens the right control panel page. Sends you to the login form first when
 * needed.
 */
function admin_route(string $p, string $method): void {
    if ($p === 'login' && external_auth()) {
        redirect(url('/admin'));
    }
    if ($p === 'login') {
        login_page($method);
        return;
    }
    if (!user()) {
        $_SESSION['after_login'] =
            $method === 'GET' ? '/admin' . ($p ? "/$p" : '') : '/admin';
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            fail(
                401,
                'You are logged out. Log in again in another tab, then retry.',
            );
        }
        redirect(url('/admin/login'));
    }
    header('Cache-Control: no-store');
    $w = $method === 'POST';
    [$a, $b] = array_pad(explode('/', $p, 2), 2, '');
    match (true) {
        $p === '' => dash(),
        $p === 'logout' && $w => (function () {
            log_out();
            flash(
                external_auth()
                    ? 'You are logged out of IMNS. Opening the control ' .
                        'panel logs you in again until you also log out of ' .
                        'your proxy.'
                    : 'You are logged out.',
            );
            redirect(url('/'));
        })(),
        $p === 'sample' && $w => remove_sample(),
        $a === 'settings' && isset(setting_groups()[$b ?: 'general'])
            => settings_page($b ?: 'general', $w),
        $p === 'menu' => menu_page($w),
        $p === 'posts' => posts_page(),
        $a === 'posts' && ($b === 'new' || ctype_digit($b)) => post_edit(
            (int) $b,
            $w,
            'post',
        ),
        $p === 'files' => files_page($w),
        $p === 'files/upload' && $w => upload_piece(),
        $a === 'files' && ctype_digit($b) => file_edit((int) $b, $w),
        (bool) preg_match('~^pages/(\d+)/entries$~', $p, $m) && $w
            => entries_save((int) $m[1]),
        (bool) preg_match('~^pages/(\d+)/entries/(new|\d+)$~', $p, $m)
            => entry_edit((int) $m[1], (int) $m[2], $w),
        $p === 'pages' => pages_page(),
        $a === 'pages' && ($b === 'new' || ctype_digit($b)) => post_edit(
            (int) $b,
            $w,
            'page',
        ),
        (bool) preg_match('~^(?:posts|pages)/(\d+)/history$~', $p, $m)
            => history_page((int) $m[1], $w),
        $p === 'widgets' => widgets_page($w),
        $a === 'widgets' && ($b === 'new' || ctype_digit($b)) => widget_edit(
            (int) $b,
            $w,
        ),
        $p === 'redirects' => redirects_page($w),
        $p === 'security' => security_page($w),
        $p === 'preview' && $w => json_out([
            'html' => render_post(clean_html(post('body'))),
        ]),
        $p === 'upload' && $w => editor_upload(),
        $p === 'categories' => categories_page($w),
        $p === 'comments' => comments_page($w),
        $a === 'comments' && ctype_digit($b) => comment_edit((int) $b, $w),
        $p === 'polls' => polls_page(),
        $a === 'polls' && ($b === 'new' || ctype_digit($b)) => poll_edit(
            (int) $b,
            $w,
        ),
        $p === 'media' => media_page($w),
        $p === 'bbcodes' => tags_page(),
        $a === 'bbcodes' && ($b === 'new' || ctype_digit($b)) => tag_edit(
            (int) $b,
            $w,
        ),
        $p === 'profile' => profile_page($w),
        default => fail(404, 'That control panel page does not exist.'),
    };
}

/** Answers the editor and other scripts with JSON, then stops. */
function json_out(array $d): never {
    header('Content-Type: application/json');
    exit(json_encode($d, JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * The frame of every control panel page: tabs across the top, the pages of the
 * current tab at the side. New pages go in $menu.
 */
function cp(string $title, string $main, array $o = []): void {
    $pend = (int) val("SELECT COUNT(*) FROM comments WHERE status='pending'");
    $menu = [
        'Content' => [
            '' => 'Dashboard',
            'posts/new' => 'Write a post',
            'posts' => 'Posts',
            'pages' => 'Pages',
            'categories' => 'Categories',
            'media' => 'Images',
            'files' => 'Files',
            'polls' => 'Polls',
        ],
        'Community' => [
            'comments' => 'Comments' . ($pend ? " ($pend)" : ''),
            'settings/comments' => 'Comment options',
            'settings/spam' => 'Spam filter',
            'settings/captcha' => 'Captcha',
        ],
        'Design' => [
            'settings/layout' => 'Colors and header',
            'menu' => 'Menu bar',
            'widgets' => 'Sidebar',
            'settings/pages' => 'Front page and posts',
            'settings/bottom' => 'Online list and footer',
        ],
        'Site options' => [
            'settings/general' => 'General',
            'settings/notice' => 'Notice and offline',
            'settings/feeds' => 'Feed and search engines',
            'settings/email' => 'Email',
            'redirects' => 'Redirects',
            'bbcodes' => 'BB codes',
        ],
        'You' => [
            'profile' => 'Profile and avatar',
            'security' => 'Two-factor login',
            'settings/login' => 'Login options',
        ],
    ];
    $here = trim(substr($GLOBALS['path'], 6), '/');
    if ($here === 'settings') {
        $here = 'settings/general';
    }
    $best = $here;
    if (
        !in_array(
            $here,
            array_merge(...array_map('array_keys', array_values($menu))),
            true,
        )
    ) {
        $best = explode('/', $here)[0];
    }
    // The groups are tabs across the top; beside the page is only the list for
    // the current one.
    $group = 'Content';
    foreach ($menu as $g => $l) {
        foreach ($l as $k => $t) {
            if ((string) $k === $best) {
                $group = $g;
            }
        }
    }
    $tabs = '<div class="ml">';
    foreach ($menu as $g => $l) {
        $k = (string) array_key_first($l);
        $tabs .=
            '<a href="' .
            e(url('/admin' . ($k !== '' ? "/$k" : ''))) .
            '"' .
            ($g === $group ? ' aria-current="true"' : '') .
            '>' .
            e($g . ($g === 'Community' && $pend ? " ($pend)" : '')) .
            '</a>';
    }
    $tabs .=
        '</div><a class="write" href="' .
        e(url('/admin/posts/new')) .
        '">Write<span> a post</span></a>';
    $i = '';
    foreach ($menu[$group] as $k => $t) {
        $i .=
            '<a class="a1' .
            ((string) $k === $best ? ' on' : '') .
            '"' .
            ((string) $k === $best ? ' aria-current="page"' : '') .
            ' href="' .
            e(url('/admin' . ($k ? "/$k" : ''))) .
            '">' .
            folder((string) $k === $best ? 'hot' : '') .
            e($t) .
            '</a>';
    }
    page(
        $title,
        $main,
        $o + [
            'menu' => box($group, "<div class=\"rows catl\">$i</div>"),
            'tabs' => $tabs,
            'crumb' => [['Control panel', url('/admin')]],
            'js' => ['admin.js'],
        ],
    );
}

/* ---- Form helpers ---- */
/** One row of a form: label and help on the left, the input on the right. */
function field(
    string $k,
    string $label,
    string $input,
    string $help = '',
): string {
    return '<div class="f"><div class="a2"><label for="f_' .
        $k .
        '"><b>' .
        e($label) .
        '</b></label>' .
        ($help !== '' ? '<p class="s dim">' . e($help) . '</p>' : '') .
        "</div><div class=\"a1\">$input</div></div>";
}

/**
 * A one-line text input. $x adds attributes, such as a type or a length limit.
 */
function text_in(string $k, ?string $v, string $x = 'maxlength="190"'): string {
    return '<input id="f_' .
        $k .
        '" name="' .
        $k .
        '" value="' .
        e($v) .
        "\" $x>";
}

/** A larger text input. */
function area_in(string $k, ?string $v, int $rows = 4): string {
    return '<textarea id="f_' .
        $k .
        '" name="' .
        $k .
        "\" rows=\"$rows\">" .
        e($v) .
        '</textarea>';
}

/** A drop-down list. $o is value => label. */
function select_in(string $k, ?string $v, array $o): string {
    $h = '';
    foreach ($o as $a => $b) {
        $h .=
            '<option value="' .
            e($a) .
            '"' .
            ((string) $a === (string) $v ? ' selected' : '') .
            '>' .
            e($b) .
            '</option>';
    }
    return '<select id="f_' . $k . '" name="' . $k . "\">$h</select>";
}

/** A Yes or No choice. */
function bool_in(string $k, bool $v): string {
    return '<label class="yn"><input type="radio" id="f_' .
        $k .
        '" name="' .
        $k .
        '" value="1"' .
        ($v ? ' checked' : '') .
        '> Yes</label><label class="yn"><input type="radio" name="' .
        $k .
        '" value="0"' .
        ($v ? '' : ' checked') .
        '> No</label>';
}

/** Pick a header from small working copies of it. */
function header_in(string $k, string $v, array $o): string {
    $h = '';
    $b = setting('banner_file');
    foreach ($o as $a => $n) {
        $h .=
            '<label class="hopt"><span class="hv"' .
            ($a === 'image' && $b !== ''
                ? ' style="background-image:url(\'' .
                    e(url("/uploads/$b")) .
                    '\')"'
                : '') .
            '>' .
            header_art($a) .
            '</span><span><input type="radio"' .
            ($a === array_key_first($o) ? ' id="f_' . $k . '"' : '') .
            ' name="' .
            $k .
            '" value="' .
            e($a) .
            '"' .
            ($a === $v ? ' checked' : '') .
            '> ' .
            e($n) .
            '</span></label>';
    }
    return "<div class=\"hpick\">$h</div>";
}

/** Pick a menu bar the same way. */
function menu_in(string $k, string $v, array $o): string {
    $h = '';
    foreach ($o as $a => $n) {
        $h .=
            '<label class="hopt"><span class="mv2" aria-hidden="true">' .
            '<span class="menu m-' .
            e($a) .
            '"><span class="ml"><a>Home</a><a ' .
            'aria-current="page">Posts</a><a>About</a></span></span>' .
            '</span><span><input type="radio"' .
            ($a === array_key_first($o) ? ' id="f_' . $k . '"' : '') .
            ' name="' .
            $k .
            '" value="' .
            e($a) .
            '"' .
            ($a === $v ? ' checked' : '') .
            '> ' .
            e($n) .
            '</span></label>';
    }
    return "<div class=\"hpick\">$h</div>";
}

/**
 * A whole form in a box, with the CSRF token. $extra goes next to the button,
 * $files allows uploads.
 */
function form(
    string $title,
    string $fields,
    string $button = 'Save',
    string $extra = '',
    bool $files = false,
): string {
    return '<form class="box" method="post"' .
        ($files ? ' enctype="multipart/form-data"' : '') .
        '><div class="cat"><h2>' .
        e($title) .
        '</h2></div>' .
        csrf_field() .
        $fields .
        '<div class="head act2"><button class="btn">' .
        e($button) .
        '</button>' .
        $extra .
        '</div></form>';
}

/** A Delete button that asks first. admin.js shows the question. */
function del_btn(string $what): string {
    return '<button class="btn red" name="do" value="delete" ' .
        'data-sure="Delete ' .
        e($what) .
        '? This cannot be undone.">Delete</button>';
}

/** The list of things to fix, shown above a form. */
function errors(array $e): string {
    return $e
        ? '<div class="box msg warn" role="alert"><div class="a1">' .
                implode('<br>', array_map('e', $e)) .
                '</div></div>'
        : '';
}

/* ---- Login ---- */
/**
 * The login form, and the second step when two-factor login is on. Five wrong
 * tries lock out an address for 15 minutes.
 */
function login_page(string $method): void {
    if (user()) {
        redirect(url('/admin'));
    }
    $err = [];
    if (get('restart') === '1') {
        unset($_SESSION['twofa']);
    }
    $done = function (array $u): never {
        $to = $_SESSION['after_login'] ?? '/admin';
        log_in($u);
        mail_new_login();
        unset($_SESSION['after_login']);
        redirect(url($to));
    };
    // The password was right and a code is still needed. That state lasts five
    // minutes.
    $wait = $_SESSION['twofa'] ?? null;
    $u2 =
        $wait && $wait['at'] > time() - 300
            ? row('SELECT * FROM users WHERE id=?', [$wait['uid']])
            : null;
    if ($u2 && !hash_equals($wait['print'], login_print($u2))) {
        $u2 = null;
    }
    if ($wait && !$u2) {
        unset($_SESSION['twofa']);
        if ($method === 'POST' && post('do') === 'code') {
            $err[] = 'That took too long. Log in again.';
        }
    }
    if ($method === 'POST' && !$err) {
        q('DELETE FROM login_attempts WHERE tried_at<?', [now(-900)]);
        $tries = fn($k) => (int) val(
            'SELECT COUNT(*) FROM login_attempts WHERE visitor=?',
            [$k],
        );
        $miss = function (string ...$keys) use ($tries) {
            foreach ($keys as $k) {
                insert('login_attempts', [
                    'visitor' => $k,
                    'tried_at' => now(),
                ]);
            }
            error_log('IMNS: failed login from ' . ip());
            if ($tries(ip_key()) === 5) {
                mail_lockout();
            }
        };
        if (
            $tries(ip_key()) >= 5 ||
            ($u2 && $tries(twofa_key((int) $u2['id'])) >= 10)
        ) {
            $err[] = 'Too many failed logins. Wait 15 minutes and try again.';
        } elseif ($u2 && post('do') === 'code') {
            if (second_factor_ok($u2, post('code'))) {
                $done($u2);
            }
            $miss(ip_key(), twofa_key((int) $u2['id']));
            $err[] =
                'That code did not match, or it was already used. Wait ' .
                'for the next one.';
        } else {
            $u = row('SELECT * FROM users WHERE username=? OR email=?', [
                post('user'),
                post('user'),
            ]);
            $ok = password_verify(
                (string) ($_POST['pass'] ?? ''),
                $u['password'] ??
                    '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30' .
                        'oukPsA.ztMG',
            );
            if ($u && $ok) {
                if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) {
                    $u['password'] = password_hash(
                        $_POST['pass'],
                        PASSWORD_DEFAULT,
                    );
                    update('users', (int) $u['id'], [
                        'password' => $u['password'],
                    ]);
                }
                if ($u['totp_secret'] === '') {
                    $done($u);
                }
                session_regenerate_id(true);
                $_SESSION['twofa'] = [
                    'uid' => (int) $u['id'],
                    'at' => time(),
                    'print' => login_print($u),
                ];
                redirect(url('/admin/login'));
            }
            $miss(ip_key());
            $err[] = 'That username and password do not match.';
        }
    }
    if ($u2) {
        page(
            'Log in',
            errors($err) .
                form(
                    'Enter your code',
                    field(
                        'code',
                        'Code',
                        text_in(
                            'code',
                            '',
                            'maxlength="20" inputmode="text" ' .
                                'autocomplete="one-time-code" ' .
                                'autocapitalize="off" spellcheck="false" ' .
                                'required autofocus',
                        ),
                        'The 6-digit code from your authenticator app, ' .
                            'or a recovery code.',
                    ) . '<input type="hidden" name="do" value="code">',
                    'Log in',
                    '<a class="s" href="' .
                        e(url('/admin/login', ['restart' => 1])) .
                        '">Start over</a>',
                ),
            ['side' => false, 'noindex' => true],
        );
        return;
    }
    page(
        'Log in',
        errors($err) .
            form(
                'Control panel login',
                field(
                    'user',
                    'Username or email',
                    text_in(
                        'user',
                        post('user'),
                        'autocomplete="username" required autofocus',
                    ),
                ) .
                    field(
                        'pass',
                        'Password',
                        '<input id="f_pass" type="password" ' .
                            'name="pass" autocomplete="current-password" ' .
                            'required>',
                    ),
                'Log in',
            ),
        ['side' => false, 'noindex' => true],
    );
}

/* ---- Dashboard ---- */
/**
 * The first page: counts, comments that wait, warnings about the setup and
 * server details.
 */
function dash(): void {
    $n = fn($s) => number_format((int) val($s));
    $live = live('p');
    $tiles = [
        [
            'Published',
            $n("SELECT COUNT(*) FROM posts p WHERE $live"),
            '/admin/posts?status=published',
        ],
        [
            'Scheduled',
            $n(
                "SELECT COUNT(*) FROM posts WHERE type='post' AND " .
                    "status='published' AND published_at>'" .
                    now() .
                    "'",
            ),
            '/admin/posts?status=scheduled',
        ],
        [
            'Drafts',
            $n(
                "SELECT COUNT(*) FROM posts WHERE type='post' AND " .
                    "status='draft'",
            ),
            '/admin/posts?status=draft',
        ],
        [
            'Waiting for approval',
            $n("SELECT COUNT(*) FROM comments WHERE status='pending'"),
            '/admin/comments?status=pending',
        ],
        [
            'Comments',
            $n("SELECT COUNT(*) FROM comments WHERE status='approved'"),
            '/admin/comments?status=approved',
        ],
        [
            'Post views',
            $n('SELECT COALESCE(SUM(views),0) FROM posts'),
            '/admin/posts',
        ],
    ];
    $h =
        '<div class="tiles">' .
        implode(
            '',
            array_map(
                fn($t) => '<a class="a1" href="' .
                    e(url($t[2])) .
                    '"><b>' .
                    $t[1] .
                    '</b>' .
                    e($t[0]) .
                    '</a>',
                $tiles,
            ),
        ) .
        '</div>';
    $out = box(
        'Dashboard',
        $h .
            '<div class="head act2"><a class="btn" href="' .
            e(url('/admin/posts/new')) .
            '">Write a post</a></div>',
        '',
        true,
    );
    if (setting('sample_posts') !== '') {
        $out .= box(
            'Sample content',
            '<div class="a1"><p>The installer added sample posts, ' .
                'comments and a poll so you can see the layout filled ' .
                'in.</p><form method="post" action="' .
                e(url('/admin/sample')) .
                '">' .
                csrf_field() .
                '<button class="btn red" data-sure="Remove the sample ' .
                'posts, their comments and the sample poll?">Remove ' .
                'sample content</button></form></div>',
            '',
            true,
        );
    }
    $c = rows(
        'SELECT c.*, p.title, p.slug, p.type FROM comments c JOIN ' .
            "posts p ON p.id=c.post_id WHERE c.status='pending' ORDER BY " .
            'c.id DESC LIMIT 5',
    );
    $out .= box(
        'Waiting for approval',
        $c
            ? '<div class="rows">' .
                implode(
                    '',
                    array_map(
                        fn($x) => '<div class="a1 s"><b>' .
                            e($x['author']) .
                            '</b> on ' .
                            e($x['title']) .
                            ', ' .
                            e(when($x['created_at'])) .
                            '<br>' .
                            e(cut($x['body'], 200)) .
                            '<br><a href="' .
                            e(url('/admin/comments/' . $x['id'])) .
                            '">Review</a></div>',
                        $c,
                    ),
                ) .
                '</div>'
            : '<div class="a1">Nothing is waiting.</div>',
        '',
        true,
    );
    $warn = [];
    if (on('old_images')) {
        $warn[] =
            'Older images may still show where a photo was taken. Open ' .
            'Images and press "Clean older images".';
    }
    if (!is_writable(UPLOADS)) {
        $warn[] =
            'The folder public/uploads is not writable, so image and ' .
            'avatar uploads will fail.';
    }
    if (is_writable(CONFIG_FILE)) {
        $warn[] =
            'config.php can be changed by the web server. Make it ' .
            'read-only: chmod 640 config.php and chown it to root.';
    }
    if (!extension_loaded('gd')) {
        $warn[] =
            'The PHP gd extension is missing. The image captcha and ' .
            'avatar uploads need it.';
    }
    if (setting('captcha') !== captcha_type()) {
        $warn[] =
            'Your chosen captcha is missing its keys or questions, so ' .
            'the image captcha is being used instead.';
    }
    if (!external_auth() && user()['totp_secret'] === '') {
        $warn[] = 'Two-factor login is off. Turn it on in the menu under You.';
    }
    if (!str_starts_with(setting('site_url'), 'https://')) {
        $warn[] =
            'The site address does not use https://. Your login is ' .
            'sent unencrypted without it.';
    }
    $info = [
        'IMNS' => IMNS_VERSION,
        'PHP' => PHP_VERSION,
        'Database' => (string) val('SELECT VERSION()'),
        'Largest upload' => ini_get('upload_max_filesize'),
        'Images' =>
            $n('SELECT COUNT(*) FROM media') .
            ' (' .
            round(
                (int) val('SELECT COALESCE(SUM(size),0) FROM media') / 1048576,
                1,
            ) .
            ' MB)',
    ];
    $out .= box(
        'Server',
        ($warn
            ? '<div class="a1 warnlist">' .
                implode('<br>', array_map('e', $warn)) .
                '</div>'
            : '') .
            '<div class="a1 s">' .
            implode(
                '<br>',
                array_map(
                    fn($k, $v) => e($k) . ': <b>' . e($v) . '</b>',
                    array_keys($info),
                    $info,
                ),
            ) .
            '</div>',
        '',
        true,
    );
    cp('Dashboard', $out);
}

/** Deletes the sample posts and poll that the installer added. */
function remove_sample(): never {
    foreach (array_filter(explode(',', setting('sample_posts'))) as $id) {
        q('DELETE FROM posts WHERE id=?', [(int) $id]);
    }
    q('DELETE FROM polls WHERE id=?', [(int) setting('sample_poll')]);
    save_setting('sample_posts', '');
    flash('Sample content removed.');
    redirect(url('/admin'));
}

/* ---- Settings ---- */
/** Turns the options from settings.php into form rows. */
function setting_fields(array $fields): string {
    $h = '';
    foreach ($fields as $k => $f) {
        [$type, $label, , $help] = $f;
        $v = setting($k);
        $in = match ($type) {
            'text' => text_in($k, $v, 'maxlength="' . ($f[4] ?? 190) . '"'),
            'header' => header_in($k, $v, $f[4]),
            'menu' => menu_in($k, $v, $f[4]),
            'check' => '<label class="yn"><input type="checkbox" id="f_' .
                $k .
                '" name="' .
                $k .
                '" value="1"' .
                ($v === '1' ? ' checked' : '') .
                '> ' .
                e($f[4]) .
                '</label>',
            'area' => area_in($k, $v, $k === 'nav_menu' ? 7 : 4),
            'bool' => bool_in($k, $v === '1'),
            'select' => select_in($k, $v, $f[4]),
            'provider' => str_replace(
                '<select ',
                '<select data-presets="' .
                    e(json_encode(mail_providers())) .
                    '" ',
                select_in($k, $v, $f[4]),
            ) .
                '<p class="s dim" id="phint">' .
                e(mail_providers()[$v]['hint'] ?? '') .
                '</p>',
            'number' => text_in($k, $v, 'type="number" min="0" class="num"'),
            'secret' => text_in(
                $k,
                '',
                'type="password" autocomplete="off" placeholder="' .
                    ($v !== '' ? 'Saved' : 'Not set') .
                    '"',
            ),
            'zone' => select_in(
                $k,
                $v,
                array_combine(
                    DateTimeZone::listIdentifiers(),
                    array_map(
                        fn($z) => str_replace('_', ' ', $z),
                        DateTimeZone::listIdentifiers(),
                    ),
                ),
            ) .
                '<p class="s dim">Local time now: ' .
                e(when(now())) .
                '</p>',
            'banner' => ($v
                ? '<img class="ban" src="' .
                    e(url("/uploads/$v")) .
                    '" alt="Current banner"><label class="yn"><input ' .
                    'type="checkbox" name="' .
                    $k .
                    '_clear" value="1"> Remove it</label><br>'
                : '') .
                '<input id="f_' .
                $k .
                '" type="file" name="' .
                $k .
                '" accept="image/*">',
        };
        $h .= field($k, $label, $in, $help);
    }
    return $h;
}

/**
 * Shows and saves one group of options, and handles the test buttons on those
 * pages.
 */
function settings_page(string $g, bool $save): void {
    [$title, $fields] = setting_groups()[$g];
    $err = [];
    if ($g === 'menu' && !$save) {
        redirect(url('/admin/menu'));
    }
    if ($save && post('do') === 'test' && $g === 'email') {
        mail_test();
        redirect(url('/admin/settings/email'));
    }
    if (
        $save &&
        $g === 'spam' &&
        in_array(post('do'), ['forget', 'try'], true)
    ) {
        spam_action(post('do'));
    }
    if ($save && post('do') === 'test') {
        $r = captcha_ok();
        flash(
            $r === true ? 'Captcha passed. It works.' : $r,
            $r === true ? 'ok' : 'warn',
        );
        redirect(url("/admin/settings/$g"));
    }
    if ($save) {
        $new = [];
        if (
            $g === 'email' &&
            ($p = mail_providers()[post('smtp_provider')] ?? null) &&
            $p['host'] !== '' &&
            post('smtp_provider') !== setting('smtp_provider') &&
            post('smtp_host') === setting('smtp_host') &&
            $p['host'] !== setting('smtp_host')
        ) {
            // the browser did not fill these in
            foreach (['host', 'port', 'secure', 'user'] as $k) {
                $_POST["smtp_$k"] = $p[$k];
            }
        }
        foreach ($fields as $k => $f) {
            [$type, $label] = $f;
            $v = post($k);
            if ($type === 'bool' || $type === 'check') {
                $v = $v === '1' ? '1' : '0';
            } elseif ($type === 'number') {
                if (!ctype_digit($v)) {
                    $err[] = "$label needs a whole number.";
                    continue;
                }
                $v = (string) min((int) $v, 1000000);
            } elseif (
                in_array(
                    $type,
                    ['select', 'header', 'menu', 'provider'],
                    true,
                ) &&
                !isset($f[4][$v])
            ) {
                continue;
            } elseif ($type === 'text' && mb_strlen($v) > ($f[4] ?? 1000)) {
                $err[] =
                    "$label can have up to " . ($f[4] ?? 1000) . ' characters.';
                continue;
            } elseif (
                $type === 'zone' &&
                !in_array($v, DateTimeZone::listIdentifiers(), true)
            ) {
                $err[] = 'Pick a time zone from the list.';
                continue;
            } elseif ($type === 'secret' && $v === '') {
                continue;
            } elseif ($type === 'banner') {
                if (post($k . '_clear') === '1') {
                    if (setting($k)) {
                        @unlink(UPLOADS . '/' . basename(setting($k)));
                    }
                    $new[$k] = '';
                }
                if (
                    ($_FILES[$k]['error'] ?? UPLOAD_ERR_NO_FILE) !==
                    UPLOAD_ERR_NO_FILE
                ) {
                    $r = check_image($_FILES[$k], 5 << 20);
                    if (is_string($r)) {
                        $err[] = $r;
                    } else {
                        $n = 'banner-' . bin2hex(random_bytes(6)) . ".$r[1]";
                        if (move_uploaded_file($r[0], UPLOADS . "/$n")) {
                            if (setting($k)) {
                                @unlink(UPLOADS . '/' . basename(setting($k)));
                            }
                            $new[$k] = $n;
                        } else {
                            $err[] =
                                'The banner could not be saved. Check ' .
                                'that public/uploads is writable.';
                        }
                    }
                }
                continue;
            }
            if ($k === 'site_name' && $v === '') {
                $err[] = 'The site name cannot be blank.';
                continue;
            }
            if ($k === 'site_url') {
                $v = rtrim($v, '/');
                if (!preg_match('~^https?://[^\s/]+~', $v)) {
                    $err[] =
                        'The site address must start with http:// or https://.';
                    continue;
                }
            }
            if (
                $k === 'admin_email' &&
                $v !== '' &&
                !filter_var($v, FILTER_VALIDATE_EMAIL)
            ) {
                $err[] = 'The address for notices is not valid.';
                continue;
            }
            if (
                $k === 'mail_from' &&
                $v !== '' &&
                !filter_var($v, FILTER_VALIDATE_EMAIL)
            ) {
                $err[] = 'The "Send from" address is not valid.';
                continue;
            }
            if (
                $k === 'smtp_host' &&
                $v !== '' &&
                !preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i', $v)
            ) {
                $err[] =
                    'The mail server is only a name, such as ' .
                    'smtp.example.com, without https:// or a port.';
                continue;
            }
            if ($k === 'smtp_port' && ((int) $v < 1 || (int) $v > 65535)) {
                $err[] = 'The port must be between 1 and 65535.';
                continue;
            }
            if ($k === 'akismet_key') {
                [$code, $b] = akismet('verify-key', [], $v);
                if ($code === 200 && $b === 'invalid') {
                    $err[] =
                        'Akismet does not know that key. Check it and ' .
                        'try again.';
                    continue;
                }
                if ($b !== 'valid') {
                    $err[] =
                        'The key was saved, but Akismet could not be ' .
                        'reached to check it.';
                }
                $v = seal($v);
            }
            if ($k === 'smtp_pass') {
                $v = seal((string) $_POST[$k]);
            }
            $new[$k] = $v;
        }
        if (
            $g === 'login' &&
            ($new['auth_mode'] ?? '') === 'external' &&
            ($new['auth_user'] === '' || $new['auth_user'] !== proxy_user())
        ) {
            // or you would lock yourself out
            $err[] =
                proxy_user() === ''
                    ? 'External login was not turned on: your proxy is ' .
                        'not sending a username.'
                    : 'External login was not turned on: the external ' .
                        'username must match the one your proxy sends, ' .
                        proxy_user() .
                        '.';
            unset($new['auth_mode'], $new['auth_user']);
        }
        if (
            $g === 'email' &&
            setting('smtp_pass') !== '' &&
            !isset($new['smtp_pass']) &&
            isset($new['smtp_host']) &&
            $new['smtp_host'] !== setting('smtp_host')
        ) {
            $new['smtp_pass'] = '';
            if ($new['smtp_host'] !== '' && $new['smtp_user'] !== '') {
                $err[] =
                    'The mail server changed, so enter its password. ' .
                    'The old one is not sent to a new server.';
            }
        }
        if (
            $g === 'spam' &&
            ($new['akismet'] ?? '0') === '1' &&
            ($new['akismet_key'] ?? setting('akismet_key')) === ''
        ) {
            $err[] = 'Akismet stays off until it has a key that works.';
            $new['akismet'] = '0';
        }
        if ($g === 'email' && ($new['mail_mode'] ?? 'off') !== 'off') {
            if (
                $new['mail_mode'] === 'smtp' &&
                ($new['smtp_host'] ?? '') === ''
            ) {
                $err[] =
                    'Email stays off until you pick a provider or fill ' .
                    'in the mail server.';
            }
            if (($new['mail_from'] ?? '') === '') {
                $err[] = 'Email stays off until you fill in "Send from".';
            }
        }
        // Sent before saving, because afterwards there may be no working mail
        // server or no notices at all.
        if ($g === 'email') {
            $mv = array_filter(
                $new,
                fn($v, $k) => ((str_starts_with($k, 'smtp_') &&
                    $k !== 'smtp_provider') ||
                    $k === 'mail_from' ||
                    $k === 'mail_mode') &&
                    $v !== setting($k),
                ARRAY_FILTER_USE_BOTH,
            );
            if (
                ($new['notify_security'] ?? '1') === '0' &&
                on('notify_security')
            ) {
                mail_last('Security notices were turned off.');
            } elseif ($mv) {
                mail_last('The mail server settings were changed.');
            }
        }
        $was = array_map(
            'setting',
            array_combine(array_keys($new), array_keys($new)),
        );
        $told = setting('admin_email');
        foreach ($new as $k => $v) {
            save_setting($k, $v);
        }
        if ($g === 'login' && array_diff_assoc($new, $was)) {
            mail_security('Your login options were changed.');
        }
        if (
            $g === 'email' &&
            $told !== '' &&
            $told !== setting('admin_email')
        ) {
            mail_security(
                'The address for notices from your blog was changed.',
                $told,
            );
        }
        if (
            $g === 'login' &&
            external_auth() &&
            val(
                "SELECT 1 FROM widgets WHERE type='html' AND enabled=1 " .
                    "AND config LIKE '%\"mode\":\"page\"%' LIMIT 1",
            )
        ) {
            flash(
                'Widgets with full access to the page are off while ' .
                    'external login is on.',
                'warn',
            );
        }
        if (!$err) {
            flash('Settings saved.');
            redirect(url($g === 'menu' ? '/admin/menu' : "/admin/settings/$g"));
        }
        array_unshift($err, 'Everything else was saved, but:');
    }
    $h = setting_fields($fields);
    if ($g === 'login' && config('auth') === 'internal') {
        $h =
            '<div class="a1"><b>config.php keeps the IMNS login ' .
            'on.</b> Remove the auth line there to use external ' .
            'login.</div>' .
            $h;
    }
    $out = errors($err) . form($title, $h, 'Save changes', '', true);
    if ($g === 'email') {
        $out .= mail_panel();
    }
    if ($g === 'spam') {
        $out .= spam_panel();
    }
    if ($g === 'captcha') {
        $out .=
            '<form class="box" method="post"><div class="cat"><h2>Try ' .
            'it</h2></div>' .
            csrf_field() .
            '<input type="hidden" name="do" value="test"><div class="a1">' .
            (captcha_type() === 'none'
                ? 'No captcha is active.'
                : captcha_field() .
                    '<button class="btn">Test this captcha</button>') .
            '</div></form>';
    }
    cp($title, $out, $g === 'layout' ? ['heads' => true] : []);
}

/* ---- Posts ---- */
/** The list of posts, with a search and a filter. */
function posts_page(): void {
    $st = get('status');
    $q = get('q');
    $w = "p.type='post'";
    $a = [];
    if ($st === 'draft') {
        $w .= " AND p.status='draft'";
    } elseif ($st === 'scheduled') {
        $w .= " AND p.status='published' AND p.published_at>'" . now() . "'";
    } elseif ($st === 'published') {
        $w = live('p');
    }
    if ($q !== '') {
        $w .= ' AND p.title LIKE ?';
        $a[] = '%' . addcslashes($q, '%_\\') . '%';
    }
    $t = (int) val("SELECT COUNT(*) FROM posts p WHERE $w", $a);
    $pages = max(1, (int) ceil($t / 25));
    $pg = max(1, min($pages, (int) get('page')));
    $r = post_rows(
        $w,
        $a,
        'ORDER BY p.published_at DESC LIMIT 25 OFFSET ' . ($pg - 1) * 25,
    );
    $h =
        '<form class="a2 frow filt"><input type="search" name="q" value="' .
        e($q) .
        '" aria-label="Search titles" placeholder="Search titles">' .
        select_in('status', $st, [
            '' => 'All posts',
            'published' => 'Published',
            'scheduled' => 'Scheduled',
            'draft' => 'Drafts',
        ]) .
        '<button class="btn">Show</button><a class="btn" href="' .
        e(url('/admin/posts/new')) .
        '">Write a post</a></form><table class="grid plist"><tr>' .
        '<th>Title</th><th>Status</th><th>Date</th><th>Replies</th>' .
        '<th>Views</th></tr>';
    foreach ($r as $p) {
        $h .=
            '<tr><td><a href="' .
            e(url('/admin/posts/' . $p['id'])) .
            '"><b>' .
            e($p['title']) .
            '</b></a><br><span class="dim">' .
            e($p['cat'] ?? 'Uncategorized') .
            ($p['sticky'] ? ', sticky' : '') .
            '</span></td><td class="nw">' .
            ($p['status'] === 'draft'
                ? 'Draft'
                : ($p['published_at'] > now()
                    ? 'Scheduled'
                    : 'Published')) .
            '</td><td class="nw">' .
            e(day($p['published_at'])) .
            "</td><td>{$p['replies']}</td><td>{$p['views']}</td></tr>";
    }
    cp(
        'Posts',
        box(
            'Posts',
            $h .
                ($r ? '' : '<tr><td colspan="5">No posts here.</td></tr>') .
                '</table>' .
                ($pages > 1
                    ? '<div class="a2 foot"><span></span>' .
                        pager(
                            $pg,
                            $pages,
                            fn($n) => url('/admin/posts', [
                                'q' => $q,
                                'status' => $st,
                                'page' => $n,
                            ]),
                        ) .
                        '</div>'
                    : ''),
            '',
            true,
        ),
    );
}

/** The list of pages. */
function pages_page(): void {
    $h =
        '<table class="grid plist"><tr><th>Title</th><th>Status</th>' .
        '<th>Address</th><th>In menu</th><th>Views</th></tr>';
    $menu = array_column(nav_items(), 1);
    $r = rows("SELECT * FROM posts WHERE type='page' ORDER BY title");
    foreach ($r as $p) {
        $h .=
            '<tr><td><a href="' .
            e(url('/admin/pages/' . $p['id'])) .
            '"><b>' .
            e($p['title']) .
            '</b></a>' .
            ($p['template'] !== 'standard'
                ? '<br><span class="dim">' .
                    e(TEMPLATES[$p['template']] ?? '') .
                    '</span>'
                : '') .
            '</td><td class="nw">' .
            ($p['status'] === 'draft' ? 'Draft' : 'Published') .
            '</td><td><a href="' .
            e(post_url($p)) .
            '">/' .
            e($p['slug']) .
            '</a></td><td>' .
            (in_array('/' . $p['slug'], $menu, true) ? 'Yes' : 'No') .
            "</td><td>{$p['views']}</td></tr>";
    }
    cp(
        'Pages',
        box(
            'Pages',
            ($r ? "$h</table>" : '<div class="a1">No pages yet.</div>') .
                '<div class="a2 s dim">Pages stand on their own, ' .
                'outside the post list, calendar and feed. Use them ' .
                'for things like About, Projects or Contact.</div><div ' .
                'class="head act2"><a class="btn" href="' .
                e(url('/admin/pages/new')) .
                '">New page</a></div>',
            '',
            true,
        ),
    );
}

/** One editor for posts and pages. */
function post_edit(int $id, bool $save, string $type): void {
    $isPage = $type === 'page';
    $list = url($isPage ? '/admin/pages' : '/admin/posts');
    $root = $isPage ? '/' : '/post/';
    $p = $id
        ? row('SELECT * FROM posts WHERE id=? AND type=?', [$id, $type]) ??
            fail(404, "That $type does not exist.")
        : [
            'type' => $type,
            'title' => '',
            'slug' => '',
            'body' => '',
            'excerpt' => '',
            'category_id' => null,
            'status' => 'draft',
            'sticky' => 0,
            'comment_mode' => $isPage ? 'hidden' : 'default',
            'show_sig' => 1,
            'published_at' => '',
            'created_at' => '',
            'edited_at' => null,
            'template' => 'standard',
        ];
    $tags = $id
        ? implode(
            ', ',
            array_column(
                rows(
                    'SELECT name FROM post_tags WHERE post_id=? ORDER BY name',
                    [$id],
                ),
                'name',
            ),
        )
        : '';
    $date =
        $p['published_at'] !== $p['created_at'] || $p['status'] === 'published'
            ? fmt($p['published_at'], 'Y-m-d\TH:i')
            : '';
    $inMenu =
        $id && in_array("/{$p['slug']}", array_column(nav_items(), 1), true);
    $err = [];
    if ($save) {
        if (post('do') === 'delete' && $id) {
            q('DELETE FROM posts WHERE id=?', [$id]);
            save_nav(
                array_values(
                    array_filter(
                        nav_items(),
                        fn($i) => $i[1] !== $root . $p['slug'],
                    ),
                ),
            );
            flash($isPage ? 'Page deleted.' : 'Post deleted.');
            redirect($list);
        }
        $title = cut(post('title'), 200);
        $body = clean_html(post('body'));
        $pub = post('do') === 'publish';
        $wasLive =
            $id && $p['status'] === 'published' && $p['published_at'] <= now();
        if ($title === '') {
            $err[] = "Give the $type a title.";
        }
        $tpl =
            $isPage && isset(TEMPLATES[post('template')])
                ? post('template')
                : $p['template'];
        if ($body === '' && $pub && $tpl === 'standard') {
            $err[] = 'Write something before publishing.';
        }
        $d = [
            'title' => $title,
            'body' => $body,
            'excerpt' => cut(post('excerpt'), 500),
            'status' => $pub ? 'published' : 'draft',
            'comment_mode' => in_array(
                post('comment_mode'),
                ['default', 'open', 'closed', 'hidden'],
                true,
            )
                ? post('comment_mode')
                : 'default',
            'template' => $tpl,
        ];
        if ($isPage) {
            $d['published_at'] =
                $p['status'] === 'published'
                    ? $p['published_at']
                    : ($pub || !$id
                        ? now()
                        : $p['created_at']);
        } else {
            $tags = post('tags');
            $date = post('date');
            $cat = (int) post('category');
            if ($date !== '' && !to_utc($date)) {
                $err[] = 'That date is not valid.';
            }
            $at =
                to_utc($date) ??
                ($p['created_at'] && !$pub ? $p['created_at'] : now());
            // Keep the seconds when the date was not touched.
            if (
                $id &&
                $date !== '' &&
                $date === fmt($p['published_at'], 'Y-m-d\TH:i')
            ) {
                $at = $p['published_at'];
            }
            $d += [
                'category_id' =>
                    $cat && val('SELECT 1 FROM categories WHERE id=?', [$cat])
                        ? $cat
                        : null,
                'sticky' => (int) (post('sticky') === '1'),
                'show_sig' => (int) (post('show_sig') === '1'),
                'published_at' => $at,
            ];
        }
        if (!$err) {
            $d['slug'] = unique_slug('posts', post('slug') ?: $title, $id);
            $new = !$id;
            if ($id) {
                // versions from before 1.1
                if (
                    $p['body'] !== $body ||
                    $p['title'] !== $title ||
                    $p['excerpt'] !== $d['excerpt']
                ) {
                    add_revision(
                        $id,
                        $p,
                        '',
                        $p['edited_at'] ?? $p['created_at'],
                    );
                }
                if (
                    $wasLive &&
                    ($p['body'] !== $body || $p['title'] !== $title)
                ) {
                    $d['edited_at'] = now();
                }
                update('posts', $id, $d);
                moved($root . $p['slug'], $root . $d['slug'], $id, $wasLive);
            } else {
                $id = insert(
                    'posts',
                    $d + [
                        'type' => $type,
                        'user_id' => user()['id'],
                        'created_at' =>
                            $isPage || $date === ''
                                ? $d['published_at']
                                : now(),
                    ],
                );
            }
            if ($new) {
                q('DELETE FROM redirects WHERE path=?', [$root . $d['slug']]);
            }
            add_revision($id, $d);
            if ($isPage) {
                // A menu link that still carried the old title follows the new
                // one; a name you typed yourself stays.
                $lab = fn($t) => cut(trim(str_replace('|', '/', $t)), 40);
                save_nav(
                    array_map(
                        fn($i) => $i[1] === '/' . $d['slug'] &&
                        $i[0] === $lab($p['title']) &&
                        $lab($title) !== ''
                            ? [$lab($title), $i[1], $i[2]]
                            : $i,
                        nav_items(),
                    ),
                );
                $nav = nav_items();
                $has = in_array('/' . $d['slug'], array_column($nav, 1), true);
                if (post('in_menu') === '1' && $pub && !$has) {
                    $nav[] = [$lab($title), '/' . $d['slug'], false];
                    save_nav($nav);
                } elseif ($has && (post('in_menu') !== '1' || !$pub)) {
                    save_nav(
                        array_values(
                            array_filter(
                                $nav,
                                fn($i) => $i[1] !== '/' . $d['slug'],
                            ),
                        ),
                    );
                }
                flash($pub ? 'Page published.' : 'Draft saved.');
            } else {
                q('DELETE FROM post_tags WHERE post_id=?', [$id]);
                foreach (
                    array_slice(
                        array_filter(array_map('trim', explode(',', $tags))),
                        0,
                        15,
                    )
                    as $t
                ) {
                    q(
                        'INSERT IGNORE INTO post_tags (post_id, slug, ' .
                            'name) VALUES (?,?,?)',
                        [$id, cut(slugify($t), 60), cut($t, 40)],
                    );
                }
                flash(
                    !$pub
                        ? 'Draft saved.'
                        : ($at > now()
                            ? 'Scheduled for ' . when($at) . '.'
                            : 'Post published.'),
                );
            }
            if ($wasLive && $d['slug'] !== $p['slug']) {
                flash("The old address now forwards to $root{$d['slug']}.");
            }
            $_SESSION['saved_post'] = 1;
            redirect(url("/admin/{$type}s/$id"));
        }
        $p = $d + ['slug' => post('slug')] + $p;
        $inMenu = post('in_menu') === '1';
    }
    $clear = !empty($_SESSION['saved_post']);
    unset($_SESSION['saved_post']);
    $cats =
        ['' => 'Uncategorized'] +
        array_column(
            rows('SELECT id, name FROM categories ORDER BY position, name'),
            'name',
            'id',
        );
    $polls = array_column(
        rows('SELECT id, question FROM polls ORDER BY id DESC LIMIT 50'),
        'question',
        'id',
    );
    $isPub =
        $id &&
        val('SELECT status FROM posts WHERE id=?', [$id]) === 'published';
    $vers = $id
        ? (int) val('SELECT COUNT(*) FROM revisions WHERE post_id=?', [$id])
        : 0;
    $draftB =
        '<button class="btn" name="do" value="draft">' .
        ($isPub ? 'Unpublish to draft' : 'Save draft') .
        '</button>';
    $pubB =
        '<button class="btn go" name="do" value="publish">' .
        ($isPub ? "Update $type" : 'Publish') .
        '</button>';
    $buttons =
        '<div class="head act2">' .
        ($isPub ? $pubB . $draftB : $draftB . $pubB) .
        ($id
            ? '<a class="btn" target="_blank" href="' .
                e(
                    url(
                        $root . val('SELECT slug FROM posts WHERE id=?', [$id]),
                    ),
                ) .
                '">View</a><a class="btn" href="' .
                e(url("/admin/{$type}s/$id/history")) .
                '">History' .
                ($vers ? " ($vers)" : '') .
                '</a><span class="sp"></span>' .
                del_btn("this $type, its versions and its comments")
            : '') .
        '</div>';
    $fwd = $id
        ? array_column(
            rows(
                'SELECT path FROM redirects WHERE post_id=? ORDER BY id DESC',
                [$id],
            ),
            'path',
        )
        : [];
    $name = $id ? "Edit $type" : ($isPage ? 'New page' : 'Write a post');
    $h =
        '<form class="box" id="pf" method="post" data-key="' .
        $type .
        '-' .
        ($id ?: 'new') .
        '" data-tpl="' .
        e($p['template']) .
        '"' .
        ($clear ? ' data-clear' : '') .
        '><div class="cat"><h2>' .
        $name .
        '</h2></div>' .
        csrf_field() .
        '<div class="a2 edt"><label for="f_title"><b>Title</b></label>' .
        text_in('title', $p['title'], 'maxlength="200" required') .
        ($isPage
            ? '<label for="f_template"><b>Template</b></label>' .
                select_in('template', $p['template'], TEMPLATES) .
                '<p class="s dim" id="tplh"></p>'
            : '') .
        '<label for="body"><b>' .
        ucfirst($type) .
        '</b></label><textarea id="body" name="body" rows="22">' .
        e($p['body']) .
        '</textarea></div>' .
        $buttons .
        ($isPage
            ? field(
                'in_menu',
                'Show in the menu bar',
                bool_in('in_menu', $inMenu),
                'Added at the end once the page is published. Rename ' .
                    'or reorder it under Menu bar.',
            )
            : field(
                    'category',
                    'Category',
                    select_in('category', (string) $p['category_id'], $cats),
                ) .
                field(
                    'tags',
                    'Tags',
                    text_in('tags', $tags, 'maxlength="500"'),
                    'Separate with commas.',
                )) .
        field(
            'comment_mode',
            'Comments',
            select_in('comment_mode', $p['comment_mode'], [
                'default' => 'Use the site setting',
                'open' => 'Open, never close by age',
                'closed' => 'Closed, keep existing ones visible',
                'hidden' => 'Off, hide them completely',
            ]),
            on('comments_on')
                ? ''
                : 'New comments are turned off for the whole site right now.',
        ) .
        ($isPage
            ? ''
            : field(
                    'date',
                    'Publish date',
                    text_in('date', $date, 'type="datetime-local"'),
                    'Leave blank for right now. A future date ' .
                        'schedules the post. Time zone: ' .
                        setting('timezone'),
                ) .
                field(
                    'sticky',
                    'Sticky',
                    bool_in('sticky', (bool) $p['sticky']),
                    'Keeps the post at the top of the front page and list.',
                ) .
                field(
                    'show_sig',
                    'Show my signature',
                    bool_in('show_sig', (bool) $p['show_sig']),
                )) .
        field(
            'slug',
            'Address',
            '<div class="slugr"><span class="s dim">' .
                e($root) .
                '</span>' .
                text_in('slug', $p['slug'], 'maxlength="80"') .
                '</div>' .
                ($fwd
                    ? '<p class="s dim">Also forwards here: ' .
                        e(implode(', ', $fwd)) .
                        '</p>'
                    : ''),
            'The last part of the link. Made from the title if blank. ' .
                'If you change it, the old address forwards to the new one.',
        ) .
        field(
            'excerpt',
            'Summary',
            area_in('excerpt', $p['excerpt'], 2),
            'For previews and search engines. Made from the text if blank.',
        ) .
        '</form>';
    $data = [
        'langs' => LANGS,
        'polls' => $polls,
        'tags' => array_map(
            fn($t) => [
                'tag' => $t['tag'],
                'label' => $t['label'],
                'opt' => (int) $t['takes_option'],
            ],
            custom_tags(),
        ),
        'media' => array_map(
            fn($m) => [
                url('/uploads/' . $m['file']),
                $m['original'],
                (int) $m['width'],
                (int) $m['height'],
            ],
            rows('SELECT * FROM media ORDER BY id DESC LIMIT 40'),
        ),
    ];
    $saved = $id
        ? (string) val('SELECT template FROM posts WHERE id=?', [$id])
        : '';
    cp(
        $name,
        errors($err) .
            ($saved === 'downloads' ? entries_box($id) : '') .
            $h .
            '<script type="application/json" id="edata">' .
            json_encode(
                $data,
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE,
            ) .
            '</script>',
        [
            'js' => ['admin.js', 'editor.js'],
            'hl' => true,
            'crumb' => [
                ['Control panel', url('/admin')],
                [$isPage ? 'Pages' : 'Posts', $list],
            ],
        ],
    );
}

/* ---- Images ---- */
/**
 * Checks an uploaded image, cleans it and saves it. Returns its address and
 * size, or what went wrong.
 */
function store_media(?array $f): array|string {
    $r = check_image($f, 10 << 20);
    if (is_string($r)) {
        return $r;
    }
    $n = date('Ym') . '-' . bin2hex(random_bytes(8)) . ".$r[1]";
    if (!move_uploaded_file($r[0], UPLOADS . "/$n")) {
        return 'The image could not be saved. Check that public/uploads is ' .
            'writable.';
    }
    @chmod(UPLOADS . "/$n", 0644);
    insert('media', [
        'file' => $n,
        'original' => cut(mb_scrub(basename($f['name'])), 190),
        'mime' => $r[2],
        'size' => filesize(UPLOADS . "/$n"),
        'width' => $r[3],
        'height' => $r[4],
        'created_at' => now(),
    ]);
    return ['url' => url("/uploads/$n"), 'width' => $r[3], 'height' => $r[4]];
}

/** An image dropped, pasted or picked in the editor. */
function editor_upload(): never {
    $r = store_media($_FILES['image'] ?? null);
    if (is_string($r)) {
        fail(422, $r);
    }
    json_out($r);
}

/**
 * File name => the number of posts and pages that show it. Reads the posts
 * once, not once per image.
 */
function image_uses(): array {
    $n = [];
    $r = q("SELECT body FROM posts WHERE body LIKE '%/uploads/%'");
    while (($b = $r->fetchColumn()) !== false) {
        preg_match_all('~/uploads/([\w-]+\.\w+)~', $b, $m);
        foreach (array_unique($m[1]) as $f) {
            $n[$f] = ($n[$f] ?? 0) + 1;
        }
    }
    return $n;
}

/** The image library. */
function media_page(bool $w): void {
    if ($w) {
        if (
            post('do') === 'delete' &&
            ($m = row('SELECT * FROM media WHERE id=?', [(int) post('id')]))
        ) {
            @unlink(UPLOADS . '/' . basename($m['file']));
            q('DELETE FROM media WHERE id=?', [$m['id']]);
            flash('Image deleted.');
        } elseif (post('do') === 'clean') {
            clean_old_images();
        } else {
            $r = store_media($_FILES['image'] ?? null);
            flash(
                is_string($r) ? $r : 'Image uploaded.',
                is_string($r) ? 'warn' : 'ok',
            );
        }
        redirect(url('/admin/media'));
    }
    $t = (int) val('SELECT COUNT(*) FROM media');
    $pages = max(1, (int) ceil($t / 24));
    $pg = max(1, min($pages, (int) get('page')));
    $h = '';
    $uses = image_uses();
    foreach (
        rows(
            'SELECT * FROM media ORDER BY id DESC LIMIT 24 OFFSET ' .
                ($pg - 1) * 24,
        )
        as $m
    ) {
        $u = url('/uploads/' . $m['file']);
        $used = $uses[$m['file']] ?? 0;
        $h .=
            '<div class="a1 med"><a href="' .
            e($u) .
            '"><img src="' .
            e($u) .
            '" alt="" loading="lazy"></a><small><b>' .
            e($m['original']) .
            "</b><br>{$m['width']} x {$m['height']}, " .
            round($m['size'] / 1024) .
            " KB<br>Used in $used post" .
            ($used === 1 ? '' : 's') .
            '</small><form method="post">' .
            csrf_field() .
            '<input type="hidden" name="id" value="' .
            $m['id'] .
            '"><button type="button" class="btn" data-copy="' .
            e($u) .
            '">Copy address</button> ' .
            del_btn(
                $used
                    ? "this image, which is used in $used post" .
                        ($used === 1 ? '' : 's')
                    : 'this image',
            ) .
            '</form></div>';
    }
    $old = on('old_images')
        ? '<form class="box" method="post"><div class="cat"><h2>Older ' .
            'images</h2></div>' .
            csrf_field() .
            '<input type="hidden" name="do" value="clean"><div ' .
            'class="a1"><p>Images you uploaded before version 1.8 may ' .
            'still hold hidden details, such as where a photo was ' .
            'taken. This takes them out of your images, banner and ' .
            'avatar. The pictures stay the same.</p><button ' .
            'class="btn">Clean older images</button></div></form>'
        : '';
    cp(
        'Images',
        $old .
            form(
                'Upload an image',
                field(
                    'image',
                    'Image file',
                    '<input id="f_image" type="file" name="image" ' .
                        'accept="image/jpeg,image/png,image/gif,image/' .
                        'webp" required>',
                    'JPG, PNG, GIF or WebP. Hidden details, such as ' .
                        'where a photo was taken, are removed. You can ' .
                        'also paste or drop images straight into the post ' .
                        'editor.',
                ),
                'Upload',
                '',
                true,
            ) .
            box(
                'Images',
                $h
                    ? "<div class=\"medg\">$h</div>" .
                        ($pages > 1
                            ? '<div class="a2 foot"><span></span>' .
                                pager(
                                    $pg,
                                    $pages,
                                    fn($n) => url('/admin/media', [
                                        'page' => $n,
                                    ]),
                                ) .
                                '</div>'
                            : '')
                    : '<div class="a1">No images yet.</div>',
                '',
                true,
            ),
    );
}

/* ---- Categories ---- */
/**
 * All categories in one table. Changing an address leaves a redirect behind.
 */
function categories_page(bool $w): void {
    if ($w) {
        foreach ((array) ($_POST['c'] ?? []) as $id => $c) {
            if (!is_array($c)) {
                continue;
            }
            $id = (int) $id;
            $name = cut(trim((string) ($c['name'] ?? '')), 60);
            if ($id && !empty($c['del'])) {
                q('DELETE FROM categories WHERE id=?', [$id]);
                continue;
            }
            if ($name === '') {
                continue;
            }
            $oldSlug = $id
                ? (string) val('SELECT slug FROM categories WHERE id=?', [$id])
                : '';
            $d = [
                'name' => $name,
                'slug' => unique_slug(
                    'categories',
                    trim((string) ($c['slug'] ?? '')) ?: $name,
                    $id,
                ),
                'description' => cut(
                    trim((string) ($c['description'] ?? '')),
                    255,
                ),
                'position' => max(0, min(9999, (int) ($c['position'] ?? 1))),
            ];
            $id ? update('categories', $id, $d) : insert('categories', $d);
            if ($oldSlug !== '') {
                moved("/category/$oldSlug", '/category/' . $d['slug']);
            } else {
                q('DELETE FROM redirects WHERE path=?', [
                    '/category/' . $d['slug'],
                ]);
            }
        }
        flash('Categories saved.');
        redirect(url('/admin/categories'));
    }
    $h =
        '<table class="grid cats"><tr><th>Order</th><th>Name</th>' .
        '<th>Address</th><th>Description</th><th>Posts</th>' .
        '<th>Delete</th></tr>';
    $line = function ($c) {
        $n = 'c[' . $c['id'] . ']';
        $i = fn($k, $x) => '<input name="' .
            $n .
            "[$k]\" aria-label=\"" .
            ucfirst($k) .
            '" value="' .
            e($c[$k]) .
            "\" $x>";
        return '<tr><td>' .
            $i('position', 'class="num" type="number" min="0"') .
            '</td><td>' .
            $i(
                'name',
                'maxlength="60"' .
                    ($c['id'] ? '' : ' placeholder="New category"'),
            ) .
            '</td><td data-l="Address">' .
            $i('slug', 'maxlength="80" placeholder="automatic"') .
            '</td><td data-l="Description">' .
            $i('description', 'maxlength="255"') .
            '</td><td data-l="Posts:">' .
            $c['n'] .
            '</td><td data-l="Delete">' .
            ($c['id']
                ? '<input type="checkbox" aria-label="Delete ' .
                    e($c['name']) .
                    '" name="' .
                    $n .
                    '[del]" value="1">'
                : '') .
            '</td></tr>';
    };
    $r = rows(
        'SELECT c.*, (SELECT COUNT(*) FROM posts WHERE ' .
            'category_id=c.id) n FROM categories c ORDER BY position, name',
    );
    foreach ($r as $c) {
        $h .= $line($c);
    }
    $h .= $line([
        'id' => 0,
        'name' => '',
        'slug' => '',
        'description' => '',
        'position' => count($r) + 1,
        'n' => '',
    ]);
    cp(
        'Categories',
        form(
            'Categories',
            "<div class=\"scroll\">$h</table></div>" .
                '<div class="a2 s dim">Fill in the last row to add ' .
                'one. Posts in a deleted category become ' .
                'uncategorized.</div>',
        ),
    );
}

/* ---- Menu bar ---- */
/** The menu bar: its look and its links. */
function menu_page(bool $w): void {
    $items = nav_items();
    $err = [];
    if ($w) {
        if (post('do') === 'reset') {
            save_setting('nav_menu', setting_defaults()['nav_menu']);
            flash('The menu bar is back to the original links.');
            redirect(url('/admin/menu'));
        }
        $items = [];
        foreach ((array) ($_POST['m'] ?? []) as $m) {
            if (!is_array($m) || !empty($m['del'])) {
                continue;
            }
            $f = fn($k) => is_string($m[$k] ?? null)
                ? trim(preg_replace('/[\r\n]+/', ' ', $m[$k]))
                : '';
            $label = cut(str_replace('|', '/', $f('label')), 40);
            $link = str_replace([' ', '|'], ['%20', '%7C'], $f('link'));
            if ($label === '' && $link === '') {
                continue;
            }
            // "example.com" typed without https://
            if (preg_match('~^[a-z0-9-]+(\.[a-z0-9-]+)+(/|$)~i', $link)) {
                $link = "https://$link";
            }
            if ($label === '') {
                $err[] = "Give the link to $link a name.";
            } elseif ($link === '') {
                $err[] = "Add a link for \"$label\".";
            } elseif (
                !preg_match(
                    '~^(/(?![/\\\\])|#[a-z]|https?://[^/]|mailto:.)~i',
                    $link,
                )
            ) {
                $err[] =
                    "The link for \"$label\" should start with /, # " .
                    'or https://.';
            }
            $items[] = [$label, $link, !empty($m['new']), (int) $f('pos')];
        }
        usort($items, fn($a, $b) => $a[3] <=> $b[3]);
        if (!$items) {
            $err[] = 'Keep at least one link.';
        }
        if (!$err) {
            save_setting(
                'nav_menu',
                implode(
                    "\n",
                    array_map(
                        fn($i) => "$i[0] | $i[1]" . ($i[2] ? ' | new' : ''),
                        $items,
                    ),
                ),
            );
            flash('Menu bar saved.');
            redirect(url('/admin/menu'));
        }
    }
    $boxes = [];
    $shown = on('show_online') ? ['online'] : [];
    foreach (rows('SELECT * FROM widgets ORDER BY position, id') as $x) {
        $boxes[widget_anchor($x)] = widget_name($x);
        if ($x['enabled']) {
            $shown[] = widget_anchor($x);
        }
    }
    $goto =
        ['/' => 'Front page', '/posts' => 'All posts'] +
        (on('feed_on') ? ['/feed.xml' => 'RSS feed'] : []);
    foreach (
        rows('SELECT name, slug FROM categories ORDER BY position, name')
        as $c
    ) {
        $goto['/category/' . $c['slug']] = 'Category: ' . $c['name'];
    }
    foreach ($boxes + ['online' => "What's going on?"] as $k => $l) {
        if (in_array($k, $shown, true)) {
            $goto["#$k"] = "Box: $l";
        }
    }
    foreach (
        rows(
            'SELECT title, slug FROM posts p WHERE ' .
                live('p', 'page') .
                ' ORDER BY title',
        )
        as $x
    ) {
        $goto['/' . $x['slug']] = 'Page: ' . $x['title'];
    }
    foreach (
        rows(
            'SELECT title, slug FROM posts p WHERE ' .
                live('p') .
                ' ORDER BY published_at DESC LIMIT 30',
        )
        as $x
    ) {
        $goto['/post/' . $x['slug']] = 'Post: ' . $x['title'];
    }
    $line = function (int $i, array $m) use ($shown, $boxes) {
        $n = "m[$i]";
        $who = $m[0] !== '' ? e($m[0]) : 'new link';
        $lost =
            $m[1] !== '' &&
            $m[1][0] === '#' &&
            isset(($boxes + ['online' => 1])[substr($m[1], 1)]) &&
            !in_array(substr($m[1], 1), $shown, true);
        return '<div class="a1 mrow">' .
            '<input class="num" type="number" min="0" name="' .
            $n .
            '[pos]" value="' .
            ($i + 1) .
            '" aria-label="Order of ' .
            $who .
            '"><span class="mv"><button type="button" class="btn" ' .
            'data-mv="-1" aria-label="Move ' .
            $who .
            ' up">&#9650;</button><button type="button" class="btn" ' .
            'data-mv="1" aria-label="Move ' .
            $who .
            ' down">&#9660;</button></span>' .
            '<label>Name<input name="' .
            $n .
            '[label]" maxlength="40" value="' .
            e($m[0]) .
            '"' .
            ($m[0] === '' ? ' placeholder="New link"' : '') .
            '></label><label>Link<input name="' .
            $n .
            '[link]" maxlength="300" list="goto" autocapitalize="off" value="' .
            e($m[1]) .
            '" placeholder="/posts or https://..."></label>' .
            '<span class="mc"><label class="yn"><input type="checkbox" name="' .
            $n .
            '[new]" value="1"' .
            ($m[2] ? ' checked' : '') .
            '> New tab</label><label class="yn"><input type="checkbox" name="' .
            $n .
            '[del]" value="1"> Delete</label></span>' .
            ($lost
                ? '<p class="s err">That sidebar box is hidden, so this ' .
                    'link goes nowhere. Turn it on under Sidebar.</p>'
                : '') .
            '</div>';
    };
    $h = '';
    foreach ($items as $i => $m) {
        $h .= $line($i, $m);
    }
    $h .= $line(count($items), ['', '', false]);
    $list = '<datalist id="goto">';
    foreach ($goto as $k => $l) {
        $list .= '<option value="' . e($k) . '">' . e($l) . '</option>';
    }
    [$look, $lf] = setting_groups()['menu'];
    cp(
        'Menu bar',
        errors($err) .
            str_replace(
                'method="post"',
                'method="post" action="' . e(url('/admin/settings/menu')) . '"',
                form($look, setting_fields($lf), 'Save look'),
            ) .
            form(
                'Menu bar links',
                '<div class="' .
                    menu_class() .
                    '" id="navpv" aria-hidden="true"><div class="ml">' .
                    '</div></div><div class="a2 s">This is how your ' .
                    'menu will look. It changes as you type. Pick a ' .
                    'page from the Link list, or enter any address. ' .
                    'Links starting with # jump to a box on the ' .
                    'page.</div><div class="rows" id="menued">' .
                    $h .
                    '</div>' .
                    $list .
                    '</datalist>',
                'Save menu',
                '<button type="button" class="btn" data-addlink>Add ' .
                    'link</button><span class="sp"></span><button ' .
                    'class="btn" name="do" value="reset" ' .
                    'data-sure="Replace your menu with the original ' .
                    'links?">Reset to original</button>',
            ),
    );
}

/* ---- Comments ---- */
/**
 * The lists of comments. Approve, hold, mark as spam or delete several at once,
 * which also teaches the spam filter.
 */
function comments_page(bool $w): void {
    $tabs = [
        'pending' => 'Waiting',
        'approved' => 'Approved',
        'spam' => 'Spam',
    ];
    $st = isset($tabs[get('status')])
        ? get('status')
        : (val("SELECT 1 FROM comments WHERE status='pending' LIMIT 1")
            ? 'pending'
            : 'approved');
    if ($w) {
        $ids = array_map('intval', post_list('id'));
        $do = post('do');
        if (!$ids) {
            flash('Tick at least one comment first.', 'warn');
        } else {
            $in = implode(',', $ids);
            if ($do === 'delete') {
                q("DELETE FROM comments WHERE id IN ($in)");
            } elseif (isset($tabs[$do])) {
                q("UPDATE comments SET status=? WHERE id IN ($in)", [$do]);
            }
            if (isset($tabs[$do])) {
                spam_decide($ids, $do);
            }
            if ($do === 'approved') {
                comments_approved($ids);
            }
            flash(
                count($ids) .
                    ' comment' .
                    (count($ids) === 1 ? '' : 's') .
                    ' updated.',
            );
        }
        redirect(url('/admin/comments', ['status' => $st]));
    }
    $n = array_column(
        rows('SELECT status, COUNT(*) n FROM comments GROUP BY status'),
        'n',
        'status',
    );
    $pages = max(1, (int) ceil(($n[$st] ?? 0) / 25));
    $pg = max(1, min($pages, (int) get('page')));
    $h = '<div class="tabs">';
    foreach ($tabs as $k => $l) {
        $h .=
            '<a href="' .
            e(url('/admin/comments', ['status' => $k])) .
            '"' .
            ($k === $st ? ' aria-current="page"' : '') .
            ">$l (" .
            ($n[$k] ?? 0) .
            ')</a>';
    }
    $h .= '</div>';
    $r = rows(
        'SELECT c.*, p.title, p.slug, p.type, s.learned FROM comments ' .
            'c JOIN posts p ON p.id=c.post_id LEFT JOIN spam_seen s ON ' .
            's.comment_id=c.id WHERE c.status=? ORDER BY c.id DESC LIMIT ' .
            '25 OFFSET ' .
            ($pg - 1) * 25,
        [$st],
    );
    foreach ($r as $c) {
        $h .=
            '<div class="a1 crow"><input type="checkbox" name="id[]" value="' .
            $c['id'] .
            '" aria-label="Select comment by ' .
            e($c['author']) .
            '"><div><small><b>' .
            e($c['author']) .
            '</b> ' .
            e($c['email']) .
            ' <span class="dim">' .
            e($c['ip']) .
            '</span><br>on <a href="' .
            e(post_url($c)) .
            ($st === 'approved' ? '#c' . $c['id'] : '') .
            '">' .
            e($c['title']) .
            '</a>, ' .
            e(when($c['created_at'])) .
            ' - <a href="' .
            e(url('/admin/comments/' . $c['id'])) .
            '">Edit</a>' .
            (($n1 = trim(
                spam_note($c) .
                    ($st === 'spam' && $c['learned'] === 'spam'
                        ? ' (confirmed)'
                        : ''),
            )) !== '' &&
            ($st !== 'approved' || $c['score'] > 0)
                ? '<br><span class="dim">' . e($n1) . '</span>'
                : '') .
            '</small>' .
            render_comment($c['body']) .
            '</div></div>';
    }
    if (!$r) {
        $h .= '<div class="a1">Nothing here.</div>';
    } else {
        $h .=
            '<div class="head act2"><label class="s"><input ' .
            'type="checkbox" data-all> Select all</label>';
        foreach (
            [
                'approved' => 'Approve',
                'pending' => 'Hold',
                'spam' => $st === 'spam' ? 'Confirm as spam' : 'Spam',
            ]
            as $k => $l
        ) {
            if ($k !== $st || $k === 'spam') {
                $h .=
                    "<button class=\"btn\" name=\"do\" value=\"$k\">" .
                    "$l</button>";
            }
        }
        $h .=
            '<span class="sp"></span>' .
            del_btn('the selected comments') .
            '</div>';
    }
    cp(
        'Comments',
        '<form class="box" method="post" action="' .
            e(url('/admin/comments', ['status' => $st])) .
            '"><div class="cat"><h2>Comments</h2></div>' .
            csrf_field() .
            $h .
            ($pages > 1
                ? '<div class="a2 foot"><span></span>' .
                    pager(
                        $pg,
                        $pages,
                        fn($n) => url('/admin/comments', [
                            'status' => $st,
                            'page' => $n,
                        ]),
                    ) .
                    '</div>'
                : '') .
            '</form>',
    );
}

/**
 * One comment. An edited one no longer teaches the spam filter, because the
 * words are not the reader's any more.
 */
function comment_edit(int $id, bool $w): void {
    $c =
        row(
            'SELECT c.*, p.title, p.slug, p.type FROM comments c JOIN ' .
                'posts p ON p.id=c.post_id WHERE c.id=?',
            [$id],
        ) ?? fail(404, 'That comment does not exist.');
    $err = [];
    if ($w) {
        if (post('do') === 'delete') {
            q('DELETE FROM comments WHERE id=?', [$id]);
            flash('Comment deleted.');
            redirect(url('/admin/comments'));
        }
        if (post('author') === '' || post('body') === '') {
            $err[] = 'The name and message cannot be blank.';
        } else {
            $to = in_array(
                post('status'),
                ['pending', 'approved', 'spam'],
                true,
            )
                ? post('status')
                : $c['status'];
            $same =
                $c['body'] === cut(post('body'), 60000) &&
                $c['author'] === cut(post('author'), 40);
            // the filter learns what the reader wrote, not what you made of it
            if ($same) {
                spam_decide([$id], $to);
            } else {
                spam_teach($c, '');
            }
            update('comments', $id, [
                'author' => cut(post('author'), 40),
                'email' => cut(post('email'), 190),
                'body' => cut(post('body'), 60000),
                'status' => $to,
            ]);
            comments_approved([$id]);
            flash('Comment saved.');
            redirect(url('/admin/comments'));
        }
    }
    cp(
        'Edit comment',
        errors($err) .
            form(
                'Comment on ' . $c['title'],
                field(
                    'author',
                    'Name',
                    text_in('author', $c['author'], 'maxlength="40"'),
                ) .
                    field(
                        'email',
                        'Email',
                        text_in('email', $c['email'], 'type="email"'),
                    ) .
                    field(
                        'status',
                        'Status',
                        select_in('status', $c['status'], [
                            'approved' => 'Approved',
                            'pending' => 'Waiting for approval',
                            'spam' => 'Spam',
                        ]),
                    ) .
                    field(
                        'body',
                        'Message',
                        area_in('body', $c['body'], 8),
                        'BB codes work here.',
                    ) .
                    field(
                        'ip',
                        'Sent from',
                        '<span id="f_ip">' .
                            e($c['ip'] ?: 'unknown') .
                            ', ' .
                            e(when($c['created_at'])) .
                            '</span>',
                    ) .
                    ($c['score'] === null
                        ? ''
                        : field(
                            'why',
                            'Spam filter',
                            '<span id="f_why">' . e(spam_note($c)) . '</span>',
                            'Saving this comment as Approved or Spam ' .
                                'teaches the filter.',
                        )),
                'Save',
                '<span class="sp"></span>' . del_btn('this comment'),
            ),
    );
}

/* ---- Polls ---- */
/** The list of polls. */
function polls_page(): void {
    $h =
        '<table class="grid polls"><tr><th>Question</th><th>Votes</th>' .
        '<th>Shown</th><th>Closes</th><th>Code</th></tr>';
    $r = rows(
        'SELECT p.*, (SELECT COUNT(*) FROM poll_votes v WHERE ' .
            'v.poll_id=p.id) voters FROM polls p ORDER BY id DESC',
    );
    foreach ($r as $p) {
        $h .=
            '<tr><td><a href="' .
            e(url('/admin/polls/' . $p['id'])) .
            '"><b>' .
            e($p['question']) .
            "</b></a></td><td>{$p['voters']}</td><td>" .
            ($p['in_sidebar'] ? 'Sidebar' : 'Posts only') .
            '</td><td>' .
            ($p['closes_at'] ? e(day($p['closes_at'])) : 'Never') .
            "</td><td class=\"nw\"><code>[poll={$p['id']}]</code></td></tr>";
    }
    cp(
        'Polls',
        box(
            'Polls',
            $h .
                ($r ? '' : '<tr><td colspan="5">No polls yet.</td></tr>') .
                '</table><div class="a2 s dim">Put a poll\'s code in ' .
                'any post to show it there.</div><div class="head ' .
                'act2"><a class="btn" href="' .
                e(url('/admin/polls/new')) .
                '">New poll</a></div>',
            '',
            true,
        ),
    );
}

/** One poll and its options. Only one poll at a time can be in the sidebar. */
function poll_edit(int $id, bool $w): void {
    $p = $id
        ? get_poll($id) ?? fail(404, 'That poll does not exist.')
        : [
            'question' => '',
            'multiple' => 0,
            'in_sidebar' => 1,
            'closes_at' => null,
            'options' => [],
        ];
    $err = [];
    if ($w) {
        if (post('do') === 'delete' && $id) {
            q('DELETE FROM polls WHERE id=?', [$id]);
            flash('Poll deleted.');
            redirect(url('/admin/polls'));
        }
        if (post('do') === 'reset' && $id) {
            q('UPDATE poll_options SET votes=0 WHERE poll_id=?', [$id]);
            q('DELETE FROM poll_votes WHERE poll_id=?', [$id]);
            flash(
                'Votes reset. Browsers that already voted still remember it.',
            );
            redirect(url("/admin/polls/$id"));
        }
        $lab = array_map(fn($s) => cut(trim($s), 120), post_list('opt'));
        $filled = array_filter($lab, fn($s) => $s !== '');
        if (post('question') === '') {
            $err[] = 'Write a question.';
        }
        if (count($filled) < 2) {
            $err[] = 'Add at least two options.';
        }
        if (post('closes') !== '' && !to_utc(post('closes'))) {
            $err[] = 'That closing date is not valid.';
        }
        $d = [
            'question' => cut(post('question'), 200),
            'multiple' => (int) (post('multiple') === '1'),
            'in_sidebar' => (int) (post('in_sidebar') === '1'),
            'closes_at' => to_utc(post('closes')),
        ];
        if (!$err) {
            db()->beginTransaction();
            if ($d['in_sidebar']) {
                q('UPDATE polls SET in_sidebar=0');
            }
            if ($id) {
                update('polls', $id, $d);
            } else {
                $id = insert('polls', $d + ['created_at' => now()]);
            }
            $old = array_map('intval', array_column($p['options'], 'id'));
            $pos = 0;
            foreach ($lab as $k => $l) {
                // keys are "o12" for existing options, plain numbers for new
                // ones
                $oid = str_starts_with((string) $k, 'o')
                    ? (int) substr((string) $k, 1)
                    : 0;
                if ($oid && !in_array($oid, $old, true)) {
                    continue;
                }
                if ($oid && $l === '') {
                    q('DELETE FROM poll_options WHERE id=?', [$oid]);
                } elseif ($oid) {
                    update('poll_options', $oid, [
                        'label' => $l,
                        'position' => $pos++,
                    ]);
                } elseif ($l !== '') {
                    insert('poll_options', [
                        'poll_id' => $id,
                        'label' => $l,
                        'position' => $pos++,
                    ]);
                }
            }
            db()->commit();
            flash('Poll saved.');
            redirect(url('/admin/polls'));
        }
        $p = $d + $p;
    }
    $o = '<div id="f_opts" class="opts">';
    foreach ($p['options'] as $x) {
        $o .=
            '<div><input name="opt[o' .
            $x['id'] .
            ']" maxlength="120" aria-label="Option" value="' .
            e($x['label']) .
            "\"> <small>{$x['votes']} votes</small></div>";
    }
    for ($i = 0; $i < ($id ? 2 : 4); $i++) {
        $o .=
            '<div><input name="opt[]" maxlength="120" aria-label="New ' .
            'option" placeholder="New option"></div>';
    }
    cp(
        $id ? 'Edit poll' : 'New poll',
        errors($err) .
            form(
                $id ? 'Edit poll' : 'New poll',
                field(
                    'question',
                    'Question',
                    text_in(
                        'question',
                        $p['question'],
                        'maxlength="200" required',
                    ),
                ) .
                    field(
                        'opts',
                        'Options',
                        $o .
                            '</div><button type="button" class="btn" ' .
                            'data-addopt>Add option</button>',
                        $id
                            ? 'Clear an option to remove it along with ' .
                                'its votes.'
                            : '',
                    ) .
                    field(
                        'multiple',
                        'Allow several answers',
                        bool_in('multiple', (bool) $p['multiple']),
                    ) .
                    field(
                        'in_sidebar',
                        'Show in the sidebar',
                        bool_in('in_sidebar', (bool) $p['in_sidebar']),
                        'Replaces the poll that is there now.',
                    ) .
                    field(
                        'closes',
                        'Closes',
                        text_in(
                            'closes',
                            fmt($p['closes_at'], 'Y-m-d\TH:i'),
                            'type="datetime-local"',
                        ),
                        'Leave blank to keep it open.',
                    ),
                'Save poll',
                $id
                    ? '<span class="sp"></span><button class="btn" ' .
                        'name="do" value="reset" data-sure="Set every ' .
                        'option back to zero votes?">Reset votes</button>' .
                        del_btn('this poll')
                    : '',
            ),
        [
            'crumb' => [
                ['Control panel', url('/admin')],
                ['Polls', url('/admin/polls')],
            ],
        ],
    );
}

/* ---- BB codes ---- */
/** The list of your own BB codes. */
function tags_page(): void {
    $h =
        '<table class="grid"><tr><th>Code</th><th>Name</th><th>In ' .
        'comments</th></tr>';
    foreach (custom_tags() as $t) {
        $h .=
            '<tr><td><a href="' .
            e(url('/admin/bbcodes/' . $t['id'])) .
            '"><code>[' .
            e($t['tag']) .
            ($t['takes_option'] ? '=...' : '') .
            ']</code></a></td><td>' .
            e($t['label']) .
            '</td><td>' .
            ($t['in_comments'] ? 'Yes' : 'No') .
            '</td></tr>';
    }
    cp(
        'BB codes',
        box(
            'Your BB codes',
            $h .
                '</table><div class="a2 s dim">These work in posts, ' .
                'and in comments where allowed. Built in for everyone: ' .
                'b, i, u, s, url, quote, code=language. Built in for ' .
                'posts: poll=number.</div><div class="head act2"><a ' .
                'class="btn" href="' .
                e(url('/admin/bbcodes/new')) .
                '">New BB code</a></div>',
            '',
            true,
        ),
    );
}

/** One BB code: its name, its HTML and where it works. */
function tag_edit(int $id, bool $w): void {
    $t = $id
        ? row('SELECT * FROM custom_tags WHERE id=?', [$id]) ??
            fail(404, 'That BB code does not exist.')
        : [
            'tag' => '',
            'label' => '',
            'html' => '<div class="note">{param}</div>',
            'takes_option' => 0,
            'is_block' => 0,
            'in_comments' => 0,
        ];
    $err = [];
    if ($w) {
        if (post('do') === 'delete' && $id) {
            q('DELETE FROM custom_tags WHERE id=?', [$id]);
            flash('BB code deleted.');
            redirect(url('/admin/bbcodes'));
        }
        $d = [
            'tag' => strtolower(post('tag')),
            'label' => cut(post('label'), 60),
            'html' => post('html'),
            'takes_option' => (int) (post('takes_option') === '1'),
            'is_block' => (int) (post('is_block') === '1'),
            'in_comments' => (int) (post('in_comments') === '1'),
        ];
        if (!preg_match('/^[a-z][a-z0-9]{0,19}$/', $d['tag'])) {
            $err[] = 'The code can use letters and numbers only, up to 20.';
        } elseif (
            in_array(
                $d['tag'],
                ['b', 'i', 'u', 's', 'url', 'quote', 'code', 'poll'],
                true,
            )
        ) {
            $err[] = 'That code is built in. Pick another.';
        } elseif (
            val('SELECT 1 FROM custom_tags WHERE tag=? AND id<>?', [
                $d['tag'],
                $id,
            ])
        ) {
            $err[] = 'You already have a BB code with that name.';
        }
        if (
            !str_contains($d['html'], '{param}') &&
            !str_contains($d['html'], '{text}')
        ) {
            $err[] =
                'The HTML needs {param} or {text} somewhere, or the ' .
                'content will vanish.';
        }
        if (!$err) {
            $d['label'] = $d['label'] ?: $d['tag'];
            $id ? update('custom_tags', $id, $d) : insert('custom_tags', $d);
            flash('BB code saved.');
            redirect(url('/admin/bbcodes'));
        }
        $t = $d;
    }
    cp(
        $id ? 'Edit BB code' : 'New BB code',
        errors($err) .
            form(
                $id ? 'Edit BB code' : 'New BB code',
                field(
                    'tag',
                    'Code',
                    text_in('tag', $t['tag'], 'maxlength="20" required'),
                    'What goes in the brackets, such as note for ' .
                        '[note]...[/note].',
                ) .
                    field(
                        'label',
                        'Name',
                        text_in('label', $t['label'], 'maxlength="60"'),
                        'Shown in the editor menu.',
                    ) .
                    field(
                        'html',
                        'HTML',
                        area_in('html', $t['html'], 5),
                        '{param} is the content. {option} is the part ' .
                            'after =. {text} and {urloption} are the same ' .
                            'two made safe for links.',
                    ) .
                    field(
                        'takes_option',
                        'Takes an option',
                        bool_in('takes_option', (bool) $t['takes_option']),
                        'As in [man=8]iptables[/man].',
                    ) .
                    field(
                        'is_block',
                        'Is a block',
                        bool_in('is_block', (bool) $t['is_block']),
                        'Yes for boxes that hold whole paragraphs, no ' .
                            'for use inside a sentence.',
                    ) .
                    field(
                        'in_comments',
                        'Allow in comments',
                        bool_in('in_comments', (bool) $t['in_comments']),
                    ),
                'Save',
                $id ? '<span class="sp"></span>' . del_btn('this BB code') : '',
            ),
        [
            'crumb' => [
                ['Control panel', url('/admin')],
                ['BB codes', url('/admin/bbcodes')],
            ],
        ],
    );
}

/* ---- Profile ---- */
/**
 * Your name, avatar and signature. Changing the username, email or password
 * needs the current password.
 */
function profile_page(bool $w): void {
    $u = user();
    $err = [];
    if ($w) {
        $d = [
            'username' => cut(post('username'), 40),
            'display_name' => cut(post('display_name'), 40),
            'email' => cut(post('email'), 190),
            'title' => cut(post('title'), 60),
            'location' => cut(post('location'), 60),
            'bio' => post('bio'),
            'signature' => post('signature'),
            'rep' => max(0, min(10, (int) post('rep'))),
            'avatar_type' => in_array(
                post('avatar_type'),
                ['none', 'gravatar', 'upload'],
                true,
            )
                ? post('avatar_type')
                : 'none',
            'gravatar_email' => cut(post('gravatar_email'), 190),
        ];
        if ($d['username'] === '' || $d['display_name'] === '') {
            $err[] = 'The username and display name cannot be blank.';
        }
        if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
            $err[] = 'Enter a valid email address.';
        }
        if (
            $d['gravatar_email'] !== '' &&
            !filter_var($d['gravatar_email'], FILTER_VALIDATE_EMAIL)
        ) {
            $err[] = 'The Gravatar email is not valid.';
        }
        $new = (string) ($_POST['new_pass'] ?? '');
        $needs =
            $new !== '' ||
            $d['email'] !== $u['email'] ||
            $d['username'] !== $u['username'];
        if (
            $needs &&
            !password_verify(
                (string) ($_POST['cur_pass'] ?? ''),
                $u['password'],
            )
        ) {
            $err[] =
                'Enter your current password to change your username, ' .
                'email or password.';
        }
        if ($new !== '' && mb_strlen($new) < 10) {
            $err[] = 'Use at least 10 characters for the new password.';
        }
        if ($new !== '' && $new !== ($_POST['new_pass2'] ?? '')) {
            $err[] = 'The two new passwords do not match.';
        }
        if (
            !$err &&
            ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !==
                UPLOAD_ERR_NO_FILE
        ) {
            $r = check_image($_FILES['avatar'], 5 << 20);
            if (is_string($r)) {
                $err[] = $r;
            } elseif (!extension_loaded('gd')) {
                $err[] = 'Avatar uploads need the PHP gd extension.';
            } else {
                // center crop to a 160 px square; re-encoding also strips
                // metadata
                $src = @imagecreatefromstring(
                    (string) file_get_contents($r[0]),
                );
                if (!$src) {
                    $err[] = 'That image could not be read.';
                } else {
                    $s = min(imagesx($src), imagesy($src));
                    $im = imagecreatetruecolor(160, 160);
                    imagealphablending($im, false);
                    imagesavealpha($im, true);
                    imagefill(
                        $im,
                        0,
                        0,
                        imagecolorallocatealpha($im, 0, 0, 0, 127),
                    );
                    imagecopyresampled(
                        $im,
                        $src,
                        0,
                        0,
                        intdiv(imagesx($src) - $s, 2),
                        intdiv(imagesy($src) - $s, 2),
                        160,
                        160,
                        $s,
                        $s,
                    );
                    $n = 'avatar-' . bin2hex(random_bytes(6)) . '.png';
                    if (@imagepng($im, UPLOADS . "/$n")) {
                        if ($u['avatar_file']) {
                            @unlink(
                                UPLOADS . '/' . basename($u['avatar_file']),
                            );
                        }
                        $d['avatar_file'] = $n;
                        $d['avatar_type'] = 'upload';
                    } else {
                        $err[] =
                            'The avatar could not be saved. Check that ' .
                            'public/uploads is writable.';
                    }
                }
            }
        }
        if (
            $d['avatar_type'] === 'upload' &&
            ($d['avatar_file'] ?? $u['avatar_file']) === ''
        ) {
            $err[] = 'Choose an avatar file, or pick another avatar option.';
        }
        if (!$err) {
            if ($new !== '') {
                $d['password'] = password_hash($new, PASSWORD_DEFAULT);
            }
            update('users', (int) $u['id'], $d);
            if ($d['display_name'] !== $u['display_name']) {
                q('UPDATE comments SET author=? WHERE user_id=?', [
                    $d['display_name'],
                    $u['id'],
                ]);
            }
            if ($needs) {
                mail_security('Your username, email or password was changed.');
            }
            if ($new !== '') {
                log_in($d + $u);
            }
            flash(
                'Profile saved.' .
                    ($new !== '' ? ' Other devices have been logged out.' : ''),
            );
            redirect(url('/admin/profile'));
        }
        $u = $d + $u;
    }
    $rd = fn(
        $v,
        $l,
        $img,
    ) => '<label class="avo"><input type="radio" name="avatar_type" value="' .
        $v .
        '"' .
        ($u['avatar_type'] === $v ? ' checked' : '') .
        ">$img<span>$l</span></label>";
    $av =
        '<div class="avs" id="f_avatar_type">' .
        $rd('none', 'Drawn icon', face()) .
        $rd(
            'gravatar',
            'Gravatar',
            img_avatar(gravatar($u['gravatar_email'] ?: $u['email'])),
        ) .
        $rd(
            'upload',
            'My upload',
            $u['avatar_file']
                ? img_avatar(url('/uploads/' . $u['avatar_file']))
                : '<span class="noav">None yet</span>',
        ) .
        '</div>';
    $pw = fn($k, $a) => '<input id="f_' .
        $k .
        '" type="password" name="' .
        $k .
        '" autocomplete="' .
        $a .
        '">';
    cp(
        'Profile and avatar',
        errors($err) .
            form(
                'Profile and avatar',
                field(
                    'display_name',
                    'Display name',
                    text_in(
                        'display_name',
                        $u['display_name'],
                        'maxlength="40" required',
                    ),
                    'Shown on your posts and replies.',
                ) .
                    field(
                        'title',
                        'Rank title',
                        text_in('title', $u['title'], 'maxlength="60"'),
                        'The line under your name.',
                    ) .
                    field(
                        'location',
                        'Location',
                        text_in('location', $u['location'], 'maxlength="60"'),
                        'Optional.',
                    ) .
                    field(
                        'rep',
                        'Reputation bars',
                        text_in(
                            'rep',
                            (string) $u['rep'],
                            'type="number" min="0" max="10" class="num"',
                        ),
                        'The green squares, 0 to 10.',
                    ) .
                    field('avatar_type', 'Avatar', $av) .
                    field(
                        'gravatar_email',
                        'Gravatar email',
                        text_in(
                            'gravatar_email',
                            $u['gravatar_email'],
                            'type="email" maxlength="190"',
                        ),
                        'Only if it differs from your email below.',
                    ) .
                    field(
                        'avatar',
                        'Upload an avatar',
                        '<input id="f_avatar" type="file" ' .
                            'name="avatar" ' .
                            'accept="image/jpeg,image/png,image/gif,image/' .
                            'webp">',
                        'Cropped to a square. Up to 5 MB.',
                    ) .
                    field(
                        'bio',
                        'About you',
                        area_in('bio', $u['bio'], 4),
                        'Shown in the About box.',
                    ) .
                    field(
                        'signature',
                        'Signature',
                        area_in('signature', $u['signature'], 3),
                        'Shown under your posts. BB codes work here.',
                    ) .
                    '<div class="head">Login</div>' .
                    field(
                        'username',
                        'Username',
                        text_in(
                            'username',
                            $u['username'],
                            'maxlength="40" autocomplete="username" required',
                        ),
                    ) .
                    field(
                        'email',
                        'Email',
                        text_in(
                            'email',
                            $u['email'],
                            'type="email" maxlength="190" required',
                        ),
                        'Never shown to readers.',
                    ) .
                    field(
                        'new_pass',
                        'New password',
                        $pw('new_pass', 'new-password'),
                        'At least 10 characters. Leave blank to keep ' .
                            'the current one.',
                    ) .
                    field(
                        'new_pass2',
                        'New password again',
                        $pw('new_pass2', 'new-password'),
                    ) .
                    field(
                        'cur_pass',
                        'Current password',
                        $pw('cur_pass', 'current-password'),
                        'Needed only when you change your username, ' .
                            'email or password.',
                    ),
                'Save profile',
                '',
                true,
            ),
    );
}

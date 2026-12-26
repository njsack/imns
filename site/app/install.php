<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/*
 * First-run installer. boot.php only loads this while there is no admin
 * account.
 */
start_session(true);
header('X-Frame-Options: DENY');
$err = [];
$show = '';
$have = (bool) config();
$exists =
    $have &&
    val(
        'SELECT COUNT(*) FROM information_schema.tables WHERE ' .
            "table_schema=DATABASE() AND table_name='users'",
    );
$need = array_filter(
    ['pdo_mysql', 'mbstring', 'dom', 'fileinfo', 'gd', 'openssl'],
    fn($x) => !extension_loaded($x),
);
// Until the account exists, only someone with the setup code may go on.
// setup.sh prints it, and step 1 below makes one.
$plain = fn($s) => strtoupper((string) preg_replace('/[^a-z0-9]/i', '', $s));
$code = $plain((string) config('setup_code'));
$try = $method === 'POST' ? post('setup_code') : get('setup');
$in =
    $code === '' ||
    hash_equals($code, (string) ($_SESSION['setup_code'] ?? ''));
if (!$in && $try !== '') {
    if (hash_equals($code, $plain($try))) {
        $_SESSION['setup_code'] = $code;
        redirect(url('/'));
    }
    sleep(1);
    $err[] = 'That is not the setup code.';
}
if ($method === 'POST' && $in) {
    if (!hash_equals(csrf(), post('csrf'))) {
        $err[] = 'Your session expired. Try again.';
    }
    if ($need) {
        $err[] = 'Install the missing PHP extensions first.';
    }
    if (!$have) {
        $c = [
            'db_host' => post('db_host') ?: 'localhost',
            'db_port' => (int) post('db_port') ?: 3306,
            'db_socket' => '',
            'db_name' => post('db_name'),
            'db_user' => post('db_user'),
            'db_pass' => (string) ($_POST['db_pass'] ?? ''),
            'app_key' => bin2hex(random_bytes(32)),
            'debug' => false,
            'setup_code' => strtoupper(
                implode('-', str_split(bin2hex(random_bytes(8)), 4)),
            ),
        ];
        if (!$err) {
            try {
                connect($c);
            } catch (PDOException $x) {
                $err[] = 'Could not connect: ' . $x->getMessage();
            }
        }
        if (!$err) {
            $_SESSION['setup_code'] = $plain($c['setup_code']);
            $php = "<?php\nreturn " . var_export($c, true) . ";\n";
            if (@file_put_contents(CONFIG_FILE, $php) !== false) {
                @chmod(CONFIG_FILE, 0640);
                redirect(url('/'));
            }
            $show = $php;
        }
    } else {
        if (mb_strlen((string) ($_POST['pass'] ?? '')) < 10) {
            $err[] = 'Use at least 10 characters for the password.';
        }
        if (($_POST['pass'] ?? '') !== ($_POST['pass2'] ?? '')) {
            $err[] = 'The passwords do not match.';
        }
        if (post('username') === '' || mb_strlen(post('username')) > 40) {
            $err[] = 'Pick a username of up to 40 characters.';
        }
        if (!filter_var(post('email'), FILTER_VALIDATE_EMAIL)) {
            $err[] = 'Enter a valid email address.';
        }
        if (post('site_name') === '') {
            $err[] = 'Give the site a name.';
        }
        if (
            !in_array(post('timezone'), DateTimeZone::listIdentifiers(), true)
        ) {
            $err[] = 'Pick a time zone.';
        }
        if (!$err) {
            if (!$exists) {
                foreach (
                    array_filter(
                        array_map(
                            'trim',
                            explode(
                                ";\n",
                                (string) file_get_contents(
                                    __DIR__ . '/schema.sql',
                                ),
                            ),
                        ),
                    )
                    as $sql
                ) {
                    db()->exec(rtrim($sql, ';'));
                }
            }
            migrate();
            foreach (
                [
                    'site_name' => post('site_name'),
                    'tagline' => post('tagline'),
                    'timezone' => post('timezone'),
                    'admin_email' => post('email'),
                    'site_url' => rtrim(post('site_url'), '/'),
                ]
                as $k => $v
            ) {
                save_setting($k, $v);
            }
            require __DIR__ . '/seed.php';
            db()->beginTransaction();
            $id = insert('users', [
                'username' => post('username'),
                'display_name' => post('display_name') ?: post('username'),
                'email' => post('email'),
                'password' => password_hash($_POST['pass'], PASSWORD_DEFAULT),
                'signature' => '',
                'bio' =>
                    'Notes on writing code and keeping Linux servers running.',
                'created_at' => now(),
            ]);
            seed_basics();
            if (post('sample') === '1') {
                seed_sample($id);
            }
            db()->commit();
            log_in(row('SELECT * FROM users WHERE id=?', [$id]));
            // from here on sessions are in the database
            $keep = $_SESSION;
            session_destroy();
            start_session();
            $_SESSION = $keep;
            flash(
                'IMNS is installed. Start with your profile, or write a post.',
            );
            redirect(url('/admin'));
        }
    }
}
$csrf = csrf_field();
$v = fn($k, $d = '') => e($_POST[$k] ?? $d);
$f = fn(
    $k,
    $l,
    $d = '',
    $x = 'required',
    $help = '',
) => '<div class="f"><div class="a2"><label for="' .
    $k .
    '"><b>' .
    $l .
    '</b></label>' .
    ($help ? "<p class=\"s dim\">$help</p>" : '') .
    '</div><div class="a1"><input id="' .
    $k .
    '" name="' .
    $k .
    '" value="' .
    (str_contains($x, 'password') ? '' : $v($k, $d)) .
    "\" $x></div></div>";
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title>Install IMNS</title>
<link rel="stylesheet" href="<?= e(asset('style.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('admin.css')) ?>">
</head>
<body><div id="page" style="max-width:820px">
<header id="top"><?= art_servers() ?><a href="<?= e(url('/')) ?>">IMNS</a>
<p>Installer</p></header>
<div style="height:12px"></div>
<?php if ($need): ?>
<div class="box msg warn"><div class="a1">Missing PHP extensions:
<?= e(implode(', ', $need)) ?>. Install them and reload this page.</div></div>
<?php endif; ?>
<?php if ($err): ?>
<div class="box msg warn" role="alert">
<div class="a1"><?= implode('<br>', array_map('e', $err)) ?></div></div>
<?php endif; ?>
<?php if ($show): ?>
<div class="box"><div class="cat">Save this as config.php</div>
<div class="a1 post"><p>The database connection works, but the web server is
not allowed to write to the app folder. That is a safe setup. Create
<b><?= e(CONFIG_FILE) ?></b> with this content, then continue.</p>
<pre><?= e($show) ?></pre>
<p><a class="btn" href="<?= e(url('/')) ?>">Continue</a></p></div></div>
<?php elseif (!$in): ?>
<form class="box" method="post"><div class="cat">Setup code</div>
<?= $csrf ?>
<div class="a1 post"><p>This blog is not set up yet. If it is yours, enter the
setup code. <b>setup.sh</b> printed it at the end, and it is in
<b>config.php</b>.</p>
<p><input name="setup_code" aria-label="Setup code" autocomplete="off"
 autofocus required></p></div>
<div class="head act2"><button class="btn">Continue</button></div></form>
<?php elseif (!$have): ?>
<form class="box" method="post">
<div class="cat">Step 1 of 2: database</div>
<?= $csrf ?>
<?= $f('db_host', 'Host', 'localhost') ?>
<?= $f('db_port', 'Port', '3306', 'type="number" required') ?>
<?= $f(
    'db_name',
    'Database name',
    'imns',
    'required',
    'Create the empty database and its user first. ' .
        'The README has the commands.',
) ?>
<?= $f('db_user', 'User', 'imns') ?>
<?= $f('db_pass', 'Password', '', 'type="password" autocomplete="off"') ?>
<div class="head act2"><button class="btn">Continue</button></div></form>
<?php else: ?>
<?php
$tz = post('timezone') ?: 'America/Chicago';
$here =
    (is_https() ? 'https' : 'http') .
    '://' .
    ($_SERVER['HTTP_HOST'] ?? 'localhost') .
    base();
$new = 'type="password" autocomplete="new-password" required';
?>
<form class="box" method="post">
<div class="cat">Step 2 of 2: your site and account</div>
<?= $csrf ?>
<?= $f('site_name', 'Site name', 'IMNS') ?>
<?= $f('tagline', 'Tagline', 'Code development and Linux administration', '') ?>
<?= $f('site_url', 'Site address', $here) ?>
<div class="f">
<div class="a2"><label for="timezone"><b>Time zone</b></label></div>
<div class="a1"><select id="timezone" name="timezone">
<?php foreach (DateTimeZone::listIdentifiers() as $z): ?>
<option<?= $z === $tz ? ' selected' : '' ?>><?= e($z) ?></option>
<?php endforeach; ?>
</select></div></div>
<?= $f(
    'username',
    'Username',
    '',
    'required maxlength="40" autocomplete="username"',
) ?>
<?= $f(
    'display_name',
    'Display name',
    '',
    'maxlength="40"',
    'Shown on your posts. Uses the username if blank.',
) ?>
<?= $f('email', 'Email', '', 'type="email" required') ?>
<?= $f('pass', 'Password', '', $new, 'At least 10 characters.') ?>
<?= $f('pass2', 'Password again', '', $new) ?>
<div class="f"><div class="a2"><b>Sample content</b>
<p class="s dim">One click removes it later.</p></div>
<div class="a1"><label class="yn">
<input type="checkbox" name="sample" value="1" checked>
Add a few posts, comments and a poll</label></div></div>
<div class="head act2"><button class="btn">Install</button></div></form>
<?php endif; ?>
</div></body></html>

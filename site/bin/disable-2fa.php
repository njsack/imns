<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
// Lost your phone and your recovery codes? On the server: php
// bin/disable-2fa.php yourusername
if (PHP_SAPI !== 'cli') {
    exit();
}
require dirname(__DIR__) . '/app/lib.php';
$n = q(
    "UPDATE users SET totp_secret='', totp_last=0, recovery_codes='' " .
        'WHERE username=?',
    [$argv[1] ?? ''],
)->rowCount();
echo $n
    ? "Two-factor login is off for {$argv[1]}. Turn it back on in the " .
        "control panel.\n"
    : "Nothing changed. Usage: php bin/disable-2fa.php <username>\n";
exit($n ? 0 : 1);

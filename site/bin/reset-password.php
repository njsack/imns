<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
// Run on the server if you are locked out: php bin/reset-password.php
// yourusername
if (PHP_SAPI !== 'cli') {
    exit();
}
require dirname(__DIR__) . '/app/lib.php';
$u = row('SELECT id, username FROM users WHERE username=?', [$argv[1] ?? '']);
if (!$u) {
    fwrite(
        STDERR,
        "Usage: php bin/reset-password.php <username>\nUsernames: " .
            implode(
                ', ',
                array_column(rows('SELECT username FROM users'), 'username'),
            ) .
            "\n",
    );
    exit(1);
}
$new = rtrim(strtr(base64_encode(random_bytes(15)), '+/', 'xy'), '=');
update('users', (int) $u['id'], [
    'password' => password_hash($new, PASSWORD_DEFAULT),
]);
q('DELETE FROM login_attempts');
echo "New password for {$u['username']}: $new\nChange it under Profile " .
    "after you log in.\n";

<?php
// The installer writes config.php for you. Use this only if you prefer to do it by hand.
return [
    'db_host' => 'localhost', 'db_port' => 3306,
    'db_socket' => '',          // for example /run/mysqld/mysqld.sock, used instead of host and port
    'db_name' => 'imns', 'db_user' => 'imns', 'db_pass' => '',
    'app_key' => '',            // long random string: openssl rand -hex 32
    // 'setup_code' => '',   // if set, the installer asks for it before it does anything
    'debug' => false,           // true shows errors in the browser; never on a public site
    // 'auth' => 'internal',    // forces the IMNS login back on if external login locks you out
];

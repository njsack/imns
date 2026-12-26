<?php
// Docker setup: no passwords in this file. They are read from Docker secrets.
$secret = fn(string $n) => trim((string)file_get_contents("/run/secrets/$n"));
return [
    'db_host' => 'db',
    'db_port' => 3306,
    'db_socket' => '',
    'db_name' => 'imns',
    'db_user' => 'imns',
    'db_pass' => $secret('db_password'),
    'app_key' => $secret('app_key'),
    'debug' => false,
];

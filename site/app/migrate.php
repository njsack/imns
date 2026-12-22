<?php
declare(strict_types=1);
/* Database changes since 1.0. boot.php runs the missing ones by itself after an update; each step can safely run twice. */
const DB_VERSION = 2;
function has_column(string $t, string $c): bool { return (bool)val('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?', [$t, $c]); }
function migrate(): void {
    if (!val("SELECT GET_LOCK('imns_migrate', 30)")) throw new RuntimeException('Another upgrade is running.');
    $GLOBALS['settingsCache'] = null;
    $from = (int)setting('db_version') ?: 1;
    if ($from < 2) { // 1.1: pages, revisions, redirects, two-factor login
        if (!has_column('posts', 'type')) db()->exec("ALTER TABLE posts ADD type ENUM('post','page') NOT NULL DEFAULT 'post' AFTER id");
        foreach (['totp_secret' => "VARCHAR(255) NOT NULL DEFAULT ''", 'totp_last' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0', 'recovery_codes' => "VARCHAR(2000) NOT NULL DEFAULT ''"] as $c => $d) if (!has_column('users', $c)) db()->exec("ALTER TABLE users ADD $c $d");
        $end = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        db()->exec("CREATE TABLE IF NOT EXISTS revisions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, post_id INT UNSIGNED NOT NULL, title VARCHAR(200) NOT NULL, body MEDIUMTEXT NOT NULL,
            excerpt VARCHAR(500) NOT NULL DEFAULT '', note VARCHAR(100) NOT NULL DEFAULT '', created_at DATETIME NOT NULL,
            KEY post (post_id, id), FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE) $end");
        db()->exec("CREATE TABLE IF NOT EXISTS redirects (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, path VARCHAR(190) NOT NULL UNIQUE, post_id INT UNSIGNED NULL, target VARCHAR(500) NOT NULL DEFAULT '',
            hits INT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE) $end");
    }
    save_setting('db_version', (string)DB_VERSION);
    q("SELECT RELEASE_LOCK('imns_migrate')")->fetchAll();
}

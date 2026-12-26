<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/*
 * Database changes since 1.0. boot.php runs the missing ones by itself after an
 * update; each step can safely run twice.
 */
const DB_VERSION = 11;
/** Does the table have this column? Lets a step run twice. */
function has_column(string $t, string $c): bool {
    return (bool) val(
        'SELECT COUNT(*) FROM information_schema.columns WHERE ' .
            'table_schema=DATABASE() AND table_name=? AND column_name=?',
        [$t, $c],
    );
}

/** Adds an index, unless it is there. */
function add_key(string $t, string $name, string $cols): void {
    if (
        !val(
            'SELECT COUNT(*) FROM information_schema.statistics WHERE ' .
                'table_schema=DATABASE() AND table_name=? AND index_name=?',
            [$t, $name],
        )
    ) {
        db()->exec("ALTER TABLE $t ADD KEY $name ($cols)");
    }
}

/** Brings an older database up to date. */
function migrate(): void {
    if (!val("SELECT GET_LOCK('imns_migrate', 30)")) {
        throw new RuntimeException('Another upgrade is running.');
    }
    $GLOBALS['settingsCache'] = null;
    $from = (int) setting('db_version') ?: 1;
    if ($from < 2) {
        // 1.1: pages, revisions, redirects, two-factor login
        if (!has_column('posts', 'type')) {
            db()->exec(
                "ALTER TABLE posts ADD type ENUM('post','page') NOT " .
                    "NULL DEFAULT 'post' AFTER id",
            );
        }
        foreach (
            [
                'totp_secret' => "VARCHAR(255) NOT NULL DEFAULT ''",
                'totp_last' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
                'recovery_codes' => "VARCHAR(2000) NOT NULL DEFAULT ''",
            ]
            as $c => $d
        ) {
            if (!has_column('users', $c)) {
                db()->exec("ALTER TABLE users ADD $c $d");
            }
        }
        $end =
            'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        db()->exec("CREATE TABLE IF NOT EXISTS revisions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            post_id INT UNSIGNED NOT NULL, title VARCHAR(200) NOT NULL,
            body MEDIUMTEXT NOT NULL,
            excerpt VARCHAR(500) NOT NULL DEFAULT '',
            note VARCHAR(100) NOT NULL DEFAULT '', created_at DATETIME NOT NULL,
            KEY post (post_id, id),
            FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE)
              $end");
        db()->exec("CREATE TABLE IF NOT EXISTS redirects (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            path VARCHAR(190) NOT NULL UNIQUE, post_id INT UNSIGNED NULL,
            target VARCHAR(500) NOT NULL DEFAULT '',
            hits INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE)
              $end");
    }
    if ($from < 3) {
        // 1.2: sidebar widgets
        db()->exec("CREATE TABLE IF NOT EXISTS widgets (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            type VARCHAR(20) NOT NULL, title VARCHAR(80) NOT NULL DEFAULT '',
            config MEDIUMTEXT NOT NULL,
            enabled TINYINT(1) NOT NULL DEFAULT 1,
            position INT NOT NULL DEFAULT 0, cache MEDIUMTEXT NULL,
            refresh_after DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
              COLLATE=utf8mb4_unicode_ci");
        if (!val('SELECT COUNT(*) FROM widgets')) {
            $raw = fn($k) => val('SELECT value FROM settings WHERE name=?', [
                $k,
            ]);
            $order = $raw('sidebar');
            $order =
                $order === false
                    ? 'about,cats,recent,poll,cal,tags'
                    : (string) $order;
            $on = array_values(array_filter(explode(',', $order)));
            $pos = 0;
            $moved = [];
            foreach (
                array_unique([
                    ...$on,
                    ...array_keys(BUILTIN_WIDGETS),
                    'links',
                    'custom',
                ])
                as $k
            ) {
                $d = [
                    'type' => $k,
                    'config' => '{}',
                    'enabled' => (int) in_array($k, $on, true),
                    'position' => ++$pos,
                    'refresh_after' => now(),
                ];
                // The old Links and Custom boxes become widgets you can edit,
                // if they were ever used.
                if ($k === 'links') {
                    if (!$d['enabled'] && $raw('links') === false) {
                        continue;
                    }
                    $d['config'] = json_encode([
                        'links' =>
                            $raw('links') === false
                                ? 'Arch Wiki | ' .
                                    "https://wiki.archlinux.org/\nPHP " .
                                    'manual | ' .
                                    'https://www.php.net/manual/en/'
                                : $raw('links'),
                    ]);
                } elseif ($k === 'custom') {
                    if ((string) $raw('custom_html') === '') {
                        continue;
                    }
                    $d =
                        [
                            'type' => 'html',
                            'title' => cut(
                                (string) $raw('custom_title') ?: 'Notes',
                                80,
                            ),
                            'config' => json_encode([
                                'code' => (string) $raw('custom_html'),
                            ]),
                        ] + $d;
                } elseif (!isset(BUILTIN_WIDGETS[$k])) {
                    continue;
                }
                $id = insert('widgets', $d);
                if ($k === 'links' || $k === 'custom') {
                    $moved["#$k"] = "#w$id";
                }
            }
            if ($moved) {
                save_nav(
                    array_map(
                        fn($i) => isset($moved[$i[1]])
                            ? [$i[0], $moved[$i[1]], $i[2]]
                            : $i,
                        nav_items(),
                    ),
                );
            }
        }
        q(
            'DELETE FROM settings WHERE name IN ' .
                "('sidebar','links','custom_title','custom_html')",
        );
    }
    if ($from < 4) {
        // 1.3: logins that outlast the PHP session
        db()->exec("CREATE TABLE IF NOT EXISTS logins (
            token CHAR(64) NOT NULL PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL, print CHAR(20) NOT NULL,
            seen_at DATETIME NOT NULL,
            KEY seen (seen_at), FOREIGN KEY (user_id) REFERENCES users(id) ON
              DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
              COLLATE=utf8mb4_unicode_ci");
    }
    if ($from < 5) {
        // 1.7: email queue and following a post
        $end =
            'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        db()->exec("CREATE TABLE IF NOT EXISTS mails (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            kind VARCHAR(20) NOT NULL, recipient VARCHAR(190) NOT NULL,
            subject VARCHAR(250) NOT NULL, body MEDIUMTEXT NOT NULL,
            stop_url VARCHAR(500) NOT NULL DEFAULT '',
            status ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
            tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
            error VARCHAR(500) NOT NULL DEFAULT '', next_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL, sent_at DATETIME NULL,
            KEY due (status, next_at), KEY kind (kind, created_at)) $end");
        db()->exec("CREATE TABLE IF NOT EXISTS follows (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            post_id INT UNSIGNED NOT NULL, email VARCHAR(190) NOT NULL,
            confirmed TINYINT(1) NOT NULL DEFAULT 0,
            asked TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL,
            UNIQUE KEY one (post_id, email), KEY email (email),
            FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE)
              $end");
        // Comments that are already up count as announced, so nobody is emailed
        // about old ones.
        if (!has_column('comments', 'announced')) {
            db()->exec(
                'ALTER TABLE comments ADD announced TINYINT(1) NOT ' .
                    'NULL DEFAULT 0',
            );
            q("UPDATE comments SET announced=1 WHERE status='approved'");
        }
    }
    // 1.8: images from before may hold hidden details
    if ($from < 6) {
        save_setting('old_images', uploaded_images() ? '1' : '0');
    }
    if ($from < 7) {
        // 1.8: sessions in the database, one vote limit per network,
        // recognizing a returning browser
        db()->exec(
            'CREATE TABLE IF NOT EXISTS sessions (id CHAR(64) NOT NULL ' .
                'PRIMARY KEY, data MEDIUMTEXT NOT NULL, seen_at DATETIME ' .
                'NOT NULL, KEY seen (seen_at)) ENGINE=InnoDB DEFAULT ' .
                'CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        );
        if (!has_column('poll_votes', 'net')) {
            db()->exec(
                'ALTER TABLE poll_votes ADD net CHAR(64) NOT NULL ' .
                    "DEFAULT '', ADD KEY net (poll_id, net)",
            );
        }
        if (!has_column('comments', 'browser')) {
            db()->exec(
                "ALTER TABLE comments ADD browser CHAR(64) NOT NULL DEFAULT ''",
            );
        }
    }
    if ($from < 8) {
        // 2.0: internal or external email with known providers, crawlers in the
        // online list
        if (!has_column('online', 'bot')) {
            db()->exec(
                "ALTER TABLE online ADD bot VARCHAR(30) NOT NULL DEFAULT ''",
            );
        }
        save_setting('mail_mode', setting('smtp_host') !== '' ? 'smtp' : 'off');
        foreach (mail_providers() as $k => $p) {
            if ($p['host'] !== '' && $p['host'] === setting('smtp_host')) {
                save_setting('smtp_provider', $k);
            }
        }
    }
    if ($from < 9) {
        // 2.1: page templates, files with statistics, entries on Downloads
        // pages
        $end =
            'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        if (!has_column('posts', 'template')) {
            db()->exec(
                'ALTER TABLE posts ADD template VARCHAR(20) NOT NULL ' .
                    "DEFAULT 'standard'",
            );
        }
        db()
            ->exec("CREATE TABLE IF NOT EXISTS files (id INT UNSIGNED
              AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(90) NOT NULL UNIQUE,
              name VARCHAR(150) NOT NULL, note VARCHAR(255) NOT NULL DEFAULT
              '', file VARCHAR(80) NOT NULL, size BIGINT UNSIGNED NOT NULL,
              sha256 CHAR(64) NOT NULL,
            public TINYINT(1) NOT NULL DEFAULT 1,
            downloads INT UNSIGNED NOT NULL DEFAULT 0,
            bots INT UNSIGNED NOT NULL DEFAULT 0,
            bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL) $end");
        db()->exec(
            'CREATE TABLE IF NOT EXISTS file_days (file_id INT ' .
                'UNSIGNED NOT NULL, day DATE NOT NULL, downloads INT ' .
                'UNSIGNED NOT NULL DEFAULT 0, bots INT UNSIGNED NOT NULL ' .
                'DEFAULT 0, bytes BIGINT UNSIGNED NOT NULL DEFAULT 0, ' .
                'PRIMARY KEY (file_id, day), KEY day (day), FOREIGN KEY ' .
                "(file_id) REFERENCES files(id) ON DELETE CASCADE) $end",
        );
        db()
            ->exec("CREATE TABLE IF NOT EXISTS downloads (id INT UNSIGNED
              AUTO_INCREMENT PRIMARY KEY, post_id INT UNSIGNED NOT NULL,
              position INT NOT NULL DEFAULT 1, shown TINYINT(1) NOT NULL
              DEFAULT 1, name VARCHAR(120) NOT NULL, body TEXT NOT NULL, rating
              TINYINT UNSIGNED NOT NULL DEFAULT 0,
            url VARCHAR(500) NOT NULL DEFAULT '',
            repo VARCHAR(200) NOT NULL DEFAULT '',
            label VARCHAR(40) NOT NULL DEFAULT '',
            category VARCHAR(60) NOT NULL DEFAULT '',
            platform VARCHAR(120) NOT NULL DEFAULT '',
            license VARCHAR(60) NOT NULL DEFAULT '',
            file_id INT UNSIGNED NULL, media_id INT UNSIGNED NULL,
            gh TEXT NULL, gh_after DATETIME NOT NULL DEFAULT '2000-01-01
              00:00:00', created_at DATETIME NOT NULL, KEY page (post_id,
              position),
            FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
            FOREIGN KEY (file_id) REFERENCES files(id) ON DELETE SET NULL,
            FOREIGN KEY (media_id) REFERENCES media(id) ON DELETE SET NULL)
              $end");
    }
    if ($from < 10) {
        // 2.2: the spam filter
        $end =
            'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        if (!has_column('comments', 'score')) {
            db()->exec(
                'ALTER TABLE comments ADD score TINYINT UNSIGNED NULL, ' .
                    "ADD why VARCHAR(500) NOT NULL DEFAULT '', ADD akismet " .
                    "VARCHAR(4) NOT NULL DEFAULT '', ADD agent " .
                    "VARCHAR(255) NOT NULL DEFAULT ''",
            );
        }
        db()->exec(
            'CREATE TABLE IF NOT EXISTS spam_words (word VARCHAR(80) ' .
                'CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL ' .
                'PRIMARY KEY, spam INT UNSIGNED NOT NULL DEFAULT 0, ham ' .
                "INT UNSIGNED NOT NULL DEFAULT 0) $end",
        );
        // No link to the comments table: deleting spam must not undo what was
        // learned from it.
        db()->exec(
            'CREATE TABLE IF NOT EXISTS spam_seen (comment_id INT ' .
                "UNSIGNED NOT NULL PRIMARY KEY, learned ENUM('spam','ham') " .
                "NOT NULL, ip VARCHAR(45) NOT NULL DEFAULT '', email " .
                "VARCHAR(190) NOT NULL DEFAULT '', at DATETIME NOT NULL, " .
                "KEY ip (ip), KEY email (email)) $end",
        );
        // Start with decisions made before. Comments that were posted right
        // away were never looked at, so those do not count.
        foreach (
            rows(
                'SELECT * FROM comments WHERE user_id IS NULL AND ' .
                    "(status='spam' OR (status='approved' AND ?<>'none')) " .
                    'ORDER BY id DESC LIMIT 300',
                [setting('moderation')],
            )
            as $c
        ) {
            spam_teach($c, $c['status'] === 'spam' ? 'spam' : 'ham');
        }
    }
    if ($from < 11) {
        // 2.4: indexes for the counts and lists in the sidebar and at the
        // bottom of every page
        add_key('comments', 'recent', 'status, created_at');
        add_key('comments', 'person', 'status, author, user_id');
        add_key('posts', 'kind', 'type, status, published_at');
    }
    save_setting('db_version', (string) DB_VERSION);
    q("SELECT RELEASE_LOCK('imns_migrate')")->fetchAll();
}

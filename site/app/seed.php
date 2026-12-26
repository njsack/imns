<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/* What the installer puts into a new blog. */
/** What every new blog gets: categories and a few BB codes. */
function seed_basics(): void {
    foreach (
        [
            'Linux administration' => 'Servers, services and shell work',
            'Code development' => 'PHP, SQL and scripts',
            'Tools' => 'Editors, utilities and workflow',
            'Site news' => 'About this blog',
        ]
        as $n => $d
    ) {
        static $i = 0;
        insert('categories', [
            'name' => $n,
            'slug' => slugify($n),
            'description' => $d,
            'position' => ++$i,
        ]);
    }
    foreach (
        [
            ['note', 'Note box', '<div class="note">{param}</div>', 0, 1, 0],
            [
                'warning',
                'Warning box',
                '<div class="note warn"><b>Warning:</b> {param}</div>',
                0,
                1,
                0,
            ],
            [
                'spoiler',
                'Spoiler',
                '<details class="spoiler"><summary>Show ' .
                '{option}</summary><div>{param}</div></details>',
                1,
                1,
                1,
            ],
            ['kbd', 'Keyboard key', '<kbd>{param}</kbd>', 0, 0, 1],
            ['path', 'File path', '<code class="path">{param}</code>', 0, 0, 1],
            [
                'man',
                'Manual page link',
                '<a ' .
                'href="https://manpages.debian.org/{text}.{urloption}" ' .
                'rel="noopener"><code>{param}({option})</code></a>',
                1,
                0,
                1,
            ],
        ]
        as $t
    ) {
        insert(
            'custom_tags',
            array_combine(
                [
                    'tag',
                    'label',
                    'html',
                    'takes_option',
                    'is_block',
                    'in_comments',
                ],
                $t,
            ),
        );
    }
}

/**
 * Sample posts, comments and a poll, if you asked for them. The control panel
 * can remove them again.
 */
function seed_sample(int $uid): void {
    $cat = array_column(rows('SELECT id, slug FROM categories'), 'id', 'slug');
    $ids = [];
    $poll = insert('polls', [
        'question' => 'What do you run on your servers?',
        'in_sidebar' => 1,
        'created_at' => now(),
    ]);
    foreach (
        [
            ['Debian or Ubuntu', 34],
            ['RHEL, Alma or Rocky', 21],
            ['Arch', 12],
            ['Something else', 6],
        ]
        as $i => [$l, $v]
    ) {
        insert('poll_options', [
            'poll_id' => $poll,
            'label' => $l,
            'votes' => $v,
            'position' => $i,
        ]);
    }
    $posts = [
        [
            2,
            'Replacing a cron job with a systemd timer',
            'linux-administration',
            'systemd, cron, backups',
            412,
            <<<'H'
            <p>My nightly backup ran from cron for years, and I only found out
            it had failed when I needed it. A systemd timer gives the same
            schedule plus logs, a status command and a catch-up run after
            downtime.</p>
            <p>You need two small files. The service says what to run:</p>
            <pre data-lang="ini"># /etc/systemd/system/backup.service
            [Unit]
            Description=Nightly backup

            [Service]
            Type=oneshot
            ExecStart=/usr/local/bin/backup.sh</pre>
            <p>The timer says when:</p>
            <pre data-lang="ini"># /etc/systemd/system/backup.timer
            [Unit]
            Description=Run the backup every night

            [Timer]
            OnCalendar=*-*-* 02:30:00
            Persistent=true
            RandomizedDelaySec=5m

            [Install]
            WantedBy=timers.target</pre>
            <p>Enable the timer, not the service, then check when it fires
            next:</p>
            <pre data-lang="bash">sudo systemctl daemon-reload
            sudo systemctl enable --now backup.timer
            systemctl list-timers backup.timer
            journalctl -u backup.service --since yesterday</pre>
            <p>[note]<strong>Persistent=true</strong> is the part I missed most
            in cron. If the machine was off at 02:30, the job runs soon after
            the next boot.[/note]</p>
            <p>The full list of time formats is in
            [man=7]systemd.time[/man].</p>
            H
        ,
        ],
        [
            9,
            'Prepared statements in PDO, and the setting people forget',
            'code-development',
            'php, mysql, security',
            968,
            <<<'H'
            <p>Putting a variable straight into a query is still the easiest way
            to lose a database. PDO makes the safe version just as short:</p>
            <pre data-lang="php">$dsn = 'mysql:host=localhost;dbname=app;' .
                'charset=utf8mb4';
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE =&gt; PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES =&gt; false,
            ]);

            $sql = 'SELECT id, title FROM posts WHERE slug = ?';
            $stmt = $pdo-&gt;prepare($sql);
            $stmt-&gt;execute([$slug]);
            $post = $stmt-&gt;fetch(PDO::FETCH_ASSOC);</pre>
            <p>The setting people forget is <code>ATTR_EMULATE_PREPARES</code>.
            It is on by default for MySQL, which means PHP builds the final
            query itself. Turn it off and the server does the preparing.</p>
            <blockquote data-cite="marlowe_t">Does this work for table names
            too?</blockquote>
            <p>No. Placeholders only stand in for values. For table or column
            names, check the input against a fixed list.</p>
            H
        ,
        ],
        [
            16,
            'Five SSH settings I change on every new server',
            'linux-administration',
            'ssh, security',
            2304,
            <<<'H'
            <p>These go in [path]/etc/ssh/sshd_config.d/10-hardening.conf[/path]
            once key logins work:</p>
            <pre data-lang="nginx">PermitRootLogin no
            PasswordAuthentication no
            KbdInteractiveAuthentication no
            X11Forwarding no
            MaxAuthTries 3</pre>
            <p>[warning]Keep your current session open and test a new login in a
            second terminal before you close it.[/warning]</p>
            <pre data-lang="bash">sudo sshd -t &amp;&amp;
            sudo systemctl reload ssh</pre>
            <p>On RHEL-family systems the service is called
            <code>sshd</code>.</p>
            H
        ,
        ],
        [
            20,
            'Welcome to IMNS',
            'site-news',
            '',
            187,
            '<p>This is where I keep notes on writing code and running ' .
            "Linux servers. Most of it is written down so I don't have " .
            'to solve the same problem twice.</p>',
        ],
    ];
    foreach ($posts as [$days, $t, $c, $tags, $views, $b]) {
        $at = now(-86400 * $days);
        $ids[] = $id = insert('posts', [
            'user_id' => $uid,
            'category_id' => $cat[$c],
            'title' => $t,
            'slug' => unique_slug('posts', $t),
            'body' => clean_html($b),
            'status' => 'published',
            'views' => $views,
            'published_at' => $at,
            'created_at' => $at,
        ]);
        foreach (array_filter(array_map('trim', explode(',', $tags))) as $g) {
            insert('post_tags', [
                'post_id' => $id,
                'slug' => slugify($g),
                'name' => $g,
            ]);
        }
    }
    $ids[] = insert('posts', [
        'type' => 'page',
        'user_id' => $uid,
        'title' => 'My setup',
        'slug' => unique_slug('posts', 'My setup'),
        'body' => clean_html(
            '<p>What I use every day, kept up to date because people ' .
                'ask.</p><h3>Desk</h3><ul><li>Laptop running Debian ' .
                'stable</li><li>One external display and a loud ' .
                'keyboard</li></ul><h3>Terminal</h3><ul><li>tmux and ' .
                'Vim</li><li>[man=1]ssh[/man] for nearly everything ' .
                'else</li></ul>',
        ),
        'status' => 'published',
        'comment_mode' => 'hidden',
        'published_at' => now(),
        'created_at' => now(),
    ]);
    foreach (
        [
            [
                0,
                'flutterby',
                'Good call on RandomizedDelaySec. I had forty machines ' .
                'hitting the same NFS share at [b]exactly[/b] 02:30.',
                40,
            ],
            [
                0,
                'ohm_alone',
                '[quote=flutterby]I had forty machines hitting the ' .
                "same NFS share[/quote]\nYou can also check a schedule " .
                "before you trust it:\n[code=bash]systemd-analyze " .
                "calendar '*-*-* 02:30:00'[/code]",
                30,
            ],
            [1, 'marlowe_t', 'Does this work for table names too?', 200],
        ]
        as [$i, $a, $b, $h]
    ) {
        insert('comments', [
            'post_id' => $ids[$i],
            'author' => $a,
            'body' => $b,
            'status' => 'approved',
            'created_at' => now(-3600 * $h),
        ]);
    }
    save_setting('sample_posts', implode(',', $ids));
    save_setting('sample_poll', (string) $poll);
}

<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/*
 * Every option on the settings pages. Add one here and it gets a form field, a
 * default and storage.
 * Format: key => [type, label, default, help, extra]. Types: text number bool
 * check select area secret banner zone header menu provider
 */
const MENU_STYLES = [
    'classic' => 'Classic',
    'bar' => 'Polished bar',
    'flat' => 'Flat strip',
    'tabs' => 'Tabs',
    'pills' => 'Pills',
];
/** Every option, by page. */
function setting_groups(): array {
    $show = [
        'none' => 'None',
        'question' => 'Question and answer',
        'image' => 'Image with letters',
        'turnstile' => 'Cloudflare Turnstile',
        'hcaptcha' => 'hCaptcha',
        'recaptcha' => 'Google reCAPTCHA v2 (checkbox)',
    ];
    return [
        'general' => [
            'General',
            [
                'site_name' => [
                    'text',
                    'Site name',
                    'IMNS',
                    'Shown in the header, page titles and feed.',
                ],
                'tagline' => [
                    'text',
                    'Tagline',
                    'Code development and Linux administration',
                    'The line under the site name.',
                ],
                'description' => [
                    'area',
                    'Site description',
                    '',
                    'One or two sentences for search engines and link ' .
                    'previews. The tagline is used if this is blank.',
                ],
                'site_url' => [
                    'text',
                    'Site address',
                    '',
                    'Full address with https://, used in the feed, ' .
                    'sitemap and emails.',
                ],
                'timezone' => [
                    'zone',
                    'Time zone',
                    'America/Chicago',
                    'Dates are stored in UTC, so you can change this ' .
                    'at any time.',
                ],
                'date_format' => [
                    'select',
                    'Date format',
                    'm-d-Y',
                    '',
                    [
                        'm-d-Y' => '12-31-2026',
                        'd-m-Y' => '31-12-2026',
                        'Y-m-d' => '2026-12-31',
                        'M j, Y' => 'Dec 31, 2026',
                        'j M Y' => '31 Dec 2026',
                    ],
                ],
                'time_format' => [
                    'select',
                    'Time format',
                    'h:i A',
                    '',
                    ['h:i A' => '08:14 PM', 'H:i' => '20:14'],
                ],
                'week_start' => [
                    'select',
                    'Calendar week starts on',
                    '0',
                    '',
                    ['0' => 'Sunday', '1' => 'Monday'],
                ],
                'revisions_keep' => [
                    'number',
                    'Versions to keep per post',
                    '25',
                    'Older ones are removed when you save. 0 keeps ' .
                    'every version.',
                ],
            ],
        ],
        'notice' => [
            'Notice and offline',
            [
                'notice_on' => [
                    'bool',
                    'Show a notice above the header',
                    '0',
                    'A slim line across the top of every page. ' .
                    'Visitors can close it.',
                ],
                'notice_text' => [
                    'text',
                    'Notice',
                    '',
                    'Up to 300 characters. It lies over the top of the ' .
                    'header, so one or two lines look best. You can ' .
                    'use [b]bold[/b], [i]italic[/i] and [url=/posts]a ' .
                    'link[/url]. People who closed it see it again ' .
                    'when you change the text.',
                    300,
                ],
                'offline' => [
                    'bool',
                    'Take the site offline',
                    '0',
                    'Visitors see the message below. You can still ' .
                    'browse while logged in.',
                ],
                'offline_message' => [
                    'area',
                    'Offline message',
                    'The board is down for maintenance. Please check ' .
                    'back soon.',
                    '',
                ],
            ],
        ],
        'layout' => [
            'Colors and header',
            [
                'scheme' => [
                    'select',
                    'Color scheme',
                    'blue',
                    'Each one has a light and a dark version.',
                    [
                        'blue' => 'Classic blue',
                        'graphite' => 'Graphite',
                        'green' => 'Phosphor green',
                        'burgundy' => 'Burgundy',
                        'github' => 'GitHub',
                        'nord' => 'Nord',
                        'solarized' => 'Solarized',
                        'gruvbox' => 'Gruvbox',
                        'catppuccin' => 'Catppuccin',
                        'everforest' => 'Everforest',
                    ],
                ],
                'theme' => [
                    'select',
                    'Light or dark',
                    'auto',
                    '',
                    [
                        'auto' => "Follow the reader's device",
                        'light' => 'Always light',
                        'dark' => 'Always dark',
                    ],
                ],
                'header_style' => [
                    'header',
                    'Header',
                    'art',
                    'The built-in ones follow your color scheme. They ' .
                    'stand still for readers whose device asks for ' .
                    'less movement.',
                    header_names(),
                ],
                'banner_file' => [
                    'banner',
                    'Banner image',
                    '',
                    'Fills the header, 128 px tall. About 1180 x 128 ' .
                    'works best.',
                ],
                'snow' => [
                    'check',
                    'Snow',
                    '0',
                    'Falls across the whole site, but not in the ' .
                    'control panel or for readers whose device asks ' .
                    'for less movement.',
                    'Let it snow',
                ],
            ],
        ],
        // shown on the Menu bar page, above the links
        'menu' => [
            'Menu bar look',
            [
                'menu_style' => [
                    'menu',
                    'Style',
                    'classic',
                    'For your blog and the tabs of this control panel. ' .
                    'All of them follow your color scheme. On phones ' .
                    'the links stay on one row that slides sideways.',
                    MENU_STYLES,
                ],
                'menu_sticky' => [
                    'bool',
                    'Keep it in view while scrolling',
                    '0',
                    'It stays at the top of the screen, on phones too. ' .
                    'The control panel always does this.',
                ],
                'menu_search' => [
                    'bool',
                    'Put the search box in the menu',
                    '0',
                    'Instead of the one in the box below it. Phones ' .
                    'keep that one, where there is more room.',
                ],
            ],
        ],
        'pages' => [
            'Front page and posts',
            [
                'home_full' => [
                    'number',
                    'Full entries on the front page',
                    '2',
                    '',
                ],
                'list_size' => [
                    'number',
                    'Posts per page in the post list',
                    '10',
                    '',
                ],
                'hot_replies' => [
                    'number',
                    'Replies for an orange "hot" folder',
                    '15',
                    '',
                ],
                'home_stats' => [
                    'bool',
                    'Show comment stats under front page posts',
                    '1',
                    'The comments themselves are on each post\'s own page.',
                ],
                'post_stats' => [
                    'bool',
                    'Show comment stats on each post\'s own page',
                    '1',
                    'Between the post and its comments. Pick what the ' .
                    'box shows below.',
                ],
                'stats_numbers' => [
                    'bool',
                    'Comment stats: totals',
                    '1',
                    'Comments, people, this week and words.',
                ],
                'stats_latest' => [
                    'bool',
                    'Comment stats: latest reply',
                    '1',
                    'Who replied last, with a short quote.',
                ],
                'stats_active' => [
                    'bool',
                    'Comment stats: most active people',
                    '0',
                    'The four people with the most comments on the post.',
                ],
                'dl_counts' => [
                    'bool',
                    'Show how often a file was downloaded',
                    '1',
                    'On pages with the Downloads template.',
                ],
            ],
        ],
        'bottom' => [
            'Online list and footer',
            [
                'show_online' => [
                    'bool',
                    'Show the "What\'s going on?" box',
                    '1',
                    '',
                ],
                'online_names' => [
                    'bool',
                    'Give guests a nickname there',
                    '1',
                    'Such as "Sleepy Daemon". Made up, new every day, ' .
                    'and never based on who they are.',
                ],
                'online_bots' => [
                    'bool',
                    'List crawlers there',
                    '1',
                    'Search engines and other bots from the last 24 ' .
                    'hours, by the name they give themselves.',
                ],
                'footer_text' => [
                    'text',
                    'Footer text',
                    '',
                    'For example a copyright line.',
                ],
            ],
        ],
        'comments' => [
            'Comments',
            [
                'comments_on' => [
                    'bool',
                    'Allow new comments',
                    '1',
                    'Turning this off closes comments on every post. ' .
                    'Each post also has its own setting.',
                ],
                'comments_show' => [
                    'bool',
                    'Show existing comments',
                    '1',
                    'Turn this off as well to remove comments from the ' .
                    'site completely. Nothing is deleted.',
                ],
                'moderation' => [
                    'select',
                    'Approval',
                    'first',
                    'Someone counts as known when the same email comes ' .
                    'back in the same browser.',
                    [
                        'none' => 'Post right away',
                        'first' => "Hold each person's first comment",
                        'all' => 'Hold every comment',
                    ],
                ],
                'require_email' => [
                    'bool',
                    'Require an email address',
                    '1',
                    'Emails are never shown. They are used for ' .
                    'Gravatar and, together with a cookie, for ' .
                    'recognizing returning readers.',
                ],
                'comment_gravatar' => [
                    'bool',
                    'Show Gravatars for commenters',
                    '1',
                    "Sends a hash of the commenter's email to " .
                    'gravatar.com when the page loads.',
                ],
                'close_days' => [
                    'number',
                    'Close comments after this many days',
                    '0',
                    '0 keeps them open.',
                ],
                'max_length' => [
                    'number',
                    'Longest comment, in characters',
                    '5000',
                    '',
                ],
                'flood_seconds' => [
                    'number',
                    'Seconds between comments from one address',
                    '30',
                    '',
                ],
            ],
        ],
        'spam' => [
            'Spam filter',
            [
                'spam_level' => [
                    'select',
                    'Filter',
                    'normal',
                    'Scores every comment from a reader. Clear spam ' .
                    'goes to the Spam tab, doubtful comments wait for ' .
                    'you, and nothing is deleted.',
                    [
                        'off' => 'Off',
                        'low' => 'Careful: only very clear spam',
                        'normal' => 'Normal',
                        'high' => 'Strict',
                    ],
                ],
                'max_links' => [
                    'number',
                    'Hold a comment with more links than',
                    '2',
                    '',
                ],
                'blocked_words' => [
                    'area',
                    'Send to spam if it contains',
                    '',
                    'One word, phrase, email or IP address per line.',
                ],
                'sfs' => [
                    'bool',
                    'Ask StopForumSpam',
                    '0',
                    "A free list of known spammers. Sends the reader's " .
                    'IP address and a scrambled form of their email. ' .
                    'Readers are told so below the comment form.',
                ],
                'akismet' => [
                    'bool',
                    'Ask Akismet',
                    '0',
                    'Judges the text itself. Sends the comment, name, ' .
                    'email, browser and IP address, and your ' .
                    'corrections when it was wrong. Readers are told ' .
                    'so below the comment form.',
                ],
                'akismet_key' => [
                    'secret',
                    'Akismet key',
                    '',
                    'From akismet.com. You choose the price for a ' .
                    'personal blog without ads. Stored encrypted. ' .
                    'Leave blank to keep the current one.',
                ],
            ],
        ],
        'captcha' => [
            'Captcha',
            [
                'captcha' => [
                    'select',
                    'Captcha for comments',
                    'image',
                    'You never see it while logged in. A hidden trap ' .
                    'field and a minimum typing time are always active.',
                    $show,
                ],
                'captcha_questions' => [
                    'area',
                    'Questions',
                    'What command lists files in a directory? | ' .
                    "ls\nWhat is the name of the superuser account on " .
                    'Linux? | root',
                    'For "Question and answer". One per line: Question ' .
                    '| answer. Separate accepted answers with a comma.',
                ],
                'captcha_length' => [
                    'number',
                    'Letters in the image',
                    '5',
                    'For "Image with letters". 4 to 8.',
                ],
                'captcha_site_key' => [
                    'text',
                    'Site key',
                    '',
                    'For Turnstile, hCaptcha or reCAPTCHA. You get ' .
                    'both keys from the provider.',
                ],
                'captcha_secret' => [
                    'secret',
                    'Secret key',
                    '',
                    'Stored but never shown again. Leave blank to keep ' .
                    'the current one.',
                ],
            ],
        ],
        'feeds' => [
            'Feed and search engines',
            [
                'feed_on' => [
                    'bool',
                    'Publish an RSS feed',
                    '1',
                    'At /feed.xml',
                ],
                'feed_full' => [
                    'bool',
                    'Put full posts in the feed',
                    '1',
                    'Otherwise the feed has excerpts only.',
                ],
                'feed_count' => ['number', 'Posts in the feed', '15', ''],
                'noindex' => [
                    'bool',
                    'Ask search engines not to list this site',
                    '0',
                    'Useful until you are ready to launch.',
                ],
            ],
        ],
        'email' => [
            'Email',
            [
                'mail_mode' => [
                    'select',
                    'How email is sent',
                    'off',
                    'External is the safer choice: internal needs ' .
                    'outgoing port 25, which many connections block, ' .
                    'and lands in spam more easily.',
                    [
                        'off' => 'Not at all',
                        'internal' => 'Internal: IMNS delivers it itself',
                        'smtp' => 'External: through an SMTP provider',
                    ],
                ],
                'smtp_provider' => [
                    'provider',
                    'Provider',
                    'custom',
                    'Picking one fills in the fields below. You can ' .
                    'still change them.',
                    array_map(fn($p) => $p['name'], mail_providers()),
                ],
                'smtp_host' => [
                    'text',
                    'Mail server (SMTP)',
                    '',
                    'Such as smtp.example.com.',
                ],
                'smtp_secure' => [
                    'select',
                    'Encryption',
                    'starttls',
                    '',
                    [
                        'starttls' => 'STARTTLS, usually port 587',
                        'tls' => 'TLS from the start, usually port 465',
                        'none' =>
                            'None, only for a mail server on your own network',
                    ],
                ],
                'smtp_port' => ['number', 'Port', '587', ''],
                'smtp_user' => [
                    'text',
                    'Username',
                    '',
                    'Often your full email address. Leave blank if the ' .
                    'server needs no login.',
                ],
                'smtp_pass' => [
                    'secret',
                    'Password',
                    '',
                    'Stored encrypted and never shown again. Leave ' .
                    'blank to keep the current one. Many providers ' .
                    'want an app password here.',
                ],
                'mail_from' => [
                    'text',
                    'Send from',
                    '',
                    'With a provider: an address it lets you send ' .
                    'from. With internal sending: an address at your ' .
                    'own domain.',
                ],
                'admin_email' => [
                    'text',
                    'Send notices to',
                    '',
                    'Your own address. Readers never see it.',
                ],
                'notify' => [
                    'select',
                    'New comments',
                    '0',
                    'Never sent for your own comments or for spam.',
                    [
                        '0' => 'Do not email me',
                        'pending' =>
                            'Email me when one is waiting for approval',
                        '1' => 'Email me about every comment',
                    ],
                ],
                'notify_security' => [
                    'bool',
                    'Security notices',
                    '1',
                    'Too many failed logins, and changes to your ' .
                    'password, email, two-factor login or login ' .
                    'options.',
                ],
                'notify_login' => [
                    'bool',
                    'New logins',
                    '0',
                    'Every time someone logs in to the control panel.',
                ],
                'follow_on' => [
                    'bool',
                    'Let readers follow replies',
                    '0',
                    'Adds a box to the comment form: "Email me when ' .
                    'someone replies". They confirm by email first and ' .
                    'can stop at any time.',
                ],
            ],
        ],
        'login' => [
            'Login options',
            [
                'login_days' => [
                    'select',
                    'Stay logged in',
                    '7',
                    'Counted from your last visit.',
                    [
                        '0' => 'Until I close the browser',
                        '1' => 'For 1 day',
                        '7' => 'For 7 days',
                        '30' => 'For 30 days',
                    ],
                ],
                'auth_mode' => [
                    'select',
                    'Who checks your login',
                    'internal',
                    'External login skips the IMNS password and ' .
                    'two-factor code, so the proxy is the only lock on ' .
                    'the control panel.',
                    [
                        'internal' => 'IMNS',
                        'external' => 'External, such as Authelia',
                    ],
                ],
                'auth_user' => [
                    'text',
                    'External username',
                    '',
                    'Only this user can open the control panel with ' .
                    'external login. ' .
                    (proxy_user() !== ''
                        ? 'Your proxy says you are: ' . proxy_user()
                        : 'Your proxy is not sending a username right now.'),
                ],
            ],
        ],
    ];
}

/** The default of every option. */
function setting_defaults(): array {
    static $d = null;
    // edited under Design > Menu bar
    if ($d === null) {
        $d = [
            'nav_menu' =>
                "Home | /\nAll posts | /posts\nCategories | " .
                "#cats\nPoll | #poll\nAbout | #about\nWho's online | " .
                '#online',
        ];
        foreach (setting_groups() as [, $f]) {
            foreach ($f as $k => $x) {
                $d[$k] = $x[2];
            }
        }
    }
    return $d;
}

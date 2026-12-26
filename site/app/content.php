<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/* Post HTML clean-up, BB codes, avatars. */

const LANGS = [
    'plaintext' => 'Plain text',
    'bash' => 'Bash',
    'shell' => 'Shell session',
    'php' => 'PHP',
    'sql' => 'SQL',
    'javascript' => 'JavaScript',
    'typescript' => 'TypeScript',
    'python' => 'Python',
    'xml' => 'HTML / XML',
    'css' => 'CSS',
    'json' => 'JSON',
    'yaml' => 'YAML',
    'ini' => 'INI / systemd / TOML',
    'nginx' => 'Nginx',
    'apache' => 'Apache',
    'dockerfile' => 'Dockerfile',
    'diff' => 'Diff',
    'c' => 'C',
    'cpp' => 'C++',
    'csharp' => 'C#',
    'go' => 'Go',
    'rust' => 'Rust',
    'java' => 'Java',
    'perl' => 'Perl',
    'ruby' => 'Ruby',
    'lua' => 'Lua',
    'makefile' => 'Makefile',
    'powershell' => 'PowerShell',
    'vim' => 'Vim script',
    'awk' => 'AWK',
];
/**
 * The name highlight.js uses for a language, from common short forms such as
 * "sh" or "yml".
 */
function lang(string $l): string {
    $l = strtolower($l);
    $l =
        [
            'sh' => 'bash',
            'js' => 'javascript',
            'ts' => 'typescript',
            'py' => 'python',
            'html' => 'xml',
            'yml' => 'yaml',
            'conf' => 'ini',
            'systemd' => 'ini',
            'toml' => 'ini',
            'docker' => 'dockerfile',
            'console' => 'shell',
            'text' => 'plaintext',
            'c++' => 'cpp',
            'c#' => 'csharp',
            'make' => 'makefile',
        ][$l] ?? $l;
    return isset(LANGS[$l]) ? $l : 'plaintext';
}

/**
 * A code block with its language on top. The code has to be escaped already.
 */
function code_box(string $escaped, string $lang): string {
    $lang = lang($lang);
    return '<div class="codew"><small class="codeh">' .
        ($lang === 'plaintext' ? 'Code' : e(LANGS[$lang])) .
        '</small><pre tabindex="0"><code class="language-' .
        $lang .
        '">' .
        $escaped .
        '</code></pre></div>';
}

/**
 * The start of a quote box. $who has to be escaped already. Close it with two
 * </div>.
 */
function quote_open(string $who): string {
    return '<div class="bbq"><small>Quote:</small><div>' .
        ($who !== ''
            ? '<small>Originally posted by <b>' . $who . '</b></small>'
            : '');
}

/**
 * Clean editor HTML before it is stored. Only listed tags and attributes
 * survive.
 */
function clean_html(string $html): string {
    $allowed = [
        'p' => [],
        'br' => [],
        'h3' => [],
        'h4' => [],
        'strong' => [],
        'em' => [],
        'u' => [],
        's' => [],
        'code' => [],
        'kbd' => [],
        'sub' => [],
        'sup' => [],
        'pre' => ['data-lang'],
        'ul' => [],
        'ol' => ['start'],
        'li' => [],
        'blockquote' => ['data-cite'],
        'a' => ['href', 'title'],
        'img' => ['src', 'alt', 'width', 'height'],
        'figure' => [],
        'figcaption' => [],
        'table' => [],
        'thead' => [],
        'tbody' => [],
        'tr' => [],
        'th' => ['colspan', 'rowspan'],
        'td' => ['colspan', 'rowspan'],
        'hr' => ['class'],
    ];
    $rename = [
        'b' => 'strong',
        'i' => 'em',
        'strike' => 's',
        'del' => 's',
        'div' => 'p',
        'h1' => 'h3',
        'h2' => 'h3',
        'h5' => 'h4',
        'h6' => 'h4',
    ];
    // Typed [code=bash]...[/code] becomes a real code block, except inside
    // existing ones.
    $parts = preg_split(
        '~(<pre\b.*?</pre>)~is',
        $html,
        -1,
        PREG_SPLIT_DELIM_CAPTURE,
    );
    foreach ($parts as $i => $p) {
        if ($i % 2 === 0) {
            $parts[$i] = preg_replace_callback(
                '~\[code(?:=([\w+#-]+))?\](.*?)\[/code\]~is',
                function ($m) {
                    $t = preg_replace(
                        ['~<br\s*/?>~i', '~</(p|div|li)>\s*~i'],
                        "\n",
                        $m[2],
                    );
                    return '</p><pre data-lang="' .
                        lang($m[1] ?: 'plaintext') .
                        '">' .
                        str_replace(
                            ['&nbsp;', "\u{a0}"],
                            ' ',
                            trim(strip_tags($t), "\n"),
                        ) .
                        '</pre><p>';
                },
                $p,
            );
        }
    }
    $html = implode('', $parts);
    if (trim($html) === '') {
        return '';
    }
    $doc = new DOMDocument();
    $old = libxml_use_internal_errors(true);
    $doc->loadHTML(
        '<?xml encoding="UTF-8"><html><body><div id="r">' .
            $html .
            '</div></body></html>',
        LIBXML_HTML_NODEFDTD,
    );
    libxml_clear_errors();
    libxml_use_internal_errors($old);
    $src = $doc->getElementsByTagName('body')->item(0);
    $out = new DOMDocument('1.0', 'UTF-8');
    $root = $out->appendChild($out->createElement('div'));
    $walk = function (DOMNode $from, DOMNode $to, bool $pre) use (
        &$walk,
        $allowed,
        $rename,
        $out,
    ): void {
        foreach ($from->childNodes as $n) {
            if ($n instanceof DOMText) {
                $to->appendChild($out->createTextNode($n->nodeValue));
                continue;
            }
            if (!($n instanceof DOMElement)) {
                continue;
            }
            $t = strtolower($n->nodeName);
            if (
                in_array(
                    $t,
                    [
                        'script',
                        'style',
                        'iframe',
                        'object',
                        'embed',
                        'svg',
                        'math',
                        'template',
                        'noscript',
                        'form',
                        'input',
                        'button',
                        'textarea',
                        'select',
                        'meta',
                        'link',
                    ],
                    true,
                )
            ) {
                continue;
            }
            if ($t === 'div' && !$pre) {
                foreach ($n->childNodes as $k) {
                    if (
                        in_array(
                            strtolower($k->nodeName),
                            [
                                'div',
                                'p',
                                'pre',
                                'ul',
                                'ol',
                                'table',
                                'blockquote',
                                'figure',
                                'h1',
                                'h2',
                                'h3',
                                'h4',
                                'hr',
                            ],
                            true,
                        )
                    ) {
                        $to->appendChild($out->createTextNode("\n"));
                        $walk($n, $to, false);
                        continue 2;
                    }
                }
            }
            $t = $rename[$t] ?? $t;
            if ($pre) {
                if ($t === 'br') {
                    $to->appendChild($out->createTextNode("\n"));
                } else {
                    $walk($n, $to, true);
                }
                continue;
            }
            if (!isset($allowed[$t]) || $n->getAttribute('id') === 'r') {
                $walk($n, $to, false);
                continue;
            }
            $el = $out->createElement($t);
            foreach ($allowed[$t] as $a) {
                if (!$n->hasAttribute($a)) {
                    continue;
                }
                $v = trim($n->getAttribute($a));
                if (
                    ($a === 'href' || $a === 'src') &&
                    !safe_url($v, $a === 'src')
                ) {
                    continue;
                }
                if ($a === 'class' && $v !== 'more') {
                    continue;
                }
                if ($a === 'data-lang') {
                    $v = lang($v);
                }
                if (
                    in_array(
                        $a,
                        ['width', 'height', 'colspan', 'rowspan', 'start'],
                        true,
                    ) &&
                    !ctype_digit($v)
                ) {
                    continue;
                }
                $el->setAttribute($a, $v);
            }
            if ($t === 'img' && !$el->hasAttribute('src')) {
                continue;
            }
            $to->appendChild($el);
            $walk($n, $el, $t === 'pre');
        }
    };
    $walk($src, $root, false);
    // Wrap loose inline content at the top level in paragraphs.
    $blocks = [
        'p',
        'h3',
        'h4',
        'pre',
        'ul',
        'ol',
        'blockquote',
        'figure',
        'table',
        'hr',
    ];
    $res = '';
    $loose = '';
    $flush = function () use (&$res, &$loose) {
        if (trim(strip_tags($loose, '<img>')) !== '') {
            $res .= '<p>' . trim($loose) . '</p>';
        }
        $loose = '';
    };
    foreach ($root->childNodes as $n) {
        $h = $out->saveHTML($n);
        if ($n instanceof DOMElement && in_array($n->nodeName, $blocks, true)) {
            $flush();
            if (
                $n->nodeName === 'p' &&
                preg_match(
                    '~<(p|pre|ul|ol|blockquote|figure|table|h3|h4)\b~',
                    substr($h, 2),
                )
            ) {
                $h = preg_replace('~^<p>|</p>$~', '', $h);
            }
            $res .= $h . "\n";
        } else {
            $loose .= $h;
        }
    }
    $flush();
    return trim(
        preg_replace('~<p>(\s|&nbsp;|\x{a0}|<br>)*</p>\s*~u', '', $res),
    );
}

/** May this address be used in a post? Keeps out javascript: and the like. */
function safe_url(string $u, bool $img = false): bool {
    if ($u === '' || preg_match('~[\x00-\x20]~', $u)) {
        return false;
    }
    return (bool) preg_match(
        $img ? '~^(https?://|/(?!/))~i' : '~^(https?://|mailto:|/(?!/)|#)~i',
        $u,
    );
}

/** Turn stored post HTML into what readers see. */
function render_post(string $html): string {
    $parts = preg_split(
        '~(<pre\b[^>]*>.*?</pre>|<code>.*?</code>)~is',
        $html,
        -1,
        PREG_SPLIT_DELIM_CAPTURE,
    );
    $keep = [];
    $s = '';
    foreach ($parts as $i => $p) {
        if ($i % 2 === 0) {
            $s .= $p;
            continue;
        }
        if (
            preg_match('~^<pre(?: data-lang="([^"]*)")?>(.*)</pre>$~is', $p, $m)
        ) {
            $p = code_box($m[2], $m[1] ?: 'plaintext');
        }
        $s .= "\x02" . count($keep) . "\x03";
        $keep[] = $p;
    }
    $s = preg_replace_callback(
        '~<blockquote(?: data-cite="([^"]*)")?>~',
        fn($m) => quote_open($m[1] ?? ''),
        $s,
    );
    $s = str_replace(
        ['</blockquote>', '<table>', '</table>', '<hr class="more">'],
        [
            '</div></div>',
            '<div class="scroll"><table>',
            '</table></div>',
            '<span id="more"></span>',
        ],
        $s,
    );
    $s = preg_replace_callback(
        '~(?:<p>\s*)?\[poll=(\d+)\](?:\s*</p>)?~',
        fn($m) => ($p = get_poll((int) $m[1]))
            ? '<div class="box inpoll"><div class="cat">Poll</div>' .
                poll_html($p, 'p') .
                '</div>'
            : '',
        $s,
    );
    $s = apply_tags($s, false);
    return preg_replace_callback(
        '~\x02(\d+)\x03~',
        fn($m) => $keep[(int) $m[1]],
        $s,
    );
}

/** Your own BB codes, read once per request. */
function custom_tags(): array {
    static $t = null;
    return $t ??= rows('SELECT * FROM custom_tags ORDER BY tag');
}

/**
 * preg_replace_callback that hands the text back unchanged when a pattern gives
 * up on it, so odd input can never break a page.
 */
function swap(string $re, callable $f, string $s, ?int &$n = 0): string {
    $r = preg_replace_callback($re, $f, $s, -1, $n);
    if ($r === null) {
        $n = 0;
        return $s;
    }
    return $r;
}

/** Replaces your own BB codes with their HTML, up to five deep. */
function apply_tags(string $s, bool $comment): string {
    foreach (custom_tags() as $t) {
        if ($comment && !$t['in_comments']) {
            continue;
        }
        $n = preg_quote($t['tag'], '~');
        if (!str_contains(strtolower($s), '[' . $t['tag'])) {
            continue;
        }
        $opt = $t['takes_option'] ? '(?:=([^\]<]*))?' : '()';
        if ($t['is_block'] && !$comment) {
            $s =
                preg_replace(
                    ["~<p>\s*(\[$n(?:=[^\]<]*)?\])~i", "~(\[/$n\])\s*</p>~i"],
                    ['$1<p>', '</p>$1'],
                    $s,
                ) ?? $s;
        }
        for ($i = 0; $i < 5; $i++) {
            // nested uses
            $s = swap(
                "~\[$n$opt\]((?:[^\[]++|\[(?!$n(?:=|\])|/$n\]))*+)\[/$n\]~is",
                function ($m) use ($t) {
                    $text = html_entity_decode(
                        trim(strip_tags($m[2])),
                        ENT_QUOTES,
                        'UTF-8',
                    );
                    $o = html_entity_decode(
                        preg_replace('~\x02\d+\x03~', '', $m[1]),
                        ENT_QUOTES,
                        'UTF-8',
                    );
                    // browsers skip tabs and line breaks here
                    if (
                        preg_match(
                            '~^(javascript|data|vbscript):~i',
                            (string) preg_replace('~[\x00-\x20]+~', '', $o),
                        )
                    ) {
                        $o = '';
                    }
                    return strtr($t['html'], [
                        '{param}' => $m[2],
                        '{option}' => e($o),
                        '{text}' => rawurlencode($text),
                        '{urloption}' => rawurlencode($o),
                    ]);
                },
                $s,
                $count,
            );
            if (!$count) {
                break;
            }
        }
    }
    return preg_replace('~<p>\s*</p>~', '', $s) ?? $s;
}

/** Comments are plain text with BB codes; everything is escaped first. */
function render_comment(string $text): string {
    $keep = [];
    $s = swap(
        '~\[code(?:=([\w+#-]+))?\]\n?(.*?)\n?\[/code\]\n?~is',
        function ($m) use (&$keep) {
            $keep[] = code_box(e($m[2]), $m[1] ?: 'plaintext');
            return "\x02" . (count($keep) - 1) . "\x03";
        },
        str_replace(["\x02", "\x03"], '', $text),
    );
    $s = e($s);
    $link = fn($u, $t) => '<a href="' .
        $u .
        '" rel="nofollow ugc noopener">' .
        $t .
        '</a>';
    $s = swap(
        '~\[url=(https?://[^\]\s]+)\](.*?)\[/url\]~is',
        function ($m) use (&$keep, $link) {
            $keep[] = $link($m[1], strip_tags($m[2]));
            return "\x02" . (count($keep) - 1) . "\x03";
        },
        $s,
    );
    $s = swap(
        '~https?://[^\s\[\]\x02]+[^\s\[\]\x02.,;:!?)]~i',
        fn($m) => $link($m[0], $m[0]),
        $s,
    );
    foreach (['b' => 'b', 'i' => 'i', 'u' => 'u', 's' => 's'] as $c => $t) {
        $s = swap("~\[$c\](.*?)\[/$c\]~is", fn($m) => "<$t>$m[1]</$t>", $s);
    }
    for ($i = 0; $i < 5; $i++) {
        $s = swap(
            '~\[quote(?:=([^\]]{1,60}))?\]\n?((?:[^\[]++|\[(?!quote|/' .
                'quote\]))*+)\[/quote\]\n?~is',
            fn($m) => quote_open($m[1]) .
                preg_replace('~\n\z~', '', $m[2]) .
                '</div></div>',
            $s,
            $n,
        );
        if (!$n) {
            break;
        }
    }
    $s = apply_tags($s, true);
    $s = swap('~\x02(\d+)\x03~', fn($m) => $keep[(int) $m[1]] ?? '', $s);
    return '<div class="ctext">' . $s . '</div>';
}

/** A short plain text of a post: its summary, or else the first words. */
function excerpt_of(array $p, int $n = 180): string {
    if ($p['excerpt'] !== '') {
        return $p['excerpt'];
    }
    $t = preg_replace(
        [
            '~<pre\b.*?</pre>~is',
            '~\[/?[a-z]+(?:=[^\]]*)?\]~i',
            '~</(p|li|h\d|figcaption)>~i',
        ],
        ['', '', ' '],
        $p['body'],
    );
    $t = trim(
        preg_replace(
            '/\s+/u',
            ' ',
            html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8'),
        ),
    );
    return mb_strlen($t) > $n
        ? rtrim(preg_replace('/\s+\S*$/u', '', mb_substr($t, 0, $n)), '.,;: ') .
                '...'
        : $t;
}

/* ---- Avatars ---- */
/** The drawn face for people without an avatar. */
function face(string $bg = '#8fa5cb', string $fg = '#d9531e'): string {
    return '<svg viewBox="0 0 64 64" aria-hidden="true"><path fill="' .
        $bg .
        '" d="M0 0h64v64H0z"/><path fill="' .
        $fg .
        '" d="M8 64c0-18 10-24 24-24s24 6 24 24z"/><circle cx="32" ' .
        'cy="26" r="14" fill="#f0c9a4"/><path fill="#3a2a22" d="M17 ' .
        '25c0-18 30-18 30 0-6-6-22-8-30 0z"/><g fill="none" ' .
        'stroke="#1b2238" stroke-width="2"><circle cx="26" cy="28" ' .
        'r="5"/><circle cx="38" cy="28" r="5"/></g></svg>';
}

/** The address of someone's Gravatar. It holds a hash, not the email itself. */
function gravatar(string $email, int $px = 128): string {
    return 'https://www.gravatar.com/avatar/' .
        hash('sha256', strtolower(trim($email))) .
        "?s=$px&d=identicon&r=g";
}

/** An avatar image. */
function img_avatar(string $src): string {
    return '<img src="' .
        e($src) .
        '" width="64" height="64" alt="" loading="lazy" ' .
        'referrerpolicy="no-referrer">';
}

/** The avatar of someone with an account. */
function avatar_user(array $u): string {
    if ($u['avatar_type'] === 'upload' && $u['avatar_file'] !== '') {
        return img_avatar(url('/uploads/' . $u['avatar_file']));
    }
    if ($u['avatar_type'] === 'gravatar') {
        return img_avatar(gravatar($u['gravatar_email'] ?: $u['email']));
    }
    return face();
}

/** The avatar next to a comment. */
function avatar_comment(array $c): string {
    if ($c['user_id']) {
        static $us = [];
        $u = $us[$c['user_id']] ??= row('SELECT * FROM users WHERE id=?', [
            $c['user_id'],
        ]);
        if ($u) {
            return avatar_user($u);
        }
    }
    if (on('comment_gravatar') && $c['email'] !== '') {
        return img_avatar(gravatar($c['email']));
    }
    $h = crc32($c['author']) % 6;
    return face(
        ['#c9b48f', '#9fc0b0', '#b7a3cc', '#8fa5cb', '#ccb0a3', '#a8b38a'][$h],
        ['#47609a', '#7a3d5c', '#2f7a5e', '#8a5a1f', '#33506b', '#6b3a3a'][$h],
    );
}

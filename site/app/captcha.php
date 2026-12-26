<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/*
 * The captcha on the comment form: a drawn image, a question of your own, or an
 * outside service.
 */
const CAPTCHA_HOSTS = [
    'turnstile' => [
        'https://challenges.cloudflare.com/turnstile/v0/api.js',
        'cf-turnstile',
        'cf-turnstile-response',
        'https://challenges.cloudflare.com/turnstile/v0/siteverify',
        'https://challenges.cloudflare.com',
    ],
    'hcaptcha' => [
        'https://js.hcaptcha.com/1/api.js',
        'h-captcha',
        'h-captcha-response',
        'https://api.hcaptcha.com/siteverify',
        'https://hcaptcha.com https://*.hcaptcha.com',
    ],
    'recaptcha' => [
        'https://www.google.com/recaptcha/api.js',
        'g-recaptcha',
        'g-recaptcha-response',
        'https://www.google.com/recaptcha/api/siteverify',
        'https://www.google.com/recaptcha/ https://www.gstatic.com/recaptcha/',
    ],
];
/**
 * What is actually in use: falls back to the image when keys or questions are
 * missing, so comments are never left unprotected.
 */
function captcha_type(): string {
    $t = setting('captcha');
    if (
        isset(CAPTCHA_HOSTS[$t]) &&
        (setting('captcha_site_key') === '' || setting('captcha_secret') === '')
    ) {
        return 'image';
    }
    if ($t === 'question' && !pairs(setting('captcha_questions'))) {
        return 'image';
    }
    return $t;
}

/** The captcha as it appears in a form. */
function captcha_field(): string {
    $t = captcha_type();
    if ($t === 'none') {
        return '';
    }
    // site.js sets the widget's light or dark theme to match the page, then
    // loads the provider's script
    if (isset(CAPTCHA_HOSTS[$t])) {
        return '<div class="captcha" data-src="' .
            e(CAPTCHA_HOSTS[$t][0]) .
            '"><div class="' .
            CAPTCHA_HOSTS[$t][1] .
            '" data-sitekey="' .
            e(setting('captcha_site_key')) .
            '"></div></div>';
    }
    if ($t === 'question') {
        $q = pairs(setting('captcha_questions'));
        $i = array_rand($q);
        $_SESSION['captcha'] = $q[$i][1];
        return '<p class="captcha"><label for="cap"><b>' .
            e($q[$i][0]) .
            '</b></label><br><input id="cap" name="cap" ' .
            'autocomplete="off" required></p>';
    }
    return '<div class="captcha"><label for="cap"><b>Type the letters in the ' .
        'image</b></label><div class="caprow"><img src="' .
        e(url('/captcha.png', ['r' => bin2hex(random_bytes(4))])) .
        '" width="210" height="64" alt="Image with letters to type">' .
        '<button type="button" class="btn" data-newcap>New ' .
        'image</button></div><input id="cap" name="cap" ' .
        'autocomplete="off" autocapitalize="off" spellcheck="false" ' .
        'required></div>';
}

/** Checks the answer. True, or a message for the reader. */
function captcha_ok(): bool|string {
    $t = captcha_type();
    if ($t === 'none') {
        return true;
    }
    if (isset(CAPTCHA_HOSTS[$t])) {
        [, , $field, $verify] = CAPTCHA_HOSTS[$t];
        $token = post($field);
        if ($token === '') {
            return 'Complete the captcha first.';
        }
        $body = http_build_query([
            'secret' => setting('captcha_secret'),
            'response' => $token,
            'remoteip' => ip(),
        ]);
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => 'Content-Type: application/x-www-form-urlencoded',
                'content' => $body,
                'timeout' => 8,
                'ignore_errors' => true,
            ],
        ]);
        $r = json_decode(
            (string) @file_get_contents($verify, false, $ctx),
            true,
        );
        if (!is_array($r)) {
            return 'The captcha service did not answer. Try again in a minute.';
        }
        return !empty($r['success'])
            ? true
            : 'The captcha check failed. Try again.';
    }
    // each challenge works once
    $want = (string) ($_SESSION['captcha'] ?? '');
    unset($_SESSION['captcha']);
    $got = mb_strtolower(post('cap'));
    if ($want !== '' && $got !== '') {
        foreach (explode(',', mb_strtolower($want)) as $w) {
            if (trim($w) === $got) {
                return true;
            }
        }
    }
    return 'The captcha answer was not right. Try the new one.';
}

/** Draws the image with letters and remembers them in the session. */
function captcha_png(): never {
    $chars = 'ABCDEFGHJKLMNPRTUVWXY346789';
    $n = num('captcha_length', 4, 8);
    $s = '';
    for ($i = 0; $i < $n; $i++) {
        $s .= $chars[random_int(0, strlen($chars) - 1)];
    }
    $_SESSION['captcha'] = $s;
    session_write_close();
    $w = 210;
    $h = 64;
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 225, 228, 242));
    for ($i = 0; $i < 7; $i++) {
        imagesetthickness($im, random_int(1, 2));
        imageline(
            $im,
            random_int(0, $w),
            random_int(0, $h),
            random_int(0, $w),
            random_int(0, $h),
            imagecolorallocate(
                $im,
                random_int(140, 190),
                random_int(150, 190),
                random_int(190, 220),
            ),
        );
    }
    $step = ($w - 20) / $n;
    for ($i = 0; $i < $n; $i++) {
        $g = imagecreatetruecolor(13, 17);
        $k = imagecolorallocate($g, 1, 2, 3);
        imagefill($g, 0, 0, $k);
        imagecolortransparent($g, $k);
        imagestring(
            $g,
            5,
            2,
            0,
            $s[$i],
            imagecolorallocate(
                $g,
                random_int(10, 90),
                random_int(20, 80),
                random_int(60, 150),
            ),
        );
        $r = imagerotate($g, random_int(-22, 22), $k);
        imagecolortransparent($r, $k);
        $gw = (int) min($step * 1.15, 34);
        $gh = random_int(42, 52);
        imagecopyresized(
            $im,
            $r,
            (int) (10 + $i * $step),
            random_int(2, $h - $gh - 2),
            0,
            0,
            $gw,
            $gh,
            imagesx($r),
            imagesy($r),
        );
    }
    for ($i = 0; $i < 260; $i++) {
        imagesetpixel(
            $im,
            random_int(0, $w - 1),
            random_int(0, $h - 1),
            imagecolorallocate(
                $im,
                random_int(60, 160),
                random_int(70, 160),
                random_int(110, 200),
            ),
        );
    }
    header('Content-Type: image/png');
    header('Cache-Control: no-store');
    imagepng($im);
    exit();
}

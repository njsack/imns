<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/*
 * Takes hidden details out of images: where and when a photo was taken, the
 * camera, comments, previews, and anything after the picture.
 * The picture itself is copied byte for byte, so nothing is lost. Only rotation
 * and color information stay.
 */

/** The cleaned file, or null when the file is damaged. */
function strip_image(string $d): ?string {
    if (str_starts_with($d, "\xFF\xD8")) {
        return strip_jpeg($d);
    }
    if (str_starts_with($d, "\x89PNG\r\n\x1a\n")) {
        return strip_png($d);
    }
    if (str_starts_with($d, 'RIFF') && substr($d, 8, 4) === 'WEBP') {
        return strip_webp($d);
    }
    if (str_starts_with($d, 'GIF8')) {
        return strip_gif($d);
    }
    return null;
}

/** Rotation from EXIF data: 1 is upright, 2 to 8 are turned or mirrored. */
function exif_turn(string $t): int {
    if (str_starts_with($t, "Exif\0\0")) {
        $t = substr($t, 6);
    }
    [$s, $l] = str_starts_with($t, 'II') ? ['v', 'V'] : ['n', 'N'];
    if (strlen($t) < 10 || !in_array(substr($t, 0, 2), ['II', 'MM'], true)) {
        return 1;
    }
    $at = unpack($l, $t, 4)[1];
    if ($at + 2 > strlen($t)) {
        return 1;
    }
    for (
        $i = 0, $n = unpack($s, $t, $at)[1];
        $i < $n && $at + 14 + $i * 12 <= strlen($t);
        $i++
    ) {
        if (unpack($s, $t, $at + 2 + $i * 12)[1] === 0x0112) {
            $v = unpack($s, $t, $at + 10 + $i * 12)[1];
            return $v >= 1 && $v <= 8 ? $v : 1;
        }
    }
    return 1;
}

/** EXIF data that says nothing but the rotation. */
function exif_only_turn(int $turn): string {
    return "MM\0*" .
        pack('N', 8) .
        pack('n', 1) .
        pack('nnNnn', 0x0112, 3, 1, $turn, 0) .
        pack('N', 0);
}

/** JPEG: keeps the picture, its colors and its rotation. */
function strip_jpeg(string $d): ?string {
    $len = strlen($d);
    $i = 2;
    $head = '';
    $out = '';
    $turn = 1;
    $seen = false;
    while ($i < $len) {
        if ($d[$i] !== "\xFF") {
            return null;
        }
        while ($i < $len && $d[$i] === "\xFF") {
            $i++;
        }
        if ($i >= $len) {
            break;
        }
        $m = ord($d[$i++]);
        // the end; phones like to put videos and extra pictures behind it
        if ($m === 0xd9) {
            break;
        }
        if ($m === 0x01 || ($m >= 0xd0 && $m <= 0xd7)) {
            continue;
        }
        if (
            $i + 2 > $len ||
            ($n = unpack('n', $d, $i)[1]) < 2 ||
            $i + $n > $len
        ) {
            return null;
        }
        $b = substr($d, $i + 2, $n - 2);
        $i += $n;
        // without its preview
        if ($m === 0xe0) {
            if (str_starts_with($b, "JFIF\0") && strlen($b) >= 12) {
                $head = "\xFF\xE0" . pack('n', 16) . substr($b, 0, 12) . "\0\0";
            }
            continue;
        }
        if ($m === 0xe1 && str_starts_with($b, "Exif\0\0")) {
            $turn = exif_turn($b);
        }
        if (
            ($m >= 0xe1 &&
                $m <= 0xef &&
                !($m === 0xe2 && str_starts_with($b, "ICC_PROFILE\0")) &&
                !($m === 0xee && str_starts_with($b, 'Adobe'))) ||
            $m === 0xfe
        ) {
            continue;
        }
        $out .= "\xFF" . chr($m) . pack('n', $n) . $b;
        if ($m === 0xda) {
            // picture data runs until the next real marker
            $seen = true;
            $end = preg_match(
                '/\xFF[^\x00\xD0-\xD7\xFF]/',
                $d,
                $x,
                PREG_OFFSET_CAPTURE,
                $i,
            )
                ? $x[0][1]
                : $len;
            $out .= substr($d, $i, $end - $i);
            $i = $end;
        }
    }
    if (!$seen) {
        return null;
    }
    $e = $turn > 1 ? "Exif\0\0" . exif_only_turn($turn) : '';
    return "\xFF\xD8" .
        $head .
        ($e !== '' ? "\xFF\xE1" . pack('n', strlen($e) + 2) . $e : '') .
        $out .
        "\xFF\xD9";
}

/**
 * PNG: keeps only the parts on the list, so new kinds of hidden data are
 * dropped too.
 */
function strip_png(string $d): ?string {
    $keep = [
        'IHDR',
        'PLTE',
        'IDAT',
        'tRNS',
        'gAMA',
        'cHRM',
        'sRGB',
        'iCCP',
        'cICP',
        'sBIT',
        'bKGD',
        'hIST',
        'pHYs',
        'acTL',
        'fcTL',
        'fdAT',
    ];
    $chunk = fn($t, $b) => pack('N', strlen($b)) .
        $t .
        $b .
        pack('N', crc32($t . $b));
    $out = substr($d, 0, 8);
    $turn = 1;
    $len = strlen($d);
    for ($i = 8; $i + 12 <= $len; $i += $n + 12) {
        $n = unpack('N', $d, $i)[1];
        $t = substr($d, $i + 4, 4);
        if ($i + $n + 12 > $len) {
            return null;
        }
        if ($t === 'IEND') {
            return $out .
                ($turn > 1 ? $chunk('eXIf', exif_only_turn($turn)) : '') .
                $chunk('IEND', '');
        }
        if ($t === 'eXIf') {
            $turn = exif_turn(substr($d, $i + 8, $n));
        }
        if (in_array($t, $keep, true)) {
            $out .= substr($d, $i, $n + 12);
        }
    }
    return null;
}

/** WebP: the same, with a list of parts to keep. */
function strip_webp(string $d): ?string {
    $out = '';
    $turn = 1;
    $x = null;
    $end = min(strlen($d), unpack('V', $d, 4)[1] + 8);
    for ($i = 12; $i + 8 <= $end; $i += 8 + $n + ($n & 1)) {
        $t = substr($d, $i, 4);
        $n = unpack('V', $d, $i + 4)[1];
        if ($i + 8 + $n > $end) {
            return null;
        }
        $b = substr($d, $i + 8, $n);
        if ($t === 'EXIF') {
            $turn = exif_turn($b);
        }
        if ($t === 'VP8X') {
            if ($n < 10) {
                return null;
            }
            $x = strlen($out) + 8;
            $b[0] = chr(ord($b[0]) & ~0x0c);
        }
        if (
            in_array(
                $t,
                ['VP8X', 'VP8 ', 'VP8L', 'ALPH', 'ANIM', 'ANMF', 'ICCP'],
                true,
            )
        ) {
            $out .= $t . pack('V', $n) . $b . ($n & 1 ? "\0" : '');
        }
    }
    if ($out === '') {
        return null;
    }
    if ($turn > 1 && $x !== null) {
        $out[$x] = chr(ord($out[$x]) | 0x08);
        $e = exif_only_turn($turn);
        $out .= 'EXIF' . pack('V', strlen($e)) . $e;
    }
    return 'RIFF' . pack('V', strlen($out) + 4) . 'WEBP' . $out;
}

/** GIF: keeps the frames with their timing and looping. */
function strip_gif(string $d): ?string {
    $len = strlen($d);
    if ($len < 14) {
        return null;
    }
    $table = fn(int $f) => $f & 0x80 ? 3 * (2 << ($f & 7)) : 0;
    // past a chain of small blocks
    $skip = function (int $i) use ($d, $len): int {
        while ($i < $len && ($n = ord($d[$i])) > 0) {
            $i += $n + 1;
        }
        return $i + 1;
    };
    $i = 13 + $table(ord($d[10]));
    $out = substr($d, 0, $i);
    $seen = false;
    while ($i < $len) {
        $from = $i;
        $t = $d[$i];
        if ($t === ';') {
            break;
        }
        if ($t === ',') {
            if ($i + 11 > $len) {
                return null;
            }
            $i = $skip($i + 11 + $table(ord($d[$i + 9])));
            if ($i > $len) {
                return null;
            }
            $out .= substr($d, $from, $i - $from);
            $seen = true;
        } elseif ($t === '!' && $i + 2 < $len) {
            $i = $skip($i + 2);
            if ($i > $len) {
                return null;
            }
            $k = ord($d[$from + 1]);
            // timing and looping
            if (
                $k === 0xf9 ||
                $k === 0x01 ||
                ($k === 0xff &&
                    in_array(
                        substr($d, $from + 3, 11),
                        ['NETSCAPE2.0', 'ANIMEXTS1.0'],
                        true,
                    ))
            ) {
                $out .= substr($d, $from, $i - $from);
            }
        } else {
            return null;
        }
    }
    return $seen ? $out . ';' : null;
}

/**
 * Clean a file where it is. True: changed, false: it was clean already, null:
 * damaged or not writable, and left alone.
 */
function clean_image(string $file): ?bool {
    $d = @file_get_contents($file);
    $new = $d === false ? null : strip_image($d);
    if ($new === null) {
        return null;
    }
    if ($new === $d) {
        return false;
    }
    $a = @getimagesizefromstring($d);
    $b = @getimagesizefromstring($new);
    if (!$b || !$a || [$a[0], $a[1], $a[2]] !== [$b[0], $b[1], $b[2]]) {
        return null;
    }
    // swapped in whole, so a full disk cannot leave half a picture
    $tmp = dirname($file) . '/.clean-' . bin2hex(random_bytes(6));
    if (
        @file_put_contents($tmp, $new) !== strlen($new) ||
        !@chmod($tmp, 0644) ||
        !@rename($tmp, $file)
    ) {
        @unlink($tmp);
        return null;
    }
    clearstatcache(true, $file);
    return true;
}

/** Every image in the uploads folder. */
function uploaded_images(): array {
    return array_values(
        array_filter(
            glob(UPLOADS . '/*') ?: [],
            fn($f) => is_file($f) &&
                !is_link($f) &&
                preg_match('/\.(jpe?g|png|gif|webp)$/i', $f),
        ),
    );
}

/**
 * The button on the Images page. Stops after 20 seconds; pressing it again
 * carries on.
 */
function clean_old_images(): void {
    $end = time() + 20;
    $done = 0;
    $bad = [];
    foreach (uploaded_images() as $f) {
        if (time() > $end) {
            flash(
                "$done images cleaned so far. Press the button again to " .
                    'carry on.',
                'warn',
            );
            return;
        }
        $r = clean_image($f);
        if ($r === null) {
            $bad[] = basename($f);
        }
        if ($r) {
            $done++;
            q('UPDATE media SET size=? WHERE file=?', [
                filesize($f),
                basename($f),
            ]);
        }
    }
    if ($bad) {
        flash(
            "$done images cleaned. These could not be, so replace or " .
                'delete them: ' .
                implode(', ', array_slice($bad, 0, 10)) .
                (count($bad) > 10 ? ' and ' . count($bad) - 10 . ' more' : '') .
                '.',
            'warn',
        );
        return;
    }
    save_setting('old_images', '0');
    flash(
        $done
            ? "$done image" .
                ($done === 1 ? '' : 's') .
                ' cleaned. All your images are free of hidden details now.'
            : 'Your images had no hidden details.',
    );
}

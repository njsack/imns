<?php
// SPDX-License-Identifier: MIT
// Copyright (c) 2026 njsack
declare(strict_types=1);
/*
 * Built-in header artwork. Each one is an SVG that fits a 128 px tall header,
 * moved by headers.css.
 * To add one: write a function here, list it in header_arts(), and add its
 * movement to headers.css.
 * Without movement (readers can ask their device for that) every drawing still
 * has to look finished.
 */

/** Every drawing: its key => name and function. */
function header_arts(): array {
    return [
        'art' => ['Terminal and server', 'art_servers'],
        'boot' => ['Boot messages', 'art_boot'],
        'code' => ['Script being typed', 'art_code'],
        'monitor' => ['System monitor', 'art_monitor'],
        'git' => ['Git branches', 'art_git'],
        'network' => ['Server network', 'art_network'],
        'rain' => ['Falling commands', 'art_rain'],
        'penguin' => ['Penguin at work', 'art_penguin'],
    ];
}

/** The choices in the control panel. */
function header_names(): array {
    return array_map(fn($a) => $a[0], header_arts()) + [
        'image' => 'My banner image',
        'plain' => 'Plain gradient',
    ];
}

/** The drawing for a style, or nothing. */
function header_art(string $style): string {
    $f = header_arts()[$style][1] ?? null;
    return $f ? $f() : '';
}

/**
 * A small window with a title bar. $id keeps its clip path apart from others on
 * the page.
 */
function art_window(
    string $id,
    int $x,
    int $w,
    string $title,
    string $in,
): string {
    return "<svg viewBox=\"0 0 520 128\" class=\"ha ha-$id\" " .
        "aria-hidden=\"true\"><defs><clipPath id=\"hc-$id\"><path d=\"M" .
        ($x + 1) .
        ' 33h' .
        ($w - 2) .
        'v85H' .
        ($x + 1) .
        "z\"/></clipPath></defs>" .
        '<path class="shade" d="M' .
        ($x + 4) .
        ' 118h' .
        ($w - 2) .
        'l10 10H' .
        ($x + 14) .
        'z"/>' .
        "<rect class=\"scr\" x=\"$x\" y=\"14\" width=\"$w\" " .
        "height=\"106\" rx=\"6\"/><path class=\"bar\" d=\"M$x " .
        '32V20q0-6 6-6h' .
        ($w - 12) .
        'q6 0 6 6v12z"/>' .
        '<g><circle cx="' .
        ($x + 12) .
        '" cy="23" r="4" fill="#e2592c"/><circle cx="' .
        ($x + 25) .
        '" cy="23" r="4" fill="#e8b13a"/><circle cx="' .
        ($x + 38) .
        '" cy="23" r="4" fill="#46b552"/></g>' .
        '<text class="ti" x="' .
        ($x + intdiv($w, 2)) .
        "\" y=\"27\" text-anchor=\"middle\">$title</text><g " .
        "clip-path=\"url(#hc-$id)\">$in</g></svg>";
}

function art_boot(): string {
    $l = [
        'Mounted /home',
        'Started OpenSSH server',
        'Started MariaDB database',
        'Started PHP-FPM',
        'Started Caddy web server',
        'Reached target Multi-User',
        'Started nightly backup.timer',
        'Reloaded firewall rules',
    ];
    $h = '';
    foreach (array_merge($l, $l) as $i => $t) {
        $h .=
            '<text x="206" y="' .
            (48 + $i * 16) .
            '"><tspan class="d">[</tspan><tspan class="g">  OK  ' .
            '</tspan><tspan class="d">]</tspan> ' .
            $t .
            '</text>';
    }
    return art_window(
        'boot',
        194,
        312,
        'tty1',
        "<g class=\"roll\" xml:space=\"preserve\">$h</g>",
    );
}

function art_code(): string {
    $l = [
        '<tspan class="d">#!/bin/bash</tspan>',
        '<tspan class="o">for</tspan> host <tspan class="o">in</tspan> ' .
        'web db mail; <tspan class="o">do</tspan>',
        '  ssh <tspan class="c">$host</tspan> <tspan ' .
        'class="g">\'uptime\'</tspan> || <tspan class="o">exit</tspan> ' .
        '1',
        '<tspan class="o">done</tspan>',
        'echo <tspan class="g">"All servers are up"</tspan>',
    ];
    $h = '';
    foreach ($l as $i => $t) {
        $y = 48 + $i * 16;
        $h .=
            "<text class=\"d\" x=\"218\" y=\"$y\" text-anchor=\"end\">" .
            ($i + 1) .
            "</text><text x=\"230\" y=\"$y\">$t</text>" .
            "<g class=\"cover t$i\" style=\"--w:" .
            round(7 * mb_strlen(html_entity_decode(strip_tags($t))), 1) .
            "px\"><path class=\"fill\" d=\"M230 " .
            ($y - 12) .
            'h275v16H230z"/><path class="tip" d="M230 ' .
            ($y - 11) .
            'h7v14h-7z"/></g>';
    }
    return art_window(
        'code',
        194,
        312,
        'check.sh',
        "$h<path stroke=\"#ffffff26\" d=\"M223.500 32v88\"/>",
    );
}

function art_monitor(): string {
    $h = '';
    foreach ([62, 38, 81, 47] as $i => $v) {
        $y = 41 + $i * 19;
        $h .=
            "<text class=\"c\" x=\"206\" y=\"" .
            ($y + 10) .
            "\">$i</text><path class=\"well\" d=\"M220 {$y}h118v11H220z\"/" .
            "><path class=\"load l$i\" style=\"--v:." .
            $v .
            "\" d=\"M221 " .
            ($y + 1) .
            'h116v9H221z"/>';
    }
    $y = [70, 58, 66, 40, 52, 34, 62, 74, 50, 60, 44, 68];
    $p = '';
    for ($i = 0; $i <= 24; $i++) {
        $p .= ($i ? 'L' : 'M') . (352 + $i * 12) . ' ' . ($y[$i % 12] + 14);
    }
    $grid = '';
    for ($i = 0; $i < 6; $i++) {
        $grid .= 'M352 ' . (42 + $i * 14) . 'h144';
    }
    for ($i = 0; $i < 7; $i++) {
        $grid .= 'M' . (352 + $i * 24) . ' 42v70';
    }
    return art_window(
        'monitor',
        194,
        312,
        'htop',
        $h .
            "<path stroke=\"#ffffff1c\" d=\"$grid\"/><svg x=\"352\" " .
            "y=\"42\" width=\"144\" height=\"70\" viewBox=\"352 42 144 " .
            "70\" class=\"in\"><g class=\"slide\"><path class=\"area\" " .
            "d=\"{$p}V112H352z\"/><path class=\"wave\" d=\"$p\"/></g></svg>",
    );
}

function art_git(): string {
    $dot = fn(
        int $x,
        int $y,
        string $c = '',
    ) => "<circle class=\"dot $c\" cx=\"$x\" cy=\"$y\" r=\"7\"/>";
    $t =
        '<path class="ln" d="M0 78H280"/><path class="ln b" d="M40 ' .
        '78C62 78 58 40 84 40H176C204 40 198 78 222 78"/><path ' .
        'class="ln a" d="M130 78C148 78 146 106 166 106H214C236 106 ' .
        '236 78 262 78"/>' .
        $dot(40, 78) .
        $dot(130, 78) .
        $dot(222, 78, 'm') .
        $dot(262, 78, 'm') .
        $dot(92, 40, 'b') .
        $dot(162, 40, 'b') .
        $dot(188, 106, 'a') .
        '<text x="92" y="25" text-anchor="middle">feat: search</text>' .
        '<text x="162" y="59" text-anchor="middle">a3f9c1e</text><text ' .
        'x="62" y="98" text-anchor="middle">9d04b7a</text><text ' .
        'x="188" y="124" text-anchor="middle">fix: typo</text><text ' .
        'x="236" y="64" text-anchor="middle">merge</text>';
    return '<svg viewBox="0 0 520 128" class="ha ha-git fade" ' .
        'aria-hidden="true"><g class="slide">' .
        "$t<g transform=\"translate(280)\">$t</g><g " .
        "transform=\"translate(560)\">$t</g></g></svg>";
}

function art_network(): string {
    $w = [
        'M94 66H214',
        'M262 58C310 58 300 32 352 32',
        'M262 66H352',
        'M262 74C310 74 300 100 352 100',
    ];
    $h = '';
    foreach ($w as $i => $d) {
        $h .=
            "<path class=\"ln\" d=\"$d\"/><path class=\"pk p$i\" " .
            "pathLength=\"100\" d=\"$d\"/><path class=\"pk r p$i\" " .
            "pathLength=\"100\" d=\"$d\"/>";
    }
    foreach (['web', 'db', 'backup'] as $i => $n) {
        $y = 17 + $i * 34;
        $h .=
            "<rect class=\"scr\" x=\"352\" y=\"$y\" width=\"144\" " .
            "height=\"28\" rx=\"4\"/><circle class=\"led e$i\" cx=\"366\" " .
            "cy=\"" .
            ($y + 14) .
            "\" r=\"4\" fill=\"#6fe08b\"/><circle class=\"led f$i\" " .
            "cx=\"379\" cy=\"" .
            ($y + 14) .
            "\" r=\"4\" fill=\"#ff9a4a\"/><text x=\"392\" y=\"" .
            ($y + 18) .
            "\">$n</text><path stroke=\"#ffffff59\" stroke-width=\"3\" " .
            "d=\"M452 " .
            ($y + 8) .
            'v12M460 ' .
            ($y + 8) .
            'v12M468 ' .
            ($y + 8) .
            'v12M476 ' .
            ($y + 8) .
            'v12M484 ' .
            ($y + 8) .
            'v12"/>';
    }
    $h .=
        '<rect class="scr" x="36" y="38" width="66" height="44" ' .
        'rx="4"/><path class="bar" d="M26 84h86l-6 9H32z"/><path ' .
        'class="pr" d="M46 52l7 6-7 6"/><rect class="cur" x="58" ' .
        'y="56" width="7" height="10" fill="#c9d6f2"/>' .
        '<rect class="scr" x="208" y="48" width="60" height="36" ' .
        'rx="5"/><path stroke="#dbe4f8" stroke-width="2" d="M220 ' .
        '48V32M256 48V32"/><circle class="led e1" cx="220" cy="66" ' .
        'r="3.500" fill="#6fe08b"/><circle class="led f2" cx="232" ' .
        'cy="66" r="3.500" fill="#6fe08b"/><circle class="led e2" ' .
        'cx="244" cy="66" r="3.500" fill="#ff9a4a"/><circle class="led ' .
        'f0" cx="256" cy="66" r="3.500" fill="#6fe08b"/>';
    return "<svg viewBox=\"0 0 520 128\" class=\"ha ha-network\" " .
        "aria-hidden=\"true\">$h</svg>";
}

function art_rain(): string {
    $words = [
        'systemctl',
        'grep -r',
        'chmod +x',
        'git push',
        'awk {}',
        'rsync -av',
        'curl -I',
        'tail -f',
        'make',
        'ssh',
        'journal',
        'sudo !!',
    ];
    $defs = $h = '';
    foreach ($words as $i => $w) {
        $c = str_split($w);
        $defs .=
            "<text id=\"hr$i\" fill=\"url(#hrg)\" text-anchor=\"middle\" x=\"" .
            implode(' ', array_fill(0, count($c), 0)) .
            '" y="' .
            implode(' ', array_map(fn($n) => 14 + $n * 14, array_keys($c))) .
            '">' .
            e($w) .
            '</text>';
    }
    for ($x = 14, $i = 0; $x < 1180; $x += 24, $i++) {
        $h .=
            '<g class="fall" style="--y:' .
            ((($i * 53) % 120) - 40) .
            'px;animation-duration:' .
            (5 + (($i * 7) % 6)) .
            's;animation-delay:-' .
            (($i * 37) % 100) / 10 .
            "s\"><use href=\"#hr" .
            ($i * 5) % 12 .
            "\" x=\"$x\"/></g>";
    }
    return '<svg viewBox="0 0 1180 128" preserveAspectRatio="xMaxYMid slice" ' .
        'class="ha ha-rain wide" aria-hidden="true"><defs><linearGradient ' .
        'id="hrg" x2="0" y2="1"><stop class="s0" offset="0"/><stop ' .
        'class="s1" offset=".75"/><stop class="s2" offset="1"/>' .
        '</linearGradient>' .
        "$defs</defs>$h</svg>";
}

function art_penguin(): string {
    return <<<'S'
    <svg viewBox="0 0 520 128" class="ha ha-penguin" aria-hidden="true">
     <g class="talk">
      <path class="scr" d="M116 20h176q6 0 6 6v18l16 9-16 5v10q0 6-6 6H116q-6
      0-6-6V26q0-6 6-6z"/><g class="big"><text class="s0" x="126" y="53"><tspan
      class="g">$</tspan> make test</text><text class="s1" x="126" y="53"><tspan
      class="g">All 42 passed</tspan></text><text class="s2" x="126" y="53">
      <tspan class="g">$</tspan> git push</text></g></g>
     <path class="shade" d="M300 118h196v10H300z"/>
     <g class="bird">
      <path d="M398 8c-27 0-37 20-37 44 0 14-13 28-13 50 0 14 10 22 50 22s50-8
      50-22c0-22-13-36-13-50 0-24-10-44-37-44z" fill="#141a28" stroke="#dbe4f8"
      stroke-width="2"/>
      <path d="M398 46c-15 0-28 18-28 46 0 20 10 30 28 30s28-10
       28-30c0-28-13-46-28-46z" fill="#f2f5fb"/>
      <path d="M385 24c-9 0-13 8-13 17 0 10 6 15 13 15h26c7 0 13-5 13-15
       0-9-4-17-13-17-6 0-10 3-13 7-3-4-7-7-13-7z" fill="#f2f5fb"/>
      <g class="eyes" fill="#10141f"><ellipse cx="387" cy="38" rx="4" ry="6"/>
       <ellipse cx="409" cy="38" rx="4" ry="6"/></g>
       <path d="M386 49q12-7 24 0-4 10-12 10t-12-10z" fill="#ff9a2e"
       stroke="#b85c08"/></g>
     <path d="M346 72h104q5 0 5 5v41H341V77q0-5 5-5z" fill="#a3b0cb"
      stroke="#dbe4f8" stroke-width="2"/>
      <path d="M326 116h144l-5 7H331z" fill="#d5ddec" stroke="#5a6788"/>
     <g class="pr"><path d="M385 88l9 8-9 8"/></g>
      <path class="cur" d="M400 103h13v4h-13z" fill="#26396b"/>
     <g fill="#141a28" stroke="#dbe4f8" stroke-width="1.500">
      <path class="fl" d="M352 88c-14 2-24 14-20 26 8 3 17-3 21-10z"/>
      <path class="fl r" d="M444 88c14 2 24 14 20 26-8 3-17-3-21-10z"/></g>
     <path d="M478 96h20v16q0 6-6 6h-8q-6 0-6-6zM498 100h4q5 0 5 5t-5 5h-4"
      fill="#f2f5fb" stroke="#5a6788" stroke-width="2"/>
      <path class="steam" d="M484 90q-4-5 0-10t0-10M492 90q-4-5 0-10t0-10"/>
    </svg>
    S;
}

function art_servers(): string {
    return <<<'S'
    <svg viewBox="0 0 520 128" aria-hidden="true">
     <defs><linearGradient id="ha" x2="0" y2="1"><stop stop-color="#4a5876"/>
      <stop offset="1" stop-color="#1b2338"/></linearGradient>
      <linearGradient id="hb" x2="0" y2="1"><stop stop-color="#1a2136"/>
      <stop offset="1" stop-color="#0b0f1b"/></linearGradient>
      <linearGradient id="hc" x2="0" y2="1"><stop stop-color="#f2f5fb"/>
      <stop offset="1" stop-color="#a3b0cb"/></linearGradient></defs>
     <g fill="none" stroke="#fff" stroke-opacity=".28" stroke-width="3">
      <path d="M0 104H70L100 74H190M30 128L66 92H118L150 60H200M120 128L140
      108H205M360 60H384M360 88H384"/></g>
     <g fill="none" stroke="#fff" stroke-opacity=".7" stroke-width="3">
      <circle cx="100" cy="74" r="4"/><circle cx="150" cy="60" r="4"/></g>
     <path fill="#00000040" d="M204 118h166l10 10H214zM388 118h112l12 10H398z"/>
     <rect x="200" y="14" width="164" height="106" rx="6" fill="url(#hb)"
      stroke="#dbe4f8" stroke-width="2"/>
      <path d="M200 32V20q0-6 6-6h152q6 0 6 6v12z" fill="url(#hc)"/>
     <g><circle cx="212" cy="23" r="4" fill="#e2592c"/>
      <circle cx="225" cy="23" r="4" fill="#e8b13a"/>
      <circle cx="238" cy="23" r="4" fill="#46b552"/></g>
     <g fill="none" stroke-width="5" stroke-linecap="round"
      stroke-linejoin="round"><path stroke="#6fe08b" d="M214 46l9 7-9 7"/>
      <path stroke="#c9d6f2" d="M234 53h44M288 53h18M214 74h30M254 74h62M214
      90h52"/><path stroke="#ff9a4a" d="M276 90h26"/>
      <path stroke="#6fe08b" d="M214 101l7 5-7 5"/></g>
      <rect class="cur" x="231" y="100" width="9" height="13" fill="#c9d6f2"/>
     <g transform="translate(384 10)">
      <rect width="116" height="110" rx="5" fill="#10172a" stroke="#dbe4f8"
      stroke-width="2"/>
      <g fill="url(#ha)" stroke="#0a0e1a">
       <path d="M8 8h100v21H8zM8 33h100v21H8zM8 58h100v21H8zM8 83h100v19H8z"/>
       </g>
      <g stroke="#0a0e1a" stroke-width="3">
       <path d="M50 13v11M57 13v11M64 13v11M71 13v11M78 13v11M50 38v11M57
       38v11M64 38v11M71 38v11M78 38v11M50 63v11M57 63v11M64 63v11M71 63v11M78
       63v11M50 88v9M57 88v9M64 88v9M71 88v9M78 88v9"/></g>
      <g fill="#6fe08b"><circle cx="18" cy="18" r="3.500"/>
       <circle cx="18" cy="43" r="3.500"/><circle cx="18" cy="68" r="3.500"/>
       <circle cx="18" cy="92" r="3.500"/><circle cx="30" cy="43" r="3.500"/>
       </g><g fill="#ff8a3c"><circle cx="30" cy="18" r="3.500"/>
       <circle cx="30" cy="68" r="3.500"/><circle cx="30" cy="92" r="3.500"/>
       </g>
      <g fill="#8d9bb8">
       <path d="M88 12h14v13H88zM88 37h14v13H88zM88 62h14v13H88zM88
       86h14v12H88z"/></g></g>
    </svg>
    S;
}

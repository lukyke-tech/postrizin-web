<?php
/* QR kod bez cizi sluzby: text do 213 znaku, oprava chyb M, verze 1 az 10. Vraci radky z 0 a 1. */
function qr_matice(string $t): array {
    $T = [1 => [10, [16]], [16, [28]], [26, [44]], [18, [32, 32]], [24, [43, 43]], [16, [27, 27, 27, 27]], [18, [31, 31, 31, 31]], [22, [38, 38, 39, 39]], [22, [36, 36, 36, 37, 37]], [26, [43, 43, 43, 43, 44]]];
    $Z = [1 => [], [6, 18], [6, 22], [6, 26], [6, 30], [6, 34], [6, 22, 38], [6, 24, 42], [6, 26, 46], [6, 28, 50]];
    $n = strlen($t); $v = 0;
    foreach ($T as $i => [$e, $b]) if (array_sum($b) * 8 >= 4 + ($i < 10 ? 8 : 16) + 8 * $n) { $v = $i; break; }
    if (!$v) throw new RuntimeException('QR: text je moc dlouhy');
    [$ec, $bl] = $T[$v]; $cap = array_sum($bl);
    $bits = '0100' . sprintf($v < 10 ? '%08b' : '%016b', $n); foreach (str_split($t) as $c) $bits .= sprintf('%08b', ord($c));
    $bits .= str_repeat('0', min(4, $cap * 8 - strlen($bits))); $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
    $d = array_map('bindec', str_split($bits, 8)); for ($i = 0; count($d) < $cap; $i++) $d[] = $i % 2 ? 0x11 : 0xEC;
    /* Reed-Solomon nad GF(256) */
    $x = 1; $ex = []; $lo = []; for ($i = 0; $i < 255; $i++) { $ex[$i] = $x; $lo[$x] = $i; $x <<= 1; if ($x > 255) $x ^= 0x11D; }
    $mul = fn($a, $b) => $a && $b ? $ex[($lo[$a] + $lo[$b]) % 255] : 0;
    $g = [1]; for ($i = 0; $i < $ec; $i++) { $h = array_fill(0, count($g) + 1, 0); foreach ($g as $k => $q) { $h[$k] ^= $q; $h[$k + 1] ^= $mul($q, $ex[$i]); } $g = $h; }
    $D = []; $E = []; $o = 0;
    foreach ($bl as $len) {
        $q = array_slice($d, $o, $len); $o += $len; $D[] = $q; $r = array_merge($q, array_fill(0, $ec, 0));
        for ($i = 0; $i < $len; $i++) if ($f = $r[$i]) foreach ($g as $k => $c) $r[$i + $k] ^= $mul($c, $f);
        $E[] = array_slice($r, $len);
    }
    $out = []; for ($i = 0; $i < max($bl); $i++) foreach ($D as $q) if (isset($q[$i])) $out[] = $q[$i];
    for ($i = 0; $i < $ec; $i++) foreach ($E as $q) $out[] = $q[$i];
    $bits = implode('', array_map(fn($c) => sprintf('%08b', $c), $out));
    /* pevne vzory; null = volne misto pro data */
    $s = 17 + 4 * $v; $m = array_fill(0, $s, array_fill(0, $s, null));
    foreach ([[0, 0], [0, $s - 7], [$s - 7, 0]] as [$a, $b]) for ($i = -1; $i < 8; $i++) for ($j = -1; $j < 8; $j++) if (isset($m[$a + $i]) && $b + $j >= 0 && $b + $j < $s) {
        $k = max(abs($i - 3), abs($j - 3)); $m[$a + $i][$b + $j] = (int)($k !== 2 && $k !== 4);
    }
    foreach ($Z[$v] as $a) foreach ($Z[$v] as $b) if ($m[$a][$b] === null) for ($i = -2; $i < 3; $i++) for ($j = -2; $j < 3; $j++) $m[$a + $i][$b + $j] = (int)(max(abs($i), abs($j)) !== 1);
    for ($i = 8; $i < $s - 8; $i++) { $m[6][$i] = $m[$i][6] = 1 - $i % 2; }
    $m[$s - 8][8] = 1;
    $fm = []; for ($i = 0; $i < 6; $i++) $fm[] = [[$i, 8], [8, $s - 1 - $i]];
    $fm[] = [[7, 8], [8, $s - 7]]; $fm[] = [[8, 8], [8, $s - 8]]; $fm[] = [[8, 7], [$s - 7, 8]];
    for ($i = 9; $i < 15; $i++) $fm[] = [[8, 14 - $i], [$s - 15 + $i, 8]];
    foreach ($fm as $p) foreach ($p as [$a, $b]) $m[$a][$b] = 0;
    if ($v > 6) { $r = $v << 12; for ($i = 17; $i > 11; $i--) if ($r >> $i & 1) $r ^= 0x1F25 << ($i - 12); $w = $v << 12 | $r; for ($i = 0; $i < 18; $i++) { $a = intdiv($i, 3); $b = $s - 11 + $i % 3; $m[$a][$b] = $m[$b][$a] = $w >> $i & 1; } }
    $vol = []; $nahoru = true;
    for ($c = $s - 1; $c > 0; $c -= 2) { if ($c === 6) $c--; for ($i = 0; $i < $s; $i++) { $a = $nahoru ? $s - 1 - $i : $i; foreach ([$c, $c - 1] as $b) if ($m[$a][$b] === null) $vol[] = [$a, $b]; } $nahoru = !$nahoru; }
    $M = [fn($i, $j) => ($i + $j) % 2, fn($i, $j) => $i % 2, fn($i, $j) => $j % 3, fn($i, $j) => ($i + $j) % 3, fn($i, $j) => (intdiv($i, 2) + intdiv($j, 3)) % 2, fn($i, $j) => $i * $j % 2 + $i * $j % 3, fn($i, $j) => ($i * $j % 2 + $i * $j % 3) % 2, fn($i, $j) => (($i + $j) % 2 + $i * $j % 3) % 2];
    $nej = null; $min = PHP_INT_MAX;
    foreach ($M as $k => $f) {
        $y = $m; foreach ($vol as $i => [$a, $b]) $y[$a][$b] = (int)($bits[$i] ?? 0) ^ (int)($f($a, $b) === 0);
        $r = $k << 10; for ($i = 14; $i > 9; $i--) if ($r >> $i & 1) $r ^= 0x537 << ($i - 10); $w = ($k << 10 | $r) ^ 0x5412;
        foreach ($fm as $i => $p) foreach ($p as [$a, $b]) $y[$a][$b] = $w >> $i & 1;
        $rad = array_map(fn($q) => implode('', $q), $y); $sl = array_map(fn($i) => implode('', array_column($y, $i)), range(0, $s - 1)); $tr = 0;
        foreach ([...$rad, ...$sl] as $q) { preg_match_all('/0{5,}|1{5,}/', $q, $z); foreach ($z[0] as $u) $tr += strlen($u) - 2; $tr += 40 * preg_match_all('/(?=00001011101|10111010000)/', $q); }
        for ($a = 1; $a < $s; $a++) for ($b = 1; $b < $s; $b++) if ($y[$a][$b] === $y[$a - 1][$b] && $y[$a][$b] === $y[$a][$b - 1] && $y[$a][$b] === $y[$a - 1][$b - 1]) $tr += 3;
        $tr += 10 * (int)floor(abs(substr_count(implode('', $rad), '1') / $s / $s * 100 - 50) / 5);
        if ($tr < $min) { $min = $tr; $nej = $rad; }
    }
    return $nej;
}
/* obrazek do e-mailu; PNG se sklada primo, bez rozsireni GD */
function qr_png(array $r, int $z = 10): string {
    $s = (count($r) + 8) * $z; $bila = str_repeat('0', 4 * $z); $d = '';
    $rad = function (string $b): string { $b = str_pad($b, (int)ceil(strlen($b) / 8) * 8, '0'); return "\0" . implode('', array_map(fn($x) => chr(255 - bindec($x)), str_split($b, 8))); };
    $okraj = str_repeat($rad(str_repeat('0', $s)), 4 * $z);
    foreach ($r as $q) $d .= str_repeat($rad($bila . implode('', array_map(fn($c) => str_repeat($c, $z), str_split($q))) . $bila), $z);
    $k = fn($t, $x) => pack('N', strlen($x)) . $t . $x . pack('N', crc32($t . $x));
    return "\x89PNG\r\n\x1a\n" . $k('IHDR', pack('NNCCCCC', $s, $s, 1, 0, 0, 0, 0)) . $k('IDAT', gzcompress($okraj . $d . $okraj, 9)) . $k('IEND', '');
}

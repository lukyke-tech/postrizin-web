<?php
/* Vysledky z klubove sluzby FACR. Klic i stazena data lezi mimo web (web-data), do prohlizece se klic neposila. */
const FACR_STARI = 21600; /* stahuje se nejvys jednou za 6 hodin */
function facr_klic(): string { $p = data_slozka() . '/facr-klic.txt'; return is_file($p) ? trim((string)file_get_contents($p)) : ''; }
function facr_uloz_klic(string $k): void {
    $k = trim($k);
    if (!preg_match('/^[A-Za-z0-9_-]{10,200}$/D', $k)) throw new Chyba('Tohle není klíč FAČR. Zkopírujte jen samotný klíč bez uvozovek.');
    facr_volej('/leagues', $k); /* spatny klic se neulozi */
    $p = data_slozka() . '/facr-klic.txt'; $t = $p . '.tmp';
    if (file_put_contents($t, $k) === false || !chmod($t, 0600) || !rename($t, $p)) throw new Chyba('Klíč se nepovedlo uložit.');
}
function facr_volej(string $cesta, string $klic): array {
    $c = curl_init((getenv('FACR_URL') ?: 'https://import-facr.esports.cz/club-api/v1') . $cesta);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['X-Api-Token: ' . $klic, 'Accept: application/json'], CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'SK-Postrizin-web/2.0']);
    $t = curl_exec($c); $h = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
    if ($h === 401 || $h === 403) throw new Chyba('FAČR klíč nepřijal.');
    if ($h === 429) throw new Chyba('FAČR hlásí příliš mnoho dotazů. Zkuste to za hodinu.');
    $j = is_string($t) ? json_decode($t, true) : null;
    if ($h !== 200 || !is_array($j) || !is_array($j['data'] ?? null)) throw new Chyba('FAČR teď neodpovídá. Na webu zůstávají poslední výsledky.');
    return $j['data'];
}
function facr_data(): array { return cti('facr.json', ['cas' => 0, 'pokus' => 0, 'chyba' => '', 'souteze' => []]); }
/* po chybe se zkousi znovu az za hodinu */
function facr_stare(): bool { if (facr_klic() === '') return false; $d = facr_data(); return time() - $d['cas'] >= FACR_STARI && time() - $d['pokus'] >= 3600; }
function facr_stahni(bool $hned = false): array {
    $z = fopen(data_slozka() . '/facr-zamek', 'c');
    if (!$z || !flock($z, LOCK_EX | LOCK_NB)) throw new Chyba('Výsledky se právě stahují. Zkuste to za chvíli.');
    try {
        $d = facr_data(); $k = facr_klic();
        if ($k === '') throw new Chyba('Chybí klíč FAČR.');
        if ($hned ? time() - $d['pokus'] < 60 : !facr_stare()) return $d;
        $d['pokus'] = time(); zapis('facr.json', $d); @set_time_limit(150);
        try {
            $rok = (int)date('Y') - ((int)date('n') < 7 ? 1 : 0); $chyb = 0; $nove = []; $stare = array_column($d['souteze'], null, 'id');
            foreach (array_slice(facr_volej("/leagues?season=$rok", $k), 0, 15) as $l) {
                $id = (string)($l['id'] ?? ''); if (!preg_match('/^[A-Za-z0-9-]{1,60}$/D', $id)) continue;
                try {
                    $g = facr_volej("/games/$id", $k); $t = facr_volej("/standings/$id", $k);
                    $nove[] = ['id' => $id, 'nazev' => facr_text($l['name'] ?? ''), 'zapasy' => array_values(array_filter(array_map('facr_zapas', $g))), 'tabulka' => facr_tabulka($t['Celkem'] ?? [])];
                } catch (Chyba $e) { $chyb++; if (isset($stare[$id])) $nove[] = $stare[$id]; }
                usleep(150000);
            }
            if ($chyb) throw new Chyba("Část výsledků se nestáhla ($chyb). Zkusíme to znovu.");
            /* v lete ma nova sezona jeste prazdne souteze; do prvniho vysledku nechame na webu tu minulou */
            $stary = $d['rok'] ?? $rok; $hralo = (bool)array_filter($nove, fn($l) => (bool)array_filter($l['zapasy'], fn($z) => $z['gd'] !== null));
            if ($d['souteze'] && (!$nove || ($rok > $stary && !$hralo))) { $nove = $d['souteze']; $rok = $stary; }
            $d = ['cas' => time(), 'pokus' => time(), 'chyba' => '', 'rok' => $rok, 'souteze' => $nove];
        } catch (Chyba $e) { $d['chyba'] = $e->getMessage(); if ($nove ?? []) $d['souteze'] = $nove; }
        zapis('facr.json', $d); return $d;
    } finally { flock($z, LOCK_UN); fclose($z); }
}
function facr_text($s): string { return mb_substr(trim(preg_replace('/\s+/u', ' ', is_scalar($s) ? (string)$s : '') ?? ''), 0, 120); }
function facr_cislo($x): ?int { return is_numeric($x) && $x >= 0 && $x < 1000 ? (int)$x : null; }
function facr_zapas($g): ?array {
    if (!is_array($g)) return null;
    try { $t = (new DateTime((string)($g['start_date'] ?? 'x')))->setTimezone(new DateTimeZone(date_default_timezone_get())); } catch (Throwable) { return null; }
    $a = facr_cislo($g['home_score'] ?? null); $b = facr_cislo($g['away_score'] ?? null); $konec = !empty($g['finished']);
    /* 0:0 bez ukonceni byva jen predvyplnene */
    if ($a === null || $b === null || $t->getTimestamp() > time() || (!$konec && $a + $b === 0)) $a = $b = null;
    $cas = $t->format('H:i'); $h = facr_text($g['home_team_name'] ?? ''); $o = facr_text($g['away_team_name'] ?? '');
    return $h === '' || $o === '' ? null : ['datum' => $t->format('Y-m-d'), 'cas' => $cas === '00:00' ? '' : $cas, 'domaci' => $h, 'hoste' => $o, 'gd' => $a, 'gh' => $b];
}
function facr_tabulka($r): array {
    $o = []; $n = fn($x) => facr_cislo($x) ?? 0;
    foreach (is_array($r) ? $r : [] as $x) if (is_array($x) && facr_text($x['team_name'] ?? '') !== '') $o[] = ['por' => $n($x['position'] ?? 999), 'tym' => facr_text($x['team_name']), 'z' => $n($x['games'] ?? 0), 'v' => $n($x['wins'] ?? 0), 'r' => $n($x['draws'] ?? 0), 'p' => $n($x['losses'] ?? 0), 'dal' => $n($x['score1'] ?? 0), 'dostal' => $n($x['score2'] ?? 0), 'body' => $n($x['points'] ?? 0)];
    usort($o, fn($a, $b) => $a['por'] <=> $b['por']);
    return array_map(function ($x) { unset($x['por']); return $x; }, $o);
}
/* porovnavani nazvu bez diakritiky a bez beznych slov */
function facr_slova(string $s): array {
    $s = strtr(mb_strtolower($s), ['á'=>'a','č'=>'c','ď'=>'d','é'=>'e','ě'=>'e','í'=>'i','ň'=>'n','ó'=>'o','ř'=>'r','š'=>'s','ť'=>'t','ú'=>'u','ů'=>'u','ý'=>'y','ž'=>'z']);
    return preg_split('/[^a-z0-9]+/', $s, -1, PREG_SPLIT_NO_EMPTY);
}
function facr_shoda(string $a, string $b): int {
    $x = ['sokol', 'dynamo', 'slovan', 'fotbal', 'fotbalovy', 'klub', 'sportovni', 'telovychovna', 'telocvicna', 'jednota', 'spolek', 'atleticky'];
    $f = fn($s) => array_filter(array_unique(facr_slova($s)), fn($w) => strlen($w) > 3 && !in_array($w, $x, true));
    return count(array_intersect($f($a), $f($b)));
}
function facr_nas(string $s): bool { return in_array('postrizin', facr_slova($s), true); }
function facr_kratce(string $s): string {
    $s = preg_replace('/,?\s*(z\.\s?s\.?|o\.\s?s\.?|spolek)\s*$/iu', '', $s);
    return mb_substr(trim(str_replace(['Tělovýchovná jednota', 'Tělocvičná jednota', 'Atletický fotbalový klub', 'Sportovní klub', 'Fotbalový klub'], ['TJ', 'TJ', 'AFK', 'SK', 'FK'], $s), ' ,'), 0, 60);
}
/* kratky nazev z tabulky v administraci, kdyz mu odpovida prave jeden tym */
function facr_nazev(string $s, array $znama): string {
    $b = fn($x) => preg_match('/ ([a-d])$/', implode(' ', facr_slova(facr_kratce($x))), $m) ? $m[1] : ''; $sk = [];
    foreach ($znama as $n) if ($b($n) === $b($s) && ($k = facr_shoda($n, $s))) $sk[$n] = $k;
    arsort($sk); $v = array_values($sk);
    return $sk && (count($v) < 2 || $v[0] > $v[1]) ? (string)array_key_first($sk) : facr_kratce($s);
}
function facr_soutez(array $s, array $d): ?array {
    foreach ($d['souteze'] as $l) if (implode('', facr_slova($l['nazev'])) === implode('', facr_slova($s['soutez']))) return $l;
    return null;
}
/* doplni nase vysledky a oficialni tabulku; rucne vlozene zapasy souperu zustavaji */
function facr_dopln(array $souteze, array $d): array {
    if (!$d['souteze']) return $souteze;
    $r = $d['rok'] ?? (int)date('Y', $d['cas']) - ((int)date('n', $d['cas']) < 7 ? 1 : 0);
    foreach ($souteze as &$s) {
        if (!$l = facr_soutez($s, $d)) continue;
        $nas = $s['jmeno']; $Z = array_values(array_filter($s['zapasy'], fn($z) => $z['datum'] >= "$r-07-01")); /* zapasy z minulych sezon sem nepatri */ $znama = [];
        foreach ($Z as $z) foreach (['domaci', 'hoste'] as $k) if ($z[$k] !== $nas) $znama[$z[$k]] = 1;
        $pouzite = []; $G = [];
        foreach ($l['zapasy'] as $g) if (facr_nas($g['domaci']) || facr_nas($g['hoste'])) { $doma = facr_nas($g['domaci']); $G[] = ['doma' => $doma, 'souper' => $g[$doma ? 'hoste' : 'domaci']] + $g; }
        /* nejdriv stejny den, potom prelozene zapasy podle soupere */
        foreach ([true, false] as $denne) foreach ($G as $i => $g) {
            if (isset($g['hotovo'])) continue; $nej = null; $body = $denne ? -1 : 0;
            foreach ($Z as $j => $z) {
                if (isset($pouzite[$j]) || $z[$g['doma'] ? 'domaci' : 'hoste'] !== $nas || ($denne && $z['datum'] !== $g['datum'])) continue;
                if (!$denne && $z['gd'] !== null && ($z['gd'] !== $g['gd'] || $z['gh'] !== $g['gh'])) continue;
                $b = facr_shoda($z[$g['doma'] ? 'hoste' : 'domaci'], $g['souper']); if ($b > $body) { $body = $b; $nej = $j; }
            }
            if ($nej === null) continue;
            $pouzite[$nej] = 1; $G[$i]['hotovo'] = 1; $z = &$Z[$nej]; $z['datum'] = $g['datum']; if ($g['cas'] !== '') $z['cas'] = $g['cas'];
            /* zapas = 1: skore zname jen u nas, do dopocitane tabulky nepatri */
            if ($g['gd'] !== null && $g['gh'] !== null) { if ($z['gd'] === null || $z['gh'] === null) $z['jen'] = 1; $z['gd'] = $g['gd']; $z['gh'] = $g['gh']; }
            unset($z);
        }
        foreach ($G as $g) if (!isset($g['hotovo'])) {
            $sk = []; foreach (array_keys($znama) as $n) if ($b = facr_shoda((string)$n, $g['souper'])) $sk[$n] = $b; arsort($sk); $v = array_values($sk);
            $so = $sk && (count($v) < 2 || $v[0] > $v[1]) ? (string)array_key_first($sk) : facr_kratce($g['souper']);
            $Z[] = ['datum' => $g['datum'], 'cas' => $g['cas'], 'domaci' => $g['doma'] ? $nas : $so, 'hoste' => $g['doma'] ? $so : $nas, 'gd' => $g['gd'], 'gh' => $g['gh'], 'jen' => 1];
        }
        $s['zapasy'] = $Z;
        if ($l['tabulka']) {
            $n = array_column($s['tabulka'], 'tym'); $s['tabulka'] = array_map(fn($t) => ['tym' => facr_nas($t['tym']) ? $nas : facr_nazev($t['tym'], $n)] + $t, $l['tabulka']);
            $s['cast'] = "Sezona $r/" . ($r + 1); if ($d['cas']) $s['stav'] = date('Y-m-d', $d['cas']);
        }
    }
    return $souteze;
}
function facr_stav(): array {
    $d = facr_data(); $pouz = []; $p = [];
    foreach (obsah()['sekce']['souteze'] as $s) { $l = facr_soutez($s, $d); if ($l) $pouz[$l['id']] = 1; $p[] = ['nazev' => $s['soutez'], 'ok' => (bool)$l, 'tabulka' => !empty($l['tabulka'])]; }
    return ['klic' => facr_klic() !== '', 'cas' => $d['cas'] ? date('j. n. Y H:i', $d['cas']) : '', 'chyba' => $d['chyba'], 'souteze' => $p, 'navic' => array_values(array_map(fn($l) => $l['nazev'], array_filter($d['souteze'], fn($l) => !isset($pouz[$l['id']]))))];
}

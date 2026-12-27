<?php
/* E-shop: kontrola plateb na transparentnim uctu klubu (verejny vypis Fio) a zalohy databaze objednavek.
   Uklada se jen platba, ktera patri k objednavce: den, castka a otisk. Jmena platcu se neukladaji. */
const FIO_STARI = 10800; /* sama se kontrola spusti nejvys jednou za 3 hodiny a jen kdyz se na platbu ceka */
const FIO_SLOUPCE = ['Datum', 'Částka', 'Typ', 'Název protiúčtu', 'Zpráva pro příjemce', 'KS', 'VS', 'SS', 'Poznámka'];
function fio_stav(): array { return cti('platby.json', ['cas' => 0, 'pokus' => 0, 'chyba' => '']); }
function fio_ceka(): bool { return (bool)esql("SELECT COUNT(*) FROM objednavky WHERE ostra = 1 AND zaplaceno = 0 AND vyzva > 0 AND stav <> 'vydana' AND cas > ?", [time() - 120 * 86400])->fetchColumn(); }
function fio_stare(): bool { $d = fio_stav(); return time() - $d['cas'] >= FIO_STARI && time() - $d['pokus'] >= 3600 && fio_ceka(); }
function fio_vypis(): string {
    if (!preg_match('~^(\d{2,10})/2010$~D', obsah()['sekce']['kontakt']['ucet'], $m)) throw new Chyba('Platby umíme kontrolovat jen na transparentním účtu u Fio banky. Zkontrolujte číslo účtu v Kontaktech.');
    $c = curl_init((getenv('FIO_URL') ?: 'https://ib.fio.cz/ib/transparent') . '?a=' . $m[1]);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; SK-Postrizin-web/2.0)', CURLOPT_HTTPHEADER => ['Accept-Language: cs']]);
    $t = curl_exec($c);
    if (!is_string($t) || (int)curl_getinfo($c, CURLINFO_HTTP_CODE) !== 200 || strlen($t) > 5000000 || !str_contains($t, $m[1])) throw new Chyba('Banka teď neodpovídá. Zkusíme to znovu později.');
    return $t;
}
/* prichozi platby z vypisu; kdyz banka zmeni sloupce, radeji nic nez spatne */
function fio_radky(string $t): array {
    $text = fn(string $h): string => trim(preg_replace('/\s+/u', ' ', str_replace("\u{a0}", ' ', html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8')))); $o = null;
    preg_match_all('~<table\b.*?</table>~s', $t, $tab);
    foreach ($tab[0] as $x) {
        preg_match_all('~<th\b[^>]*>(.*?)</th>~s', $x, $h); if (array_map($text, $h[1]) !== FIO_SLOUPCE) continue;
        $o = []; $krat = []; preg_match_all('~<tr\b.*?</tr>~s', $x, $r);
        foreach ($r[0] as $y) {
            preg_match_all('~<td\b([^>]*)>(.*?)</td>~s', $y, $b); if (count($b[2]) !== 9) continue;
            if (!preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/D', $text($b[2][0]), $d) || !preg_match('/data-value="(-?\d+)\.(\d{2})\d*"/', $b[1][1], $k)) throw new Chyba('Výpis banky se nepovedlo přečíst.');
            $hal = (int)$k[1] * 100 + (int)$k[2]; if ($k[1][0] === '-' || $hal <= 0) continue;
            $p = ['den' => sprintf('%04d-%02d-%02d', $d[3], $d[2], $d[1]), 'castka' => $hal, 'vs' => ltrim($text($b[2][6]), '0'), 'zprava' => $text($b[2][4])];
            /* vypis nema cislo pohybu; dve stejne platby v jednom dni rozlisi poradi */
            $z = implode('|', $p); $krat[$z] = ($krat[$z] ?? 0) + 1; $p['otisk'] = hash('sha256', $z . '|' . $krat[$z]); $o[] = $p;
        }
    }
    if ($o === null) throw new Chyba('Výpis banky se nepovedlo přečíst.');
    return $o;
}
function fio_kc(int $hal): string { return number_format($hal / 100, $hal % 100 ? 2 : 0, ',', "\u{a0}") . "\u{a0}Kč"; }
/* Kazda platba se zapise jednou. Zaplaceno se oznaci, jen kdyz soucet sedi presne; ostatni rozhodne clovek. */
function fio_sparuj(array $radky): int {
    $n = 0; $hotove = [];
    foreach ($radky as $p) {
        $vs = preg_match('/^\d{6,9}$/D', $p['vs']) ? $p['vs'] : (preg_match('/\bESHOP (\d{6,9})\b/i', $p['zprava'], $m) ? $m[1] : ''); if ($vs === '') continue;
        $n += estrans(esdb(), function () use ($p, $vs, &$hotove): int {
            $o = esql('SELECT * FROM objednavky WHERE cislo = ? AND ostra = 1', [(int)$vs])->fetch();
            if (!$o || $p['den'] < date('Y-m-d', $o['cas']) || esql('INSERT OR IGNORE INTO platby (otisk, objednavka, den, castka) VALUES (?, ?, ?, ?)', [$p['otisk'], $o['id'], $p['den'], $p['castka']])->rowCount() !== 1) return 0;
            $s = es_celkem(esql('SELECT ks, cena FROM polozky WHERE objednavka = ?', [$o['id']])->fetchAll()); $je = (int)esql('SELECT SUM(castka) FROM platby WHERE objednavka = ?', [$o['id']])->fetchColumn();
            $sedi = !$s['bezCeny'] && $je === $s['celkem'] * 100 && $o['stav'] !== 'storno';
            es_udalost($o['id'], 'Banka', 'Platba ' . fio_kc($p['castka']) . ' z ' . date('j. n. Y', strtotime($p['den'])) . ($sedi ? '' : ($o['stav'] === 'storno' ? ', objednávka je stornovaná' : ', nesedí s cenou objednávky')));
            if ($sedi && !$o['zaplaceno']) { esql('UPDATE objednavky SET zaplaceno = 1 WHERE id = ?', [$o['id']]); es_udalost($o['id'], 'Banka', 'Označeno jako zaplacené'); $hotove[] = $o['id']; }
            return 1;
        });
    }
    /* presne zaplacene hned dostane e-mail; chyba posty kontrolu plateb nezastavi a je v historii objednavky */
    foreach ($hotove as $id) try { es_hromadne(['ids' => [$id], 'co' => 'prijato', 'nanecisto' => false], 'Web', es_web()); } catch (Throwable $e) { error_log('eshop, platba prijata: ' . $e->getMessage()); }
    return $n;
}
function fio_zkontroluj(bool $hned = false): int {
    $z = fopen(data_slozka() . '/platby-zamek', 'c');
    if (!$z || !flock($z, LOCK_EX | LOCK_NB)) { if ($hned) throw new Chyba('Platby se právě kontrolují. Zkuste to za chvíli.'); return 0; }
    try {
        $d = fio_stav(); if (!$hned && !fio_stare()) return 0;
        if ($hned && time() - $d['pokus'] < 60) throw new Chyba('Platby jsme kontrolovali před chvílí. Zkuste to za minutu.');
        $d['pokus'] = time(); zapis('platby.json', $d);
        try { $n = fio_sparuj(fio_radky(fio_vypis())); zapis('platby.json', ['cas' => time(), 'pokus' => time(), 'chyba' => '']); return $n; }
        catch (Chyba $e) { $d['chyba'] = $e->getMessage(); zapis('platby.json', $d); if ($hned) throw $e; return 0; }
    } finally { flock($z, LOCK_UN); fclose($z); }
}

/* --- zalohy: kazdy den jedna kopie na serveru, drzi se 14 dni --- */
const ZAL_DNI = 14;
function zal_slozka(): string { $s = data_slozka() . '/zalohy-eshop'; if (!is_dir($s) && !@mkdir($s, 0700) && !is_dir($s)) throw new Chyba('Složku pro zálohy se nepovedlo vytvořit.'); return $s; }
/* BEGIN IMMEDIATE v estrans: behem kopirovani nikdo nezapisuje. Kopie se pred ulozenim zkontroluje. */
function zal_kopie(string $cil): void {
    $t = $cil . '.' . bin2hex(random_bytes(4)) . '.tmp';
    try {
        if (!estrans(esdb(), fn() => copy(data_slozka() . '/eshop.sqlite', $t))) throw new Chyba('Zálohu se nepovedlo vytvořit.');
        @chmod($t, 0600); zal_over($t); if (!rename($t, $cil)) throw new Chyba('Zálohu se nepovedlo vytvořit.');
    } finally { @unlink($t); }
}
function zal_over(string $f): void {
    try { $x = new PDO("sqlite:$f", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); $ok = $x->query('PRAGMA integrity_check')->fetchColumn() === 'ok' && (int)$x->query('PRAGMA user_version')->fetchColumn() === ES_VERZE; } catch (PDOException) { $ok = false; }
    if (!$ok) throw new Chyba('Záloha je poškozená nebo ze starší verze webu.');
}
function zal_denni(): void {
    $s = zal_slozka(); $f = $s . '/' . date('Y-m-d') . '.sqlite'; 
    if (!is_file($f) && esql('SELECT COUNT(*) FROM objednavky')->fetchColumn()) zal_kopie($f); /* kdyz se nova nepovede, stare zustanou */
    foreach (glob("$s/*.sqlite") ?: [] as $x) if (substr(basename($x), 0, 10) < date('Y-m-d', strtotime('-' . ZAL_DNI . ' days'))) @unlink($x);
}
function zal_seznam(): array {
    $o = []; $l = glob(zal_slozka() . '/*.sqlite') ?: []; rsort($l);
    foreach ($l as $f) if (preg_match('/^(\d{4}-\d\d-\d\d)(-\d{6}-pred-obnovou)?\.sqlite$/D', basename($f), $m)) $o[] = ['id' => basename($f, '.sqlite'), 'nazev' => date('j. n. Y H:i', filemtime($f)) . (isset($m[2]) ? ', před obnovou' : '')];
    return $o;
}
function zal_stahni(): string { $f = zal_slozka() . '/stazeni-' . bin2hex(random_bytes(6)); try { zal_kopie($f); return (string)file_get_contents($f); } finally { @unlink($f); } }
/* Objednavky ze zalohy se vrati do tehdejsiho stavu, novejsi zustanou. Predtim se ulozi kopie dneska. */
function zal_obnov($id, string $kdo): int {
    if (!is_string($id) || !in_array($id, array_column(zal_seznam(), 'id'), true)) throw new Chyba('Tato záloha už neexistuje.');
    $f = zal_slozka() . "/$id.sqlite"; zal_over($f); zal_kopie(zal_slozka() . '/' . date('Y-m-d-His') . '-pred-obnovou.sqlite');
    esql('ATTACH DATABASE ? AS zal', [$f]);
    try {
        return estrans(esdb(), function () use ($kdo) {
            $sl = fn(string $t) => implode(', ', array_filter(array_column(esql("PRAGMA main.table_info($t)")->fetchAll(), 'name'), fn($n) => $t === 'objednavky' || $n !== 'id'));
            esql('DELETE FROM main.objednavky WHERE id IN (SELECT id FROM zal.objednavky)');
            foreach (['objednavky', 'polozky', 'udalosti', 'platby'] as $t) { $c = $sl($t); esql("INSERT INTO main.$t ($c) SELECT $c FROM zal.$t ORDER BY rowid"); }
            $n = 0; foreach (esql('SELECT id FROM zal.objednavky')->fetchAll() as $r) { es_udalost($r['id'], $kdo, 'Obnoveno ze zálohy'); $n++; } return $n;
        });
    } finally { esdb()->exec('DETACH DATABASE zal'); }
}
/* vola pocitadlo navstev, takze neni potreba zadny planovac na hostingu */
function es_udrzba(): void {
    if (!is_file(data_slozka() . '/eshop.sqlite')) return;
    try { zal_denni(); } catch (Throwable $e) { error_log('eshop, zaloha: ' . $e->getMessage()); }
    try { if (fio_stare()) { @set_time_limit(60); fio_zkontroluj(); } } catch (Throwable $e) { error_log('eshop, platby: ' . $e->getMessage()); }
}

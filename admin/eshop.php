<?php
/* E-shop: objednavky v databazi web-data/eshop.sqlite. Hosting ma starsi SQLite 3.7.17, proto jen zakladni prikazy
   (bez ON CONFLICT DO UPDATE, RETURNING, WITH a funkci okna). Cenu pocita vzdy server. */
const STAVY = ['prijata' => 'Přijatá', 'objednana' => 'Objednaná u dodavatele', 'potisk' => 'Na potisku', 'pripravena' => 'Připravená k vyzvednutí', 'vydana' => 'Vydaná', 'storno' => 'Storno'];
const ES_VERZE = 3;
function esdb(): PDO {
    static $d = null; if ($d) return $d;
    if (!extension_loaded('pdo_sqlite')) throw new Chyba('Na serveru chybí databáze SQLite.');
    $f = data_slozka() . '/eshop.sqlite';
    $x = new PDO("sqlite:$f", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 8]);
    @chmod($f, 0600); $x->exec('PRAGMA foreign_keys = ON'); $x->exec('PRAGMA secure_delete = ON');
    if ((int)$x->query('PRAGMA user_version')->fetchColumn() < 1) estrans($x, function () use ($x) {
        /* AUTOINCREMENT: cislo smazane objednavky uz nikdo nedostane, je to variabilni symbol */
        $x->exec('CREATE TABLE IF NOT EXISTS objednavky (id INTEGER PRIMARY KEY AUTOINCREMENT, cislo INTEGER UNIQUE, klic TEXT NOT NULL UNIQUE, pokus TEXT NOT NULL UNIQUE, cas INTEGER NOT NULL, ostra INTEGER NOT NULL, kolo TEXT NOT NULL, kolo_nazev TEXT NOT NULL, platba TEXT NOT NULL, dodani TEXT NOT NULL, jmeno TEXT NOT NULL, email TEXT NOT NULL, telefon TEXT NOT NULL, hrac TEXT NOT NULL, tym TEXT NOT NULL, vzkaz TEXT NOT NULL, stav TEXT NOT NULL, zaplaceno INTEGER NOT NULL DEFAULT 0, poznamka TEXT NOT NULL DEFAULT \'\')');
        $x->exec('CREATE TABLE IF NOT EXISTS polozky (id INTEGER PRIMARY KEY, objednavka INTEGER NOT NULL REFERENCES objednavky(id) ON DELETE CASCADE, zbozi TEXT NOT NULL, nazev TEXT NOT NULL, varianta TEXT NOT NULL, ks INTEGER NOT NULL, cena INTEGER)');
        $x->exec('CREATE TABLE IF NOT EXISTS udalosti (id INTEGER PRIMARY KEY, objednavka INTEGER NOT NULL REFERENCES objednavky(id) ON DELETE CASCADE, cas INTEGER NOT NULL, kdo TEXT NOT NULL, co TEXT NOT NULL)');
        $x->exec('CREATE INDEX IF NOT EXISTS polozky_o ON polozky(objednavka)'); $x->exec('CREATE INDEX IF NOT EXISTS udalosti_o ON udalosti(objednavka)');
        $x->exec('PRAGMA user_version = 1');
    });
    /* vyzva: kdy rodic dostal platebni udaje; od te chvile se cena nemeni */
    if ((int)$x->query('PRAGMA user_version')->fetchColumn() < 2) estrans($x, function () use ($x) {
        if ((int)$x->query('PRAGMA user_version')->fetchColumn() > 1) return;
        $x->exec('ALTER TABLE objednavky ADD COLUMN vyzva INTEGER NOT NULL DEFAULT 0'); $x->exec('PRAGMA user_version = 2');
    });
    /* platby z uctu, ktere patri k objednavce (platby.php); castka je v halerich */
    if ((int)$x->query('PRAGMA user_version')->fetchColumn() < 3) estrans($x, function () use ($x) {
        $x->exec('CREATE TABLE IF NOT EXISTS platby (id INTEGER PRIMARY KEY, otisk TEXT NOT NULL UNIQUE, objednavka INTEGER NOT NULL REFERENCES objednavky(id) ON DELETE CASCADE, den TEXT NOT NULL, castka INTEGER NOT NULL)');
        $x->exec('CREATE INDEX IF NOT EXISTS platby_o ON platby(objednavka)'); $x->exec('PRAGMA user_version = 3');
    });
    return $d = $x;
}
function estrans(PDO $x, callable $f) {
    $x->exec('BEGIN IMMEDIATE');
    try { $r = $f(); $x->exec('COMMIT'); return $r; } catch (Throwable $e) { try { $x->exec('ROLLBACK'); } catch (Throwable) {} throw $e; }
}
function esql(string $q, array $p = []): PDOStatement { $s = esdb()->prepare($q); $s->execute($p); return $s; }
function es_udalost(int $o, string $kdo, string $co): void { esql('INSERT INTO udalosti (objednavka, cas, kdo, co) VALUES (?, ?, ?, ?)', [$o, time(), $kdo, $co]); }
function es_tymy(): array { return array_column(obsah()['sekce']['tymy'], 'nazev', 'id') + ['nohejbal' => 'Nohejbal', 'jiny' => 'Bez týmu']; }
/* prvni cast radku pred svislou carou je velikost nebo barva */
function es_varianty(string $t): array { return array_values(array_filter(array_map(fn($r) => trim(explode('|', $r)[0]), explode("\n", $t)), fn($v) => $v !== '')); }
function es_celkem(array $pol): array { $k = 0; $bez = 0; foreach ($pol as $p) if ($p['cena'] === null) $bez += $p['ks']; else $k += $p['cena'] * $p['ks']; return ['celkem' => $k, 'bezCeny' => $bez]; }

/* --- objednavka z webu; $trener smi i terminy jen pro trenery, $rucne je zapis ve sprave --- */
function es_over(array $d, bool $trener = false, bool $rucne = false): array {
    $o = ['jmeno' => text_pole($d, 'jmeno', 80), 'email' => text_pole($d, 'email', 120), 'telefon' => text_pole($d, 'telefon', 25), 'hrac' => text_pole($d, 'hrac', 80), 'tym' => text_pole($d, 'tym', 40), 'vzkaz' => text_pole($d, 'vzkaz', 500, true), 'kolo' => text_pole($d, 'kolo', 40)];
    if ($o['jmeno'] === '') throw new Chyba('Vyplňte prosím své jméno.');
    if (!($rucne && $o['email'] === '') && !je_email($o['email'])) throw new Chyba('Zkontrolujte prosím e-mail.');
    if ($o['telefon'] !== '' && !preg_match('~^\+?[\d ()/.-]{6,24}$~D', $o['telefon'])) throw new Chyba('Zkontrolujte prosím telefon.');
    if (!isset(es_tymy()[$o['tym']])) throw new Chyba('Vyberte prosím tým.');
    $o['tym'] = es_tymy()[$o['tym']];
    $o['pokus'] = text_pole($d, 'pokus', 32); if (!preg_match('/^[a-f0-9]{32}$/D', $o['pokus'])) throw new Chyba('Objednávku se nepovedlo přečíst. Obnovte stránku.');
    $s = obsah()['sekce']; $dnes = date('Y-m-d'); $kolo = null;
    foreach ($s['kola'] as $k) if ($k['id'] === $o['kolo'] && ($rucne || empty($k['skryte'])) && ($trener || empty($k['treneri']))) $kolo = $k;
    if (!$kolo || !$rucne && ($dnes < $kolo['od'] || $dnes > $kolo['do'])) throw new Chyba('Tyto objednávky už jsou zavřené.');
    $zb = []; foreach ($s['zbozi'] as $z) if (($rucne || empty($z['skryte'])) && in_array($z['id'], $kolo['zbozi'], true)) $zb[$z['id']] = $z;
    $p = $d['polozky'] ?? null; if (!is_array($p) || !array_is_list($p) || !$p) throw new Chyba('Vyberte prosím zboží.');
    if (count($p) > 40) throw new Chyba('Objednávka má příliš mnoho položek.');
    $pol = [];
    foreach ($p as $x) {
        $z = is_array($x) && is_string($x['z'] ?? null) ? ($zb[$x['z']] ?? null) : null;
        if (!$z) throw new Chyba('Některé zboží už v nabídce není. Obnovte stránku a vyberte ho znovu.');
        if (!$rucne && !empty($z['vyprodano'])) throw new Chyba("{$z['nazev']}: už je vyprodané. Odeberte ho prosím z objednávky.");
        $v = $x['v'] ?? null; if (!is_string($v) || !in_array($v, es_varianty($z['velikosti']), true)) throw new Chyba("{$z['nazev']}: vyberte prosím velikost nebo barvu znovu.");
        $ks = $x['ks'] ?? null; if (!is_int($ks) || $ks < 1 || $ks > 20) throw new Chyba("{$z['nazev']}: zadejte 1 až 20 kusů.");
        $kl = $z['id'] . '|' . $v; if (isset($pol[$kl])) throw new Chyba('Stejné zboží je v objednávce dvakrát. Obnovte stránku.');
        $pol[$kl] = ['zbozi' => $z['id'], 'nazev' => $z['nazev'], 'varianta' => $v, 'ks' => $ks, 'cena' => $z['cena'] === '' ? null : (int)$z['cena'] + (int)$z['potisk']];
    }
    $o['polozky'] = array_values($pol);
    /* clovek musi objednat za cenu, kterou videl */
    if (!$rucne && ($d['celkem'] ?? null) !== es_celkem($o['polozky'])['celkem']) throw new Chyba('Ceny se mezitím změnily. Obnovte prosím stránku a zkontrolujte objednávku.');
    return $o + ['nazevKola' => $kolo['nazev'], 'platba' => $kolo['platba'], 'dodani' => $kolo['dodani']];
}
/* kdyz se spojeni prerusi a prohlizec posle to same znovu, vrati se puvodni objednavka */
function es_znovu(string $pokus): ?array { $s = esql('SELECT klic, cislo FROM objednavky WHERE pokus = ?', [$pokus]); return $s->fetch() ?: null; }
function es_prijmi(array $o, bool $ostra, string $kdo = 'Web'): array {
    return estrans(esdb(), function () use ($o, $ostra, $kdo) {
        if ($x = es_znovu($o['pokus'])) return $x;
        $klic = bin2hex(random_bytes(16));
        esql('INSERT INTO objednavky (klic, pokus, cas, ostra, kolo, kolo_nazev, platba, dodani, jmeno, email, telefon, hrac, tym, vzkaz, stav) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$klic, $o['pokus'], time(), (int)$ostra, $o['kolo'], $o['nazevKola'], $o['platba'], $o['dodani'], $o['jmeno'], $o['email'], $o['telefon'], $o['hrac'], $o['tym'], $o['vzkaz'], 'prijata']);
        $id = (int)esdb()->lastInsertId(); $cislo = (int)(date('y') . sprintf('%04d', $id));
        $s = es_celkem($o['polozky']);
        esql('UPDATE objednavky SET cislo = ?, vyzva = ? WHERE id = ?', [$cislo, $o['platba'] === 'qr' && !$s['bezCeny'] && $s['celkem'] ? time() : 0, $id]);
        foreach ($o['polozky'] as $p) esql('INSERT INTO polozky (objednavka, zbozi, nazev, varianta, ks, cena) VALUES (?, ?, ?, ?, ?, ?)', [$id, $p['zbozi'], $p['nazev'], $p['varianta'], $p['ks'], $p['cena']]);
        es_udalost($id, $kdo, $kdo === 'Web' ? 'Objednávka přijata' : 'Objednávka zapsána ručně');
        return ['klic' => $klic, 'cislo' => $cislo, 'id' => $id, 'nova' => true];
    });
}
/* Potvrzeni objednavky. Jmeno ani vzkaz v nem nejsou, aby pres nas nikdo neposilal cizim lidem vlastni texty.
   Objednavka plati, i kdyz e-mail neodejde; vysledek je v jeji historii. */
/* adresa webu; jina nez klubova se do e-mailu nikdy nedostane */
function es_web(): string {
    $h = $_SERVER['HTTP_HOST'] ?? ''; $doma = (bool)preg_match('/^localhost(:\d+)?$/D', $h);
    if (!$doma && !preg_match('/^((www|dev)\.)?skpostrizin\.cz$/Di', $h)) throw new Chyba('Otevřete správu webu na adrese klubu.');
    return ($doma ? 'http' : 'https') . "://$h";
}
function es_kc(int $x): string { return number_format($x, 0, ',', "\u{a0}") . "\u{a0}Kč"; }
/* QR Platba na ucet z casti Kontakty (transparentni ucet klubu); jen kdyz se ma opravdu platit */
function es_platba(array $o, array $p): ?array {
    $s = es_celkem($p); $u = obsah()['sekce']['kontakt']['ucet'];
    if (!$o['vyzva'] || $o['zaplaceno'] || $o['stav'] === 'storno' || $o['platba'] === 'trener' || $s['bezCeny'] || !$s['celkem'] || !preg_match('~^(?:(\d{1,6})-)?(\d{2,10})/(\d{4})$~D', $u, $m)) return null;
    $b = $m[3] . sprintf('%06d', (int)$m[1]) . sprintf('%010d', (int)$m[2]); $z = 0; foreach (str_split($b . '123500') as $c) $z = ($z * 10 + (int)$c) % 97;
    $iban = 'CZ' . sprintf('%02d', 98 - $z) . $b;
    return ['ucet' => $u, 'castka' => $s['celkem'], 'vs' => $o['cislo'], 'matice' => qr_matice("SPD*1.0*ACC:$iban*AM:{$s['celkem']}.00*CC:CZK*X-VS:{$o['cislo']}*RN:SK POSTRIZIN*MSG:" . ($o['ostra'] ? "ESHOP {$o['cislo']}" : 'ZKOUSKA NEPLATIT'))];
}
function es_potvrd(array $n, array $o, bool $ostra, string $odkaz): void {
    $c = posta(); $ostre = $ostra && $c['ostry'] === true; $k = obsah()['sekce']['kontakt']; $s = es_celkem($o['polozky']);
    $kc = es_kc(...); $nad = "Objednávka č. {$n['cislo']}"; $uvod = 'děkujeme, vaše objednávka k nám dorazila.';
    $celkem = $s['bezCeny'] ? ($s['celkem'] ? $kc($s['celkem']) . ' a ' . $s['bezCeny'] . ' ks, u kterých cenu upřesníme' : 'cenu upřesníme') : $kc($s['celkem']);
    $rad = array_map(fn($p) => ["{$p['ks']} × {$p['nazev']}, {$p['varianta']}", $p['cena'] === null ? 'upřesníme' : $kc($p['cena'] * $p['ks'])], $o['polozky']); $td = 'padding:9px 0;border-bottom:1px solid #d9e6d6';
    try {
        brzda('objmail|' . strtolower($o['email']), 4, true);
        smtp_posli($c, [['komu' => posta_komu([$o['email']], $ostre, $c), 'predmet' => ($ostre ? '' : '[TEST] ') . $nad . ', SK Postřižín', 'odpoved' => $ostre ? $k['email'] : $c['test'],
            'text' => ($ostre ? '' : "ZKUŠEBNÍ PROVOZ\nV ostrém provozu by šlo: {$o['email']}\n\n") . "Dobrý den,\n\n$uvod\n\n$nad\n" . implode("\n", array_map(fn($r) => "- $r[0]: $r[1]", $rad)) . "\nCelkem: $celkem\n\nCo se s objednávkou děje, uvidíte tady:\n$odkaz\n\nOdkaz je jen váš, nikomu ho nepřeposílejte.\n\nSportovní zdar,\nSK Postřižín",
            'html' => mail_obal($nad, '<p style="margin:0 0 12px">Dobrý den,</p><p style="margin:0 0 14px">' . $uvod . '</p><table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . implode('', array_map(fn($r) => "<tr><td style=\"$td;padding-right:14px\">" . mail_e($r[0]) . "</td><td align=\"right\" style=\"$td;white-space:nowrap\">" . mail_e($r[1]) . '</td></tr>', $rad)) . '</table><p style="margin:14px 0 0;text-align:right">Celkem <b style="color:#1f5217">' . mail_e($celkem) . '</b></p>'
                . '<p style="margin:22px 0 10px"><a href="' . mail_e($odkaz) . '" style="display:inline-block;background:#2e7322;color:#ffffff;text-decoration:none;font-weight:bold;border-radius:10px;padding:13px 24px">Zobrazit objednávku</a></p><p style="margin:0;font-size:14px;color:#536158">Uvidíte tam, co se s objednávkou děje. Odkaz je jen váš, nikomu ho nepřeposílejte.</p><p style="margin:16px 0 0">Sportovní zdar,<br>SK Postřižín</p>', $ostre, [$o['email']])]]);
        es_udalost($n['id'], 'Web', $ostre ? 'Potvrzení odesláno e-mailem' : 'Potvrzení odesláno na zkušební adresu');
    } catch (Throwable $e) { error_log('objednavka, potvrzeni: ' . $e->getMessage()); es_udalost($n['id'], 'Web', 'Potvrzení e-mailem se nepovedlo odeslat'); }
}
/* upozorneni tomu, kdo objednavky vyrizuje (Posta a prijemci); objednavka plati, i kdyz neodejde */
function es_upozorni(array $n, array $o, bool $ostra): void {
    $c = posta(); $ostre = $ostra && $c['ostry'] === true; $cil = posta_cil('eshop', $c); $s = es_celkem($o['polozky']); $nad = "Nová objednávka č. {$n['cislo']}"; $web = es_web() . '/admin/';
    $rad = array_map(fn($p) => "{$p['ks']} × {$p['nazev']}, {$p['varianta']}", $o['polozky']); $celkem = $s['bezCeny'] ? 'cenu upřesníme' : es_kc($s['celkem']);
    $u = ['Jméno' => $o['jmeno'], 'Tým' => $o['tym'], 'Hráč' => $o['hrac'], 'E-mail' => $o['email'], 'Telefon' => $o['telefon'], 'Celkem' => $celkem, 'Vzkaz' => $o['vzkaz']]; $u = array_filter($u, fn($x) => $x !== '');
    try {
        smtp_posli($c, [['komu' => posta_komu($cil, $ostre, $c), 'predmet' => ($ostre ? '' : '[TEST] ') . $nad, 'odpoved' => $ostre ? $o['email'] : $c['test'],
            'text' => ($ostre ? '' : "ZKUŠEBNÍ PROVOZ\nV ostrém provozu by šlo: " . implode(', ', $cil) . "\n\n") . "$nad\n- " . implode("\n- ", $rad) . "\n\n" . implode("\n", array_map(fn($a, $b) => "$a: $b", array_keys($u), $u)) . "\n\nObjednávky najdete ve správě webu:\n$web",
            'html' => mail_obal($nad, '<ul style="margin:0 0 14px;padding-left:20px">' . implode('', array_map(fn($x) => '<li>' . mail_e($x) . '</li>', $rad)) . '</ul><table role="presentation" width="100%" cellpadding="0" cellspacing="0">'
                . implode('', array_map(fn($a, $b) => '<tr><td style="padding:9px 14px 9px 0;border-bottom:1px solid #d9e6d6;color:#536158;width:84px;vertical-align:top">' . $a . '</td><td style="padding:9px 0;border-bottom:1px solid #d9e6d6">' . mail_e($b) . '</td></tr>', array_keys($u), $u))
                . '</table><p style="margin:22px 0 0"><a href="' . mail_e($web) . '" style="display:inline-block;background:#2e7322;color:#ffffff;text-decoration:none;font-weight:bold;border-radius:10px;padding:13px 24px">Otevřít správu</a></p>', $ostre, $cil)]]);
    } catch (Throwable $e) { error_log('objednavka, upozorneni: ' . $e->getMessage()); es_udalost($n['id'], 'Web', 'Upozornění správci se nepovedlo odeslat'); }
}
/* co vidi rodic pres soukromy odkaz; kontakty ani interni poznamka tu nejsou */
function es_verejna(string $klic): array {
    $o = preg_match('/^[a-f0-9]{32}$/D', $klic) ? esql('SELECT * FROM objednavky WHERE klic = ?', [$klic])->fetch() : false;
    if (!$o) throw new Chyba('Tuto objednávku jsme nenašli. Zkontrolujte prosím odkaz.');
    $p = esql('SELECT nazev, varianta, ks, cena FROM polozky WHERE objednavka = ? ORDER BY id', [$o['id']])->fetchAll();
    return ['cislo' => $o['cislo'], 'cas' => date('j. n. Y H:i', $o['cas']), 'kolo' => $o['kolo_nazev'], 'platba' => $o['platba'], 'dodani' => $o['dodani'], 'stav' => $o['stav'], 'stavText' => STAVY[$o['stav']] ?? $o['stav'], 'zaplaceno' => (bool)$o['zaplaceno'], 'test' => !$o['ostra'], 'polozky' => $p, 'qr' => es_platba($o, $p)] + es_celkem($p);
}

/* --- administrace --- */
/* cislo v menu nesmi zastavit celou spravu */
function es_nove(): int { try { return (int)esql("SELECT COUNT(*) FROM objednavky WHERE stav = 'prijata'")->fetchColumn(); } catch (Throwable $e) { error_log('eshop: ' . $e->getMessage()); return 0; } }
function es_ven(): array {
    $pol = []; $uda = [];
    foreach (esql('SELECT objednavka, zbozi, nazev, varianta, ks, cena FROM polozky ORDER BY id') as $p) { $i = $p['objednavka']; unset($p['objednavka']); $pol[$i][] = $p; }
    foreach (esql('SELECT objednavka, cas, kdo, co FROM udalosti ORDER BY id DESC') as $u) $uda[$u['objednavka']][] = ['cas' => date('j. n. Y H:i', $u['cas']), 'kdo' => $u['kdo'], 'co' => $u['co']];
    $o = []; $pla = esql('SELECT objednavka, SUM(castka) FROM platby GROUP BY objednavka')->fetchAll(PDO::FETCH_KEY_PAIR); $f = fio_stav();
    foreach (esql('SELECT * FROM objednavky ORDER BY id DESC') as $x) $o[] = ['id' => $x['id'], 'cislo' => $x['cislo'], 'cas' => date('j. n. Y H:i', $x['cas']), 'test' => !$x['ostra'], 'kolo' => $x['kolo'], 'koloNazev' => $x['kolo_nazev'], 'jmeno' => $x['jmeno'], 'email' => $x['email'], 'telefon' => $x['telefon'], 'hrac' => $x['hrac'], 'tym' => $x['tym'], 'vzkaz' => $x['vzkaz'], 'stav' => $x['stav'], 'zaplaceno' => (bool)$x['zaplaceno'], 'vyzva' => (bool)$x['vyzva'], 'platba' => $x['platba'], 'prislo' => isset($pla[$x['id']]) ? $pla[$x['id']] / 100 : null, 'poznamka' => $x['poznamka'], 'klic' => $x['klic'], 'polozky' => $pol[$x['id']] ?? [], 'udalosti' => $uda[$x['id']] ?? []] + es_celkem($pol[$x['id']] ?? []);
    return ['objednavky' => $o, 'stavy' => STAVY, 'nove' => es_nove(), 'rezim' => posta_rezim(), 'testAdresa' => posta()['test'], 'nabidka' => es_nabidka(), 'tymy' => es_tymy(), 'platby' => ['cas' => $f['cas'] ? date('j. n. Y H:i', $f['cas']) : '', 'chyba' => $f['chyba'], 'stare' => fio_stare()]];
}
function es_najdi($id): array { return (is_int($id) ? esql('SELECT * FROM objednavky WHERE id = ?', [$id])->fetch() : false) ?: throw new Chyba('Tato objednávka už neexistuje. Obnovte stránku.'); }
/* meni se jen to, co prohlizec poslal; stav pred zmenou musi sedet, aby si dva lide neprepsali praci */
function es_zmen(array $d, string $kdo): void {
    estrans(esdb(), function () use ($d, $kdo) {
        $o = es_najdi($d['id'] ?? null); $i = $o['id'];
        if (isset($d['stav'])) {
            if (!is_string($d['stav']) || !isset(STAVY[$d['stav']])) throw new Chyba('Neznámý stav.');
            if (($d['pred'] ?? null) !== $o['stav']) throw new Chyba('Stav mezitím změnil někdo jiný. Obnovte stránku.');
            if ($d['stav'] !== $o['stav']) { esql('UPDATE objednavky SET stav = ? WHERE id = ?', [$d['stav'], $i]); es_udalost($i, $kdo, 'Stav: ' . (STAVY[$o['stav']] ?? $o['stav']) . ' → ' . STAVY[$d['stav']]); }
        }
        if (isset($d['zaplaceno'])) {
            if (!is_bool($d['zaplaceno'])) throw new Chyba('Neplatná hodnota.');
            if ($d['zaplaceno'] !== (bool)$o['zaplaceno']) { esql('UPDATE objednavky SET zaplaceno = ? WHERE id = ?', [(int)$d['zaplaceno'], $i]); es_udalost($i, $kdo, $d['zaplaceno'] ? 'Označeno jako zaplacené' : 'Zaplacení zrušeno'); }
        }
        if (isset($d['poznamka'])) { $t = text_pole($d, 'poznamka', 500, true); if ($t !== $o['poznamka']) { esql('UPDATE objednavky SET poznamka = ? WHERE id = ?', [$t, $i]); es_udalost($i, $kdo, $t === '' ? 'Poznámka smazána' : 'Poznámka upravena'); } }
    });
}
function es_smaz($id): void {
    estrans(esdb(), function () use ($id) {
        $o = es_najdi($id); if ($o['ostra'] && $o['stav'] !== 'storno') throw new Chyba('Nejdřív objednávku stornujte, potom ji půjde smazat.');
        esql('DELETE FROM objednavky WHERE id = ?', [$o['id']]);
    });
}

/* podklad pro rucni zapis: vsechny terminy i se skrytymi */
function es_nabidka(): array {
    $s = obsah()['sekce']; $z = array_column($s['zbozi'], null, 'id'); $o = [];
    foreach ($s['kola'] as $k) $o[] = ['id' => $k['id'], 'nazev' => $k['nazev'], 'zbozi' => array_map(fn($i) => ['id' => $i, 'nazev' => $z[$i]['nazev'], 'varianty' => es_varianty($z[$i]['velikosti'])], array_values(array_filter($k['zbozi'], fn($i) => isset($z[$i]))))];
    return $o;
}
/* Konecne ceny podle faktury: cena za kus i s potiskem pro cely termin. Komu uz odesly platebni udaje, tomu se nemeni. */
function es_ceny(array $d, string $kdo): int {
    $k = $d['kolo'] ?? null; $c = $d['ceny'] ?? null; if (!is_string($k) || !is_array($c) || !$c || count($c) > 200) throw new Chyba('Vyberte termín a vyplňte ceny.');
    foreach ($c as $x) if (!is_int($x) || $x < 0 || $x > 100000) throw new Chyba('Ceny zadejte v celých korunách.');
    return estrans(esdb(), function () use ($k, $c, $kdo) {
        $n = 0;
        foreach (esql("SELECT id FROM objednavky WHERE kolo = ? AND ostra = ? AND vyzva = 0 AND zaplaceno = 0 AND stav <> 'storno'", [$k, (int)(posta_rezim() === 'ostry')])->fetchAll(PDO::FETCH_COLUMN) as $i) {
            $t = [];
            foreach (esql('SELECT id, zbozi, nazev, varianta, cena FROM polozky WHERE objednavka = ?', [$i])->fetchAll() as $p) {
                $nova = $c[$p['zbozi']] ?? null; if ($nova === null || $p['cena'] === $nova) continue;
                esql('UPDATE polozky SET cena = ? WHERE id = ?', [$nova, $p['id']]); $t[] = "{$p['nazev']}, {$p['varianta']}: " . ($p['cena'] === null ? 'bez ceny' : es_kc($p['cena'])) . ' → ' . es_kc($nova);
            }
            if ($t) { es_udalost($i, $kdo, 'Cena ' . implode('; ', $t)); $n++; }
        }
        return $n;
    });
}

/* --- e-maily o objednavce: z administrace pri ulozeni nebo hromadne; Platba prijata odejde sama, kdyz platba presne sedi (platby.php) --- */
const ES_MAILY = [
    'platba' => ['Platba', 'vaše objednávka je připravená k zaplacení. Stačí naskenovat QR kód v aplikaci banky.'],
    'prijato' => ['Platba přijata', 'děkujeme, vaše platba dorazila.'],
    'objednana' => ['Objednáno u dodavatele', 'vaše zboží jsme objednali u dodavatele. Ozveme se, až bude k vyzvednutí.'],
    'pripravena' => ['Připraveno k vyzvednutí', 'vaše objednávka je připravená k vyzvednutí. Domluvte se prosím s trenérem.'],
    'storno' => ['Objednávka zrušena', 'vaši objednávku jsme zrušili. Pokud o tom nevíte, ozvěte se nám prosím.'],
];
function es_mail(array $o, string $co, string $web): void {
    $c = posta(); if (!posta_je($c)) throw new Chyba('Pošta není nastavená.');
    $ostre = $o['ostra'] && $c['ostry'] === true; $k = obsah()['sekce']['kontakt']; [$nad, $uvod] = ES_MAILY[$co]; $odkaz = "$web/objednavka.html#{$o['klic']}";
    $p = esql('SELECT nazev, varianta, ks, cena FROM polozky WHERE objednavka = ? ORDER BY id', [$o['id']])->fetchAll(); $q = $co === 'platba' ? es_platba($o, $p) : null;
    if ($co === 'platba' && !$q) throw new Chyba('Platební údaje se nepovedlo připravit. Zkontrolujte číslo účtu v Kontaktech.');
    $td = 'padding:9px 0;border-bottom:1px solid #d9e6d6'; $rad = array_map(fn($x) => "{$x['ks']} × {$x['nazev']}, {$x['varianta']}", $p); $celkem = es_kc(es_celkem($p)['celkem']);
    $pl = $q ? ['Částka' => es_kc($q['castka']), 'Účet' => $q['ucet'], 'Variabilní symbol' => (string)$q['vs']] : ($co === 'prijato' ? ['Zaplaceno' => $celkem] : []);
    $m = ['komu' => posta_komu([$o['email']], $ostre, $c), 'predmet' => ($ostre ? '' : '[TEST] ') . "$nad, objednávka č. {$o['cislo']}", 'odpoved' => $ostre ? $k['email'] : $c['test'],
        'text' => ($ostre ? '' : "ZKUŠEBNÍ PROVOZ, NEPLAŤTE\nV ostrém provozu by šlo: {$o['email']}\n\n") . "Dobrý den,\n\n$uvod\n\nObjednávka č. {$o['cislo']}\n- " . implode("\n- ", $rad) . "\n" . implode('', array_map(fn($a, $b) => "$a: $b\n", array_keys($pl), $pl)) . "\nPodrobnosti najdete tady:\n$odkaz\n\nOdkaz je jen váš, nikomu ho nepřeposílejte.\n\nSportovní zdar,\nSK Postřižín",
        'html' => mail_obal($nad, '<p style="margin:0 0 12px">Dobrý den,</p><p style="margin:0 0 14px">' . mail_e($uvod) . '</p>'
            . ($q ? '<p style="text-align:center;margin:18px 0 6px"><img src="cid:qr" width="230" height="230" alt="QR kód k platbě"></p>' . ($ostre ? '' : '<p style="text-align:center;margin:0 0 10px;color:#a32020;font-weight:bold">Zkouška, neplaťte.</p>') : '')
            . ($pl ? '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . implode('', array_map(fn($a, $b) => "<tr><td style=\"$td\">" . mail_e($a) . "</td><td align=\"right\" style=\"$td\"><b>" . mail_e($b) . '</b></td></tr>', array_keys($pl), $pl)) . '</table>' : '')
            . mail_ramecek("Objednávka č. {$o['cislo']}", '<ul style="margin:8px 0 0;padding-left:20px">' . implode('', array_map(fn($r) => '<li>' . mail_e($r) . '</li>', $rad)) . '</ul>')
            . ($q ? '<p style="margin:16px 0 0;font-size:14px;color:#536158">Platíte z telefonu? Otevřete objednávku a QR kód si uložte jako obrázek, banka ho umí načíst z galerie.</p>' : '')
            . '<p style="margin:22px 0 10px"><a href="' . mail_e($odkaz) . '" style="display:inline-block;background:#2e7322;color:#ffffff;text-decoration:none;font-weight:bold;border-radius:10px;padding:13px 24px">Zobrazit objednávku</a></p><p style="margin:16px 0 0">Sportovní zdar,<br>SK Postřižín</p>', $ostre, [$o['email']])];
    if ($q) $m['qr'] = qr_png($q['matice']);
    smtp_posli($c, [$m]);
}
/* Nanecisto vrati, co se komu stane; naostro udela totez. Stejny e-mail nejde dvakrat, pokud to clovek vyslovne nechce. */
function es_hromadne(array $d, string $kdo, string $web): array {
    $ids = $d['ids'] ?? null; $co = $d['co'] ?? ''; $stav = $d['stav'] ?? ''; $mail = ($d['mail'] ?? false) === true; $necisto = ($d['nanecisto'] ?? true) === true; $znovu = ($d['znovu'] ?? false) === true;
    if (!is_array($ids) || !array_is_list($ids) || !$ids || count($ids) > ($necisto ? 1000 : 5)) throw new Chyba('Vyberte objednávky.');
    if (!in_array($co, ['stav', 'platba', 'prijato'], true) || $co === 'stav' && (!is_string($stav) || !isset(STAVY[$stav]))) throw new Chyba('Neznámá akce.');
    $typ = $co === 'stav' ? $stav : $co; if ($co !== 'stav') $mail = true;
    if ($mail && !isset(ES_MAILY[$typ])) throw new Chyba('K tomuto stavu e-mail neposíláme.');
    if ($mail && posta_rezim() === '') throw new Chyba('Pošta není nastavená.');
    $plan = [];
    foreach (array_unique($ids, SORT_REGULAR) as $id) {
        /* zmena a zaznam se ulozi drive, nez odejde e-mail: dva lide najednou ho tak neposlou dvakrat */
        $r = estrans(esdb(), function () use ($id, $co, $stav, $typ, $mail, $necisto, $znovu, $kdo) {
            $o = es_najdi($id); $s = es_celkem(esql('SELECT ks, cena FROM polozky WHERE objednavka = ?', [$id])->fetchAll()); $proc = '';
            if ($co === 'platba') $proc = $o['stav'] === 'storno' ? 'stornovaná' : ($o['zaplaceno'] ? 'už zaplaceno' : ($o['platba'] === 'trener' ? 'platí se u trenéra' : ($s['bezCeny'] ? 'chybí cena' : ($s['celkem'] ? '' : 'nic se neplatí'))));
            elseif ($co === 'prijato') $proc = $o['zaplaceno'] ? '' : 'není zaplaceno';
            elseif ($o['stav'] === 'storno' && $stav !== 'storno') $proc = 'stornovaná';
            $text = $mail ? 'E-mail: ' . ES_MAILY[$typ][0] : ''; $mailProc = '';
            if ($proc === '' && $mail) {
                $od = $co === 'stav' ? ($o['stav'] === $stav ? (int)esql("SELECT COALESCE(MAX(id), 0) FROM udalosti WHERE objednavka = ? AND co LIKE 'Stav:%'", [$id])->fetchColumn() : PHP_INT_MAX) : 0;
                if ($o['email'] === '') $mailProc = 'nemá e-mail';
                elseif (!$znovu && $od < PHP_INT_MAX && esql('SELECT COUNT(*) FROM udalosti WHERE objednavka = ? AND id > ? AND co = ?', [$id, $od, $text])->fetchColumn()) $mailProc = 'e-mail už dostal';
            }
            $posle = $proc === '' && $mail && $mailProc === ''; $zmena = $proc === '' && $co === 'stav' && $o['stav'] !== $stav; $u = 0;
            if (!$necisto) {
                if ($zmena) { esql('UPDATE objednavky SET stav = ? WHERE id = ?', [$stav, $id]); es_udalost($id, $kdo, 'Stav: ' . (STAVY[$o['stav']] ?? $o['stav']) . ' → ' . STAVY[$stav]); }
                if ($proc === '' && $co === 'platba' && !$o['vyzva']) { esql('UPDATE objednavky SET vyzva = ? WHERE id = ?', [time(), $id]); es_udalost($id, $kdo, 'Platební údaje zpřístupněny'); }
                if ($posle) { es_udalost($id, $kdo, $text); $u = (int)esdb()->lastInsertId(); }
            }
            return ['id' => $id, 'cislo' => $o['cislo'], 'jmeno' => $o['jmeno'], 'email' => $o['email'], 'posle' => $posle, 'zmena' => $zmena, 'proc' => $proc ?: $mailProc, 'u' => $u];
        });
        if ($r['u']) try { es_mail(es_najdi($id), $typ, $web); } catch (Throwable $e) {
            error_log('eshop, e-mail: ' . $e->getMessage()); $r['posle'] = false; $r['proc'] = 'e-mail se nepovedlo odeslat';
            esql('UPDATE udalosti SET co = ? WHERE id = ?', ['Nepovedlo se: ' . ES_MAILY[$typ][0], $r['u']]);
        }
        unset($r['u']); $plan[] = $r;
    }
    return $plan;
}

/* --- Excel: souhrn pro dodavatele, objednavky, rozdavani podle tymu --- */
function es_excel(string $kolo): string {
    if (!class_exists('ZipArchive')) throw new Chyba('Server neumí vytvořit Excel.');
    $ob = esql("SELECT * FROM objednavky WHERE kolo = ? AND ostra = ? AND stav <> 'storno' ORDER BY tym, jmeno", [$kolo, (int)(posta_rezim() === 'ostry')])->fetchAll(); if (!$ob) throw new Chyba('V tomto termínu zatím není žádná objednávka.');
    $poradi = []; foreach (obsah()['sekce']['zbozi'] as $z) foreach (es_varianty($z['velikosti']) as $v) $poradi["{$z['nazev']}|$v"] = count($poradi);
    $so = []; $A = [['Číslo', 'Jméno', 'Hráč', 'Tým', 'Telefon', 'E-mail', 'Zboží', 'Velikost', 'Kusů', 'Kč za kus', 'Kč celkem', 'Stav', 'Zaplaceno', 'Poznámka rodiče', 'Interní poznámka']]; $R = [['Tým', 'Jméno', 'Hráč', 'Zboží', 'Zaplaceno', 'Předáno']];
    foreach ($ob as $o) {
        $t = [];
        foreach (esql('SELECT * FROM polozky WHERE objednavka = ? ORDER BY id', [$o['id']]) as $p) {
            $k = "{$p['nazev']}|{$p['varianta']}"; $so[$k] ??= [$p['nazev'], $p['varianta'], 0]; $so[$k][2] += $p['ks']; $t[] = "{$p['ks']} × {$p['nazev']}, {$p['varianta']}";
            $A[] = [$o['cislo'], $o['jmeno'], $o['hrac'], $o['tym'], $o['telefon'], $o['email'], $p['nazev'], $p['varianta'], $p['ks'], $p['cena'] ?? '', $p['cena'] === null ? '' : $p['cena'] * $p['ks'], STAVY[$o['stav']] ?? $o['stav'], $o['zaplaceno'] ? 'ano' : 'ne', $o['vzkaz'], $o['poznamka']];
        }
        $R[] = [$o['tym'], $o['jmeno'], $o['hrac'], implode("\n", $t), $o['zaplaceno'] ? 'ano' : 'ne', ''];
    }
    uksort($so, fn($a, $b) => ($poradi[$a] ?? 9999) <=> ($poradi[$b] ?? 9999));
    $listy = ['Pro dodavatele' => [['Zboží', 'Velikost', 'Kusů'], ...array_values($so), ['Celkem', '', array_sum(array_column($so, 2))]], 'Objednávky' => $A, 'Rozdávání' => $R];
    $e = fn($t) => htmlspecialchars(preg_replace('/[^\P{C}\n]/u', '', (string)$t), ENT_XML1 | ENT_QUOTES, 'UTF-8'); $h = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'; $n = 'http://schemas.openxmlformats.org/'; $f = [];
    $wb = $rel = $ct = ''; $i = 0;
    foreach ($listy as $jm => $rady) {
        $i++; $sir = []; $x = '';
        foreach ($rady as $r => $bunky) {
            $x .= '<row r="' . ($r + 1) . '">';
            foreach (array_values($bunky) as $c => $b) { $a = chr(65 + $c) . ($r + 1); $st = $r ? 2 : 1; $sir[$c] = max($sir[$c] ?? 8, min(50, max(array_map('mb_strlen', explode("\n", (string)$b))) + 2)); $x .= is_int($b) ? "<c r=\"$a\" s=\"$st\"><v>$b</v></c>" : "<c r=\"$a\" s=\"$st\" t=\"inlineStr\"><is><t xml:space=\"preserve\">" . $e($b) . '</t></is></c>'; }
            $x .= '</row>';
        }
        $f["xl/worksheets/sheet$i.xml"] = "$h<worksheet xmlns=\"{$n}spreadsheetml/2006/main\"><sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"1\" topLeftCell=\"A2\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews><cols>" . implode('', array_map(fn($c, $w) => '<col min="' . ($c + 1) . '" max="' . ($c + 1) . "\" width=\"$w\" customWidth=\"1\"/>", array_keys($sir), $sir)) . "</cols><sheetData>$x</sheetData></worksheet>";
        $wb .= "<sheet name=\"$jm\" sheetId=\"$i\" r:id=\"rId$i\"/>"; $rel .= "<Relationship Id=\"rId$i\" Type=\"{$n}officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet$i.xml\"/>"; $ct .= "<Override PartName=\"/xl/worksheets/sheet$i.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
    }
    $f['xl/workbook.xml'] = "$h<workbook xmlns=\"{$n}spreadsheetml/2006/main\" xmlns:r=\"{$n}officeDocument/2006/relationships\"><sheets>$wb</sheets></workbook>";
    $f['xl/_rels/workbook.xml.rels'] = "$h<Relationships xmlns=\"{$n}package/2006/relationships\">$rel<Relationship Id=\"rId9\" Type=\"{$n}officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/></Relationships>";
    $f['_rels/.rels'] = "$h<Relationships xmlns=\"{$n}package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"{$n}officeDocument/2006/relationships/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>";
    $f['xl/styles.xml'] = "$h<styleSheet xmlns=\"{$n}spreadsheetml/2006/main\"><fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><name val=\"Calibri\"/></font></fonts><fills count=\"2\"><fill><patternFill patternType=\"none\"/></fill><fill><patternFill patternType=\"gray125\"/></fill></fills><borders count=\"1\"><border/></borders><cellStyleXfs count=\"1\"><xf/></cellStyleXfs><cellXfs count=\"3\"><xf/><xf fontId=\"1\" applyFont=\"1\"/><xf applyAlignment=\"1\"><alignment vertical=\"top\" wrapText=\"1\"/></xf></cellXfs></styleSheet>";
    $f['[Content_Types].xml'] = "$h<Types xmlns=\"{$n}package/2006/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml\"/>$ct</Types>";
    $tmp = tempnam(data_slozka(), 'xls'); $z = new ZipArchive();
    try { if ($z->open($tmp, ZipArchive::OVERWRITE) !== true) throw new Chyba('Excel se nepovedlo vytvořit.'); foreach ($f as $k => $t) $z->addFromString($k, $t); $z->close(); return (string)file_get_contents($tmp); } finally { @unlink($tmp); }
}
/* co smi videt navstevnik e-shopu: terminy jen pro trenery a jejich zbozi server ostatnim neposle */
function es_pro(array $s, bool $trener): array {
    $s['kola'] = array_values(array_filter($s['kola'], fn($k) => empty($k['skryte']) && ($trener || empty($k['treneri']))));
    $je = array_flip(array_merge([], ...array_column($s['kola'], 'zbozi'))); $s['zbozi'] = array_values(array_filter($s['zbozi'], fn($z) => isset($je[$z['id']]))); return $s;
}

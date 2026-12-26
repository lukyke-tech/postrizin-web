<?php
/* E-shop: objednavky v databazi web-data/eshop.sqlite. Hosting ma starsi SQLite 3.7.17, proto jen zakladni prikazy
   (bez ON CONFLICT DO UPDATE, RETURNING, WITH a funkci okna). Cenu pocita vzdy server. */
const STAVY = ['prijata' => 'Přijatá', 'objednana' => 'Objednaná u dodavatele', 'potisk' => 'Na potisku', 'pripravena' => 'Připravená k vyzvednutí', 'vydana' => 'Vydaná', 'storno' => 'Storno'];
function esdb(): PDO {
    static $d = null; if ($d) return $d;
    if (!extension_loaded('pdo_sqlite')) throw new Chyba('Na serveru chybí databáze SQLite.');
    $f = data_slozka() . '/eshop.sqlite';
    $x = new PDO("sqlite:$f", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 8]);
    @chmod($f, 0600); $x->exec('PRAGMA foreign_keys = ON');
    if ((int)$x->query('PRAGMA user_version')->fetchColumn() < 1) estrans($x, function () use ($x) {
        /* AUTOINCREMENT: cislo smazane objednavky uz nikdo nedostane, je to variabilni symbol */
        $x->exec('CREATE TABLE IF NOT EXISTS objednavky (id INTEGER PRIMARY KEY AUTOINCREMENT, cislo INTEGER UNIQUE, klic TEXT NOT NULL UNIQUE, pokus TEXT NOT NULL UNIQUE, cas INTEGER NOT NULL, ostra INTEGER NOT NULL, kolo TEXT NOT NULL, kolo_nazev TEXT NOT NULL, platba TEXT NOT NULL, dodani TEXT NOT NULL, jmeno TEXT NOT NULL, email TEXT NOT NULL, telefon TEXT NOT NULL, hrac TEXT NOT NULL, tym TEXT NOT NULL, vzkaz TEXT NOT NULL, stav TEXT NOT NULL, zaplaceno INTEGER NOT NULL DEFAULT 0, poznamka TEXT NOT NULL DEFAULT \'\')');
        $x->exec('CREATE TABLE IF NOT EXISTS polozky (id INTEGER PRIMARY KEY, objednavka INTEGER NOT NULL REFERENCES objednavky(id) ON DELETE CASCADE, zbozi TEXT NOT NULL, nazev TEXT NOT NULL, varianta TEXT NOT NULL, ks INTEGER NOT NULL, cena INTEGER)');
        $x->exec('CREATE TABLE IF NOT EXISTS udalosti (id INTEGER PRIMARY KEY, objednavka INTEGER NOT NULL REFERENCES objednavky(id) ON DELETE CASCADE, cas INTEGER NOT NULL, kdo TEXT NOT NULL, co TEXT NOT NULL)');
        $x->exec('CREATE INDEX IF NOT EXISTS polozky_o ON polozky(objednavka)'); $x->exec('CREATE INDEX IF NOT EXISTS udalosti_o ON udalosti(objednavka)');
        $x->exec('PRAGMA user_version = 1');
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

/* --- objednavka z webu --- */
function es_over(array $d): array {
    $o = ['jmeno' => text_pole($d, 'jmeno', 80), 'email' => text_pole($d, 'email', 120), 'telefon' => text_pole($d, 'telefon', 25), 'hrac' => text_pole($d, 'hrac', 80), 'tym' => text_pole($d, 'tym', 40), 'vzkaz' => text_pole($d, 'vzkaz', 500, true), 'kolo' => text_pole($d, 'kolo', 40)];
    if ($o['jmeno'] === '') throw new Chyba('Vyplňte prosím své jméno.');
    if ($o['email'] === '' || !je_email($o['email'])) throw new Chyba('Zkontrolujte prosím e-mail.');
    if ($o['telefon'] !== '' && !preg_match('~^\+?[\d ()/.-]{6,24}$~D', $o['telefon'])) throw new Chyba('Zkontrolujte prosím telefon.');
    if (!isset(es_tymy()[$o['tym']])) throw new Chyba('Vyberte prosím tým.');
    $o['tym'] = es_tymy()[$o['tym']];
    $o['pokus'] = text_pole($d, 'pokus', 32); if (!preg_match('/^[a-f0-9]{32}$/D', $o['pokus'])) throw new Chyba('Objednávku se nepovedlo přečíst. Obnovte stránku.');
    $s = obsah()['sekce']; $dnes = date('Y-m-d'); $kolo = null;
    foreach ($s['kola'] as $k) if ($k['id'] === $o['kolo'] && empty($k['skryte'])) $kolo = $k;
    if (!$kolo || $dnes < $kolo['od'] || $dnes > $kolo['do']) throw new Chyba('Tyto objednávky už jsou zavřené.');
    $zb = []; foreach ($s['zbozi'] as $z) if (empty($z['skryte']) && in_array($z['id'], $kolo['zbozi'], true)) $zb[$z['id']] = $z;
    $p = $d['polozky'] ?? null; if (!is_array($p) || !array_is_list($p) || !$p) throw new Chyba('Vyberte prosím zboží.');
    if (count($p) > 40) throw new Chyba('Objednávka má příliš mnoho položek.');
    $pol = [];
    foreach ($p as $x) {
        $z = is_array($x) && is_string($x['z'] ?? null) ? ($zb[$x['z']] ?? null) : null;
        if (!$z) throw new Chyba('Některé zboží už v nabídce není. Obnovte stránku a vyberte ho znovu.');
        if (!empty($z['vyprodano'])) throw new Chyba("{$z['nazev']}: už je vyprodané. Odeberte ho prosím z objednávky.");
        $v = $x['v'] ?? null; if (!is_string($v) || !in_array($v, es_varianty($z['velikosti']), true)) throw new Chyba("{$z['nazev']}: vyberte prosím velikost nebo barvu znovu.");
        $ks = $x['ks'] ?? null; if (!is_int($ks) || $ks < 1 || $ks > 20) throw new Chyba("{$z['nazev']}: zadejte 1 až 20 kusů.");
        $kl = $z['id'] . '|' . $v; if (isset($pol[$kl])) throw new Chyba('Stejné zboží je v objednávce dvakrát. Obnovte stránku.');
        $pol[$kl] = ['zbozi' => $z['id'], 'nazev' => $z['nazev'], 'varianta' => $v, 'ks' => $ks, 'cena' => $z['cena'] === '' ? null : (int)$z['cena'] + (int)$z['potisk']];
    }
    $o['polozky'] = array_values($pol);
    /* clovek musi objednat za cenu, kterou videl */
    if (($d['celkem'] ?? null) !== es_celkem($o['polozky'])['celkem']) throw new Chyba('Ceny se mezitím změnily. Obnovte prosím stránku a zkontrolujte objednávku.');
    return $o + ['nazevKola' => $kolo['nazev'], 'platba' => $kolo['platba'], 'dodani' => $kolo['dodani']];
}
/* kdyz se spojeni prerusi a prohlizec posle to same znovu, vrati se puvodni objednavka */
function es_znovu(string $pokus): ?array { $s = esql('SELECT klic, cislo FROM objednavky WHERE pokus = ?', [$pokus]); return $s->fetch() ?: null; }
function es_prijmi(array $o, bool $ostra): array {
    return estrans(esdb(), function () use ($o, $ostra) {
        if ($x = es_znovu($o['pokus'])) return $x;
        $klic = bin2hex(random_bytes(16));
        esql('INSERT INTO objednavky (klic, pokus, cas, ostra, kolo, kolo_nazev, platba, dodani, jmeno, email, telefon, hrac, tym, vzkaz, stav) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$klic, $o['pokus'], time(), (int)$ostra, $o['kolo'], $o['nazevKola'], $o['platba'], $o['dodani'], $o['jmeno'], $o['email'], $o['telefon'], $o['hrac'], $o['tym'], $o['vzkaz'], 'prijata']);
        $id = (int)esdb()->lastInsertId(); $cislo = (int)(date('y') . sprintf('%04d', $id));
        esql('UPDATE objednavky SET cislo = ? WHERE id = ?', [$cislo, $id]);
        foreach ($o['polozky'] as $p) esql('INSERT INTO polozky (objednavka, zbozi, nazev, varianta, ks, cena) VALUES (?, ?, ?, ?, ?, ?)', [$id, $p['zbozi'], $p['nazev'], $p['varianta'], $p['ks'], $p['cena']]);
        es_udalost($id, 'Web', 'Objednávka přijata');
        return ['klic' => $klic, 'cislo' => $cislo, 'id' => $id, 'nova' => true];
    });
}
/* Potvrzeni objednavky. Jmeno ani vzkaz v nem nejsou, aby pres nas nikdo neposilal cizim lidem vlastni texty.
   Objednavka plati, i kdyz e-mail neodejde; vysledek je v jeji historii. */
function es_potvrd(array $n, array $o, bool $ostra, string $odkaz): void {
    $c = posta(); $ostre = $ostra && $c['ostry'] === true; $k = obsah()['sekce']['kontakt']; $s = es_celkem($o['polozky']);
    $kc = fn(int $x) => number_format($x, 0, ',', "\u{a0}") . "\u{a0}Kč"; $nad = "Objednávka č. {$n['cislo']}"; $uvod = 'děkujeme, vaše objednávka k nám dorazila.';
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
/* co vidi rodic pres soukromy odkaz; kontakty ani interni poznamka tu nejsou */
function es_verejna(string $klic): array {
    $o = preg_match('/^[a-f0-9]{32}$/D', $klic) ? esql('SELECT * FROM objednavky WHERE klic = ?', [$klic])->fetch() : false;
    if (!$o) throw new Chyba('Tuto objednávku jsme nenašli. Zkontrolujte prosím odkaz.');
    $p = esql('SELECT nazev, varianta, ks, cena FROM polozky WHERE objednavka = ? ORDER BY id', [$o['id']])->fetchAll();
    return ['cislo' => $o['cislo'], 'cas' => date('j. n. Y H:i', $o['cas']), 'kolo' => $o['kolo_nazev'], 'platba' => $o['platba'], 'dodani' => $o['dodani'], 'stav' => $o['stav'], 'stavText' => STAVY[$o['stav']] ?? $o['stav'], 'zaplaceno' => (bool)$o['zaplaceno'], 'test' => !$o['ostra'], 'polozky' => $p] + es_celkem($p);
}

/* --- administrace --- */
/* cislo v menu nesmi zastavit celou spravu */
function es_nove(): int { try { return (int)esql("SELECT COUNT(*) FROM objednavky WHERE stav = 'prijata'")->fetchColumn(); } catch (Throwable $e) { error_log('eshop: ' . $e->getMessage()); return 0; } }
function es_ven(): array {
    $pol = []; $uda = [];
    foreach (esql('SELECT objednavka, zbozi, nazev, varianta, ks, cena FROM polozky ORDER BY id') as $p) { $i = $p['objednavka']; unset($p['objednavka']); $pol[$i][] = $p; }
    foreach (esql('SELECT objednavka, cas, kdo, co FROM udalosti ORDER BY id DESC') as $u) $uda[$u['objednavka']][] = ['cas' => date('j. n. Y H:i', $u['cas']), 'kdo' => $u['kdo'], 'co' => $u['co']];
    $o = [];
    foreach (esql('SELECT * FROM objednavky ORDER BY id DESC') as $x) $o[] = ['id' => $x['id'], 'cislo' => $x['cislo'], 'cas' => date('j. n. Y H:i', $x['cas']), 'test' => !$x['ostra'], 'kolo' => $x['kolo'], 'koloNazev' => $x['kolo_nazev'], 'jmeno' => $x['jmeno'], 'email' => $x['email'], 'telefon' => $x['telefon'], 'hrac' => $x['hrac'], 'tym' => $x['tym'], 'vzkaz' => $x['vzkaz'], 'stav' => $x['stav'], 'zaplaceno' => (bool)$x['zaplaceno'], 'poznamka' => $x['poznamka'], 'klic' => $x['klic'], 'polozky' => $pol[$x['id']] ?? [], 'udalosti' => $uda[$x['id']] ?? []] + es_celkem($pol[$x['id']] ?? []);
    return ['objednavky' => $o, 'stavy' => STAVY, 'nove' => es_nove(), 'rezim' => posta_rezim()];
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

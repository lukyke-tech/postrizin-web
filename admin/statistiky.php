<?php
/* Navstevnost bez cookies, v databazi web-data/statistiky.sqlite. Ulozene jsou jen denni soucty.
   Aby se clovek za den pocital jednou, drzi se do pulnoci otisk IP adresy a prohlizece s nahodnym klicem; pak se klic i otisky smazou.
   Jen zakladni SQL, hosting ma SQLite 3.7.17. */
function stdb(): PDO {
    static $d = null; if ($d) return $d;
    $f = data_slozka() . '/statistiky.sqlite';
    $x = new PDO("sqlite:$f", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 4]); @chmod($f, 0600);
    $x->exec('PRAGMA synchronous = NORMAL'); $x->exec('PRAGMA secure_delete = ON');
    if ((int)$x->query('PRAGMA user_version')->fetchColumn() < 1) estrans($x, function () use ($x) {
        $x->exec('CREATE TABLE IF NOT EXISTS dny (den TEXT NOT NULL, typ TEXT NOT NULL, klic TEXT NOT NULL, pocet INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (den, typ, klic))');
        $x->exec('CREATE TABLE IF NOT EXISTS dnes (den TEXT NOT NULL, otisk TEXT NOT NULL, pocet INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (den, otisk))');
        $x->exec('CREATE TABLE IF NOT EXISTS klice (den TEXT PRIMARY KEY, klic TEXT NOT NULL)');
        $x->exec('PRAGMA user_version = 1');
    });
    return $d = $x;
}
function st_sql(string $q, array $p = []): PDOStatement { $s = stdb()->prepare($q); $s->execute($p); return $s; }
function st_pridej(string $den, string $typ, string $klic = ''): void {
    st_sql('INSERT OR IGNORE INTO dny (den, typ, klic) VALUES (?, ?, ?)', [$den, $typ, $klic]);
    st_sql('UPDATE dny SET pocet = pocet + 1 WHERE den = ? AND typ = ? AND klic = ?', [$den, $typ, $klic]);
}
/* prihlaska, zprava nebo objednavka; chyba pocitadla nikdy nesmi zastavit formular */
function st_akce(string $co): void { try { estrans(stdb(), fn() => st_pridej(date('Y-m-d'), 'akce', $co)); } catch (Throwable $e) { error_log('statistiky: ' . $e->getMessage()); } }
/* QR kody na plakatech: nabor.html?z=<kod>. Kody jsou vytistene, nikdy je nemenit ani nemazat, jen pridavat. */
const ST_MISTA = ['postrizin' => 'Postřižín', 'maslovice' => 'Máslovice', 'vodochody' => 'Vodochody a Hoštice', 'uzice' => 'Úžice', 'kozomin' => 'Kozomín', 'skolky' => 'školky'];
function st_misto($z): string { return is_string($z) ? (ST_MISTA[$z] ?? '') : ''; }
/* prihlaska odeslana ze stranky otevrene pres QR kod */
function st_plakat($z): void { $m = st_misto($z); if ($m === '') return; try { estrans(stdb(), fn() => st_pridej(date('Y-m-d'), 'plakat', $m)); } catch (Throwable $e) { error_log('statistiky: ' . $e->getMessage()); } }
/* odkud clovek prisel: jen jmeno webu, nikdy cela adresa */
function st_odkud(string $h): string {
    $h = preg_replace('/^(www|m|l|lm|amp)\./', '', strtolower($h)); if ($h === '' || !preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,24}$/D', $h) || strlen($h) > 60) return 'Přímo nebo z aplikace';
    foreach (['~(^|\.)google\.[a-z.]+$~' => 'Google', '~(^|\.)seznam\.cz$~' => 'Seznam', '~(^|\.)bing\.com$~' => 'Bing', '~(^|\.)(facebook\.com|fb\.com)$~' => 'Facebook', '~(^|\.)instagram\.com$~' => 'Instagram', '~(^|\.)(whatsapp\.com|wa\.me)$~' => 'WhatsApp'] as $r => $n) if (preg_match($r, $h)) return $n;
    return $h;
}
function st_zapis(array $d, string $ip, string $ua): void {
    if ($ua === '' || preg_match('~bot|crawl|spider|slurp|headless|preview|monitor|curl|wget|python|scan|facebookexternalhit|whatsapp/~i', $ua)) return;
    $str = $d['s'] ?? ''; if ($str === '') $str = 'index.html';
    if (!is_string($str) || !preg_match('/^[a-z0-9-]{1,40}\.html$/D', $str) || !is_file(KOREN . "/$str")) return;
    $par = is_string($d['p'] ?? null) ? $d['p'] : ''; if ($par !== '' && !in_array($par, array_column(obsah()['sekce']['partneri'], 'nazev'), true)) return;
    $mis = st_misto($d['z'] ?? null); $odk = $mis !== '' ? "Plakát, $mis" : st_odkud(is_string($d['o'] ?? null) ? $d['o'] : ''); $mob = (bool)preg_match('/Mobi|Android|iPhone|iPad/i', $ua); $den = date('Y-m-d');
    estrans(stdb(), function () use ($str, $par, $odk, $mob, $den, $ip, $ua) {
        $k = st_sql('SELECT klic FROM klice WHERE den = ?', [$den])->fetchColumn();
        if (!$k) { $k = bin2hex(random_bytes(32)); st_sql('DELETE FROM klice'); st_sql('DELETE FROM dnes'); st_sql('INSERT INTO klice (den, klic) VALUES (?, ?)', [$den, $k]); }
        $o = hash_hmac('sha256', "$ip|$ua", $k); $nova = st_sql('INSERT OR IGNORE INTO dnes (den, otisk) VALUES (?, ?)', [$den, $o])->rowCount() === 1;
        /* nikdo nenafoukne cisla opakovanym nacitanim */
        if ((int)st_sql('SELECT pocet FROM dnes WHERE den = ? AND otisk = ?', [$den, $o])->fetchColumn() >= 200) return;
        st_sql('UPDATE dnes SET pocet = pocet + 1 WHERE den = ? AND otisk = ?', [$den, $o]);
        if ($par !== '') { st_pridej($den, 'partner', $par); return; }
        st_pridej($den, 'strana', $str);
        if ($nova) {
            if ((int)st_sql("SELECT COUNT(*) FROM dny WHERE den = ? AND typ = 'odkud'", [$den])->fetchColumn() >= 40 && !st_sql("SELECT COUNT(*) FROM dny WHERE den = ? AND typ = 'odkud' AND klic = ?", [$den, $odk])->fetchColumn()) $odk = 'Ostatní weby';
            st_pridej($den, 'navsteva'); st_pridej($den, 'odkud', $odk); st_pridej($den, 'zarizeni', $mob ? 'Mobil' : 'Počítač');
        }
    });
}
function st_nazev(string $s): string {
    if ($s === 'index.html') return 'Úvodní stránka';
    $t = is_file(KOREN . "/$s") ? (string)file_get_contents(KOREN . "/$s", false, null, 0, 3000) : ''; return preg_match('~<title>(.*?)(?:, SK Postřižín.*?)?</title>~u', $t, $m) ? html_entity_decode($m[1], ENT_QUOTES, 'UTF-8') : $s;
}
function st_ven($dni): array {
    $dni = in_array($dni, [7, 30, 90, 365], true) ? $dni : 30; $od = date('Y-m-d', strtotime('-' . ($dni - 1) . ' days')); $pred = date('Y-m-d', strtotime('-' . (2 * $dni - 1) . ' days'));
    $sou = function (string $typ, string $a, string $b): array { $o = []; foreach (st_sql('SELECT klic, SUM(pocet) AS n FROM dny WHERE typ = ? AND den >= ? AND den < ? GROUP BY klic ORDER BY n DESC, klic', [$typ, $a, $b]) as $r) $o[] = [$r['klic'], (int)$r['n']]; return $o; };
    $zit = date('Y-m-d', strtotime('+1 day')); $jen = fn(array $l) => array_sum(array_column($l, 1)); $graf = [];
    $n = st_sql("SELECT den, pocet FROM dny WHERE typ = 'navsteva' AND den >= ?", [$od])->fetchAll(PDO::FETCH_KEY_PAIR); $z = st_sql("SELECT den, SUM(pocet) FROM dny WHERE typ = 'strana' AND den >= ? GROUP BY den", [$od])->fetchAll(PDO::FETCH_KEY_PAIR);
    for ($i = $dni - 1; $i >= 0; $i--) { $x = date('Y-m-d', strtotime("-$i days")); $graf[] = [$x, (int)($n[$x] ?? 0), (int)($z[$x] ?? 0)]; }
    $prvni = st_sql('SELECT MIN(den) FROM dny')->fetchColumn();
    return ['dni' => $dni, 'odKdy' => $prvni ?: '', 'graf' => $graf, 'navstevy' => $jen($sou('navsteva', $od, $zit)), 'predtim' => $prvni && $prvni <= $pred ? $jen($sou('navsteva', $pred, $od)) : null, 'zobrazeni' => $jen($sou('strana', $od, $zit)),
        'strany' => array_map(fn($r) => [st_nazev($r[0]), $r[1]], $sou('strana', $od, $zit)), 'odkud' => $sou('odkud', $od, $zit), 'partneri' => $sou('partner', $od, $zit), 'plakaty' => $sou('plakat', $od, $zit), 'zarizeni' => $sou('zarizeni', $od, $zit), 'akce' => (object)array_column($sou('akce', $od, $zit), 1, 0)];
}

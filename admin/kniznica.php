<?php
/* Spolecne funkce administrace. Data lezi mimo verejnou slozku webu: vedle httpdocs, ve slozce web-data. */
declare(strict_types=1);
if (count(get_included_files()) < 2) { http_response_code(404); exit; }
ini_set('display_errors', '0');
date_default_timezone_set('Europe/Prague');
const KOREN = __DIR__ . '/..';
class Chyba extends RuntimeException {}

function data_slozka(): string {
    static $d = null;
    if ($d) return $d;
    $d = getenv('WEB_DATA') ?: dirname(__DIR__, 2) . '/web-data';
    foreach (['', '/historie', '/foto', '/sessions'] as $x)
        if (!is_dir($d . $x) && !@mkdir($d . $x, 0700, true) && !is_dir($d . $x)) throw new Chyba('Server nedovolil vytvořit složku pro data.');
    return $d;
}
function cti(string $f, $jinak) {
    $p = data_slozka() . '/' . $f;
    if (!is_file($p)) return $jinak;
    $x = json_decode((string)file_get_contents($p), true);
    if (!is_array($x)) throw new Chyba("Soubor $f je poškozený. Nic se nezměnilo.");
    return $x;
}
function zapis(string $f, array $x): void {
    $p = data_slozka() . '/' . $f; $t = $p . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $j = json_encode($x, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    if (file_put_contents($t, $j) !== strlen($j) || !rename($t, $p)) { @unlink($t); throw new Chyba('Uložení se nepovedlo. Nic se nezměnilo.'); }
    @chmod($p, 0600);
}
/* zmeny jdou po jedne, aby si dva lide neprepsali praci */
function zamek(callable $f) {
    $h = fopen(data_slozka() . '/zamek', 'c');
    if (!$h || !flock($h, LOCK_EX)) throw new Chyba('Server je zaneprázdněný, zkuste to znovu.');
    try { return $f(); } finally { flock($h, LOCK_UN); fclose($h); }
}
function vychozi(): array {
    $s = (string)file_get_contents(KOREN . '/obsah.js');
    $a = strpos($s, "window.OBSAH=\n"); $b = strpos($s, "\n;/*konec*/");
    $x = ($a === false || $b === false) ? null : json_decode(substr($s, $a + 14, $b - $a - 14), true);
    if (!is_array($x)) throw new Chyba('Výchozí obsah webu se nedá přečíst.');
    return $x;
}
function obsah(): array { $u = cti('obsah.json', ['verze' => 0, 'sekce' => []]); return ['verze' => $u['verze'], 'sekce' => array_merge(vychozi(), $u['sekce'])]; }

/* co se da upravovat; ze stejneho popisu se kresli i formulare */
function schema(): array {
    $obr = ['obrazek', 'Obrázek', 'obrazek', 200, true];
    $uvod = ['uvod', 'Ukázat na úvodní stránce', 'ano', 0, false, 'Na úvodu jsou vždy tři nejnovější označené zprávy.'];
    $skr = ['skryte', 'Skrýt na webu', 'ano', 0, false];
    $dt = ['datumText', 'Datum slovy', 'text', 40, false, 'Jen když nestačí den, třeba „Podzim 2026“.'];
    $tr = ['pole' => [['den', 'Den', 'den', 0, true], ['od', 'Od', 'cas', 5, true], ['do', 'Do', 'cas', 5, true], ['misto', 'Místo', 'text', 80, true]]];
    return [
        'aktuality' => ['nazev' => 'Aktuality', 'jedna' => 'zprávu', 'titul' => 'nadpis', 'seznam' => true, 'pole' => [['nadpis', 'Nadpis', 'text', 90, true], ['datum', 'Datum', 'datum', 10, true], $dt, ['stitek', 'Koho se týká', 'text', 40, true, 'Třeba Mladší přípravka, Klub nebo Všechny týmy.'], ['text', 'Text', 'dlouhy', 700, true, 'Stačí dvě až tři věty.'], $obr, ['odkaz', 'Odkaz', 'odkaz', 500, false, 'Celá adresa, třeba https://…'], ['odkazText', 'Text odkazu', 'text', 40, false], $uvod, $skr]],
        'clanky' => ['nazev' => 'Napsali o nás', 'jedna' => 'článek', 'titul' => 'nadpis', 'seznam' => true, 'pole' => [['nadpis', 'Nadpis', 'text', 90, true], ['zdroj', 'Kde vyšel', 'text', 60, true], ['datum', 'Datum', 'datum', 10, true], $dt, ['text', 'O čem je', 'dlouhy', 400, true], ['odkaz', 'Odkaz na článek', 'odkaz', 500, true], $obr, $uvod, $skr]],
        'turnaje' => ['nazev' => 'Turnaje a úspěchy', 'jedna' => 'turnaj', 'titul' => 'nazev', 'seznam' => true, 'pole' => [['tym', 'Tým', 'vyber', ['mini' => 'Mini přípravka', 'mladsi' => 'Mladší přípravka A i B', 'mladsi-a' => 'Mladší přípravka A', 'mladsi-b' => 'Mladší přípravka B', 'starsi' => 'Starší přípravka'], true], ['nazev', 'Název turnaje', 'text', 90, true], ['datum', 'Datum', 'datum', 10, true], $dt, ['umisteni', 'Umístění', 'cislo', 2, false, 'Když se umístění nehodnotí, nechte prázdné.'], ['poznamka', 'Poznámka', 'dlouhy', 300, false], $skr]],
        'tymy' => ['nazev' => 'Týmy a tréninky', 'jedna' => 'tým', 'titul' => 'nazev', 'seznam' => true, 'pevne' => true, 'pole' => [['nazev', 'Název', 'text', 40, true], ['rocniky', 'Ročníky', 'text', 40, true, 'U mužů soutěž, třeba 9. liga.'], ['trener', 'Hlavní trenér', 'text', 60, true], ['popis', 'Popis', 'dlouhy', 300, false, 'Zobrazuje se jen u mužů.'], ['zima', 'Tréninky v zimě', 'radky', $tr, false], ['leto', 'Tréninky na jaře a na podzim', 'radky', $tr, false]]],
        'prispevky' => ['nazev' => 'Příspěvky', 'pole' => [['castka', 'Částka', 'text', 20, true], ['obdobi', 'Za co', 'text', 80, true], ['poznamka', 'Poznámka', 'dlouhy', 300, false]]],
        'kemp' => ['nazev' => 'Letní kemp', 'pole' => [['rok', 'Rok', 'cislo', 4, true], ['text', 'Úvodní text', 'dlouhy', 500, true], ['termin', 'Termín', 'text', 60, false], ['cena', 'Cena', 'text', 60, false], ['vek', 'Věk', 'text', 60, false], ['cas', 'Čas každý den', 'text', 60, false], ['sebou', 'S sebou', 'dlouhy', 300, false], ['prihlasky', 'Přihlášky jsou otevřené', 'ano', 0, false]]],
        'partneri' => ['nazev' => 'Partneři', 'jedna' => 'partnera', 'titul' => 'nazev', 'seznam' => true, 'poradi' => true, 'pole' => [['nazev', 'Název', 'text', 60, true], ['odkaz', 'Web nebo telefon', 'odkaz', 500, false, 'https://… nebo tel:+420…'], ['logo', 'Logo', 'obrazek', 200, true], ['styl', 'Velikost loga', 'vyber', ['' => 'Běžná', 'siroke' => 'Široké logo', 'kl' => 'Kellner', 'ok' => 'OK GROUP'], false], $skr]],
    ];
}
function zkontroluj_pole(array $p, $v) {
    [$k, $n, $typ, $max, $nutne] = $p;
    if ($typ === 'ano') return $v === true;
    if ($typ === 'radky') {
        if (!is_array($v) || !array_is_list($v) || count($v) > 14) throw new Chyba("$n: zkontrolujte řádky.");
        return array_map(function ($r) use ($max, $n) {
            if (!is_array($r)) throw new Chyba("$n: zkontrolujte řádky.");
            $o = []; foreach ($max['pole'] as $q) $o[$q[0]] = zkontroluj_pole($q, $r[$q[0]] ?? '');
            if ($o['od'] >= $o['do']) throw new Chyba("$n: konec musí být později než začátek.");
            return $o;
        }, $v);
    }
    if ($typ === 'den') { if (!is_int($v) || $v < 1 || $v > 7) throw new Chyba('Vyberte den.'); return $v; }
    if (!is_string($v) || !mb_check_encoding($v, 'UTF-8')) throw new Chyba("$n: neplatná hodnota.");
    $v = trim(preg_replace($typ === 'dlouhy' ? '/[^\P{C}\n]/u' : '/\p{C}/u', '', $v));
    if ($typ === 'vyber') { if (!array_key_exists($v, $max)) throw new Chyba("$n: vyberte z nabídky."); return $v; }
    if ($v === '') { if ($nutne) throw new Chyba("Vyplňte prosím pole $n."); return ''; }
    if (mb_strlen($v) > $max) throw new Chyba("$n: nejvíc $max znaků, teď " . mb_strlen($v) . '.');
    $ok = match ($typ) {
        'datum' => preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]),
        'cas' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $v),
        'cislo' => preg_match('/^[1-9]\d*$/D', $v),
        'odkaz' => preg_match('~^(https?://[^\s<>"\']+|mailto:[^\s<>"\']+@[^\s<>"\']+|tel:\+?[\d ]+|[\w-]+\.html(\?[\w=&-]*)?(#[\w-]*)?)$~Di', $v),
        'obrazek' => preg_match('~^(https://www\.skpostrizin\.cz/assets/img/[\w.-]+|[\w-]+\.(svg|png|jpe?g|webp)|foto\.php\?f=[a-f0-9]{24}\.(jpg|png))$~D', $v),
        default => true,
    };
    if (!$ok) throw new Chyba($typ === 'odkaz' ? "$n: adresa musí začínat https://" : "$n: zkontrolujte prosím hodnotu.");
    return $v;
}
function zkontroluj(string $s, $data): array {
    $sch = schema()[$s] ?? throw new Chyba('Tato část neexistuje.');
    if (!is_array($data)) throw new Chyba('Neplatná data.');
    $jeden = function ($x) use ($sch) { if (!is_array($x)) throw new Chyba('Neplatná data.'); $o = []; foreach ($sch['pole'] as $p) $o[$p[0]] = zkontroluj_pole($p, $x[$p[0]] ?? ($p[2] === 'ano' ? false : ($p[2] === 'radky' ? [] : ''))); return $o; };
    if (empty($sch['seznam'])) return $jeden($data);
    if (!array_is_list($data) || count($data) > 300) throw new Chyba('Neplatná data.');
    $ids = []; $out = [];
    foreach ($data as $x) {
        $id = is_array($x) ? ($x['id'] ?? '') : '';
        if (!is_string($id) || !preg_match('/^[a-z0-9-]{1,40}$/D', $id) || isset($ids[$id])) throw new Chyba('Neplatná položka.');
        $ids[$id] = 1; $out[] = ['id' => $id] + $jeden($x);
    }
    if (!empty($sch['pevne']) && array_keys($ids) !== array_column(vychozi()[$s], 'id')) throw new Chyba('Týmy se tu nedají přidávat ani mazat.');
    return $out;
}
function uloz(string $s, $data, int $verze, string $kdo, string $co): int {
    $data = zkontroluj($s, $data);
    return zamek(function () use ($s, $data, $verze, $kdo, $co) {
        $u = cti('obsah.json', ['verze' => 0, 'sekce' => []]);
        if ($u['verze'] !== $verze) throw new Chyba('Mezitím web upravil někdo jiný. Zkopírujte si svůj text, obnovte stránku a uložte ho znovu.');
        $pred = $u['sekce'][$s] ?? vychozi()[$s];
        $id = (new DateTime())->format('Ymd-His-u');
        zapis("historie/$id.json", ['cas' => date('c'), 'kdo' => $kdo, 'sekce' => $s, 'co' => mb_substr($co, 0, 120), 'pred' => $pred]);
        $u['sekce'][$s] = $data; $u['verze']++;
        zapis('obsah.json', $u);
        $h = glob(data_slozka() . '/historie/*.json'); sort($h);
        foreach (array_slice($h, 0, max(0, count($h) - 200)) as $f) unlink($f);
        return $u['verze'];
    });
}

/* ucty */
function ucty(): array { return cti('ucty.json', []); }
function kontrola_hesla($h): string {
    if (!is_string($h) || mb_strlen($h) < 10) throw new Chyba('Heslo musí mít aspoň 10 znaků.');
    if (strlen($h) > 72) throw new Chyba('Heslo je příliš dlouhé, nejvíc 72 znaků.');
    return password_hash($h, PASSWORD_BCRYPT);
}
function kontrola_mena($j): string { $j = is_string($j) ? trim(preg_replace('/\p{C}/u', '', $j) ?? '') : ''; if ($j === '' || mb_strlen($j) > 60) throw new Chyba('Vyplňte jméno a příjmení.'); return $j; }
function kontrola_loginu($l): string { $l = is_string($l) ? strtolower(trim($l)) : ''; if (!preg_match('/^[a-z0-9._-]{3,30}$/D', $l)) throw new Chyba('Přihlašovací jméno: 3 až 30 znaků, malá písmena bez diakritiky, číslice, tečka nebo pomlčka.'); return $l; }
/* prvni ucet jde zalozit jen s kodem, ktery lezi na hostingu mimo verejny web */
function prvni_kod(): string { $f = data_slozka() . '/prvni-kod.txt'; return zamek(function () use ($f) { if (!is_file($f)) { file_put_contents($f, strtoupper(bin2hex(random_bytes(8))) . "\n"); chmod($f, 0600); } return trim((string)file_get_contents($f)); }); }
/* brzda proti hadani hesel */
function brzda(string $klic, int $max, bool $pridej): void {
    zamek(function () use ($klic, $max, $pridej) {
        $p = array_filter(array_map(fn($a) => array_values(array_filter($a, fn($t) => $t > time() - 900)), cti('pokusy.json', [])));
        $k = hash('sha256', $klic);
        if (count($p[$k] ?? []) >= $max) throw new Chyba('Příliš mnoho pokusů. Zkuste to za 15 minut.');
        if ($pridej) { $p[$k][] = time(); zapis('pokusy.json', $p); }
    });
}
function sezeni(): void {
    $https = ($_SERVER['HTTPS'] ?? 'off') !== 'off' && ($_SERVER['HTTPS'] ?? '') !== '';
    session_save_path(data_slozka() . '/sessions'); session_name('skp_admin');
    ini_set('session.use_strict_mode', '1'); ini_set('session.gc_maxlifetime', '14400');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
    if (isset($_SESSION['kdo']) && time() - ($_SESSION['cas'] ?? 0) > 7200) { $_SESSION = []; session_regenerate_id(true); }
    $_SESSION['cas'] = time(); $_SESSION['csrf'] ??= bin2hex(random_bytes(24));
}
function ja(): ?array {
    $l = $_SESSION['kdo'] ?? null; $u = $l === null ? null : (ucty()[$l] ?? null);
    if (!$u || empty($u['hash']) || !empty($u['vypnuty']) || ($u['rada'] ?? 0) !== ($_SESSION['rada'] ?? -1)) return null;
    return ['login' => (string)$l, 'jmeno' => $u['jmeno'], 'spravce' => !empty($u['spravce'])];
}
function prihlas(string $l, array $u): void { session_regenerate_id(true); $_SESSION['kdo'] = $l; $_SESSION['rada'] = $u['rada'] ?? 0; $_SESSION['csrf'] = bin2hex(random_bytes(24)); }

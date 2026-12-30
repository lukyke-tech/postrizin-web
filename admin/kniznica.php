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
    foreach (['', '/historie', '/foto', '/sessions', '/zpravy'] as $x)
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
/* pole pridane az po poslednim ulozeni dostane vychozi hodnotu */
function obsah(): array { $u = cti('obsah.json', ['verze' => 0, 'sekce' => []]); $v = vychozi(); foreach ($u['sekce'] as $k => $x) if (!array_is_list($x) && isset($v[$k])) $u['sekce'][$k] += $v[$k]; return ['verze' => $u['verze'], 'sekce' => array_merge($v, $u['sekce'])]; }

/* co se da upravovat; ze stejneho popisu se kresli i formulare */
function schema(): array {
    $obr = ['obrazek', 'Obrázek', 'obrazek', 200, true];
    $uvod = ['uvod', 'Ukázat na úvodní stránce', 'ano', 0, false, 'Na úvodu jsou tři zprávy. Nová se tam dostane sama a nejstarší vypadne. Tady to můžete změnit.'];
    $skr = ['skryte', 'Skrýt na webu', 'ano', 0, false];
    $dt = ['datumText', 'Datum slovy', 'text', 40, false, 'Jen když nestačí den, třeba „Podzim 2026“.'];
    $tr = ['max' => 14, 'odDo' => true, 'tlacitko' => 'Přidat trénink', 'styl' => 'tren', 'nove' => ['den' => 2, 'od' => '17:00', 'do' => '18:00', 'misto' => ''], 'pole' => [['den', 'Den', 'den', 0, true], ['od', 'Od', 'cas', 5, true], ['do', 'Do', 'cas', 5, true], ['misto', 'Místo', 'text', 80, true]]];
    $zap = ['max' => 250, 'tlacitko' => 'Přidat zápas', 'styl' => 'zap', 'nove' => ['datum' => '', 'cas' => '', 'domaci' => '', 'hoste' => '', 'gd' => null, 'gh' => null], 'pole' => [['datum', 'Datum', 'datum', 10, true], ['cas', 'Čas', 'cas', 5, false], ['domaci', 'Domácí', 'text', 60, true], ['hoste', 'Hosté', 'text', 60, true], ['gd', 'Góly domácí', 'skore', 99, false], ['gh', 'Góly hosté', 'skore', 99, false]]];
    $tab = ['max' => 30, 'tlacitko' => 'Přidat řádek tabulky', 'styl' => 'tabu', 'nove' => ['tym' => ''], 'pole' => [['tym', 'Tým', 'text', 60, true], ['z', 'Z', 'pocet', 99, true], ['v', 'V', 'pocet', 99, true], ['r', 'R', 'pocet', 99, true], ['p', 'P', 'pocet', 99, true], ['dal', 'Dal', 'pocet', 999, true], ['dostal', 'Dostal', 'pocet', 999, true], ['body', 'Body', 'pocet', 999, true]]];
    $radek = 'Každý bod na nový řádek. ';
    return [
        'aktuality' => ['nazev' => 'Aktuality', 'jedna' => 'zprávu', 'titul' => 'nadpis', 'seznam' => true, 'pole' => [['nadpis', 'Nadpis', 'text', 90, true], ['datum', 'Datum', 'datum', 10, true, 'Zpráva s pozdějším datem se na webu ukáže až ten den.'], $dt, ['stitek', 'Koho se týká', 'text', 40, true, 'Třeba Mladší přípravka, Klub nebo Všechny týmy.'], ['text', 'Text', 'dlouhy', 700, true, 'Stačí jedna až dvě věty.'], $obr, ['odkaz', 'Odkaz', 'odkaz', 500, false, 'Celá adresa, třeba https://…'], ['odkazText', 'Text odkazu', 'text', 40, false], $uvod, $skr]],
        'clanky' => ['nazev' => 'Napsali o nás', 'jedna' => 'článek', 'titul' => 'nadpis', 'seznam' => true, 'pole' => [['nadpis', 'Nadpis', 'text', 90, true], ['zdroj', 'Kde vyšel', 'text', 60, true], ['datum', 'Datum', 'datum', 10, true], $dt, ['text', 'O čem je', 'dlouhy', 400, true], ['odkaz', 'Odkaz na článek', 'odkaz', 500, true], $obr, $uvod, $skr]],
        'turnaje' => ['nazev' => 'Turnaje a úspěchy', 'jedna' => 'turnaj', 'titul' => 'nazev', 'seznam' => true, 'pole' => [['tym', 'Tým', 'vyber', ['mini' => 'Mini přípravka', 'mladsi' => 'Mladší přípravka A i B', 'mladsi-a' => 'Mladší přípravka A', 'mladsi-b' => 'Mladší přípravka B', 'mladsi-c' => 'Mladší přípravka C', 'starsi' => 'Starší přípravka'], true], ['nazev', 'Název turnaje', 'text', 90, true], ['datum', 'Datum', 'datum', 10, true], $dt, ['umisteni', 'Umístění', 'cislo', 2, false, 'Když se umístění nehodnotí, nechte prázdné.'], ['poznamka', 'Poznámka', 'dlouhy', 300, false], ['zapasy', 'Naše zápasy', 'dlouhy', 2500, false, 'Každý zápas na nový řádek, naše góly první: AFK Hořín A 8:4. Hrálo víc našich týmů? Nad jejich zápasy napište řádek jen s názvem, třeba Béčko. Jména dětí sem nepatří.'], ['odkaz', 'Odkaz na stránku turnaje', 'odkaz', 500, false, 'Celá adresa, třeba https://…'], ['obrazek', 'Fotka z turnaje', 'obrazek', 200, false], ['obrazek2', 'Druhá fotka, třeba dalšího týmu', 'obrazek', 200, false], ['obrazek3', 'Třetí fotka', 'obrazek', 200, false], $skr]],
        'tymy' => ['nazev' => 'Týmy a tréninky', 'jedna' => 'tým', 'titul' => 'nazev', 'seznam' => true, 'pevne' => true, 'pole' => [['nazev', 'Název', 'text', 40, true], ['rocniky', 'Ročníky', 'text', 40, true, 'U mužů soutěž, třeba 9. liga. U nového týmu může být i Od jara 2027.'], ['trener', 'Hlavní trenér', 'text', 60, true, 'Je v náboru a na stránce týmu.'], ['dalsi', 'Asistenti trenéra', 'dlouhy', 600, false, 'Každé jméno na nový řádek. Za čárku můžete dopsat, co má na starosti, třeba Jan Novák, trenér brankářů. Ukážou se na stránce Trenéři.'], ['zpravy', 'Komu chodí zprávy z webu', 'text', 60, true, 'Jméno, které rodič uvidí u formuláře Napsat trenérovi. E-mail se tím nemění.'], ['popis', 'Popis', 'dlouhy', 300, false, 'Zobrazuje se jen u mužů.'], ['zima', 'Tréninky v zimě', 'radky', $tr, false], ['leto', 'Tréninky na jaře a na podzim', 'radky', $tr, false]]],
        'souteze' => ['nazev' => 'Zápasy a tabulky', 'jedna' => 'soutěž', 'titul' => 'soutez', 'seznam' => true, 'poradi' => true, 'pole' => [['tym', 'Tým', 'vyber', ['mini' => 'Mini přípravka', 'mladsi-a' => 'Mladší přípravka A', 'mladsi-b' => 'Mladší přípravka B', 'mladsi-c' => 'Mladší přípravka C', 'starsi' => 'Starší přípravka', 'muzi' => 'Muži'], true], ['soutez', 'Soutěž', 'text', 60, true, 'Třeba OP starší přípravka, sk. E.'], ['cast', 'Část sezony', 'text', 30, true, 'Třeba Jaro 2027.'], ['jmeno', 'Jak se náš tým jmenuje v zápasech', 'text', 60, true, 'Musí být napsané stejně jako v seznamu zápasů, jinak web nepozná naše výsledky.'], ['odkaz', 'Rozpis na fotbal.cz', 'odkaz', 500, true], ['stav', 'Aktualizováno dne', 'datum', 10, true], ['zapasy', 'Zápasy', 'radky', $zap, false], ['tabulka', 'Oficiální tabulka: tým, Z, V, R, P, dal, dostal, body. Když je prázdná, web ji spočítá ze zápasů.', 'radky', $tab, false], $skr]],
        'otazky' => ['nazev' => 'Časté otázky', 'jedna' => 'otázku', 'titul' => 'otazka', 'seznam' => true, 'poradi' => true, 'pole' => [['otazka', 'Otázka', 'text', 90, true], ['odpoved', 'Odpověď', 'dlouhy', 600, true, 'Tučně: **text**. Odkaz: [text](adresa).' . ' {částka} doplní aktuální příspěvek.'], ['skupina', 'Skupina', 'vyber', SX_OTAZKY, true], ['uvod', 'Ukázat i na úvodní stránce', 'ano', 0, false, 'Na úvod stačí tři nejdůležitější otázky.'], $skr]],
        'texty' => ['nazev' => 'Texty stránek', 'pole' => [['sebou', 'Nábor: Co si vzít na trénink', 'dlouhy', 1500, true, 'Každý bod na nový řádek. Tučně: **text**. Odkaz: [text](adresa).'], ['dal', 'Nábor: Co bude dál', 'dlouhy', 1500, true, 'Každý bod na nový řádek. {částka} doplní aktuální příspěvek.'], ['zapasy', 'Nábor: Zápasy a turnaje', 'dlouhy', 1500, true, 'Každý bod na nový řádek.'], ['kdo', 'O klubu: Kdo jsme', 'dlouhy', 1500, true, 'Každý odstavec na nový řádek.'], ['znak', 'O klubu: Náš znak', 'dlouhy', 1500, true, 'Každý odstavec na nový řádek.'], ['historie', 'O klubu: Z historie', 'dlouhy', 1500, true, 'Každá událost na nový řádek ve tvaru: kdy | co se stalo.'], ['pokrik', 'O klubu: Náš pokřik', 'dlouhy', 400, true, 'Každý verš na nový řádek.'], ['hospudka', 'O klubu: Hospůdka', 'dlouhy', 500, true, 'Krátký text nad odkazy.'], ['park1', 'Parkování: K Moklině', 'dlouhy', 400, true], ['park2', 'Parkování: Kozomínská', 'dlouhy', 400, true], ['park3', 'Parkování: Máslovická', 'dlouhy', 400, true], ['muzi', 'Muži: soutěž', 'dlouhy', 120, true, 'Věta pod nadpisem na stránce Muži.']]],
        'kontakt' => ['nazev' => 'Kontakty a vedení', 'pole' => [['telefon', 'Telefon', 'telefon', 20, true], ['email', 'E-mail', 'email', 80, true, 'Chodí sem i zprávy z webu, změnit ho může jen správce.'], ['hriste', 'Adresa hřiště', 'text', 120, true, 'Mapa se tím nezmění.'], ['sidlo', 'Sídlo', 'text', 120, true], ['datovka', 'Datová schránka', 'text', 20, true], ['ucet', 'Transparentní účet', 'ucet', 30, true, 'U Fio banky, třeba 2201067585/2010. Změnit ho může jen správce.'], ['predseda', 'Předseda', 'text', 60, true], ['vybor', 'Výkonný výbor', 'text', 200, true, 'Jména oddělte čárkou.'], ['seftrener', 'Šéftrenér mládeže', 'text', 60, true], ['facebook', 'Facebook', 'odkaz', 200, true], ['instagram', 'Instagram', 'odkaz', 200, true]]],
        'prispevky' => ['nazev' => 'Příspěvky', 'pole' => [['castka', 'Částka', 'text', 20, true], ['obdobi', 'Za co', 'text', 80, true], ['poznamka', 'Poznámka', 'dlouhy', 300, false]]],
        'zbozi' => ['nazev' => 'E-shop: zboží', 'jedna' => 'zboží', 'titul' => 'nazev', 'seznam' => true, 'poradi' => true, 'pole' => [['nazev', 'Název', 'text', 80, true], ['kategorie', 'Druh', 'vyber', ['deti' => 'Děti', 'dospeli' => 'Dospělí', 'sety' => 'Klubový set', 'doplnky' => 'Doplňky'], true], ['barva', 'Barva', 'text', 80, false], ['popis', 'Popis', 'dlouhy', 500, false, 'Jedna až dvě věty.'], ['cena', 'Cena v Kč', 'cislo', 6, false, 'Bez potisku. Když ji ještě neznáte, nechte prázdné a na webu bude „Cenu upřesníme“.'], ['potisk', 'Potisk v Kč', 'cislo', 5, false, 'Přičte se k ceně.'], ['velikosti', 'Velikosti nebo barvy', 'dlouhy', 1500, true, 'Každá na nový řádek. Vysvětlení patří za svislou čáru: 4XS | 118–128 cm.'], ['tabulka', 'Odkaz na tabulku velikostí', 'odkaz', 500, false, 'Celá adresa, třeba https://…'], ['odkaz', 'Odkaz na zboží u dodavatele', 'odkaz', 500, false], ['obrazek', 'Fotka', 'obrazek', 200, false], ['vyprodano', 'Vyprodáno', 'ano', 0, false, 'Zboží na webu zůstane, ale nepůjde objednat.'], $skr]],
        'kola' => ['nazev' => 'E-shop: termíny', 'jedna' => 'termín', 'titul' => 'nazev', 'seznam' => true, 'poradi' => true, 'pole' => [['nazev', 'Název', 'text', 60, true, 'Třeba Klubová kolekce Joma, jaro 2027.'], ['od', 'Otevřít dne', 'datum', 10, true], ['do', 'Poslední den objednávek', 'datum', 10, true, 'Po půlnoci se objednávky samy zavřou.'], ['zbozi', 'Co se dá objednat', 'zbozi', 100, true], ['dodani', 'Kdy zboží přijde', 'text', 80, false, 'Třeba přibližně 3 týdny po uzávěrce.'], ['platba', 'Jak se platí', 'vyber', ['qr' => 'QR kódem hned po objednání', 'qr-potom' => 'QR kódem po uzávěrce', 'trener' => 'U trenéra'], true], ['poznamka', 'Poznámka pro rodiče', 'dlouhy', 400, false], ['treneri', 'Jen pro trenéry', 'ano', 0, false, 'Termín i zboží, které je jen v něm, uvidí jen přihlášený trenér. Ostatním je server vůbec nepošle.'], $skr]],
        'nohejbal' => ['nazev' => 'Nohejbal', 'pole' => [['text', 'O nohejbalu', 'dlouhy', 400, true], ['turnaje', 'Turnaje', 'dlouhy', 300, false], ['vede', 'Kdo oddíl vede', 'text', 60, false, 'Ukáže se na stránce. Když je prázdné, jméno tam nebude.'], ['obrazek', 'Fotka', 'obrazek', 200, false], ['leto', 'Kdy se hraje: duben až říjen', 'radky', $tr, false], ['zima', 'Kdy se hraje: listopad až březen', 'radky', $tr, false], ['skryte', 'Skrýt nohejbal na webu', 'ano', 0, false]]],
        'kemp' => ['nazev' => 'Letní kemp', 'pole' => [['rok', 'Rok', 'cislo', 4, true], ['text', 'Úvodní text', 'dlouhy', 500, true], ['termin', 'Termín', 'text', 60, false], ['cena', 'Cena', 'text', 60, false], ['vek', 'Věk', 'text', 60, false], ['cas', 'Čas každý den', 'text', 60, false], ['sebou', 'S sebou', 'dlouhy', 300, false], ['prihlasky', 'Přihlášky jsou otevřené', 'ano', 0, false]]],
        'partneri' => ['nazev' => 'Partneři', 'jedna' => 'partnera', 'titul' => 'nazev', 'seznam' => true, 'poradi' => true, 'pole' => [['nazev', 'Název', 'text', 60, true], ['odkaz', 'Web nebo telefon', 'odkaz', 500, false, 'https://… nebo tel:+420…'], ['logo', 'Logo', 'obrazek', 200, true], ['styl', 'Velikost loga', 'vyber', ['' => 'Běžná', 'siroke' => 'Široké logo', 'kl' => 'Kellner', 'ok' => 'OK GROUP'], false], $skr]],
    ];
}
function zkontroluj_pole(array $p, $v) {
    [$k, $n, $typ, $max, $nutne] = $p;
    if ($typ === 'ano') return $v === true;
    if ($typ === 'radky') {
        if (!is_array($v) || !array_is_list($v) || count($v) > $max['max']) throw new Chyba("$n: zkontrolujte řádky.");
        return array_map(function ($r) use ($max, $n) {
            if (!is_array($r)) throw new Chyba("$n: zkontrolujte řádky.");
            $o = []; foreach ($max['pole'] as $q) $o[$q[0]] = zkontroluj_pole($q, $r[$q[0]] ?? (in_array($q[2], ['skore', 'pocet'], true) ? null : ''));
            if (!empty($max['odDo']) && $o['od'] >= $o['do']) throw new Chyba("$n: konec musí být později než začátek.");
            return $o;
        }, $v);
    }
    if ($typ === 'zbozi') {
        if (!is_array($v) || !array_is_list($v) || count($v) > $max || array_filter($v, fn($x) => !is_string($x) || !preg_match('/^[a-z0-9-]{1,40}$/D', $x))) throw new Chyba("$n: zkontrolujte výběr.");
        if (!$v && $nutne) throw new Chyba("$n: vyberte aspoň jedno zboží.");
        return array_values(array_unique($v));
    }
    if ($typ === 'skore' || $typ === 'pocet') { if ($v === null && !$nutne) return null; if (!is_int($v) || $v < 0 || $v > $max) throw new Chyba("$n: zadejte číslo od 0 do $max."); return $v; }
    if ($typ === 'den') { if (!is_int($v) || $v < 1 || $v > 7) throw new Chyba('Vyberte den.'); return $v; }
    if (!is_string($v) || !mb_check_encoding($v, 'UTF-8')) throw new Chyba("$n: neplatná hodnota.");
    $v = trim(preg_replace($typ === 'dlouhy' ? '/[^\P{C}\n]/u' : '/\p{C}/u', '', $v));
    if ($typ === 'vyber') { if (!array_key_exists($v, $max)) throw new Chyba("$n: vyberte z nabídky."); return $v; }
    if ($v === '') { if ($nutne) throw new Chyba("Vyplňte prosím pole $n."); return ''; }
    if (mb_strlen($v) > $max) throw new Chyba("$n: nejvíc $max znaků, teď " . mb_strlen($v) . '.');
    $ok = match ($typ) {
        'datum' => preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]),
        'cas' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $v),
        'telefon' => preg_match('/^\+?\d[\d ]{7,18}$/D', $v),
        'ucet' => preg_match('~^(\d{1,6}-)?\d{2,10}/\d{4}$~D', $v),
        'email' => filter_var($v, FILTER_VALIDATE_EMAIL) !== false,
        'cislo' => preg_match('/^[1-9]\d*$/D', $v),
        'odkaz' => preg_match('~^(https?://[^\s<>"\']+|mailto:[^\s<>"\']+@[^\s<>"\']+|tel:\+?[\d ]+|[\w-]+\.html(\?[\w=&-]*)?(#[\w-]*)?)$~Di', $v),
        'obrazek' => preg_match('~^(https://www\.skpostrizin\.cz/assets/img/[\w.-]+|[\w-]+\.(svg|png|jpe?g|webp)|foto\.php\?f=[a-f0-9]{24}\.(jpg|png))$~D', $v),
        default => true,
    };
    if ($ok && $typ === 'dlouhy' && preg_match_all('/\]\(([^)]*)\)/u', $v, $od)) foreach ($od[1] as $u) zkontroluj_pole([$k, "$n, odkaz", 'odkaz', 500, true], $u);
    if (!$ok) throw new Chyba($typ === 'odkaz' ? "$n: adresa musí začínat https://" : "$n: zkontrolujte prosím hodnotu.");
    return $v;
}
function zkontroluj(string $s, $data): array {
    $sch = schema()[$s] ?? throw new Chyba('Tato část neexistuje.');
    if (!is_array($data)) throw new Chyba('Neplatná data.');
    $jeden = function ($x) use ($sch, $s) { if (!is_array($x)) throw new Chyba('Neplatná data.'); $o = []; foreach ($sch['pole'] as $p) $o[$p[0]] = zkontroluj_pole($p, $x[$p[0]] ?? ($p[2] === 'ano' ? false : (in_array($p[2], ['radky', 'zbozi'], true) ? [] : ''))); if ($s === 'kola' && $o['do'] < $o['od']) throw new Chyba('Poslední den objednávek musí být stejný nebo pozdější než první.'); return $o; };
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
/* na uvodu jsou tri zpravy z aktualit a clanku: nova nebo prave zaskrtnuta tam zustane, zbytek jsou nejnovejsi; kdyz nejaka ubude, doplni se dalsi nejnovejsi */
function uvod_srovnej(array $u, string $s, array $data): array {
    $u[$s] = $data; if (!in_array($s, ['aktuality', 'clanky'], true)) return $u;
    $v = vychozi(); $pred = array_column($u['_pred'] ?? $v[$s], null, 'id'); unset($u['_pred']); $dnes = date('Y-m-d'); $z = [];
    foreach (['aktuality', 'clanky'] as $k) foreach ($u[$k] ?? $v[$k] as $i => $x) if (empty($x['skryte']) && $x['datum'] <= $dnes) {
        $p = $k === $s ? $pred[$x['id']] ?? null : $x; $je = !empty($x['uvod']); $bylo = !empty($p['uvod']);
        $z[] = ['k' => $k, 'i' => $i, 'je' => $je, 'd' => $x['datum'], 'r' => $je && !$bylo ? 0 : ($je ? 1 : ($bylo ? 3 : 2))];
    }
    /* poradi: prave zaskrtnute, zaskrtnute, ostatni; prave odskrtnute az nakonec */
    usort($z, fn($a, $b) => [$a['r'], $b['d']] <=> [$b['r'], $a['d']]);
    foreach ($z as $n => $x) if (($je = $n < 3 && $x['r'] < 3) !== $x['je']) { $u[$x['k']] ??= $v[$x['k']]; $u[$x['k']][$x['i']]['uvod'] = $je; }
    return $u;
}
function uloz(string $s, $data, int $verze, string $kdo, string $co): int {
    $data = zkontroluj($s, $data);
    return zamek(function () use ($s, $data, $verze, $kdo, $co) {
        $u = cti('obsah.json', ['verze' => 0, 'sekce' => []]);
        if ($u['verze'] !== $verze) throw new Chyba('Mezitím web upravil někdo jiný. Zkopírujte si svůj text, obnovte stránku a uložte ho znovu.');
        $pred = $u['sekce'][$s] ?? vychozi()[$s];
        $id = (new DateTime())->format('Ymd-His-u');
        zapis("historie/$id.json", ['cas' => date('c'), 'kdo' => $kdo, 'sekce' => $s, 'co' => mb_substr($co, 0, 120), 'pred' => $pred]);
        $u['sekce'] = uvod_srovnej(['_pred' => $pred] + $u['sekce'], $s, $data); unset($u['sekce']['_pred']); $u['verze']++;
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
/* e-mail u uctu: kazdy jen jednou, prihlasuje se jim a chodi na nej odkaz na heslo */
function kontrola_mailu_uctu(string $e, string $login, array $ucty): string {
    $e = strtolower(trim($e)); if ($e === '') return '';
    if (!je_email($e)) throw new Chyba('Zkontrolujte e-mail.');
    foreach ($ucty as $l => $u) if ((string)$l !== $login && ($u['email'] ?? '') === $e) throw new Chyba('Tento e-mail už má jiný přístup.');
    return $e;
}
function najdi_ucet(string $x): ?string {
    $x = strtolower(trim($x)); $a = ucty(); if ($x === '') return null; if (isset($a[$x])) return $x;
    foreach ($a as $l => $u) if (($u['email'] ?? '') === $x) return (string)$l;
    return null;
}
/* prvni ucet jde zalozit jen s kodem, ktery lezi na hostingu mimo verejny web */
function prvni_kod(): string { $f = data_slozka() . '/prvni-kod.txt'; return zamek(function () use ($f) { if (!is_file($f)) { file_put_contents($f, strtoupper(bin2hex(random_bytes(8))) . "\n"); chmod($f, 0600); } return trim((string)file_get_contents($f)); }); }
/* brzda proti hadani hesel */
/* $den = true: pocita se za cely den misto 15 minut (jen celkove pocty, nic o lidech) */
function brzda(string $klic, int $max, bool $pridej, bool $den = false): void {
    zamek(function () use ($klic, $max, $pridej, $den) {
        $p = cti('pokusy.json', []); foreach ($p as $q => $a) $p[$q] = array_values(array_filter($a, fn($t) => $t > time() - (str_starts_with((string)$q, 'den-') ? 86400 : 900)));
        $p = array_filter($p); $k = ($den ? 'den-' : '') . hash('sha256', $klic);
        if (count($p[$k] ?? []) >= $max) throw new Chyba('Příliš mnoho pokusů. Zkuste to za 15 minut.');
        if ($pridej) { $p[$k][] = time(); zapis('pokusy.json', $p); }
    });
}
function sezeni(): void {
    $https = ($_SERVER['HTTPS'] ?? 'off') !== 'off' && ($_SERVER['HTTPS'] ?? '') !== '';
    session_save_path(data_slozka() . '/sessions'); session_name('skp_admin');
    ini_set('session.use_strict_mode', '1'); ini_set('session.gc_maxlifetime', '14400'); ini_set('session.gc_probability', '1'); ini_set('session.gc_divisor', '100');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
    if (isset($_SESSION['kdo']) && time() - ($_SESSION['cas'] ?? 0) > 7200) { $_SESSION = []; session_regenerate_id(true); }
    $_SESSION['cas'] = time(); $_SESSION['csrf'] ??= bin2hex(random_bytes(24));
}
/* Co smi kdo delat. Spravce smi vse. Dalsi cast (treba hospudka) = novy radek tady a jeji akce v index.php. */
const ROLE = ['web' => 'Web: aktuality, výsledky, texty a ostatní části', 'zpravy' => 'Zprávy: přihlášky a zprávy z formulářů, i s kontakty na rodiče', 'eshop' => 'Objednávky z e-shopu, i s kontakty na rodiče', 'trener' => 'Trenér: po přihlášení vidí v e-shopu i termíny jen pro trenéry'];
function role_uctu(array $u): array { return array_values(array_intersect(array_keys(ROLE), $u['role'] ?? ['web'])); } /* starsi ucty roli nemaji, upravovaly web */
function smi(array $u, string $r): bool { return !empty($u['spravce']) || in_array($r, role_uctu($u), true); }
function kontrola_roli($x, bool $spravce): array {
    $r = array_values(array_intersect(array_keys(ROLE), is_array($x) ? array_filter($x, 'is_string') : []));
    if (!$r && !$spravce) throw new Chyba('Vyberte, co smí tento člověk dělat.');
    return $r;
}
function ja(): ?array {
    $l = $_SESSION['kdo'] ?? null; $u = $l === null ? null : (ucty()[$l] ?? null);
    if (!$u || empty($u['hash']) || !empty($u['vypnuty']) || ($u['rada'] ?? 0) !== ($_SESSION['rada'] ?? -1)) return null;
    return ['login' => (string)$l, 'jmeno' => $u['jmeno'], 'spravce' => !empty($u['spravce']), 'web' => smi($u, 'web'), 'zpravy' => smi($u, 'zpravy'), 'eshop' => smi($u, 'eshop'), 'trener' => smi($u, 'trener')];
}
function prihlas(string $l, array $u): void { session_regenerate_id(true); $_SESSION['kdo'] = $l; $_SESSION['rada'] = $u['rada'] ?? 0; $_SESSION['csrf'] = bin2hex(random_bytes(24)); byl_tu($l); }
/* kdy byl kdo naposledy ve sprave; zapisuje se nejvys jednou za hodinu a nesmi zastavit praci */
function byl_tu(string $l): void {
    try { if (time() - (ucty()[$l]['posledni'] ?? 0) >= 3600) zamek(function () use ($l) { $a = ucty(); if (isset($a[$l])) { $a[$l]['posledni'] = time(); zapis('ucty.json', $a); } }); } catch (Throwable) {}
}
/* fotky, ktere jsou ted nekde na webu, se nesmi smazat */
function fotka_pouzita(string $f): bool { return str_contains((string)json_encode(obsah()['sekce'], JSON_UNESCAPED_SLASHES), "foto.php?f=$f"); }
require __DIR__ . '/facr.php';
require __DIR__ . '/posta.php';
require __DIR__ . '/qr.php';
require __DIR__ . '/eshop.php';
require __DIR__ . '/platby.php';
require __DIR__ . '/statistiky.php';
require __DIR__ . '/stranky.php';

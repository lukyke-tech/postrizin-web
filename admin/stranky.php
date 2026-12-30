<?php
/* Hotove stranky pro roboty bez JavaScriptu (vyhledavace, AI). Obsah z administrace se ulozi primo do souboru .html,
   navstevnikovi ho app.js hned prekresli, takze vypada stejne jako driv. Vlozeny text je vzdy mezi znackami <!--S--> a <!--/S-->,
   proto se da skladat znovu. Kdyz se cokoli nepovede, zustane puvodni stranka.
   Spousti se po ulozeni v administraci, po novych vysledcich a pri prvni navsteve po nasazeni nebo po pulnoci. */
declare(strict_types=1);
if (count(get_included_files()) < 2) { http_response_code(404); exit; }
/* skupiny castych otazek, stejne jsou v app.js */
const SX_OTAZKY = ['poprve' => 'Než přijdete poprvé', 'penize' => 'Peníze', 'treninky' => 'Tréninky a zápasy', 'clenstvi' => 'Členství v klubu'];
const SX_WEB = 'https://www.skpostrizin.cz/';

/* co smi ven: spolecne pro obsah.php a hotove stranky */
function verejne(array $s, bool $vse = false): array {
    try { $f = facr_data(); if ($f['souteze']) $s['souteze'] = facr_dopln($s['souteze'] ?? vychozi()['souteze'], $f); } catch (Throwable $e) { error_log('facr: ' . $e->getMessage()); }
    if (isset($s['kola']) || isset($s['zbozi'])) $s = es_pro($s + ['kola' => vychozi()['kola'], 'zbozi' => vychozi()['zbozi']], $vse);
    if (!empty($s['nohejbal']['skryte'])) $s['nohejbal'] = ['skryte' => true];
    foreach ($s as &$x) if (array_is_list($x)) $x = array_values(array_filter($x, fn($p) => empty($p['skryte'])));
    unset($x);
    return $s;
}

function sx($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function sx_url($u): string { $u = (string)$u; return sx(preg_match('~^(https?:|tel:|mailto:)~i', $u) || preg_match('/^[\w-]+\.html([?#]|$)/D', $u) ? $u : '#'); }
function sx_tel(string $t): string { return 'tel:' . (preg_match('/^\s*\+/', $t) ? '+' : '+420') . preg_replace('/\D/', '', $t); }
function sx_datum(array $x): string { return sx(!empty($x['datumText']) ? $x['datumText'] : sx_den($x['datum'])); }
function sx_den(string $d): string { return implode('. ', array_map('intval', array_reverse(explode('-', $d)))); }
function sx_radky($s): array { return array_values(array_filter(array_map('trim', explode("\n", (string)$s)), fn($x) => $x !== '')); }
function sx_strana(array $t): string { return $t['id'] === 'muzi' ? 'muzi.html' : "tym-{$t['id']}.html"; }
/* **tucne**, [odkaz](adresa) a {castka}, stejne jako F() v app.js */
function sx_text($s, array $o): string {
    $c = preg_split('/(\*\*[^*]+\*\*|\[[^\]]+\]\([^)\s]+\))/u', str_replace('{částka}', $o['prispevky']['castka'], (string)$s), -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
    return implode('', array_map(fn($p) => preg_match('/^\*\*([^*]+)\*\*$/Du', $p, $m) ? '<b>' . sx($m[1]) . '</b>' : (preg_match('/^\[([^\]]+)\]\(([^)\s]+)\)$/Du', $p, $m) ? '<a href="' . sx_url($m[2]) . '">' . sx($m[1]) . '</a>' : sx($p)), $c));
}
/* zverejnene, od nejnovejsich */
function sx_rada(array $l): array { $d = date('Y-m-d'); $l = array_values(array_filter($l, fn($x) => empty($x['skryte']) && $x['datum'] <= $d)); usort($l, fn($a, $b) => $b['datum'] <=> $a['datum']); return $l; }
function sx_rozvrh(array $t, array $n = ['V zimě', 'Na jaře a na podzim']): string {
    $DZ = ['', 'Po', 'Út', 'St', 'Čt', 'Pá', 'So', 'Ne']; $DD = ['', 'Pondělí', 'Úterý', 'Středa', 'Čtvrtek', 'Pátek', 'Sobota', 'Neděle']; $h = '';
    foreach ([[$n[0], $t['zima'] ?? []], [$n[1], $t['leto'] ?? []]] as [$nadpis, $l]) if ($l) {
        usort($l, fn($a, $b) => [$a['den'], $a['od']] <=> [$b['den'], $b['od']]); $g = [];
        foreach ($l as $r) $g["{$r['od']}|{$r['do']}|{$r['misto']}"][] = $r;
        $h .= "<h3 class=\"sub\">$nadpis</h3><ul class=\"res tr\">" . implode('', array_map(fn($r) => '<li><b>' . (count($r) > 1 ? implode(', ', array_map(fn($x) => $DZ[$x['den']], $r)) : $DD[$r[0]['den']]) . '</b> <span><b>' . sx($r[0]['od']) . '–' . sx($r[0]['do']) . '</b> ' . sx($r[0]['misto']) . '</span></li>', $g)) . '</ul>';
    }
    return $h;
}
function sx_nase(array $s): array {
    $m = array_values(array_filter($s['zapasy'], fn($m) => isset($m['gd'], $m['gh']) && in_array($s['jmeno'], [$m['domaci'], $m['hoste']], true)));
    usort($m, fn($a, $b) => $b['datum'] . $b['cas'] <=> $a['datum'] . $a['cas']); return $m;
}
function sx_vysledky(array $s): string {
    $t = $s['tabulka'] ?? [];
    if (!$t) {
        foreach ($s['zapasy'] as $m) if (empty($m['jen'])) foreach ([['domaci', 'gd', 'gh'], ['hoste', 'gh', 'gd']] as [$k, $a, $b]) {
            $t[$m[$k]] ??= ['tym' => $m[$k], 'z' => 0, 'v' => 0, 'r' => 0, 'p' => 0, 'dal' => 0, 'dostal' => 0, 'body' => 0]; if (!isset($m['gd'], $m['gh'])) continue;
            $o = &$t[$m[$k]]; $o['z']++; $o['dal'] += $m[$a]; $o['dostal'] += $m[$b]; $c = $m[$a] <=> $m[$b]; $o[$c > 0 ? 'v' : ($c ? 'p' : 'r')]++; $o['body'] += $c > 0 ? 3 : ($c ? 0 : 1); unset($o);
        }
        $t = array_values($t); usort($t, fn($a, $b) => [$b['body'], $b['dal'] - $b['dostal'], $b['dal']] <=> [$a['body'], $a['dal'] - $a['dostal'], $a['dal']]);
    }
    $h = '<div class="two"><section class="card"><h2>Výsledky</h2><ul class="zp">';
    foreach (sx_nase($s) as $m) $h .= '<li><span class="mut">' . sx_den($m['datum']) . '</span> <span>' . sx($m['domaci']) . ' – ' . sx($m['hoste']) . "</span> <strong>{$m['gd']} : {$m['gh']}</strong></li>";
    $h .= '</ul></section><section class="card"><h2>Tabulka</h2><table class="tb"><thead><tr><th>#</th><th class="n">Tým</th><th>Z</th><th>V</th><th>R</th><th>P</th><th>Skóre</th><th>Body</th></tr></thead><tbody>';
    foreach ($t as $i => $o) $h .= '<tr><td>' . ($i + 1) . '.</td><td class="n">' . sx($o['tym']) . '</td>' . implode('', array_map(fn($x) => '<td>' . sx($x) . '</td>', [$o['z'], $o['v'], $o['r'], $o['p'], "{$o['dal']}:{$o['dostal']}", $o['body']])) . '</tr>';
    return $h . '</tbody></table><p class="mut">' . sx($s['soutez'] . ', ' . $s['cast']) . ', stav k ' . sx(sx_den($s['stav'])) . '.</p></section></div>';
}
function sx_tym(array $o, array $t): string {
    $foto = ['mini' => 'rozcvicka', 'mladsi-c' => 'pripravka-c', 'mladsi-b' => 'brana', 'mladsi-a' => 'hra', 'starsi' => 'strelba'][$t['id']] ?? ''; $ar = '<i class="ti ti-arrow-right ar" aria-hidden="true"></i>';
    /* uvodni pruh je videt hned, musi byt do pismene stejny jako v app.js */
    $h = "<div class=\"ph ff\" style=\"--f:url($foto.webp);--m:url($foto-m.webp)\"><div class=\"w\"><h1>" . sx($t['nazev']) . '</h1><p>' . (preg_match('/^\d/', $t['rocniky']) ? 'Ročníky ' : '') . sx($t['rocniky']) . '. Hlavní trenér ' . str_replace(' ', '&nbsp;', sx($t['trener'])) . ".</p><div class=\"bt\"><a class=\"btn y\" href=\"nabor.html?tym={$t['id']}#prihlaska\">Přihlásit dítě$ar</a><a class=\"btn o\" href=\"#zprava\">Napsat trenérovi$ar</a></div></div></div>";
    $h .= '<div class="w"><section class="card"><h2>Kdy trénujeme</h2>' . (sx_rozvrh($t) ?: '<p class="mut">Dny a časy tréninků zveřejníme, jakmile budou jasné.</p>') . '<p class="mut">Jdete poprvé? <a href="nabor.html#sebou">Co si vzít na trénink</a></p></section>';
    $us = array_filter(sx_rada($o['turnaje']), fn($x) => $x['tym'] === $t['id'] || $x['tym'] === 'mladsi' && in_array($t['id'], ['mladsi-a', 'mladsi-b'], true));
    if ($us) $h .= '<section class="card"><h2>Turnaje a úspěchy</h2><ul class="usp">' . implode('', array_map(fn($x) => '<li><div><p class="mut">' . sx_datum($x) . '</p><h3>' . sx($x['nazev']) . '</h3><p>' . ((int)$x['umisteni'] ? (int)$x['umisteni'] . '. místo. ' : '') . sx($x['poznamka']) . '</p></div></li>', $us)) . '</ul></section>';
    foreach ($o['souteze'] as $s) if ($s['tym'] === $t['id'] && empty($s['skryte'])) { $h .= sx_vysledky($s); break; }
    return $h . '</div>';
}
function sx_shop(array $o): string {
    $d = date('Y-m-d'); $h = ''; $z = array_column(array_filter($o['zbozi'], fn($x) => empty($x['skryte'])), null, 'id');
    foreach ($o['kola'] as $k) if (empty($k['skryte']) && empty($k['treneri']) && $k['do'] >= $d) {
        $l = array_filter(array_map(fn($i) => $z[$i] ?? null, $k['zbozi'])); if (!$l) continue;
        $h .= '<section class="kolo"><h2>' . sx($k['nazev']) . '</h2><p>' . ($k['od'] > $d ? 'Otevřeme ' . sx_den($k['od']) : 'Objednávky do ' . sx_den($k['do'])) . '</p><ul>' . implode('', array_map(fn($x) => '<li><h3>' . sx($x['nazev']) . '</h3><p>' . sx($x['popis']) . '</p><p>' . (!empty($x['vyprodano']) ? 'Vyprodáno' : ($x['cena'] ? number_format((float)$x['cena'] + (float)$x['potisk'], 0, ',', ' ') . ' Kč' : 'Cenu upřesníme')) . '</p></li>', $l)) . '</ul></section>';
    }
    return $h ?: '<p>Momentálně není nic v prodeji.</p>';
}
function sx_paticka(array $o): string {
    $k = $o['kontakt']; $a = fn($h, $t) => "<li><a href=\"$h\">" . sx($t) . '</a></li>';
    return '<div class="w"><div><h3>Sportovní klub Postřižín, spolek</h3>' . sx($k['hriste']) . '<br>IČO 61389463<br><a href="mailto:' . sx($k['email']) . '">' . sx($k['email']) . '</a><br><a href="' . sx_tel($k['telefon']) . '">' . sx($k['telefon']) . '</a></div><div><h3>Týmy</h3><ul>'
        . implode('', array_map(fn($t) => $a(sx_strana($t), $t['nazev']), $o['tymy'])) . (empty($o['nohejbal']['skryte']) ? $a('nohejbal.html', 'Nohejbal') : '') . '</ul></div><div><h3>Klub</h3><ul>'
        . $a('nabor.html', 'Nábor dětí') . $a('tabulky.html', 'Výsledky a tabulky') . $a('kemp.html', 'Letní kemp') . $a('prispevky.html', 'Příspěvky') . $a('otazky.html', 'Časté otázky') . $a('kis.html', 'Jak funguje KIS') . $a('registrace.html', 'Registrace ve FAČR') . $a('o-klubu.html', 'O klubu') . $a('treneri.html', 'Trenéři') . $a('napsali.html', 'Aktuality') . $a('partneri.html', 'Partneři') . $a('eshop.html', 'E-shop') . $a('soukromi.html', 'Ochrana osobních údajů') . '</ul></div></div>';
}
/* popis klubu nebo tymu pro vyhledavace (schema.org) */
function sx_schema(array $o, string $f): string {
    $k = $o['kontakt']; $id = SX_WEB . '#klub';
    $klub = ['@type' => 'SportsClub', '@id' => $id, 'name' => 'SK Postřižín', 'legalName' => 'Sportovní klub Postřižín, spolek', 'url' => SX_WEB, 'logo' => SX_WEB . 'logo-mail.png', 'image' => SX_WEB . 'nahled.jpg', 'telephone' => substr(sx_tel($k['telefon']), 4), 'email' => $k['email'],
        'sameAs' => array_values(array_filter([$k['facebook'], $k['instagram']]))];
    if (preg_match('/^(.+),\s*(\d{3} ?\d{2})\s+(.+)$/Du', $k['hriste'], $m)) $klub['address'] = ['@type' => 'PostalAddress', 'streetAddress' => $m[1], 'postalCode' => $m[2], 'addressLocality' => $m[3], 'addressCountry' => 'CZ'];
    $g = in_array($f, ['index.html', 'o-klubu.html', 'nabor.html'], true) ? [$klub] : [];
    foreach ($o['tymy'] as $t) if (sx_strana($t) === $f) $g[] = ['@type' => 'SportsTeam', 'name' => 'SK Postřižín, ' . $t['nazev'], 'sport' => 'Fotbal', 'url' => SX_WEB . $f, 'coach' => ['@type' => 'Person', 'name' => $t['trener']], 'parentOrganization' => ['@type' => 'SportsClub', '@id' => $id, 'name' => 'SK Postřižín', 'url' => SX_WEB]];
    if ($f === 'otazky.html') $g[] = ['@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => ['@type' => 'Question', 'name' => $q['otazka'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => trim(html_entity_decode(strip_tags(sx_text($q['odpoved'], $o)), ENT_QUOTES, 'UTF-8'))]], array_values(array_filter($o['otazky'], fn($q) => empty($q['skryte']))))];
    return $g ? '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@graph' => $g], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_THROW_ON_ERROR) . '</script>' : '';
}

/* vlozi text dovnitr prvku; prvek musi byt prazdny nebo uz mit znacky */
function sx_vloz(string $h, string $prvek, string $co): string {
    return preg_replace_callback("~(<$prvek>)(</)~u", fn($m) => "$m[1]<!--S-->$co<!--/S-->$m[2]", $h, 1) ?? throw new Chyba('Stránku se nepovedlo složit.');
}
function stranka_sloz(string $h, string $f, array $o): string {
    $h = preg_replace('~<!--S-->.*?<!--/S-->~s', '', $h) ?? throw new Chyba('Stránku se nepovedlo složit.');
    $id = fn($i) => "[a-z]+ [^>]*\\bid=\"$i\"[^>]*"; $k = $o['kontakt']; $mu = array_column($o['tymy'], null, 'id');
    /* texty, ktere uz v html jsou, se prepisi aktualnimi */
    $h = preg_replace_callback('~<(\w+)([^>]*\sdata-([kto])="([\w.-]+)"[^>]*)>(.*?)</\1>~su', function ($m) use ($o, $k, $mu) {
        [$cele, $z, $a, $druh, $klic] = $m;
        if ($z === 'main') return $cele;
        if ($druh === 'k') {
            $v = $k[$klic] ?? ''; if ($v === '') return $cele; $t = sx($v);
            if ($klic === 'telefon') $a = preg_replace('/href="[^"]*"/', 'href="' . sx_tel($v) . '"', $a);
            if ($klic === 'email') $a = preg_replace('/href="[^"]*"/', 'href="mailto:' . sx($v) . '"', $a);
        } elseif ($druh === 'o') {
            [$s, $p] = explode('.', $klic) + ['', '']; $v = $s === 'muzi' ? $mu['muzi'][$p] ?? null : $o[$s][$p] ?? null; if (!is_string($v)) return $cele; $t = sx($v);
        } else {
            $v = $o['texty'][$klic] ?? null; if ($v === null) return $cele; $r = sx_radky($v); $tr = preg_match('/class="([^"]*)"/', $a, $c) ? explode(' ', $c[1]) : [];
            $t = in_array('chk', $tr, true) ? implode('', array_map(fn($x) => '<li><i class="ti ti-check"></i><span><span>' . sx_text($x, $o) . '</span></span></li>', $r))
                : (in_array('tl', $tr, true) ? implode('', array_map(function ($x) use ($o) { $p = array_map('trim', explode('|', $x, 2)); return '<li><b>' . sx_text($p[0], $o) . '</b><span>' . sx_text($p[1] ?? '', $o) . '</span></li>'; }, $r))
                : (in_array('ods', $tr, true) ? implode('', array_map(fn($x) => '<p>' . sx_text($x, $o) . '</p>', $r)) : implode('<br>', array_map(fn($x) => sx_text($x, $o), $r))));
        }
        return "<$z$a>$t</$z>";
    }, $h) ?? throw new Chyba('Stránku se nepovedlo složit.');

    $v = []; $nj = $o['nohejbal']; $ak = sx_rada($o['aktuality']); $cl = sx_rada($o['clanky']);
    foreach ($o['tymy'] as $t) if ($t['id'] !== 'muzi' && $f === sx_strana($t)) $v[$id('tp')] = sx_tym($o, $t);
    $v[$id('tm')] = implode('', array_map(fn($t) => '<a class="card team" href="' . sx_strana($t) . '"><b class="rok">' . sx($t['rocniky']) . '</b> <h3>' . sx($t['nazev']) . '</h3></a>', $o['tymy'])) . (empty($nj['skryte']) ? '<a class="card team" href="nohejbal.html"><h3>Nohejbal</h3></a>' : '');
    $n = array_slice(sx_rada(array_filter([...array_map(fn($x) => $x + ['h' => 'a-' . $x['id']], $ak), ...array_map(fn($x) => $x + ['h' => 'noviny'], $cl)], fn($x) => !empty($x['uvod']))), 0, 3);
    $v[$id('novs')] = implode('', array_map(fn($x) => '<a class="nov" href="napsali.html#' . sx($x['h']) . '"><p class="mut">' . sx_datum($x) . '</p><h3>' . sx($x['nadpis']) . '</h3></a>', $n));
    $v[$id('pz')] = implode('', array_map(function ($s) use ($mu) { $m = sx_nase($s)[0] ?? null; return $m ? '<li><span>' . sx($mu[$s['tym']]['nazev'] ?? '') . '<small>' . sx($m['domaci']) . ' – ' . sx($m['hoste']) . ', ' . sx_den($m['datum']) . "</small></span> <strong>{$m['gd']} : {$m['gh']}</strong></li>" : ''; }, $o['souteze']));
    $ot = array_values(array_filter($o['otazky'], fn($q) => empty($q['skryte']))); $otu = array_filter($ot, fn($q) => !empty($q['uvod']));
    $oth = fn($l) => implode('', array_map(fn($x) => '<details id="o-' . sx($x['id']) . '"><summary>' . sx($x['otazka']) . '</summary><div>' . sx_text($x['odpoved'], $o) . '</div></details>', $l));
    $v[$id('faq')] = $oth($otu ?: array_slice($ot, 0, 3)); $v[$id('ots')] = '';
    foreach (SX_OTAZKY as $sk => $n) if ($l = array_filter($ot, fn($q) => (isset(SX_OTAZKY[$q['skupina'] ?? '']) ? $q['skupina'] : 'poprve') === $sk)) $v[$id('ots')] .= "<section class=\"ot\" id=\"$sk\"><h2>$n</h2><div>" . $oth($l) . '</div></section>';
    $v['div class="prt"'] = implode('', array_map(fn($x) => ($x['odkaz'] ? '<a href="' . sx_url($x['odkaz']) . '"' : '<div') . ' class="card"><b>' . sx($x['nazev']) . '</b></' . ($x['odkaz'] ? 'a>' : 'div>'), $o['partneri']));
    $v[$id('trl')] = implode('', array_map(fn($t) => '<section class="card"><h2><a href="' . sx_strana($t) . '">' . sx($t['nazev']) . '</a></h2><ul class="lid">' . implode('', array_map(fn($r, $i) => '<li><b>' . sx(trim(explode(',', $r, 2)[0])) . '<small>' . ($i ? 'Asistent trenéra' : 'Hlavní trenér') . (isset(explode(',', $r, 2)[1]) ? ', ' . sx(trim(explode(',', $r, 2)[1])) : '') . '</small></b></li>', $l = [$t['trener'], ...sx_radky($t['dalsi'] ?? '')], array_keys($l))) . '</ul></section>', $o['tymy']));
    $v[$id('akt')] = implode('', array_map(fn($x) => '<li id="a-' . sx($x['id']) . '"><p class="mut"><b>' . sx_datum($x) . '</b><br>' . sx($x['stitek']) . '</p><div><h3>' . sx($x['nadpis']) . '</h3><p>' . sx($x['text']) . '</p>' . ($x['odkaz'] ? '<a class="lnk" href="' . sx_url($x['odkaz']) . '">' . sx($x['odkazText'] ?: 'Více') . '</a>' : '') . '</div></li>', $ak));
    $v[$id('cla')] = implode('', array_map(fn($x) => '<a class="card nw" href="' . sx_url($x['odkaz']) . '"><p class="mut"><b>' . sx($x['zdroj']) . '</b>, ' . sx_datum($x) . '</p><h3>' . sx($x['nadpis']) . '</h3><p>' . sx($x['text']) . '</p></a>', $cl));
    $v[$id('tv')] = implode('', array_map(fn($s) => '<h2>' . sx($mu[$s['tym']]['nazev'] ?? '') . '</h2>' . sx_vysledky($s), $o['souteze']));
    foreach ($o['souteze'] as $s) if ($s['tym'] === 'muzi') $v[$id('mz')] = sx_vysledky($s);
    $kp = $o['kemp']; $v[$id('kempinfo')] = '<h2>Kemp ' . sx($kp['rok']) . '</h2><p>' . sx($kp['text']) . '</p><ul class="kv">' . implode('', array_map(fn($x) => $x[1] !== '' ? "<li><span class=\"mut\">$x[0]</span> <span>" . sx($x[1]) . '</span></li>' : '', [['Termín', $kp['termin']], ['Cena', $kp['cena']], ['Věk', $kp['vek']], ['Každý den', $kp['cas']], ['S sebou', $kp['sebou']]])) . '</ul>';
    if (empty($nj['skryte'])) { $v[$id('nj')] = '<p>' . sx($nj['text']) . '</p>' . ($nj['vede'] ? '<p>Oddíl vede ' . sx($nj['vede']) . '.</p>' : '') . ($nj['turnaje'] ? '<h3 class="sub">Turnaje</h3><p>' . sx($nj['turnaje']) . '</p>' : ''); $v[$id('njt')] = sx_rozvrh($nj, ['Listopad až březen', 'Duben až říjen']); }
    $h = preg_replace_callback('~(<div id="mt">).*?(</div>)~s', fn($m) => $m[1] . (sx_rozvrh($mu['muzi']) ?: '<p class="mut" style="margin-top:8px">Pravidelné tréninky teď nemáme. Napište nám a dáme vám vědět, až budou.</p>') . $m[2], $h) ?? throw new Chyba('Stránku se nepovedlo složit.');
    $v[$id('es')] = sx_shop($o); $v['footer'] = sx_paticka($o);
    foreach ($v as $p => $t) $h = sx_vloz($h, $p, $t);
    /* nabor ma vlastni znacky, vychozi text do nich pise onepage.py */
    if ($f === 'nabor.html') {
        $ty = array_filter($o['tymy'], fn($t) => $t['id'] !== 'muzi');
        $w = implode('', array_map(fn($t) => preg_match('/^mladsi-[^b]/', $t['id']) ? '' : '<li>' . ($t['id'] === 'mladsi-b' ? '<b>Mladší přípravka</b>' : '<a href="' . sx_strana($t) . '">' . sx($t['nazev']) . '</a>') . ', ročníky ' . sx($t['rocniky']) . '<br><span class="mut">Ozve se vám trenér ' . sx($t['trener']) . '.</span></li>', $ty));
        $kdy = implode('', array_map(fn($t) => ($r = sx_rozvrh($t)) ? '<h3><a href="' . sx_strana($t) . '">' . sx($t['nazev']) . '</a></h3>' . $r : '', $ty));
        foreach (['W' => $w, 'K' => $kdy] as $z => $t) $h = preg_replace_callback("~<!--$z-->.*?<!--/$z-->~s", fn() => "<!--$z-->$t<!--/$z-->", $h) ?? throw new Chyba('Stránku se nepovedlo složit.');
    }
    /* titulek a popis stranky tymu do vyhledavacu; rocniky a trener podle administrace */
    foreach ($o['tymy'] as $t) if ($t['id'] !== 'muzi' && sx_strana($t) === $f) {
        $cis = preg_match('/^\d/', $t['rocniky']); $n = $t['nazev'] . ($cis ? ', ročníky ' . $t['rocniky'] : '') . ', SK Postřižín';
        $p = ($cis ? "Fotbal pro ročníky {$t['rocniky']}" : "{$t['rocniky']}: fotbal pro děti") . " z Postřižína, Kozomína, Úžic, Máslovic, Vodochod a Hoštic. Trénuje {$t['trener']}. První dva tréninky zdarma.";
        foreach (['~(<title>)[^<]*()~' => $n, '~(property="og:title" content=")[^"]*(")~' => $n, '~((?:name="description"|property="og:description") content=")[^"]*(")~' => $p] as $r => $x) $h = preg_replace_callback($r, fn($m) => $m[1] . sx($x) . $m[2], $h) ?? throw new Chyba('Stránku se nepovedlo složit.');
    }
    $hl = sx_schema($o, $f);
    /* zkusebni web nesmi do vyhledavacu ani bez JavaScriptu */
    if (str_contains((string)realpath(KOREN), '/dev.') && !str_contains($h, 'name="robots"')) $hl .= '<meta name="robots" content="noindex">';
    return $hl === '' ? $h : preg_replace_callback('~</head>~', fn() => "<!--S-->$hl<!--/S--></head>", $h, 1);
}

function stranky_soubory(string $kam): array { return array_values(array_filter(glob("$kam/*.html") ?: [], fn($f) => !preg_match('~/(google|hospudka|objednavka|navrh-|uvod-|nabor-\d|parkovani|onepage)~', $f))); }
function stranky_otisk(array $l, array $o): string { clearstatcache(); return md5(json_encode([$o, date('Y-m-d'), filemtime(__FILE__), array_map(fn($f) => [$f, filemtime($f), filesize($f)], $l)], JSON_THROW_ON_ERROR)); }
/* prepise jen stranky, ktere se zmenily */
function stranky_obnov(): int {
    try {
        /* na pocitaci se zdrojove soubory nikdy neprepisuji, jen kopie ve WEB_STRANKY */
        $kam = getenv('WEB_STRANKY') ?: (getenv('WEB_DATA') ? '' : (string)realpath(KOREN)); if ($kam === '') return 0;
        $o = obsah()['sekce']; $o = verejne($o); $l = stranky_soubory($kam); $stav = data_slozka() . '/stranky.txt';
        if (is_file($stav) && file_get_contents($stav) === stranky_otisk($l, $o)) return 0;
        $z = fopen(data_slozka() . '/stranky.zamek', 'c'); if (!$z || !flock($z, LOCK_EX | LOCK_NB)) return 0;
        try {
            $n = 0;
            foreach ($l as $f) try {
                $h = (string)file_get_contents($f); $x = stranka_sloz($h, basename($f), $o); if ($x === $h) continue;
                foreach (['<!DOCTYPE html>', '</head>', '<main', '</main>', '<footer>', 'src="obsah.js', 'src="app.js', '</body></html>'] as $c) if (substr_count($x, $c) !== 1) throw new Chyba("chybí $c");
                $t = "$f." . bin2hex(random_bytes(4)) . '.tmp'; $prava = fileperms($f) & 0777;
                if (@file_put_contents($t, $x) !== strlen($x) || !@chmod($t, $prava) || !@rename($t, $f)) { @unlink($t); throw new Chyba('soubor nejde zapsat'); }
                $n++;
            } catch (Throwable $e) { error_log('stranky ' . basename($f) . ': ' . $e->getMessage()); }
            file_put_contents($stav, stranky_otisk($l, $o));
            return $n;
        } finally { flock($z, LOCK_UN); fclose($z); }
    } catch (Throwable $e) { error_log('stranky: ' . $e->getMessage()); return 0; }
}

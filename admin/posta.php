<?php
/* Zpravy z formularu: ulozi se do web-data/zpravy a odeslou e-mailem.
   Dokud neni zapnuty ostry provoz, jde uplne vse jen na zkusebni adresu. Rozhoduje se o tom jen v posta_komu(). */
const CESTY = [ /* nazev v administraci, kopie klubu */
    'prihlaska-mini' => ['Přihláška: mini', false], 'prihlaska' => ['Přihláška: starší a neví', false], 'prihlaska-mladsi' => ['Přihláška: mladší přípravka', false], 'prihlaska-muzi' => ['Přihláška: muži', true],
    'trener-mini' => ['Napsat trenérovi: mini', true], 'trener-mladsi-b' => ['Napsat trenérovi: mladší B', true], 'trener-mladsi-c' => ['Napsat trenérovi: mladší C', true], 'trener-mladsi-a' => ['Napsat trenérovi: mladší A', true], 'trener-starsi' => ['Napsat trenérovi: starší', true], 'trener-muzi' => ['Napsat trenérovi: muži', true], 'trener-nohejbal' => ['Zpráva pro nohejbal', true],
    'klub' => ['Zpráva klubu a zájem o kemp', false], 'partner' => ['Zájem o partnerství', false], 'eshop' => ['E-shop: nová objednávka', false],
];
/* 'jiny' uz ve formulari neni, zustava kvuli starsim zpravam */
const TYMY_PRIHLASKY = ['nevim' => 'Neví, chce poradit', 'mini' => 'Mini přípravka', 'mladsi' => 'Mladší přípravka', 'starsi' => 'Starší přípravka', 'jiny' => 'Jiný ročník, chce poradit', 'muzi' => 'Muži'];
function posta(): array { return cti('posta.json', []) + ['ostry' => false, 'test' => '', 'host' => 'smtp.gmail.com', 'port' => 465, 'jmeno' => '', 'heslo' => '', 'komu' => []]; }
function posta_je(array $c): bool { return $c['heslo'] !== '' && $c['test'] !== ''; }
/* '' = formulare jeste nic neodesilaji */
function posta_rezim(): string { $c = posta(); return !posta_je($c) ? '' : ($c['ostry'] === true ? 'ostry' : 'test'); }
function je_email(string $s): bool { return strlen($s) <= 120 && filter_var($s, FILTER_VALIDATE_EMAIL) !== false; }
function posta_uloz(array $d): void {
    $s = fn($k) => is_string($d[$k] ?? null) ? trim($d[$k]) : '';
    $n = ['ostry' => ($d['ostry'] ?? false) === true, 'test' => $s('test'), 'host' => strtolower($s('host')), 'port' => (int)($d['port'] ?? 0), 'jmeno' => $s('jmeno'), 'heslo' => $s('heslo'), 'komu' => []];
    if (!je_email($n['test'])) throw new Chyba('Vyplňte zkušební adresu.');
    if (!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/D', $n['host']) || !in_array($n['port'], [465, 587], true)) throw new Chyba('Zkontrolujte poštovní server a port.');
    if (!je_email($n['jmeno'])) throw new Chyba('Vyplňte e-mail, ze kterého se posílá.');
    foreach (CESTY as $k => [$t]) {
        $x = is_array($d['komu'][$k] ?? null) ? $d['komu'][$k] : []; $e = trim(is_string($x['email'] ?? null) ? $x['email'] : '');
        if ($e !== '' && !je_email($e)) throw new Chyba("$t: zkontrolujte e-mail.");
        $n['komu'][$k] = ['email' => $e, 'kopie' => ($x['kopie'] ?? false) === true];
    }
    if (str_ends_with($n['host'], 'gmail.com')) $n['heslo'] = str_replace([' ', "\u{a0}"], '', $n['heslo']);
    zamek(function () use ($n) {
        $c = posta();
        if ($n['heslo'] === '') {
            /* ulozene heslo se nesmi poslat na jiny server */
            if ($c['heslo'] === '' || $c['host'] !== $n['host'] || $c['jmeno'] !== $n['jmeno']) throw new Chyba('Vyplňte heslo k tomuto e-mailu.');
            $n['heslo'] = $c['heslo'];
        }
        zapis('posta.json', $n);
    });
}
function posta_nastaveni(): array {
    $c = posta(); $c['maHeslo'] = $c['heslo'] !== ''; unset($c['heslo']); $c['cesty'] = [];
    foreach (CESTY as $k => [$t, $kop]) $c['cesty'][] = ['id' => $k, 'nazev' => $t] + ($c['komu'][$k] ?? ['email' => '', 'kopie' => $kop]);
    $c['klub'] = obsah()['sekce']['kontakt']['email']; unset($c['komu']); return $c;
}
/* komu zprava patri v ostrem provozu */
function posta_cil(string $cesta, array $c): array {
    $klub = obsah()['sekce']['kontakt']['email']; $x = $c['komu'][$cesta] ?? ['email' => '', 'kopie' => CESTY[$cesta][1]];
    $a = [$x['email'] !== '' ? $x['email'] : $klub]; if ($x['kopie']) $a[] = $klub;
    $o = []; foreach ($a as $e) $o[strtolower($e)] = $e; return array_values($o);
}
/* jedine misto, kde se urcuje skutecny prijemce zprav z formularu */
function posta_komu(array $cil, bool $ostre, array $c): array { return $ostre ? $cil : [$c['test']]; }

/* --- vzhled e-mailu: znak v hlavicce, bila karta, klubova zelena; styly musi byt primo v prvcich --- */
function mail_e(string $s): string { return nl2br(htmlspecialchars($s, ENT_QUOTES, 'UTF-8'), false); }
function mail_obal(string $nadpis, string $obsah, bool $ostre, array $kam): string {
    $k = obsah()['sekce']['kontakt']; $a = 'color:#cfe8c8;text-decoration:none';
    return '<!doctype html><html lang="cs"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . mail_e($nadpis) . '</title></head><body style="margin:0"><div style="background:#eaf5e6;padding:24px 10px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.5;color:#16201a">'
        . ($ostre ? '' : '<p style="max-width:528px;margin:0 auto 12px;background:#fff3c4;border-radius:10px;padding:10px 16px;font-size:14px"><b>Zkušební provoz.</b> V ostrém provozu by šlo: ' . mail_e(implode(', ', $kam)) . '</p>')
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:14px;overflow:hidden">'
        . '<tr><td style="background:#2e7322;padding:18px 24px"><table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="padding-right:14px"><img src="cid:znak" width="56" height="56" alt="" style="display:block"></td><td style="color:#ffffff;font-size:21px;font-weight:bold;line-height:1.25">SK Postřižín<br><span style="font-size:14px;font-weight:normal;color:#dcefd6">Jedna obec, jeden klub</span></td></tr></table></td></tr>'
        . '<tr><td style="padding:26px 24px 28px"><h1 style="margin:0 0 14px;font-size:22px;line-height:1.3;color:#1f5217">' . mail_e($nadpis) . '</h1>' . $obsah . '</td></tr>'
        . '<tr><td style="background:#1f5217;color:#cfe8c8;font-size:13px;padding:14px 24px">' . mail_e($k['hriste']) . '<br><a href="tel:' . preg_replace('/[^+\d]/', '', $k['telefon']) . '" style="' . $a . '">' . mail_e($k['telefon']) . '</a> · <a href="mailto:' . mail_e($k['email']) . '" style="' . $a . '">' . mail_e($k['email']) . '</a></td></tr></table></div></body></html>';
}
function mail_ramecek(string $nadpis, string $obsah): string { return '<div style="margin-top:20px;background:#eaf5e6;border-left:4px solid #2e7322;border-radius:0 10px 10px 0;padding:14px 18px"><b style="color:#1f5217">' . mail_e($nadpis) . '</b>' . $obsah . '</div>'; }
function mail_telo(array $m): string {
    $a = 'a' . bin2hex(random_bytes(12)); $b = 'b' . bin2hex(random_bytes(12)); $c = fn($t) => chunk_split(base64_encode($t), 76, "\r\n");
    $cast = fn($typ, $t, $dalsi = '') => "Content-Type: $typ\r\nContent-Transfer-Encoding: base64\r\n$dalsi\r\n" . $c($t);
    return "Content-Type: multipart/related; boundary=\"$a\"\r\n\r\n--$a\r\nContent-Type: multipart/alternative; boundary=\"$b\"\r\n\r\n--$b\r\n" . $cast('text/plain; charset=UTF-8', $m['text'])
        . "--$b\r\n" . $cast('text/html; charset=UTF-8', $m['html']) . "--$b--\r\n--$a\r\n" . $cast('image/png; name="znak.png"', (string)file_get_contents(KOREN . '/logo-mail.png'), "Content-ID: <znak>\r\nContent-Disposition: inline; filename=\"znak.png\"\r\n")
        . (isset($m['qr']) ? "--$a\r\n" . $cast('image/png; name="qr-platba.png"', $m['qr'], "Content-ID: <qr>\r\nContent-Disposition: inline; filename=\"qr-platba.png\"\r\n") : '') . "--$a--\r\n";
}
/* text z administrace bez znacek pro web */
function mail_radky(string $t): array {
    $c = obsah()['sekce']['prispevky']['castka'] ?? '';
    return array_values(array_filter(array_map(fn($r) => trim(str_replace('{částka}', $c, preg_replace(['/\*\*(.+?)\*\*/u', '/\[([^\]]+)\]\([^)]*\)/u'], '$1', $r))), explode("\n", $t))));
}

function smtp_posli(array $c, array $maily): void {
    $zk = getenv('SMTP_ZKOUSKA'); /* jen pro zkousky na vlastnim pocitaci */
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $c['host'], 'SNI_enabled' => true]]);
    $h = @stream_socket_client($zk ? "tcp://$zk" : ($c['port'] === 465 ? 'tls' : 'tcp') . "://{$c['host']}:{$c['port']}", $x, $y, 10, STREAM_CLIENT_CONNECT, $ctx);
    if (!$h) throw new Chyba('Poštovní server neodpovídá.');
    stream_set_timeout($h, 12);
    $cti = function () use ($h): array { $t = ''; do { $l = fgets($h, 1000); if ($l === false) throw new Chyba('Poštovní server přerušil spojení.'); $t .= $l; } while (($l[3] ?? ' ') === '-' && strlen($t) < 20000); return [(int)substr($l, 0, 3), $t]; };
    $rekni = function (string $p, array $ok, string $chyba) use ($h, $cti): string { if ($p !== '') fwrite($h, $p . "\r\n"); [$k, $t] = $cti(); if (!in_array($k, $ok, true)) throw new Chyba("$chyba (kód $k)"); return $t; };
    try {
        $rekni('', [220], 'Poštovní server nás nepřijal.'); $rekni('EHLO skpostrizin.cz', [250], 'Poštovní server nás nepřijal.');
        if (!$zk && $c['port'] !== 465) {
            $rekni('STARTTLS', [220], 'Server neumí zabezpečené spojení.');
            if (@stream_socket_enable_crypto($h, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) throw new Chyba('Zabezpečené spojení se nepovedlo.');
            $rekni('EHLO skpostrizin.cz', [250], 'Poštovní server nás nepřijal.');
        }
        $spatne = 'Poštovní server nepřijal e-mail nebo heslo.';
        $rekni('AUTH LOGIN', [334], $spatne); $rekni(base64_encode($c['jmeno']), [334], $spatne); $rekni(base64_encode($c['heslo']), [235], $spatne);
        foreach ($maily as $m) {
            $rekni("MAIL FROM:<{$c['jmeno']}>", [250], 'Server odmítl odesílatele.');
            foreach ($m['komu'] as $k) { if (!je_email($k)) throw new Chyba('Neplatná adresa příjemce.'); $rekni("RCPT TO:<$k>", [250, 251], 'Server odmítl příjemce.'); }
            $rekni('DATA', [354], 'Server odmítl zprávu.');
            $hl = fn($t) => mb_encode_mimeheader(preg_replace('/\p{C}+/u', ' ', $t), 'UTF-8', 'B', "\r\n");
            $r = ['Date: ' . date('r'), 'From: ' . $hl('SK Postřižín') . " <{$c['jmeno']}>", 'To: ' . implode(', ', $m['komu']), 'Subject: ' . $hl($m['predmet']), 'Message-ID: <' . bin2hex(random_bytes(12)) . '@skpostrizin.cz>', 'MIME-Version: 1.0', 'Auto-Submitted: auto-generated'];
            if (($m['odpoved'] ?? '') !== '' && je_email($m['odpoved'])) $r[] = 'Reply-To: ' . $m['odpoved'];
            $rekni(implode("\r\n", $r) . "\r\n" . mail_telo($m) . '.', [250], 'Server zprávu nepřijal.');
        }
        fwrite($h, "QUIT\r\n");
    } finally { fclose($h); }
}

/* Pozvanka a obnova hesla: jedina vyjimka ze zkusebniho provozu, jde primo majiteli uctu (Lukas 25. 12. 2026). */
function posta_ucet(array $u, string $login, string $odkaz, bool $novy): void {
    $nad = $novy ? 'Přístup do správy webu' : 'Nové heslo'; $k = obsah()['sekce']['kontakt'];
    $uvod = $novy ? 'máte přístup do správy webu SK Postřižín. Zbývá si nastavit heslo.' : 'někdo požádal o nové heslo do správy webu SK Postřižín. Nastavíte si ho tady.';
    $plati = $novy ? 'Odkaz platí tři dny a jen jednou. Nikomu ho nepřeposílejte.' : 'Odkaz platí dvě hodiny a jen jednou. Pokud jste o heslo nežádali, nic nedělejte. Staré heslo platí dál.';
    $jm = 'Přihlašovací jméno: '; $je = 'Přihlásit se můžete i tímto e-mailem.';
    smtp_posli(posta(), [['komu' => [$u['email']], 'predmet' => $nad . ', SK Postřižín', 'odpoved' => $k['email'],
        'text' => "Dobrý den,\n\n$uvod\n\n$odkaz\n\n$jm$login\n$je\n\n$plati\n\nSportovní zdar,\nSK Postřižín",
        'html' => mail_obal($nad, '<p style="margin:0 0 12px">Dobrý den,</p><p style="margin:0">' . $uvod . '</p><p style="margin:22px 0"><a href="' . mail_e($odkaz) . '" style="display:inline-block;background:#2e7322;color:#ffffff;text-decoration:none;font-weight:bold;border-radius:10px;padding:13px 24px">Nastavit heslo</a></p>'
            . mail_ramecek($jm . $login, '<p style="margin:4px 0 0">' . $je . '</p>') . '<p style="margin:20px 0 0;font-size:14px;color:#536158">' . $plati . '</p><p style="margin:16px 0 0">Sportovní zdar,<br>SK Postřižín</p>', true, [])]]);
}

/* --- prijem formulare --- */
function text_pole(array $d, string $k, int $max, bool $radky = false): string {
    $t = is_string($d[$k] ?? null) ? $d[$k] : ''; if (!mb_check_encoding($t, 'UTF-8')) throw new Chyba('Zprávu se nepovedlo přečíst.');
    $t = trim(preg_replace($radky ? '/[^\P{C}\n]/u' : '/\p{C}+/u', $radky ? '' : ' ', str_replace("\r", '', $t)) ?? '');
    if (mb_strlen($t) > $max) throw new Chyba($radky ? 'Zpráva je příliš dlouhá.' : 'Některý údaj je příliš dlouhý.'); return $t;
}
function zprava_over(array $d): array {
    $s = fn(string $k, int $max, bool $radky = false): string => text_pole($d, $k, $max, $radky);
    $z = ['typ' => $s('typ', 20), 'tym' => $s('tym', 20), 'jmeno' => $s('jmeno', 80), 'telefon' => $s('telefon', 25), 'email' => $s('email', 120), 'text' => $s('text', 3000, true)];
    if ($z['jmeno'] === '') throw new Chyba('Vyplňte prosím své jméno.');
    if ($z['telefon'] === '' && $z['email'] === '') throw new Chyba('Vyplňte prosím telefon nebo e-mail.');
    if ($z['telefon'] !== '' && !preg_match('~^\+?[\d ()/.-]{6,24}$~D', $z['telefon'])) throw new Chyba('Zkontrolujte prosím telefon.');
    if ($z['email'] !== '' && !je_email($z['email'])) throw new Chyba('Zkontrolujte prosím e-mail.');
    $tymy = array_column(obsah()['sekce']['tymy'], 'nazev', 'id') + ['nohejbal' => 'Nohejbal'];
    if ($z['typ'] === 'prihlaska' && isset(TYMY_PRIHLASKY[$z['tym']])) { $z['cesta'] = in_array($z['tym'], ['mini', 'mladsi', 'muzi'], true) ? 'prihlaska-' . $z['tym'] : 'prihlaska'; $z['nazev'] = 'Přihláška: ' . TYMY_PRIHLASKY[$z['tym']]; }
    elseif ($z['typ'] === 'trener' && isset(CESTY['trener-' . $z['tym']], $tymy[$z['tym']])) { $z['cesta'] = 'trener-' . $z['tym']; $z['nazev'] = $z['tym'] === 'nohejbal' ? 'Zpráva pro nohejbal' : 'Zpráva trenérovi: ' . $tymy[$z['tym']]; }
    elseif (in_array($z['typ'], ['klub', 'kemp', 'partner'], true)) { $z['cesta'] = $z['typ'] === 'partner' ? 'partner' : 'klub'; $z['nazev'] = ['klub' => 'Zpráva klubu', 'kemp' => 'Zájem o kemp', 'partner' => 'Zájem o partnerství'][$z['typ']]; }
    else throw new Chyba('Formulář se nepovedlo přečíst. Obnovte stránku.');
    if ($z['typ'] !== 'prihlaska' && $z['text'] === '') throw new Chyba('Napište prosím zprávu.');
    return $z;
}
function zprava_soubor(string $id): string { if (!preg_match('/^\d{8}-\d{6}-[a-f0-9]{8}$/D', $id)) throw new Chyba('Neplatná zpráva.'); return "zpravy/$id.json"; }
function zprava_prijmi(array $z): void {
    $id = date('Ymd-His') . '-' . bin2hex(random_bytes(4));
    zapis(zprava_soubor($id), $z + ['id' => $id, 'cas' => time(), 'ostry' => posta()['ostry'] === true, 'stav' => 'ceka', 'komu' => [], 'chyba' => '']);
    zpravy_uklid(); zprava_odesli($id, true);
}
/* zkusebni zprava zustane zkusebni, i kdyz se posila znovu po zapnuti ostreho provozu */
function zprava_odesli(string $id, bool $potvrdit): void {
    $f = zprava_soubor($id); $z = cti($f, []); if (!$z) throw new Chyba('Zpráva už neexistuje.');
    $c = posta(); $ostre = $c['ostry'] === true && $z['ostry'] === true; $cil = posta_cil($z['cesta'], $c); $komu = posta_komu($cil, $ostre, $c); $chyba = '';
    $o = obsah()['sekce']; $k = $o['kontakt']; $pr = $ostre ? '' : '[TEST] ';
    $hl = fn(array $kam) => $ostre ? '' : "ZKUŠEBNÍ PROVOZ\nV ostrém provozu by šlo: " . implode(', ', $kam) . "\n\n";
    $kdy = date('j. n. Y H:i', $z['cas']); $odp = $z['email'] !== '' ? 'Stačí odpovědět na tento e-mail, odpověď půjde přímo odesílateli.' : 'Odesílatel nechal jen telefon.';
    $t = $hl($cil) . "{$z['nazev']}\n\nJméno: {$z['jmeno']}\n" . ($z['telefon'] !== '' ? "Telefon: {$z['telefon']}\n" : '') . ($z['email'] !== '' ? "E-mail: {$z['email']}\n" : '') . ($z['text'] !== '' ? "\n{$z['text']}\n" : '') . "\nPřišlo z webu $kdy. $odp";
    $od = 'color:#2e7322;font-weight:bold'; $rad = fn($n, $h) => '<tr><td style="padding:9px 14px 9px 0;border-bottom:1px solid #d9e6d6;color:#536158;width:84px">' . $n . '</td><td style="padding:9px 0;border-bottom:1px solid #d9e6d6">' . $h . '</td></tr>';
    $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rad('Jméno', '<b>' . mail_e($z['jmeno']) . '</b>')
        . ($z['telefon'] !== '' ? $rad('Telefon', '<a href="tel:' . preg_replace('/[^+\d]/', '', $z['telefon']) . '" style="' . $od . '">' . mail_e($z['telefon']) . '</a>') : '') . ($z['email'] !== '' ? $rad('E-mail', '<a href="mailto:' . mail_e($z['email']) . '" style="' . $od . '">' . mail_e($z['email']) . '</a>') : '') . '</table>'
        . ($z['text'] !== '' ? mail_ramecek('Zpráva', '<p style="margin:6px 0 0">' . mail_e($z['text']) . '</p>') : '') . '<p style="margin:20px 0 0;font-size:14px;color:#536158">Přišlo z webu ' . $kdy . '. ' . $odp . '</p>';
    $m = [['komu' => $komu, 'predmet' => $pr . $z['nazev'], 'text' => $t, 'html' => mail_obal($z['nazev'], $h, $ostre, $cil), 'odpoved' => $z['email']]];
    if ($potvrdit && $z['email'] !== '') try {
        brzda('potvrzeni|' . strtolower($z['email']), 2, true); brzda('potvrzeni', 100, true, true);
        /* jmeno ani text od odesilatele tu nejsou, aby pres nas nikdo neposilal cizim lidem vlastni vzkazy */
        $p = $z['typ'] === 'prihlaska'; $nad = $p ? 'Přihláška dorazila' : 'Zpráva dorazila'; $uvod = $p ? 'děkujeme, vaše přihláška k nám dorazila. Brzy se vám ozveme.' : 'děkujeme, vaše zpráva k nám dorazila. Brzy se vám ozveme.';
        $dal = $p && !in_array($z['tym'], ['muzi', 'jiny', 'nevim'], true) ? mail_radky($o['texty']['dal']) : []; $volej = "Kdyby to spěchalo, zavolejte na {$k['telefon']}.";
        $m[] = ['komu' => posta_komu([$z['email']], $ostre, $c), 'predmet' => $pr . $nad . ', SK Postřižín', 'odpoved' => $ostre ? $k['email'] : $c['test'],
            'text' => $hl([$z['email']]) . "Dobrý den,\n\n$uvod\n\n" . ($dal ? "Co bude dál:\n- " . implode("\n- ", $dal) . "\n\n" : '') . "$volej\n\nSportovní zdar,\nSK Postřižín",
            'html' => mail_obal($nad, '<p style="margin:0 0 12px">Dobrý den,</p><p style="margin:0">' . $uvod . '</p>' . ($dal ? mail_ramecek('Co bude dál', '<ul style="margin:8px 0 0;padding-left:20px">' . implode('', array_map(fn($r) => '<li style="margin:4px 0">' . mail_e($r) . '</li>', $dal)) . '</ul>') : '') . '<p style="margin:20px 0 0">' . mail_e($volej) . '</p><p style="margin:16px 0 0">Sportovní zdar,<br>SK Postřižín</p>', $ostre, [$z['email']])];
    } catch (Chyba) { /* stejne adrese neposilame potvrzeni porad dokola */ }
    try { smtp_posli($c, [$m[0]]); } catch (Chyba $e) { $chyba = $e->getMessage(); }
    if ($chyba === '' && isset($m[1])) try { smtp_posli($c, [$m[1]]); } catch (Chyba $e) { error_log('potvrzeni: ' . $e->getMessage()); }
    zamek(function () use ($f, $chyba, $komu) { $z = cti($f, []); if ($z) zapis($f, ['stav' => $chyba === '' ? 'odeslano' : 'chyba', 'chyba' => $chyba, 'komu' => $chyba === '' ? $komu : []] + $z); });
}
function zpravy_vse(): array { $o = []; foreach (glob(data_slozka() . '/zpravy/*.json') ?: [] as $x) try { if ($z = cti('zpravy/' . basename($x), [])) $o[] = $z; } catch (Chyba $e) { error_log('zpravy: ' . $e->getMessage()); } usort($o, fn($a, $b) => strcmp($b['id'], $a['id'])); return $o; }
/* kazda zprava se 6 mesicu po prijeti smaze, jak slibujeme na strance o osobnich udajich */
function zpravy_uklid(): void { foreach (zpravy_vse() as $z) if ($z['cas'] < strtotime('-6 months')) @unlink(data_slozka() . '/' . zprava_soubor($z['id'])); }
/* vola pocitadlo navstev: uklid starych zprav a novy pokus o e-mail, ktery neodesel (nejvys jednou za hodinu, tri dny) */
function posta_udrzba(): void {
    try { zpravy_uklid(); } catch (Throwable $e) { error_log('zpravy, uklid: ' . $e->getMessage()); }
    try {
        $c = posta(); if (!posta_je($c) || $c['ostry'] !== true) return;
        $id = zamek(function () {
            foreach (array_reverse(zpravy_vse()) as $z) {
                if ($z['stav'] === 'odeslano' || $z['ostry'] !== true || time() - $z['cas'] > 3 * 86400 || time() - max($z['cas'], $z['pokus'] ?? 0) < 3600) continue;
                zapis(zprava_soubor($z['id']), ['pokus' => time()] + $z); return $z['id'];
            }
            return null;
        });
        if ($id !== null) { @set_time_limit(90); zprava_odesli($id, true); }
    } catch (Throwable $e) { error_log('zpravy, novy pokus: ' . $e->getMessage()); }
}
/* cislo v menu: jen zpravy, u kterych e-mail neodesel */
function zpravy_nove(): int { return count(array_filter(zpravy_vse(), fn($z) => $z['stav'] !== 'odeslano')); }
function zpravy_ven(): array {
    zpravy_uklid(); $v = zpravy_vse();
    return ['nove' => zpravy_nove(), 'rezim' => posta_rezim(), 'zpravy' => array_map(fn($z) => ['id' => $z['id'], 'nazev' => $z['nazev'], 'cas' => date('j. n. Y H:i', $z['cas']), 'jmeno' => $z['jmeno'], 'telefon' => $z['telefon'], 'email' => $z['email'], 'text' => $z['text'], 'stav' => $z['stav'], 'chyba' => $z['chyba'], 'komu' => $z['komu'], 'test' => !$z['ostry']], array_slice($v, 0, 300))];
}

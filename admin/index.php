<?php
require __DIR__ . '/kniznica.php';
header('X-Robots-Tag: noindex, nofollow'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; img-src 'self' https://www.skpostrizin.cz blob: data:; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$host = $_SERVER['HTTP_HOST'] ?? '';
$doma = (bool)preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/D', $host);
if (!$doma && (($_SERVER['HTTPS'] ?? 'off') === 'off' || $_SERVER['HTTPS'] === '')) {
    if (!preg_match('/^[a-z0-9.-]+$/Di', $host)) { http_response_code(400); exit; }
    header("Location: https://$host/admin/"); exit;
}
try { sezeni(); } catch (Throwable $e) { http_response_code(500); exit('Administrace teď není dostupná. ' . ($e instanceof Chyba ? htmlspecialchars($e->getMessage()) : '')); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if (!hash_equals($_SESSION['csrf'], (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) { http_response_code(403); throw new Chyba('Přihlášení vypršelo. Obnovte stránku.'); }
        $akce = (string)($_GET['akce'] ?? ''); $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $d = $akce === 'foto' ? [] : json_decode((string)file_get_contents('php://input'), true, 20);
        if (!is_array($d)) throw new Chyba('Neplatný požadavek.');
        $s = fn(string $k): string => is_string($d[$k] ?? null) ? $d[$k] : '';
        $ja = ja();
        $verejne = ['prihlasit', 'prvni', 'pozvanka', 'zapomenute']; $potom = null;
        /* odkaz do e-mailu se nesmi skladat z cizi adresy */
        $odkaz = function (string $t) use ($doma, $host): string { if (!$doma && !preg_match('/^((www|dev)\.)?skpostrizin\.cz$/Di', $host)) throw new Chyba('Otevřete správu webu na adrese klubu.'); return ($doma ? 'http' : 'https') . "://$host/admin/#pozvanka=$t"; };
        if (!$ja && !in_array($akce, $verejne, true)) { http_response_code(401); throw new Chyba('Přihlaste se prosím znovu.'); }
        if ($ja) byl_tu($ja['login']);
        if (in_array($akce, ['ucty', 'pozvat', 'smazatucet', 'role', 'facrklic', 'posta', 'postauloz', 'postatest', 'objzalohy', 'objzaloha', 'objobnov'], true) && !$ja['spravce']) { http_response_code(403); throw new Chyba('Tohle může jen správce.'); }
        /* vse, co neni vyjmenovane, patri k uprave webu */
        $zpr = in_array($akce, ['zpravy', 'zpravasmaz', 'zpravaznovu'], true);
        if ($zpr && !$ja['zpravy']) { http_response_code(403); throw new Chyba('Ke zprávám nemáte přístup.'); }
        $esh = in_array($akce, ['objednavky', 'objzmen', 'objsmaz', 'objnova', 'objceny', 'objhrom', 'objexcel', 'objplatby', 'objzalohy', 'objzaloha', 'objobnov'], true);
        if ($esh && !$ja['eshop']) { http_response_code(403); throw new Chyba('K objednávkám nemáte přístup.'); }
        if (!$zpr && !$esh && !in_array($akce, [...$verejne, 'odhlasit', 'heslo', 'mujemail', 'ucty', 'pozvat', 'smazatucet', 'role', 'posta', 'postauloz', 'postatest'], true) && !$ja['web']) { http_response_code(403); throw new Chyba('K úpravám webu nemáte přístup.'); }
        /* na klubovy e-mail chodi zpravy a na ucet platby, proto je smi zmenit jen spravce */
        $jenSpravce = function (string $sekce, $data) use ($ja): void {
            if ($sekce !== 'kontakt' || $ja['spravce']) return; $n = zkontroluj('kontakt', $data); $t = obsah()['sekce']['kontakt'];
            if ($n['email'] !== $t['email'] || $n['ucet'] !== $t['ucet']) { http_response_code(403); throw new Chyba('E-mail klubu a číslo účtu může změnit jen správce.'); }
        };
        $out = [];
        switch ($akce) {
            case 'prihlasit':
                $l = najdi_ucet($s('login')) ?? strtolower(trim($s('login'))); brzda("u|$l|$ip", 5, false); brzda("ip|$ip", 20, false);
                $u = ucty()[$l] ?? null; $h = $u['hash'] ?? ''; 
                $ok = password_verify($s('heslo'), $h ?: '$2y$10$cUKfMiKIHvW59ZGutqs97uu9sZ6TkPFDDWd.xAqgXlXIn79QjOeqq');
                if (!$ok || !$h || !empty($u['vypnuty'])) { brzda("u|$l|$ip", 5, true); brzda("ip|$ip", 20, true); throw new Chyba('Jméno nebo heslo nesedí.'); }
                prihlas($l, $u); break;
            case 'prvni':
                if (ucty()) throw new Chyba('První účet už existuje.');
                brzda("prvni|$ip", 10, false);
                if (!hash_equals(prvni_kod(), strtoupper(trim($s('kod'))))) { brzda("prvni|$ip", 10, true); throw new Chyba('Kód nesedí.'); }
                $l = kontrola_loginu($s('login')); $u = ['jmeno' => kontrola_mena($s('jmeno')), 'hash' => kontrola_hesla($s('heslo')), 'spravce' => true, 'rada' => 1];
                zamek(function () use ($l, $u) { if (ucty()) throw new Chyba('První účet už existuje.'); zapis('ucty.json', [$l => $u]); @unlink(data_slozka() . '/prvni-kod.txt'); });
                prihlas($l, $u); break;
            case 'pozvanka':
                brzda("poz|$ip", 10, false); $hash = kontrola_hesla($s('heslo')); $t = hash('sha256', $s('token'));
                [$l, $u] = zamek(function () use ($t, $hash) {
                    $a = ucty();
                    foreach ($a as $l => $u) foreach (['pozvanka', 'obnova'] as $k) if (!empty($u[$k]) && hash_equals($u[$k], $t) && $u[$k . 'Do'] > time() && empty($u['vypnuty'])) {
                        unset($u['pozvanka'], $u['pozvankaDo'], $u['obnova'], $u['obnovaDo']); $u['hash'] = $hash; $u['rada'] = ($u['rada'] ?? 0) + 1; $a[$l] = $u; zapis('ucty.json', $a); return [(string)$l, $u];
                    }
                    return [null, null];
                });
                if ($l === null) { brzda("poz|$ip", 10, true); throw new Chyba('Odkaz už neplatí. Požádejte správce o nový.'); }
                prihlas($l, $u); break;
            case 'zapomenute':
                /* odpoved je vzdy stejna a prijde driv, nez se neco hleda: nikdo tak nezjisti, kdo ma ucet */
                brzda("zap|$ip", 5, true); if (!posta_je(posta())) throw new Chyba('Obnova e-mailem zatím není zapnutá. Požádejte správce o odkaz.');
                $odkaz(''); $kdo = $s('login');
                $potom = function () use ($kdo, $odkaz) {
                    $l = najdi_ucet($kdo); if ($l === null) return; $u = ucty()[$l]; if (!empty($u['vypnuty']) || empty($u['email'])) return;
                    brzda("zapu|$l", 3, true); $t = bin2hex(random_bytes(24));
                    zamek(function () use ($l, $t) { $a = ucty(); $a[$l]['obnova'] = hash('sha256', $t); $a[$l]['obnovaDo'] = time() + 7200; zapis('ucty.json', $a); });
                    posta_ucet($u, $l, $odkaz($t), false);
                }; break;
            case 'mujemail':
                brzda('zmena|' . $ja['login'], 5, false);
                if (!password_verify($s('heslo'), ucty()[$ja['login']]['hash'])) { brzda('zmena|' . $ja['login'], 5, true); throw new Chyba('Současné heslo nesedí.'); }
                zamek(function () use ($ja, $s) { $a = ucty(); $e = kontrola_mailu_uctu($s('email'), $ja['login'], $a); if ($e === '') throw new Chyba('Vyplňte e-mail.'); $a[$ja['login']]['email'] = $e; unset($a[$ja['login']]['obnova'], $a[$ja['login']]['obnovaDo'], $a[$ja['login']]['pozvanka'], $a[$ja['login']]['pozvankaDo']); zapis('ucty.json', $a); }); break;
            case 'odhlasit': $_SESSION = []; session_destroy(); break;
            case 'data':
                $f = []; foreach (glob(data_slozka() . '/foto/*') as $x) $f[filemtime($x) . basename($x)] = 'foto.php?f=' . basename($x); krsort($f);
                $k = array_map('basename', glob(KOREN . '/kresba-*.svg'));
                $out = obsah() + ['schema' => schema(), 'kresby' => $k, 'fotky' => array_slice(array_values($f), 0, 60)]; break;
            case 'ulozit':
                $jenSpravce($s('sekce'), $d['data'] ?? null);
                $out['verze'] = uloz($s('sekce'), $d['data'] ?? null, is_int($d['verze'] ?? null) ? $d['verze'] : -1, $ja['jmeno'], trim(preg_replace('/\p{C}/u', '', $s('co')) ?? ''));
                if (in_array($s('sekce'), ['aktuality', 'clanky'], true)) $out['sekce'] = array_intersect_key(obsah()['sekce'], ['aktuality' => 1, 'clanky' => 1]);
                $potom = 'stranky_obnov'; break;
            case 'historie':
                $h = glob(data_slozka() . '/historie/*.json'); rsort($h); $sch = schema();
                foreach (array_slice($h, 0, 60) as $x) { $z = cti('historie/' . basename($x), []); $out['zmeny'][] = ['id' => basename($x, '.json'), 'cas' => date('j. n. Y H:i', strtotime($z['cas'])), 'kdo' => $z['kdo'], 'sekce' => $sch[$z['sekce']]['nazev'] ?? $z['sekce'], 'co' => $z['co']]; } break;
            case 'vratit':
                if (!preg_match('/^\d{8}-\d{6}-\d{6}$/D', $s('id'))) throw new Chyba('Neplatná verze.');
                $z = cti('historie/' . $s('id') . '.json', []); if (!$z) throw new Chyba('Tato verze už není uložená.');
                $jenSpravce($z['sekce'], $z['pred']);
                $out['verze'] = uloz($z['sekce'], $z['pred'], is_int($d['verze'] ?? null) ? $d['verze'] : -1, $ja['jmeno'], 'Vrácení změny z ' . date('j. n. H:i', strtotime($z['cas']))); $potom = 'stranky_obnov'; break;
            case 'nahled':
                $k = $s('sekce'); $x = zkontroluj($k, $d['data'] ?? null); $u = cti('obsah.json', ['sekce' => []])['sekce'];
                $u = uvod_srovnej(['_pred' => $u[$k] ?? vychozi()[$k]] + $u, $k, $x); unset($u['_pred']);
                $_SESSION['nahled'] = ['sekce' => $k, 'data' => $u[$k]] + (in_array($k, ['aktuality', 'clanky'], true) ? ['dalsi' => array_intersect_key($u, ['aktuality' => 1, 'clanky' => 1])] : []); break;
            case 'zaloha':
                $out['zaloha'] = ['cas' => date('c'), 'sekce' => obsah()['sekce']]; break;
            case 'smazatfoto':
                if (!preg_match('/^foto\.php\?f=([a-f0-9]{24}\.(?:jpg|png))$/D', $s('foto'), $m)) throw new Chyba('Neplatná fotka.');
                zamek(function () use ($m) { if (fotka_pouzita($m[1])) throw new Chyba('Tato fotka je teď na webu. Nejdřív u zprávy vyberte jiný obrázek.'); @unlink(data_slozka() . '/foto/' . $m[1]); }); break;
            case 'zpravy': $out += zpravy_ven(); break;
            case 'zpravasmaz': $f = zprava_soubor($s('id')); zamek(fn() => @unlink(data_slozka() . '/' . $f)); $out += zpravy_ven(); break;
            case 'zpravaznovu': session_write_close(); zprava_odesli($s('id'), false); $out += zpravy_ven(); break;
            case 'statistiky': $out += st_ven($d['dni'] ?? 30); break;
            case 'objednavky': $out += es_ven(); break;
            case 'objzmen': es_zmen($d, $ja['jmeno']); $out += es_ven(); break;
            case 'objsmaz': es_smaz($d['id'] ?? null); $out += es_ven(); break;
            case 'objnova': es_prijmi(es_over($d, true, true), posta_rezim() === 'ostry', $ja['jmeno']); $out += es_ven(); break;
            case 'objceny': $out['zmeneno'] = es_ceny($d, $ja['jmeno']); $out += es_ven(); break;
            case 'objhrom': $out['plan'] = es_hromadne($d, $ja['jmeno'], es_web()); if (($d['nanecisto'] ?? true) !== true) $out += es_ven(); break;
            case 'objplatby': session_write_close(); $out['nalezeno'] = fio_zkontroluj(($d['sama'] ?? false) !== true); $out += es_ven(); break;
            case 'objzalohy': $out['zalohy'] = zal_seznam(); break;
            case 'objzaloha': $out['soubor'] = base64_encode(zal_stahni()); break;
            case 'objobnov': $out['obnoveno'] = zal_obnov($d['zaloha'] ?? null, $ja['jmeno']); $out['zalohy'] = zal_seznam(); $out += es_ven(); break;
            case 'objexcel': $out['soubor'] = base64_encode(es_excel(is_string($d['kolo'] ?? null) ? $d['kolo'] : '')); break;
            case 'posta': $out['posta'] = posta_nastaveni(); break;
            case 'postauloz': posta_uloz($d); $out['posta'] = posta_nastaveni(); break;
            case 'postatest':
                $c = posta(); if (!posta_je($c)) throw new Chyba('Nejdřív uložte nastavení pošty.'); brzda('postatest', 5, true); session_write_close();
                smtp_posli($c, [['komu' => [$c['test']], 'predmet' => '[TEST] Pošta z webu SK Postřižín funguje', 'text' => "Tento e-mail poslala správa webu na zkoušku.\n\nFormuláře na webu můžou odesílat zprávy.", 'html' => mail_obal('Pošta funguje', '<p style="margin:0">Tento e-mail poslala správa webu na zkoušku. Formuláře na webu můžou odesílat zprávy.</p>', true, [])]]); break;
            case 'facr': $out['facr'] = facr_stav(); break;
            case 'facrklic': facr_uloz_klic($s('klic')); session_write_close(); facr_stahni(true); $out['facr'] = facr_stav(); break;
            case 'facrobnov': session_write_close(); facr_stahni(true); $out['facr'] = facr_stav(); break;
            case 'heslo':
                brzda('zmena|' . $ja['login'], 5, false);
                if (!password_verify($s('stare'), ucty()[$ja['login']]['hash'])) { brzda('zmena|' . $ja['login'], 5, true); throw new Chyba('Současné heslo nesedí.'); }
                $hash = kontrola_hesla($s('nove'));
                $u = zamek(function () use ($ja, $hash) { $a = ucty(); $a[$ja['login']]['hash'] = $hash; $a[$ja['login']]['rada']++; unset($a[$ja['login']]['obnova'], $a[$ja['login']]['obnovaDo'], $a[$ja['login']]['pozvanka'], $a[$ja['login']]['pozvankaDo']); zapis('ucty.json', $a); return $a[$ja['login']]; });
                prihlas($ja['login'], $u); $out['csrf'] = $_SESSION['csrf']; break;
            case 'ucty':
                $out['role'] = ROLE;
                foreach (ucty() as $l => $u) $out['ucty'][] = ['login' => (string)$l, 'jmeno' => $u['jmeno'], 'email' => $u['email'] ?? '', 'spravce' => !empty($u['spravce']), 'role' => role_uctu($u), 'stav' => !empty($u['vypnuty']) ? 'Vypnutý' : (empty($u['hash']) ? (($u['pozvankaDo'] ?? 0) > time() ? 'Pozvánka čeká, platí do ' . date('j. n. H:i', $u['pozvankaDo']) : 'Pozvánka vypršela, pošlete nový odkaz') : 'Přijato, ' . (empty($u['posledni']) ? 'heslo má nastavené' : 'naposledy ve správě ' . date('j. n. Y H:i', $u['posledni']))), 'prijato' => !empty($u['hash']) && empty($u['vypnuty'])]; break;
            case 'pozvat':
                $l = kontrola_loginu($s('login')); $t = bin2hex(random_bytes(24)); $novy = ($d['novy'] ?? false) === true; $jm = $novy ? kontrola_mena($s('jmeno')) : ''; $spr = ($d['spravce'] ?? false) === true; $role = $novy ? kontrola_roli($d['role'] ?? null, $spr) : [];
                $url = $odkaz($t); $u = zamek(function () use ($l, $t, $novy, $jm, $spr, $role, $s) {
                    $a = ucty(); if ($novy && isset($a[$l])) throw new Chyba('Toto přihlašovací jméno už někdo má.'); if (!$novy && !isset($a[$l])) throw new Chyba('Účet neexistuje.');
                    if ($novy) $a[$l] = ['jmeno' => $jm, 'hash' => '', 'spravce' => $spr, 'role' => $role, 'rada' => time(), /* stare prihlaseni smazaneho uctu stejneho jmena nesmi ozit */ 'email' => kontrola_mailu_uctu($s('email'), $l, $a)];
                    unset($a[$l]['vypnuty']); $a[$l]['pozvanka'] = hash('sha256', $t); $a[$l]['pozvankaDo'] = time() + 3 * 86400; zapis('ucty.json', $a); return $a[$l];
                });
                $out += ['odkaz' => $url, 'poslano' => '', 'chybaMailu' => '']; session_write_close();
                if (($u['email'] ?? '') !== '' && posta_je(posta())) try { posta_ucet($u, $l, $url, $u['hash'] === ''); $out['poslano'] = $u['email']; } catch (Chyba $e) { $out['chybaMailu'] = $e->getMessage(); } break;
            case 'role':
                $l = $s('login'); if ($l === $ja['login']) throw new Chyba('Vlastní přístup si změnit nemůžete. Požádejte druhého správce.');
                $spr = ($d['spravce'] ?? false) === true; $role = kontrola_roli($d['role'] ?? null, $spr);
                zamek(function () use ($l, $spr, $role, $s) { $a = ucty(); if (!isset($a[$l])) throw new Chyba('Účet neexistuje.'); $e = kontrola_mailu_uctu($s('email'), $l, $a); if ($e !== ($a[$l]['email'] ?? '')) unset($a[$l]['obnova'], $a[$l]['obnovaDo'], $a[$l]['pozvanka'], $a[$l]['pozvankaDo']); $a[$l]['email'] = $e; $a[$l]['spravce'] = $spr; $a[$l]['role'] = $role; zapis('ucty.json', $a); }); break;
            case 'smazatucet': /* v historii zmen zustane jmeno, ucet zmizi uplne */
                $l = $s('login'); if ($l === $ja['login']) throw new Chyba('Vlastní účet si smazat nemůžete.');
                zamek(function () use ($l) { $a = ucty(); if (!isset($a[$l])) throw new Chyba('Účet neexistuje.'); unset($a[$l]); zapis('ucty.json', $a); }); break;
            case 'foto':
                $f = $_FILES['foto'] ?? null;
                if (!$f || !is_string($f['tmp_name']) || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 8e6 || !is_uploaded_file($f['tmp_name'])) throw new Chyba('Fotku se nepovedlo nahrát. Zkuste menší.');
                if (!extension_loaded('gd')) throw new Chyba('Server zatím neumí zpracovat fotky.');
                $i = @getimagesize($f['tmp_name']);
                if (!$i || !in_array($i[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) || $i[0] > 3000 || $i[1] > 3000) throw new Chyba('Nahrajte prosím fotku JPG nebo PNG.');
                $png = $i[2] === IMAGETYPE_PNG; $im = $png ? @imagecreatefrompng($f['tmp_name']) : @imagecreatefromjpeg($f['tmp_name']);
                if (!$im) throw new Chyba('Fotku se nepovedlo přečíst.');
                if (count(glob(data_slozka() . '/foto/*')) >= 1000) throw new Chyba('Úložiště fotek je plné.');
                /* prekresleni zahodi polohu a dalsi skryte udaje z fotky */
                $n = bin2hex(random_bytes(12)) . ($png ? '.png' : '.jpg'); $c = data_slozka() . "/foto/$n";
                if ($png) { imagealphablending($im, false); imagesavealpha($im, true); }
                if (!($png ? imagepng($im, $c, 8) : imagejpeg($im, $c, 84))) throw new Chyba('Fotku se nepovedlo uložit.');
                $out['foto'] = "foto.php?f=$n"; break;
            default: throw new Chyba('Neznámá akce.');
        }
        echo json_encode(['ok' => true] + $out, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        if (http_response_code() === 200) http_response_code($e instanceof Chyba ? 400 : 500);
        if (!$e instanceof Chyba) error_log('admin: ' . $e->getMessage());
        echo json_encode(['ok' => false, 'chyba' => $e instanceof Chyba ? $e->getMessage() : 'Něco se nepovedlo. Nic se nezměnilo, zkuste to znovu.'], JSON_UNESCAPED_UNICODE);
    }
    if (!empty($potom)) {
        session_write_close(); ignore_user_abort(true); if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        try { $potom(); } catch (Throwable $e) { error_log('obnova hesla: ' . $e->getMessage()); }
    }
    exit;
}
try { $prvni = !ucty(); if ($prvni) prvni_kod(); $ja = ja(); } catch (Throwable $e) { http_response_code(500); exit('Administrace teď není dostupná.'); }
$j = htmlspecialchars(json_encode(['csrf' => $_SESSION['csrf'], 'prvni' => $prvni, 'ja' => $ja, 'mail' => $ja ? (ucty()[$ja['login']]['email'] ?? '') : '', 'nove' => $ja && $ja['zpravy'] ? zpravy_nove() : 0, 'objNove' => $ja && $ja['eshop'] ? es_nove() : 0], JSON_UNESCAPED_UNICODE), ENT_QUOTES);
$v = filemtime(__DIR__ . '/admin.js') . filemtime(__DIR__ . '/admin.css');
?><!doctype html><html lang="cs"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Správa webu | SK Postřižín</title><link rel="stylesheet" href="admin.css?v=<?= $v ?>"></head><body data-j="<?= $j ?>"><noscript>Pro správu webu zapněte JavaScript.</noscript><div id="app"></div><div id="hlaska" role="status" aria-live="polite"></div><script src="admin.js?v=<?= $v ?>"></script></body></html>

<?php
/* Prijem objednavky z e-shopu a jeji stav pres soukromy odkaz. Vlastni hlavicka zaruci, ze ho nevola cizi stranka. */
require __DIR__ . '/admin/kniznica.php';
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
$ven = function (int $k, array $o) { http_response_code($k); exit(json_encode($o, JSON_UNESCAPED_UNICODE)); };
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_FORMULAR'] ?? '') !== '1') $ven(400, ['ok' => false, 'chyba' => 'Objednávku odešlete ze stránky webu.']);
try {
    $t = (string)file_get_contents('php://input', false, null, 0, 20001); $d = strlen($t) > 20000 ? null : json_decode($t, true, 6);
    if (!is_array($d)) throw new Chyba('Objednávku se nepovedlo přečíst. Obnovte stránku.');
    if (isset($d['klic'])) $ven(200, ['ok' => true, 'objednavka' => es_verejna(is_string($d['klic']) ? $d['klic'] : '')]);
    $rezim = posta_rezim(); if ($rezim === '') throw new Chyba('Objednávky zatím nejsou zapnuté.');
    if (empty(obsah()['sekce']['eshop']['zapnuto'])) throw new Chyba('E-shop teď není otevřený.');
    if (($d['web'] ?? '') !== '') throw new Chyba('Objednávku se nepovedlo odeslat. Zavolejte nám prosím.');
    if (is_string($d['pokus'] ?? null) && ($x = es_znovu($d['pokus']))) $ven(200, ['ok' => true, 'klic' => $x['klic']]);
    $tr = false; if (isset($_COOKIE['skp_admin'])) { sezeni(); $tr = !empty(ja()['trener']); session_write_close(); }
    $o = es_over($d, $tr); brzda('obj|' . ($_SERVER['REMOTE_ADDR'] ?? ''), 8, true); brzda('obj', 100, true);
    ignore_user_abort(true); $n = es_prijmi($o, $rezim === 'ostry'); echo json_encode(['ok' => true, 'klic' => $n['klic']]);
    /* rodic necekej na postovni server */
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    if (!empty($n['nova'])) st_akce('objednavka');
    if (!empty($n['nova'])) try { es_potvrd($n, $o, $rezim === 'ostry', es_web() . "/objednavka.html#{$n['klic']}"); } catch (Throwable $e) { error_log('objednavka: ' . $e->getMessage()); }
    if (!empty($n['nova'])) try { es_upozorni($n, $o, $rezim === 'ostry'); } catch (Throwable $e) { error_log('objednavka: ' . $e->getMessage()); }
} catch (Throwable $e) {
    if (!$e instanceof Chyba) error_log('objednavka: ' . $e->getMessage());
    $ven($e instanceof Chyba ? 400 : 500, ['ok' => false, 'chyba' => $e instanceof Chyba ? $e->getMessage() : 'Objednávku se nepovedlo uložit. Zkuste to prosím znovu, nebo nám zavolejte.']);
}

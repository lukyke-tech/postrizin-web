<?php
/* Prijem formularu z webu. Vlastni hlavicka zaruci, ze ho nevola cizi stranka. */
require __DIR__ . '/admin/kniznica.php';
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
$ven = function (int $k, array $o) { http_response_code($k); exit(json_encode($o, JSON_UNESCAPED_UNICODE)); };
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_FORMULAR'] ?? '') !== '1') $ven(400, ['ok' => false, 'chyba' => 'Formulář odešlete ze stránky webu.']);
try {
    $rezim = posta_rezim(); if ($rezim === '') throw new Chyba('Formulář zatím není zapnutý. Zavolejte nám prosím.');
    $t = (string)file_get_contents('php://input', false, null, 0, 20001); $d = strlen($t) > 20000 ? null : json_decode($t, true, 4);
    if (!is_array($d)) throw new Chyba('Formulář se nepovedlo přečíst. Obnovte stránku.');
    /* pole, ktere clovek nevidi; roboti ho vyplni a dostanou stejnou odpoved */
    if (($d['web'] ?? '') !== '') $ven(200, ['ok' => true, 'rezim' => $rezim]);
    $z = zprava_over($d); brzda('form|' . ($_SERVER['REMOTE_ADDR'] ?? ''), 6, true); brzda('form', 60, true);
    ignore_user_abort(true); @set_time_limit(90); zprava_prijmi($z); st_akce($z['typ'] === 'prihlaska' ? 'prihlaska' : 'zprava'); if ($z['typ'] === 'prihlaska') st_plakat($d['z'] ?? null); $ven(200, ['ok' => true, 'rezim' => $rezim]);
} catch (Throwable $e) {
    if (!$e instanceof Chyba) error_log('formular: ' . $e->getMessage());
    $ven($e instanceof Chyba ? 400 : 500, ['ok' => false, 'chyba' => $e instanceof Chyba ? $e->getMessage() : 'Odeslání se nepovedlo. Zkuste to prosím znovu, nebo nám zavolejte.']);
}

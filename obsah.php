<?php
/* Obsah upraveny v administraci. Skryte polozky se ven neposilaji. */
require __DIR__ . '/admin/kniznica.php';
header('Content-Type: text/javascript; charset=utf-8'); header('Cache-Control: no-cache'); header('X-Content-Type-Options: nosniff');
try {
    $s = cti('obsah.json', ['sekce' => []])['sekce'];
    foreach ($s as &$x) if (array_is_list($x)) $x = array_values(array_filter($x, fn($p) => empty($p['skryte'])));
    unset($x);
    if ($s) echo 'Object.assign(window.OBSAH,' . json_encode($s, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) . ');';
} catch (Throwable $e) { error_log('obsah: ' . $e->getMessage()); echo '/* plati vychozi obsah */'; }

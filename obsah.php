<?php
/* Obsah upraveny v administraci. Skryte polozky se ven neposilaji. */
require __DIR__ . '/admin/kniznica.php';
header('Content-Type: text/javascript; charset=utf-8'); header('Cache-Control: no-cache'); header('X-Content-Type-Options: nosniff');
try {
    $s = cti('obsah.json', ['sekce' => []])['sekce'];
    $trener = false; $n = null;
    if (isset($_COOKIE['skp_admin'])) {
        header('Cache-Control: no-store'); sezeni(); $ja = ja(); $trener = !empty($ja['trener']); $n = ($_GET['nahled'] ?? '') === '1' && !empty($ja['web']) ? ($_SESSION['nahled'] ?? null) : null; session_write_close();
        if ($n) { $s[$n['sekce']] = $n['data']; echo 'window.NAHLED=1;'; }
    }
    try {
        $f = facr_data();
        if ($f['souteze']) $s['souteze'] = facr_dopln($s['souteze'] ?? vychozi()['souteze'], $f);
        if (facr_stare()) echo 'window.OBNOV=1;';
    } catch (Throwable $e) { error_log('facr: ' . $e->getMessage()); }
    if ($r = posta_rezim()) echo "window.FORM='$r';";
    if (isset($s['kola']) || isset($s['zbozi'])) $s = es_pro($s + ['kola' => vychozi()['kola'], 'zbozi' => vychozi()['zbozi']], $trener || $n);
    /* vypnuty e-shop: zbozi ani ceny se verejne neposilaji */
    if (empty(($s['eshop'] ?? vychozi()['eshop'])['zapnuto']) && !$trener && !$n) $s['zbozi'] = $s['kola'] = [];
    if (!empty($s['nohejbal']['skryte'])) $s['nohejbal'] = ['skryte' => true];
    foreach ($s as &$x) if (array_is_list($x)) $x = array_values(array_filter($x, fn($p) => empty($p['skryte'])));
    unset($x);
    if ($s) echo 'Object.assign(window.OBSAH,' . json_encode($s, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) . ');';
} catch (Throwable $e) { error_log('obsah: ' . $e->getMessage()); echo '/* plati vychozi obsah */'; }

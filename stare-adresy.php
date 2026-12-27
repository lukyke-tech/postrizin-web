<?php
/* Adresy stareho webu (do roku 2026). Soubory o-klubu.php, oddil.php, ... jen volaji tento soubor,
   aby odkazy z Googlu, Facebooku a zalozek vedly na spravnou stranku noveho webu. */
$tymy = ['muzi' => 'muzi', 'starsi-pripravka' => 'starsi', 'mladsi-pripravka-a' => 'mladsi-a', 'mladsi-pripravka-b' => 'mladsi-b', 'mini-pripravka' => 'mini'];
$klic = fn(string $k): string => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
$tym = $tymy[$klic('id')] ?? ''; $vysledky = $tymy[$klic('oddil')] ?? '';
$kam = match (basename($_SERVER['SCRIPT_NAME'], '.php')) {
    'oddil' => $klic('id') === 'nohejbal' ? 'nohejbal.html' : ($tym === 'muzi' ? 'muzi.html' : ($tym ? "tym-$tym.html" : '#tymy')),
    'vysledky' => $vysledky === 'mini' ? 'tym-mini.html' : 'tabulky.html' . ($vysledky ? "#$vysledky" : ''),
    'o-klubu' => 'o-klubu.html',
    'treninky' => '#tymy',
    'clenske-prispevky' => 'prispevky.html',
    'nabor' => 'nabor.html',
    'sponzoring' => 'partneri.html',
    'kontakty' => 'o-klubu.html#kontakt',
    'parkovani' => 'o-klubu.html#parkovani',
    'aktualita' => 'napsali.html',
    default => '',
};
/* pohybovky a nezname oddily zatim nemaji stranku, proto jen docasne */
$trvale = !(basename($_SERVER['SCRIPT_NAME']) === 'oddil.php' && $kam === '#tymy');
header('Location: ' . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/' . $kam, true, $trvale ? 301 : 302);

<?php
/* stara adresa /index.php; kdyby ji server bral jako uvodni stranku, ukaze se rovnou uvod */
if (preg_match('~/index\.php~', $_SERVER['REQUEST_URI'] ?? '')) require __DIR__ . '/stare-adresy.php';
else readfile(__DIR__ . '/index.html');

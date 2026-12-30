<?php
/* Zavola ji prohlizec navstevnika, kdyz jsou vysledky starsi nez 6 hodin. Casteji nic nestahuje. */
require __DIR__ . '/admin/kniznica.php';
header('Cache-Control: no-store'); http_response_code(204);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') exit;
ignore_user_abort(true);
try { zpravy_uklid(); if (facr_stare()) { facr_stahni(); stranky_obnov(); } } catch (Throwable $e) { if (!$e instanceof Chyba) error_log('facr: ' . $e->getMessage()); }

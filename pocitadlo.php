<?php
/* Pocitadlo navstev bez cookies (admin/statistiky.php). Prihlaseny spravce se nepocita. */
require __DIR__ . '/admin/kniznica.php';
header('Cache-Control: no-store'); http_response_code(204);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_FORMULAR'] ?? '') !== '1' || isset($_COOKIE['skp_admin'])) exit;
ignore_user_abort(true);
try { $d = json_decode((string)file_get_contents('php://input', false, null, 0, 1000), true, 2); if (is_array($d)) st_zapis($d, $_SERVER['REMOTE_ADDR'] ?? '', substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 400)); } catch (Throwable $e) { error_log('statistiky: ' . $e->getMessage()); }
stranky_obnov(); posta_udrzba(); es_udrzba();

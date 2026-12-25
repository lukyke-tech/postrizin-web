<?php
require __DIR__ . '/admin/kniznica.php';
$f = $_GET['f'] ?? '';
if (!is_string($f) || !preg_match('/^[a-f0-9]{24}\.(jpg|png)$/D', $f, $m) || !is_file($p = data_slozka() . "/foto/$f")) { http_response_code(404); exit; }
header('Content-Type: image/' . ($m[1] === 'jpg' ? 'jpeg' : 'png')); header('X-Content-Type-Options: nosniff'); header('Cache-Control: public, max-age=31536000, immutable'); header('Content-Length: ' . filesize($p));
readfile($p);

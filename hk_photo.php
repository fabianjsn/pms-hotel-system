<?php
/**
 * Endpoint Aman untuk Menampilkan Bukti Foto Housekeeping
 * Hanya dapat diakses staf hotel yang terautentikasi.
 */
require_once __DIR__ . '/includes/auth.php';

require_role(['admin', 'resepsionis', 'housekeeping']);

$file = basename((string)($_GET['f'] ?? ''));
if (!preg_match('/^hk_[a-zA-Z0-9_]+\.(jpg|jpeg|png|webp)$/', $file)) {
    http_response_code(404);
    exit('Not found');
}

$fullPath = __DIR__ . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'hk' . DIRECTORY_SEPARATOR . $file;
if (!is_file($fullPath)) {
    http_response_code(404);
    exit('Not found');
}

$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
$mime = match ($ext) {
    'jpg', 'jpeg' => 'image/jpeg',
    'png'         => 'image/png',
    'webp'        => 'image/webp',
    default       => 'application/octet-stream',
};

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($fullPath));
header('Cache-Control: private, max-age=86400');
readfile($fullPath);
exit;

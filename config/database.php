<?php
/**
 * Konfigurasi Koneksi Database — The Alana Hotel Bali Core PMS
 * Host: localhost | User: psnoefdd_pmsadmi | Database: psnoefdd_pms
 */

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

// Set zona waktu default ke WITA (GMT+8)
date_default_timezone_set('Asia/Makassar');

// Nonaktifkan tampilan error ke browser untuk keamanan hosting publik; catat ke file log
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);

$logDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0750, true);
}
ini_set('log_errors', '1');
ini_set('error_log', $logDir . DIRECTORY_SEPARATOR . 'app.log');

define('DB_HOST', 'localhost');
define('DB_USER', 'psnoefdd_pmsadmi');
define('DB_PASS', 'TyZJDU&Ntc&,bSJV');
define('DB_NAME', 'psnoefdd_pms');
define('DB_CHARSET', 'utf8mb4');

define('HOTEL_NAME', 'The Alana Hotel Bali');
define('HOTEL_TAGLINE', 'Resort & Convention Center • Seminyak');
define('HOTEL_ADDRESS', 'Jl. Sunset Road No. 88, Seminyak, Bali 80361');
define('HOTEL_PHONE', '(0361) 888-0199');
define('HOTEL_EMAIL', 'reservations@alanahotelbali.com');

function log_app_error(string $context, Throwable $e): void
{
    error_log(sprintf('[PMS ERROR][%s] %s in %s:%d', $context, $e->getMessage(), $e->getFile(), $e->getLine()));
}

function get_db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        $pdo->exec("SET time_zone = '+08:00'");
        return $pdo;
    } catch (PDOException $e) {
        log_app_error('DB_CONNECT', $e);
        http_response_code(503);
        echo <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Layanan Tidak Tersedia | The Alana Hotel Bali</title>
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", system-ui, sans-serif; background: #f8fafc; color: #0f172a; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 24px; }
    .card { max-width: 460px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 32px; box-shadow: 0 10px 25px -5px rgba(15,23,42,0.08); text-align: center; }
    h1 { margin: 0 0 8px; font-size: 18px; color: #0f172a; }
    p { color: #475569; line-height: 1.6; font-size: 14px; margin: 0; }
  </style>
</head>
<body>
  <div class="card">
    <h1>Sistem Sedang Tidak Dapat Terhubung</h1>
    <p>Koneksi ke layanan database mengalami gangguan sementara. Silakan hubungi administrator sistem atau coba beberapa saat lagi.</p>
  </div>
</body>
</html>
HTML;
        exit;
    }
}

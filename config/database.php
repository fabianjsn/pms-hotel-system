<?php
/**
 * Konfigurasi Koneksi Database — The Alana Hotel Bali Core PMS
 * Host: localhost | User: root | Password: (kosong) | Database: pms
 */

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'pms');
define('DB_CHARSET', 'utf8mb4');

define('HOTEL_NAME', 'The Alana Hotel Bali');
define('HOTEL_TAGLINE', 'Resort & Convention Center • Seminyak');
define('HOTEL_ADDRESS', 'Jl. Sunset Road No. 88, Seminyak, Bali 80361');
define('HOTEL_PHONE', '(0361) 888-0199');
define('HOTEL_EMAIL', 'reservations@alanahotelbali.com');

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
        return $pdo;
    } catch (PDOException $e) {
        http_response_code(500);
        $msg = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        echo <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Koneksi Database Gagal | The Alana Hotel Bali</title>
  <style>
    body { font-family: system-ui, -apple-system, sans-serif; background: #0f172a; color: #f8fafc; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 24px; }
    .card { max-width: 560px; background: #1e293b; border: 1px solid #334155; border-radius: 16px; padding: 32px; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.45); }
    h1 { margin: 0 0 8px; font-size: 20px; color: #fbbf24; }
    p { color: #cbd5e1; line-height: 1.6; font-size: 14px; }
    code { background: #0f172a; padding: 2px 6px; border-radius: 6px; color: #5eead4; font-size: 13px; }
    .err { margin-top: 16px; padding: 12px; background: rgba(239,68,68,0.12); border: 1px solid rgba(239,68,68,0.35); border-radius: 8px; color: #fca5a5; font-size: 12px; word-break: break-word; }
  </style>
</head>
<body>
  <div class="card">
    <h1>Koneksi ke Database <code>pms</code> Gagal</h1>
    <p>Pastikan service <strong>MySQL</strong> di XAMPP berjalan, buat database bernama <code>pms</code>, lalu import file <code>database/pms.sql</code> melalui phpMyAdmin atau MySQL CLI.</p>
    <p>Konfigurasi aktif: Host <code>localhost</code> • User <code>root</code> • Password <code>(kosong)</code> • DB <code>pms</code></p>
    <div class="err">{$msg}</div>
  </div>
</body>
</html>
HTML;
        exit;
    }
}

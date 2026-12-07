<?php
/**
 * Autentikasi, Keamanan Session/CSRF, Validasi Input, dan Logika Anti-Double-Booking
 * The Alana Hotel Bali — Core PMS
 */

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../config/database.php';

// Security Headers
if (!headers_sent()) {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
}

// Konfigurasi Session Aman
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Idle Session Timeout (60 menit)
const PMS_SESSION_TIMEOUT = 3600;
if (isset($_SESSION['pms_last_activity']) && (time() - (int)$_SESSION['pms_last_activity']) > PMS_SESSION_TIMEOUT) {
    $_SESSION = [];
    session_destroy();
    session_start();
}
$_SESSION['pms_last_activity'] = time();

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['pms_csrf_token'])) {
        $_SESSION['pms_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['pms_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = (string)($_POST['csrf_token'] ?? '');
    $expected = (string)($_SESSION['pms_csrf_token'] ?? '');
    if ($token === '' || $expected === '' || !hash_equals($expected, $token)) {
        http_response_code(403);
        set_flash('error', 'Sesi formulir tidak valid atau telah kedaluwarsa. Silakan muat ulang halaman dan coba lagi.');
        $target = strtok($_SERVER['REQUEST_URI'] ?? 'index.php', '?') ?: 'index.php';
        header('Location: ' . basename($target));
        exit;
    }
}

function is_valid_date(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

function sanitize_enum(string $value, array $allowed, string $default): string
{
    return in_array($value, $allowed, true) ? $value : $default;
}

function current_user(): ?array
{
    return $_SESSION['pms_user'] ?? null;
}

function require_login(): array
{
    $sessionUser = current_user();
    if (!$sessionUser || empty($sessionUser['id'])) {
        header('Location: login.php');
        exit;
    }

    // Re-validasi status aktif & role user langsung dari database
    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT id, nama, username, role, is_active FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$sessionUser['id']]);
    $dbUser = $stmt->fetch();

    if (!$dbUser || (int)$dbUser['is_active'] !== 1) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php');
        exit;
    }

    $_SESSION['pms_user'] = [
        'id'       => (int)$dbUser['id'],
        'nama'     => $dbUser['nama'],
        'username' => $dbUser['username'],
        'role'     => $dbUser['role'],
    ];

    return $_SESSION['pms_user'];
}

function require_role(array $allowedRoles): array
{
    $user = require_login();
    if (!in_array($user['role'], $allowedRoles, true)) {
        set_flash('error', 'Akses ditolak. Halaman tersebut tidak tersedia untuk role Anda.');
        $fallback = $user['role'] === 'housekeeping' ? 'housekeeping.php' : 'dashboard.php';
        header("Location: {$fallback}");
        exit;
    }
    return $user;
}

function is_role(string ...$roles): bool
{
    $user = current_user();
    return $user && in_array($user['role'], $roles, true);
}

function set_flash(string $type, string $message): void
{
    $_SESSION['pms_flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['pms_flash'])) {
        return null;
    }
    $flash = $_SESSION['pms_flash'];
    unset($_SESSION['pms_flash']);
    return $flash;
}

function format_rupiah(float|int|string $amount): string
{
    return 'Rp ' . number_format((float)$amount, 0, ',', '.');
}

function format_tanggal(?string $dateStr): string
{
    if (!$dateStr) {
        return '-';
    }
    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];
    $ts = strtotime($dateStr);
    if ($ts === false) {
        return $dateStr;
    }
    $d = date('d', $ts);
    $m = $bulan[(int)date('n', $ts)] ?? date('M', $ts);
    $y = date('Y', $ts);
    return "{$d} {$m} {$y}";
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    $init = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        if ($p !== '') {
            $init .= mb_strtoupper(mb_substr($p, 0, 1));
        }
    }
    return $init ?: 'AL';
}

function calculate_nights(string $checkin, string $checkout): int
{
    if (!is_valid_date($checkin) || !is_valid_date($checkout)) {
        return 1;
    }
    $d1 = new DateTime($checkin);
    $d2 = new DateTime($checkout);
    $diff = (int)$d1->diff($d2)->format('%r%a');
    return max(1, $diff);
}

function generate_booking_code(PDO $pdo): string
{
    $prefix = 'ALN-' . date('ymd') . '-';
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM reservations WHERE kode_booking LIKE ?');
    $stmt->execute([$prefix . '%']);
    $seq = (int)$stmt->fetchColumn() + 1;

    do {
        $code = $prefix . str_pad((string)$seq, 2, '0', STR_PAD_LEFT);
        $chk = $pdo->prepare('SELECT id FROM reservations WHERE kode_booking = ?');
        $chk->execute([$code]);
        if (!$chk->fetch()) {
            return $code;
        }
        $seq++;
    } while (true);
}

/**
 * Validasi ketersediaan kamar untuk mencegah DOUBLE BOOKING pada tanggal yang beririsan.
 * Aturan irisan (overlap): existing_checkin < requested_checkout AND existing_checkout > requested_checkin
 * Same-day turnover (checkout == checkin tamu berikutnya) diperbolehkan.
 */
function check_room_availability(
    PDO $pdo,
    int $roomId,
    string $checkin,
    string $checkout,
    ?int $ignoreReservationId = null,
    bool $requireCleanNow = false
): array {
    if (!is_valid_date($checkin) || !is_valid_date($checkout) || $checkout <= $checkin) {
        return [
            'available' => false,
            'reason'    => 'Tanggal Check-Out harus lebih besar dari tanggal Check-In (minimal 1 malam).',
            'conflict'  => null,
        ];
    }

    $roomStmt = $pdo->prepare('SELECT r.*, rt.nama_tipe, rt.harga_per_malam FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id WHERE r.id = ?');
    $roomStmt->execute([$roomId]);
    $room = $roomStmt->fetch();

    if (!$room) {
        return [
            'available' => false,
            'reason'    => 'Unit kamar tidak ditemukan.',
            'conflict'  => null,
        ];
    }

    if ($room['status'] === 'OOO') {
        return [
            'available' => false,
            'reason'    => "Kamar {$room['nomor_kamar']} sedang Out of Order (OOO) / perbaikan teknis.",
            'conflict'  => null,
        ];
    }

    if ($requireCleanNow && $room['status'] !== 'VC') {
        return [
            'available' => false,
            'reason'    => "Untuk Check-In langsung, Kamar {$room['nomor_kamar']} harus berstatus Vacant Clean (VC). Status saat ini: {$room['status']}.",
            'conflict'  => null,
        ];
    }

    $sql = "
        SELECT res.id, res.kode_booking, res.tgl_checkin, res.tgl_checkout, res.status, g.nama_lengkap
        FROM reservations res
        JOIN guests g ON g.id = res.guest_id
        WHERE res.room_id = :room_id
          AND res.status IN ('Booked', 'Checked-In')
          AND res.tgl_checkin < :req_out
          AND res.tgl_checkout > :req_in
    ";
    $params = [
        ':room_id' => $roomId,
        ':req_out' => $checkout,
        ':req_in'  => $checkin,
    ];

    if ($ignoreReservationId !== null) {
        $sql .= ' AND res.id != :ignore_id';
        $params[':ignore_id'] = $ignoreReservationId;
    }

    $sql .= ' LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $conflict = $stmt->fetch();

    if ($conflict) {
        $cIn = format_tanggal($conflict['tgl_checkin']);
        $cOut = format_tanggal($conflict['tgl_checkout']);
        return [
            'available' => false,
            'reason'    => "Bentrok jadwal (Double Booking dicegah)! Kamar {$room['nomor_kamar']} sudah dibooking atas nama {$conflict['nama_lengkap']} ({$conflict['kode_booking']}) pada {$cIn} – {$cOut}.",
            'conflict'  => $conflict,
        ];
    }

    return [
        'available' => true,
        'reason'    => 'Kamar tersedia dan bebas bentrok tanggal.',
        'conflict'  => null,
        'room'      => $room,
    ];
}

/**
 * Mengambil seluruh daftar kamar yang bebas dari double booking pada rentang [checkin, checkout).
 */
function get_available_rooms(PDO $pdo, string $checkin, string $checkout, bool $onlyVc = false): array
{
    if (!is_valid_date($checkin) || !is_valid_date($checkout) || $checkout <= $checkin) {
        return [];
    }

    $statusClause = $onlyVc ? "r.status = 'VC'" : "r.status != 'OOO'";

    $sql = "
        SELECT r.*, rt.nama_tipe, rt.harga_per_malam, rt.kapasitas
        FROM rooms r
        JOIN room_types rt ON rt.id = r.room_type_id
        WHERE {$statusClause}
          AND NOT EXISTS (
              SELECT 1
              FROM reservations res
              WHERE res.room_id = r.id
                AND res.status IN ('Booked', 'Checked-In')
                AND res.tgl_checkin < :req_out
                AND res.tgl_checkout > :req_in
          )
        ORDER BY r.lantai ASC, r.nomor_kamar ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':req_out' => $checkout,
        ':req_in'  => $checkin,
    ]);
    return $stmt->fetchAll();
}

function get_hk_pending_count(PDO $pdo): int
{
    return (int)$pdo->query("SELECT COUNT(*) FROM rooms WHERE status IN ('VD', 'OOO')")->fetchColumn();
}

function ensure_privacy_columns(PDO $pdo): void
{
    if (!empty($_SESSION['pms_privacy_cols_ok'])) {
        return;
    }
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM reservations LIKE 'is_dnd'")->fetchAll();
        if (empty($cols)) {
            $pdo->exec('ALTER TABLE reservations ADD COLUMN is_dnd TINYINT(1) NOT NULL DEFAULT 0 AFTER sumber');
        }
        $cols2 = $pdo->query("SHOW COLUMNS FROM reservations LIKE 'is_incognito'")->fetchAll();
        if (empty($cols2)) {
            $pdo->exec('ALTER TABLE reservations ADD COLUMN is_incognito TINYINT(1) NOT NULL DEFAULT 0 AFTER is_dnd');
        }
        $_SESSION['pms_privacy_cols_ok'] = true;
    } catch (Throwable $e) {
        log_app_error('ENSURE_PRIVACY_COLS', $e);
    }
}

function mask_guest_name(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    $masked = [];
    foreach ($parts as $p) {
        if ($p === '') {
            continue;
        }
        $first = mb_substr($p, 0, 1);
        $masked[] = $first . str_repeat('*', max(2, mb_strlen($p) - 1));
    }
    return $masked ? implode(' ', $masked) : 'Tamu Incognito';
}

function ensure_hk_log_columns(PDO $pdo): void
{
    if (!empty($_SESSION['pms_hk_cols_ok'])) {
        return;
    }
    try {
        if (empty($pdo->query("SHOW COLUMNS FROM housekeeping_logs LIKE 'username'")->fetchAll())) {
            $pdo->exec('ALTER TABLE housekeeping_logs ADD COLUMN username VARCHAR(50) NULL AFTER user_id');
        }
        if (empty($pdo->query("SHOW COLUMNS FROM housekeeping_logs LIKE 'kategori_temuan'")->fetchAll())) {
            $pdo->exec("ALTER TABLE housekeeping_logs ADD COLUMN kategori_temuan VARCHAR(50) NOT NULL DEFAULT 'Normal' AFTER status_sesudah");
        }
        if (empty($pdo->query("SHOW COLUMNS FROM housekeeping_logs LIKE 'bukti_foto'")->fetchAll())) {
            $pdo->exec('ALTER TABLE housekeeping_logs ADD COLUMN bukti_foto VARCHAR(255) NULL AFTER catatan');
        }
        $_SESSION['pms_hk_cols_ok'] = true;
    } catch (Throwable $e) {
        log_app_error('ENSURE_HK_COLS', $e);
    }
}

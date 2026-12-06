<?php
/**
 * API JSON Cek Ketersediaan Kamar (Anti-Double-Booking)
 */
require_once __DIR__ . '/includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if (!current_user()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$checkin  = trim($_GET['checkin'] ?? '');
$checkout = trim($_GET['checkout'] ?? '');
$onlyVc   = isset($_GET['only_vc']) && $_GET['only_vc'] === '1';

if ($checkin === '' || $checkout === '' || $checkout <= $checkin) {
    echo json_encode([
        'ok'      => false,
        'message' => 'Tanggal Check-Out harus lebih besar dari Check-In (minimal 1 malam).',
        'rooms'   => [],
    ]);
    exit;
}

$pdo = get_db();
$rooms = get_available_rooms($pdo, $checkin, $checkout, $onlyVc);

echo json_encode([
    'ok'      => true,
    'message' => count($rooms) . ' kamar bebas bentrok ditemukan.',
    'rooms'   => $rooms,
]);

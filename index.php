<?php
require_once __DIR__ . '/includes/auth.php';

$user = current_user();
if (!$user) {
    header('Location: login.php');
    exit;
}

if ($user['role'] === 'housekeeping') {
    header('Location: housekeeping.php');
    exit;
}

header('Location: dashboard.php');
exit;

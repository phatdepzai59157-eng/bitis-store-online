<?php
/**
 * auth/logout.php (US02 – Lượt B)
 * Hủy toàn bộ session và chuyển hướng về trang đăng nhập.
 */

require_once __DIR__ . '/../config/constants.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Xóa toàn bộ dữ liệu session trong RAM.
$_SESSION = [];

// Hủy cookie session trên trình duyệt (nếu có).
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Hủy session phía server.
session_destroy();

header('Location: ' . BASE_URL . '/auth/login.php');
exit;

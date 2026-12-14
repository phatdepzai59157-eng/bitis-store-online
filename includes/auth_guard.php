<?php
/**
 * includes/auth_guard.php
 * Khởi tạo session an toàn + các hàm kiểm tra đăng nhập / phân quyền.
 * Các trang client/ và admin/ require file này ngay ở đầu file.
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/helpers.php';   // positionName() – hiển thị tên chức vụ thay mã CV0x

// Chỉ khởi tạo session khi chưa có (tránh lỗi "headers already sent").
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Kiểm tra người dùng đã đăng nhập chưa (dựa vào $_SESSION['ma_tk']).
 */
function isLoggedIn(): bool
{
    return !empty($_SESSION['ma_tk']);
}

/**
 * Bắt buộc phải đăng nhập. Nếu chưa đăng nhập → chuyển về trang đăng nhập.
 */
function requireLogin(): void
{
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . '/auth/login.php');
        exit;
    }
}

/**
 * Bắt buộc phải là Khách hàng (KHACHHANG) – dùng cho các trang trong client/.
 */
function requireCustomer(): void
{
    requireLogin();

    if (($_SESSION['loai_nguoi_dung'] ?? '') !== 'KHACHHANG') {
        show403Page('Bạn không có quyền truy cập trang này. Vui lòng đăng nhập bằng tài khoản khách hàng.');
    }
}

/**
 * Bắt buộc phải là Nhân viên và $_SESSION['ma_cv'] nằm trong danh sách quyền được phép.
 * Không đủ quyền → trả mã HTTP 403 kèm thông báo tiếng Việt.
 *
 * Ví dụ: requireRole([ROLE_ADMIN]);               // chỉ CV01
 *        requireRole([ROLE_ADMIN, ROLE_CASHIER]); // CV01 hoặc CV02
 */
function requireRole(array $allowedRoles): void
{
    requireLogin();

    if (($_SESSION['loai_nguoi_dung'] ?? '') !== 'NHANVIEN') {
        show403Page('Bạn không có quyền truy cập khu vực quản trị. Vui lòng đăng nhập bằng tài khoản nhân viên.');
    }

    $maCv = $_SESSION['ma_cv'] ?? '';
    if (!in_array($maCv, $allowedRoles, true)) {
        $message = '403 – Bạn không có quyền thực hiện chức năng này. '
            . 'Chức vụ hiện tại: ' . positionName($maCv) . '. '
            . 'Chức vụ được phép truy cập: '
            . implode(', ', array_map('positionName', $allowedRoles)) . '.';
        show403Page($message);
    }
}

/**
 * Xuất trang lỗi 403 (thông báo tiếng Việt) rồi dừng thực thi.
 */
function show403Page(string $message): void
{
    if (!headers_sent()) {
        http_response_code(403);
    }

    echo '<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>403 - Không đủ quyền truy cập</title>
</head>
<body>
    <h1>403 - Không đủ quyền truy cập</h1>
    <p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>
    <p><a href="' . htmlspecialchars(BASE_URL . '/client/index.php', ENT_QUOTES, 'UTF-8') . '">Về trang chủ</a></p>
</body>
</html>';
    exit;
}

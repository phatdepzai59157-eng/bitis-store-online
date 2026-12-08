<?php
/**
 * api/pos_search.php (US14 – Sprint 3)
 * Endpoint AJAX tìm nhanh tại quầy POS:
 *   - type=sku&q=...        : tìm biến thể theo MaSKU hoặc TenSP (chỉ còn hàng).
 *   - type=customer&phone=... : tìm khách hàng trong KHACHHANG theo SoDienThoai.
 *
 * Quyền: CV01 (Quản lý) hoặc CV02 (Thu ngân) – tương đương
 * requireRole([ROLE_ADMIN, ROLE_CASHIER]) nhưng trả JSON 403 thay vì trang HTML.
 *
 * Trả về JSON (UTF-8):
 *   Thành công : { "success": true, "type": "sku", "items": [ {...}, ... ] }
 *   Lỗi       : { "success": false, "message": "..." }
 *   Chưa đăng nhập → 401, sai quyền → 403, sai phương thức → 405.
 *
 * Được gọi bởi giao diện POS (admin/pos.php – US15 Lượt B) qua Fetch API.
 */

// Bắt buộc: header JSON phải gửi TRƯỚC mọi output.
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/auth_guard.php';   // khởi tạo session
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/product_model.php';  // searchSkuForPos()
require_once __DIR__ . '/../models/user_model.php';     // searchCustomerByPhone()

/**
 * Trả JSON rồi thoát – đảm bảo luôn đúng 1 object JSON ra ngoài.
 */
function respondPosSearch(array $payload, int $httpCode = 200): void
{
    http_response_code($httpCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Chỉ nhận GET / POST (khác → 405).
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    respondPosSearch([
        'success' => false,
        'message' => 'Chỉ hỗ trợ phương thức GET hoặc POST.',
    ], 405);
}

// ---------- Phân quyền (bản JSON của requireRole([ROLE_ADMIN, ROLE_CASHIER])) ----------
// Chưa đăng nhập (bất kỳ loại người dùng nào) → 401 để client chuyển đăng nhập.
if (empty($_SESSION['ma_tk']) || (($_SESSION['loai_nguoi_dung'] ?? '') !== 'NHANVIEN')) {
    respondPosSearch([
        'success'       => false,
        'require_login' => true,
        'message'       => 'Vui lòng đăng nhập bằng tài khoản nhân viên để sử dụng chức năng này.',
    ], 401);
}

// Nhân viên thiếu quyền (CV03, CV04) → 403 JSON.
$maCv = (string)($_SESSION['ma_cv'] ?? '');
if (!in_array($maCv, [ROLE_ADMIN, ROLE_CASHIER], true)) {
    respondPosSearch([
        'success' => false,
        'message' => '403 – Bạn không có quyền thực hiện chức năng này. '
            . 'Chức vụ hiện tại: ' . $maCv . '. '
            . 'Chức vụ được phép: ' . ROLE_ADMIN . ', ' . ROLE_CASHIER . '.',
        'ma_cv'   => $maCv,
    ], 403);
}

// ---------- Đọc tham số (GET hoặc POST – chỉ dùng prepared statement nên an toàn) ----------
$type  = trim((string)($_REQUEST['type'] ?? ''));
$q     = trim((string)($_REQUEST['q'] ?? ''));
$phone = trim((string)($_REQUEST['phone'] ?? ''));

try {
    if ($type === 'sku') {
        // Từ khóa rỗng (đang gõ dở) hoặc quá dài → mảng rỗng, không lỗi.
        $items = ($q === '' || mb_strlen($q) > 100) ? [] : searchSkuForPos($pdo, $q);

        respondPosSearch([
            'success' => true,
            'type'    => 'sku',
            'items'   => $items,
        ]);
    }

    if ($type === 'customer') {
        // SoDienThoai VARCHAR(15) – chuỗi dài hơn chắc chắn không khớp.
        $items = ($phone === '' || mb_strlen($phone) > 15) ? [] : searchCustomerByPhone($pdo, $phone);

        respondPosSearch([
            'success' => true,
            'type'    => 'customer',
            'items'   => $items,
        ]);
    }

    respondPosSearch([
        'success' => false,
        'message' => 'Tham số tìm kiếm không hợp lệ. Cần type=sku hoặc type=customer.',
    ]);
} catch (PDOException $e) {
    // Lỗi CSDL: ghi log chi tiết cho developer, trả JSON an toàn cho client.
    error_log('US14 api/pos_search.php: ' . $e->getMessage());
    respondPosSearch([
        'success' => false,
        'message' => 'Không thể thực hiện tìm kiếm. Vui lòng thử lại.',
    ], 500);
}

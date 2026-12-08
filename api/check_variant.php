<?php
/**
 * api/check_variant.php (US05)
 * Endpoint AJAX: kiểm tra tồn kho SKU tức thì theo cặp Màu sắc + Kích cỡ.
 *
 * Nhận tham số (GET hoặc POST): ma_sp, ma_mau, ma_kt.
 * Trả về JSON (UTF-8):
 *   { "found": true|false, "MaBienThe": ..., "MaSKU": ..., "SoLuongTon": ... }
 *
 * Trang chi tiết sản phẩm (client/product_detail.php) gọi qua
 * assets/js/product_variant.js bằng Fetch API.
 */

// Bắt buộc: header JSON phải gửi TRƯỚC mọi output.
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/product_model.php';

/**
 * Trả JSON rồi thoát – đảm bảo luôn đúng 1 object JSON ra ngoài.
 */
function respondVariant(bool $found, ?string $maBienThe, ?string $maSKU, int $soLuongTon, int $httpCode = 200): void
{
    http_response_code($httpCode);
    echo json_encode(
        [
            'found'       => $found,
            'MaBienThe'   => $maBienThe,
            'MaSKU'       => $maSKU,
            'SoLuongTon'  => $soLuongTon,
        ],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

// Chỉ nhận GET / POST (khác → 405).
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    respondVariant(false, null, null, 0, 405);
}

// Đọc tham số từ GET hoặc POST (kết hợp – an toàn vì chỉ dùng prepared statement).
$maSP  = trim((string)($_REQUEST['ma_sp']  ?? ''));
$maMau = trim((string)($_REQUEST['ma_mau'] ?? ''));
$maKT  = trim((string)($_REQUEST['ma_kt']  ?? ''));

// Thiếu tham số → không có biến thể (200, không phải lỗi server).
if ($maSP === '' || $maMau === '' || $maKT === '') {
    respondVariant(false, null, null, 0);
}

// Giới hạn độ dài theo schema (MaSP 20, MaMau 10, MaKT 10) – chặn rác.
if (strlen($maSP) > 20 || strlen($maMau) > 10 || strlen($maKT) > 10) {
    respondVariant(false, null, null, 0);
}

try {
    $variant = getVariantByAttributes($pdo, $maSP, $maMau, $maKT);

    if ($variant === false) {
        // Cặp Màu–Size không tồn tại cho sản phẩm này.
        respondVariant(false, null, null, 0);
    }

    respondVariant(
        true,
        (string)$variant['MaBienThe'],
        (string)$variant['MaSKU'],
        (int)$variant['SoLuongTon']
    );
} catch (PDOException $e) {
    // Lỗi CSDL: ghi log chi tiết cho developer, trả JSON an toàn cho client.
    error_log('US05 api/check_variant.php: ' . $e->getMessage());
    respondVariant(false, null, null, 0, 500);
}

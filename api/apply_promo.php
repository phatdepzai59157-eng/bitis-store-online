<?php
/**
 * api/apply_promo.php (US07)
 * Endpoint AJAX: kiểm tra & áp dụng mã khuyến mãi khi thanh toán.
 *
 * Nhận POST: ma_code.
 * Tính $subtotal THỰC TẾ từ GIOHANG của khách trong database
 * (không bao giờ tin số tiền gửi từ client).
 *
 * Trả về JSON:
 *   - Chưa đăng nhập → HTTP 401 { success:false, require_login:true, message }
 *   - Mã sai/hết hạn → { success:false, message, subtotal }
 *   - Hợp lệ        → { success:true, message, subtotal, discount_amount,
 *                       final_total, promo:{...} } và lưu $_SESSION['ma_khuyen_mai']
 *                     để client/checkout.php (US08) dùng khi tạo HOADON.
 *
 * Được gọi bởi assets/js/cart.js (Fetch API).
 */

// Header JSON phải gửi TRƯỚC mọi output.
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/auth_guard.php';   // khởi tạo session
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/cart_model.php';

/**
 * Trả JSON rồi thoát.
 */
function respondPromo(array $payload, int $httpCode = 200): void
{
    http_response_code($httpCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Chỉ nhận POST.
if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    respondPromo([
        'success' => false,
        'message' => 'Chỉ hỗ trợ phương thức POST.',
    ], 405);
}

// Chưa đăng nhập bằng tài khoản khách hàng → báo client chuyển hướng đăng nhập.
$maKH = (string)($_SESSION['ma_kh'] ?? '');
if (($_SESSION['loai_nguoi_dung'] ?? '') !== 'KHACHHANG' || $maKH === '') {
    respondPromo([
        'success'       => false,
        'require_login' => true,
        'message'       => 'Vui lòng đăng nhập để sử dụng giỏ hàng',
    ], 401);
}

$maCode = trim((string)($_POST['ma_code'] ?? ''));

try {
    // Tổng tiền tạm tính lấy TỪ DATABASE (GIOHANG) – không nhận từ client.
    $subtotal  = getCartTotalAmount($pdo, $maKH);
    $cartItems = getCartByCustomer($pdo, $maKH);

    if ($subtotal <= 0) {
        unset($_SESSION['ma_khuyen_mai']);
        respondPromo([
            'success'   => false,
            'message'   => 'Giỏ hàng đang trống. Vui lòng thêm sản phẩm trước khi áp dụng mã khuyến mãi.',
            'subtotal'  => 0,
        ]);
    }

    $result = validatePromoCode($pdo, $maCode, $subtotal, $cartItems);

    if ($result['valid'] !== true) {
        // Mã không hợp lệ → gỡ mã cũ (nếu có) để không giữ số tiền giảm sai.
        unset($_SESSION['ma_khuyen_mai']);
        respondPromo([
            'success'  => false,
            'message'  => $result['message'],
            'subtotal' => $subtotal,
        ]);
    }

    $promo           = $result['promo'];
    $discountAmount  = (int)$result['discount_amount'];
    $finalTotal      = (int)$result['final_total'];

    // Giữ mã cho US08 (tạo HOADON.MaKM) – đã bao gồm số tiền giảm tại thời điểm áp dụng.
    $_SESSION['ma_khuyen_mai'] = [
        'MaKM'           => $promo['MaKM'],
        'MaCode'         => $promo['MaCode'],
        'TenChuongTrinh' => $promo['TenChuongTrinh'],
        'LoaiGiam'       => $promo['LoaiGiam'],
        'GiaTriGiam'     => $promo['GiaTriGiam'],
        'subtotal'       => $subtotal,
        'discount_amount'=> $discountAmount,
        'final_total'    => $finalTotal,
        'applied_at'     => date('Y-m-d H:i:s'),
    ];

    respondPromo([
        'success'         => true,
        'message'         => 'Đã áp dụng mã khuyến mãi ' . $promo['MaCode']
            . ' – giảm ' . formatVND($discountAmount) . '.',
        'subtotal'        => $subtotal,
        'discount_amount' => $discountAmount,
        'final_total'     => $finalTotal,
        'promo'           => $promo,
    ]);
} catch (PDOException $e) {
    // Lỗi CSDL: ghi log chi tiết cho developer, trả JSON an toàn cho client.
    error_log('US07 api/apply_promo.php: ' . $e->getMessage());
    respondPromo([
        'success' => false,
        'message' => 'Không thể kiểm tra mã khuyến mãi. Vui lòng thử lại.',
    ], 500);
}

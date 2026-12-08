<?php
/**
 * api/cart_action.php (US06)
 * Endpoint AJAX giỏ hàng: thêm / cập nhật / xóa (POST).
 *
 * Yêu cầu: khách hàng đã đăng nhập (session 'ma_kh' + 'KHACHHANG').
 * Chưa đăng nhập → HTTP 401 + JSON:
 *   { "success": false, "require_login": true,
 *     "message": "Vui lòng đăng nhập để sử dụng giỏ hàng" }
 *
 * Tham số POST: action (add | update | remove | clear),
 *               ma_bien_the, so_luong (bắt buộc với add/update).
 * Trả về JSON kèm cart_count (badge navbar) và tong_tien (tổng tiền tạm tính).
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
function respondCart(array $payload, int $httpCode = 200): void
{
    http_response_code($httpCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Chỉ nhận POST.
if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    respondCart([
        'success' => false,
        'message' => 'Chỉ hỗ trợ phương thức POST.',
    ], 405);
}

// Chưa đăng nhập bằng tài khoản khách hàng → báo client chuyển hướng đăng nhập.
$maKH = (string)($_SESSION['ma_kh'] ?? '');
if (($_SESSION['loai_nguoi_dung'] ?? '') !== 'KHACHHANG' || $maKH === '') {
    respondCart([
        'success'       => false,
        'require_login' => true,
        'message'       => 'Vui lòng đăng nhập để sử dụng giỏ hàng',
    ], 401);
}

$action     = trim((string)($_POST['action'] ?? ''));
$maBienThe  = trim((string)($_POST['ma_bien_the'] ?? ''));
$soLuongRaw = trim((string)($_POST['so_luong'] ?? '1'));

try {
    $result = null;

    if ($action === 'clear') {
        $result = clearCart($pdo, $maKH);
    } else {
        // add / update / remove đều cần mã biến thể.
        if (!in_array($action, ['add', 'update', 'remove'], true)) {
            respondCart([
                'success' => false,
                'message' => 'Thao tác giỏ hàng không hợp lệ.',
            ]);
        }
        if ($maBienThe === '' || strlen($maBienThe) > 20) {
            respondCart([
                'success' => false,
                'message' => 'Mã biến thể sản phẩm không hợp lệ.',
            ]);
        }

        if ($action === 'remove') {
            $result = removeCartItem($pdo, $maKH, $maBienThe);
        } else {
            // add / update: số lượng phải là số nguyên >= 1.
            if ($soLuongRaw === '' || !preg_match('/^\d+$/', $soLuongRaw) || (int)$soLuongRaw < 1) {
                respondCart([
                    'success' => false,
                    'message' => 'Số lượng phải là số nguyên lớn hơn 0.',
                ]);
            }
            $soLuong = (int)$soLuongRaw;

            $result = ($action === 'add')
                ? addToCart($pdo, $maKH, $maBienThe, $soLuong)
                : updateCartItem($pdo, $maKH, $maBienThe, $soLuong);
        }
    }

    // Tổng số lượng + tổng tiền tạm tính LUÔN được tính lại sau thao tác.
    $cartCount = getCartTotalItems($pdo, $maKH);
    $tongTien  = getCartTotalAmount($pdo, $maKH);
    $_SESSION['cart_count'] = $cartCount;

    if ($result['error'] !== '') {
        // Lỗi nghiệp vụ (vượt tồn kho, hết hàng, ...) → 200 + success:false.
        respondCart([
            'success'    => false,
            'message'    => $result['error'],
            'cart_count' => $cartCount,
            'tong_tien'  => $tongTien,
            'so_luong'   => $result['so_luong'],
        ]);
    }

    $messages = [
        'add'    => 'Đã thêm sản phẩm vào giỏ hàng.',
        'update' => 'Đã cập nhật số lượng.',
        'remove' => 'Đã xóa sản phẩm khỏi giỏ hàng.',
        'clear'  => 'Đã xóa toàn bộ giỏ hàng.',
    ];

    respondCart([
        'success'    => true,
        'message'    => $messages[$action] ?? 'Thao tác thành công.',
        'cart_count' => $cartCount,
        'tong_tien'  => $tongTien,
        'so_luong'   => $result['so_luong'],
        'action'     => $action,
        'ma_bien_the'=> $maBienThe,
    ]);
} catch (PDOException $e) {
    // Lỗi CSDL: ghi log chi tiết cho developer, trả JSON an toàn cho client.
    error_log('US06 api/cart_action.php: ' . $e->getMessage());
    respondCart([
        'success' => false,
        'message' => 'Không thể thực hiện thao tác giỏ hàng. Vui lòng thử lại.',
    ], 500);
}

<?php
/**
 * tests/test_us06.php
 * Kiểm thử US06 (Sprint 2): models/cart_model.php
 *   - getCartByCustomer() / getCartTotalItems() / getCartTotalAmount()
 *   - addToCart()      – cộng dồn, chặn vượt SoLuongTon, chặn SoLuong <= 0
 *   - updateCartItem() – chặn SoLuong <= 0 / vượt SoLuongTon / dòng không tồn tại
 *   - removeCartItem() / clearCart()
 * Chạy:  php tests/test_us06.php
 * Tự động xóa dữ liệu test ở cuối script (try/finally) – theo AGENTS §11.
 */

$root = dirname(__DIR__);
require_once $root . '/config/db.php';
require_once $root . '/config/constants.php';
require_once $root . '/includes/helpers.php';
require_once $root . '/models/product_model.php';   // addCategory/saveProduct/addVariant (tạo biến thể hết hàng)
require_once $root . '/models/cart_model.php';

$fails  = 0;
$passes = 0;

function check(string $label, bool $ok): void
{
    global $fails, $passes;
    if ($ok) {
        $passes++;
        echo "[PASS] $label\n";
    } else {
        $fails++;
        echo "[FAIL] $label\n";
    }
}

const TEST_MA_KH = 'KHTEST06';   // khách hàng test (xóa ở finally)

$maKHTest = null;    // bật cờ dọn dẹp sau khi đã tạo
$maSP     = null;
$maDM     = null;

// Dữ liệu GIOHANG mẫu phải được giữ nguyên tuyệt đối.
$sampleCart = $pdo->query('SELECT MaKH, MaBienThe, SoLuong FROM GIOHANG ORDER BY MaKH, MaBienThe')
    ->fetchAll(PDO::FETCH_ASSOC);

try {
    /* ============================================================
     * 1. ĐỌC GIỎ HÀNG MẪU (chỉ đọc – không đụng dữ liệu mẫu)
     * ============================================================ */
    // KH001 có đúng 1 dòng: BT007 (SP002 Sandal Nữ Glowy Đen 38, tồn 15, giá 640.000).
    $cart = getCartByCustomer($pdo, 'KH001');
    check('kh001_co_1_dong', count($cart) === 1);
    $row = $cart[0] ?? [];
    check('kh001_dong_dau', ($row['MaBienThe'] ?? '') === 'BT007'
        && (int)($row['SoLuong'] ?? 0) === 1
        && ($row['MaSP'] ?? '') === 'SP002');
    check('kh001_ten_sp', ($row['TenSP'] ?? '') === 'Giày Sandal Nữ Biti\'s Glowy BPW008988');
    check('kh001_mau_size_sku', ($row['TenMau'] ?? '') === 'Đen'
        && ($row['TenKT'] ?? '') === '38'
        && ($row['MaSKU'] ?? '') === 'BPW008988DEF38');
    check('kh001_gia_va_thanh_tien', (int)($row['GiaBan'] ?? 0) === 640000
        && (int)($row['ThanhTien'] ?? 0) === 640000
        && (int)($row['SoLuongTon'] ?? 0) === 15);
    check('kh001_trang_thai_sp', ($row['TrangThaiSP'] ?? '') === 'Đang bán');
    check('kh001_danh_muc', ($row['TenDM'] ?? '') === 'Giày Sandal');
    // Ổn định: ưu tiên ảnh ĐÚNG MÀU của biến thể (M01 → bpw008988_den.jpg).
    check('kh001_anh_theo_mau', ($row['DuongDanAnh'] ?? '') === 'assets/images/products/bpw008988_den.webp');
    check('kh001_tong_so_luong', getCartTotalItems($pdo, 'KH001') === 1);
    check('kh001_tong_tien', getCartTotalAmount($pdo, 'KH001') === 640000);

    // KH002: BT005 ×1 (765.000), KH003: BT001 ×2 (475.000 × 2).
    check('kh002_1_sp_765k', getCartTotalItems($pdo, 'KH002') === 1
        && getCartTotalAmount($pdo, 'KH002') === 765000);
    check('kh003_2_sp_950k', getCartTotalItems($pdo, 'KH003') === 2
        && getCartTotalAmount($pdo, 'KH003') === 950000);
    check('kh004_gio_rong', getCartByCustomer($pdo, 'KH004') === []
        && getCartTotalItems($pdo, 'KH004') === 0
        && getCartTotalAmount($pdo, 'KH004') === 0);

    // Khách không tồn tại / rỗng / injection → không lỗi, trả rỗng.
    check('kh_ao_rong', getCartByCustomer($pdo, 'KH999') === []);
    check('kh_rong_rong', getCartByCustomer($pdo, '') === []);
    check('kh_injection', getCartByCustomer($pdo, "KH001' OR '1'='1") === []);
    check('tong_so_luong_kh_rong', getCartTotalItems($pdo, '') === 0);
    check('tong_tien_kh_rong', getCartTotalAmount($pdo, '') === 0);

    /* ============================================================
     * 2. TẠO DỮ LIỆU TEST (khách hàng tạm)
     * ============================================================ */
    $stmt = $pdo->prepare('INSERT INTO KHACHHANG (MaKH, HoTen, SoDienThoai, Email, DiaChi)
                           VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([TEST_MA_KH, 'Khách hàng Test US06', '0900000006', 'testus06@example.com', 'Địa chỉ test']);
    $maKHTest = TEST_MA_KH;

    check('gio_rong_khi_tao', getCartByCustomer($pdo, $maKHTest) === []
        && getCartTotalItems($pdo, $maKHTest) === 0
        && getCartTotalAmount($pdo, $maKHTest) === 0);

    /* ============================================================
     * 3. addToCart – cộng dồn + chặn vượt tồn kho
     * ============================================================ */
    // BT007 tồn 15.
    $r = addToCart($pdo, $maKHTest, 'BT007', 3);
    check('add_dau_tien_ok', $r['error'] === '' && $r['so_luong'] === 3);
    check('add_tong_so_luong_3', getCartTotalItems($pdo, $maKHTest) === 3);
    check('add_tong_tien_1920000', getCartTotalAmount($pdo, $maKHTest) === 3 * 640000);
    check('add_1_dong_gio', count(getCartByCustomer($pdo, $maKHTest)) === 1);

    // Cộng dồn vào dòng đã có.
    $r = addToCart($pdo, $maKHTest, 'BT007', 2);
    check('add_cong_don_5', $r['error'] === '' && $r['so_luong'] === 5);
    check('add_van_1_dong', count(getCartByCustomer($pdo, $maKHTest)) === 1
        && getCartTotalItems($pdo, $maKHTest) === 5);

    // Vượt tồn kho (5 + 11 = 16 > 15).
    $r = addToCart($pdo, $maKHTest, 'BT007', 11);
    check('add_vuot_ton_loi', $r['error'] === 'Chỉ còn 15 đôi trong kho cho sản phẩm này.'
        && $r['so_luong'] === 5);
    check('add_vuot_ton_khong_doi_gio', getCartTotalItems($pdo, $maKHTest) === 5);

    // Biên trên: 5 + 10 = 15 == tồn → hợp lệ.
    $r = addToCart($pdo, $maKHTest, 'BT007', 10);
    check('add_bien_tren_15', $r['error'] === '' && $r['so_luong'] === 15);

    // Đã đầy kho: +1 nữa → lỗi.
    $r = addToCart($pdo, $maKHTest, 'BT007', 1);
    check('add_da_day_kho_loi', $r['error'] === 'Chỉ còn 15 đôi trong kho cho sản phẩm này.'
        && $r['so_luong'] === 15);

    // Số lượng không hợp lệ.
    check('add_so_luong_0', addToCart($pdo, $maKHTest, 'BT007', 0)['error']
        === 'Số lượng phải là số nguyên lớn hơn 0.');
    check('add_so_luong_am', addToCart($pdo, $maKHTest, 'BT007', -3)['error']
        === 'Số lượng phải là số nguyên lớn hơn 0.');

    // Biến thể / khách hàng / mã rỗng.
    check('add_bien_the_ao', addToCart($pdo, $maKHTest, 'BT999', 1)['error']
        === 'Sản phẩm không tồn tại hoặc đã bị xóa.');
    check('add_bien_the_rong', addToCart($pdo, $maKHTest, '', 1)['error']
        === 'Vui lòng chọn Màu sắc và Kích cỡ trước khi thêm vào giỏ hàng.');
    check('add_kh_rong', addToCart($pdo, '', 'BT007', 1)['error'] === 'Mã khách hàng không hợp lệ.');
    check('add_injection', addToCart($pdo, $maKHTest, "BT007' OR '1'='1", 1)['error']
        === 'Sản phẩm không tồn tại hoặc đã bị xóa.');

    // Thêm biến thể thứ 2 (BT005 tồn 20) → giỏ có 2 dòng.
    $r = addToCart($pdo, $maKHTest, 'BT005', 1);
    check('add_bien_the_2_ok', $r['error'] === '' && $r['so_luong'] === 1);
    check('gio_2_dong', count(getCartByCustomer($pdo, $maKHTest)) === 2);
    check('tong_so_luong_16', getCartTotalItems($pdo, $maKHTest) === 16);
    check('tong_tien_10365000', getCartTotalAmount($pdo, $maKHTest) === 15 * 640000 + 765000);

    /* ============================================================
     * 4. updateCartItem
     * ============================================================ */
    check('update_so_luong_0', updateCartItem($pdo, $maKHTest, 'BT007', 0)['error'] !== '');
    check('update_so_luong_am', updateCartItem($pdo, $maKHTest, 'BT007', -1)['error'] !== '');
    check('update_vuot_ton', updateCartItem($pdo, $maKHTest, 'BT007', 16)['error']
        === 'Chỉ còn 15 đôi trong kho cho sản phẩm này.');
    check('update_bien_tren', updateCartItem($pdo, $maKHTest, 'BT007', 15)['error'] === ''
        && updateCartItem($pdo, $maKHTest, 'BT007', 15)['so_luong'] === 15);
    check('update_giam_ok', updateCartItem($pdo, $maKHTest, 'BT007', 12)['error'] === ''
        && getCartTotalItems($pdo, $maKHTest) === 13);
    check('update_bien_the_ao', updateCartItem($pdo, $maKHTest, 'BT999', 1)['error']
        === 'Sản phẩm không tồn tại hoặc đã bị xóa.');
    check('update_bien_the_khong_trong_gio', updateCartItem($pdo, $maKHTest, 'BT001', 1)['error']
        === 'Sản phẩm không có trong giỏ hàng.');
    check('update_kh_rong', updateCartItem($pdo, '', 'BT007', 1)['error'] === 'Mã khách hàng không hợp lệ.');

    /* ============================================================
     * 5. removeCartItem
     * ============================================================ */
    $r = removeCartItem($pdo, $maKHTest, 'BT005');
    check('remove_ok', $r['error'] === '');
    check('remove_con_lai_1_dong', count(getCartByCustomer($pdo, $maKHTest)) === 1
        && getCartTotalItems($pdo, $maKHTest) === 12
        && getCartTotalAmount($pdo, $maKHTest) === 12 * 640000);
    check('remove_lan_2_loi', removeCartItem($pdo, $maKHTest, 'BT005')['error']
        === 'Sản phẩm không có trong giỏ hàng.');
    check('remove_bien_the_ao', removeCartItem($pdo, $maKHTest, 'BT999')['error']
        === 'Sản phẩm không có trong giỏ hàng.');
    check('remove_bien_the_rong', removeCartItem($pdo, $maKHTest, '')['error']
        === 'Mã biến thể sản phẩm không hợp lệ.');
    // Không đụng giỏ mẫu.
    check('kh001_van_1_dong', count(getCartByCustomer($pdo, 'KH001')) === 1);

    /* ============================================================
     * 6. clearCart
     * ============================================================ */
    check('clear_ok', clearCart($pdo, $maKHTest)['error'] === '');
    check('clear_gio_rong', getCartByCustomer($pdo, $maKHTest) === []
        && getCartTotalItems($pdo, $maKHTest) === 0
        && getCartTotalAmount($pdo, $maKHTest) === 0);
    check('clear_lan_2_van_ok', clearCart($pdo, $maKHTest)['error'] === '');
    check('clear_kh_rong', clearCart($pdo, '')['error'] === 'Mã khách hàng không hợp lệ.');

    /* ============================================================
     * 7. Biến thể SoLuongTon = 0 → "đã hết hàng"
     * ============================================================ */
    $r = addCategory($pdo, 'DM Test US06', '');
    check('tao_dm_test', $r['error'] === '');
    $maDM = $r['ma_dm'];

    $r = saveProduct($pdo, [
        'ma_sp' => '', 'ma_dm' => $maDM, 'ten_sp' => 'SP Test US06',
        'thuong_hieu' => '', 'gia_ban' => '100000', 'mo_ta' => '', 'trang_thai' => '',
    ]);
    check('tao_sp_test', $r['error'] === '');
    $maSP = $r['ma_sp'];

    $r = addVariant($pdo, $maSP, 'M04', 'S38', 'TESTUS06SKU', 0);
    check('tao_bien_the_ton_0', $r['error'] === '');

    $v = getVariantByAttributes($pdo, $maSP, 'M04', 'S38');
    $maBienTheHet = $v !== false ? $v['MaBienThe'] : '';

    $r = addToCart($pdo, $maKHTest, $maBienTheHet, 1);
    check('add_ton_0_het_hang', $r['error'] === 'Sản phẩm này đã hết hàng.');
    check('add_ton_0_khong_vao_gio', getCartByCustomer($pdo, $maKHTest) === []);

    /* ============================================================
     * 8. Hồi quy: dữ liệu mẫu + các US trước không bị ảnh hưởng
     * ============================================================ */
    $nowCart = $pdo->query('SELECT MaKH, MaBienThe, SoLuong FROM GIOHANG ORDER BY MaKH, MaBienThe')
        ->fetchAll(PDO::FETCH_ASSOC);
    check('gio_mau_nguyen_van', $nowCart === $sampleCart);
    check('san_pham_mau_con_day_du', (int)$pdo->query(
        "SELECT COUNT(*) FROM SANPHAM WHERE MaSP IN ('SP001','SP002','SP003','SP004','SP005')"
    )->fetchColumn() === 5);
    check('tai_khoan_mau_nguyen_van', (int)$pdo->query('SELECT COUNT(*) FROM TAIKHOAN')->fetchColumn() === 7);

    // header_client dùng getCartTotalItems() → khớp với session badge.
    check('header_badge_kh001', getCartTotalItems($pdo, 'KH001') === 1);

    // cartResult trả đúng shape.
    $shape = cartResult('Lỗi', 5);
    check('cart_result_shape', array_keys($shape) === ['error', 'so_luong']
        && $shape['error'] === 'Lỗi' && $shape['so_luong'] === 5);
} catch (Throwable $e) {
    $fails++;
    echo '[FAIL] Ngoại lệ không mong muốn: ' . $e->getMessage() . PHP_EOL;
} finally {
    /* ---------- DỌN DỮ LIỆU TEST (bắt buộc theo AGENTS §11) ---------- */
    try {
        if ($maKHTest !== null) {
            $pdo->prepare('DELETE FROM GIOHANG WHERE MaKH = ?')->execute([$maKHTest]);
            $pdo->prepare('DELETE FROM KHACHHANG WHERE MaKH = ?')->execute([$maKHTest]);
        }
        if ($maSP !== null) {
            $pdo->prepare('DELETE FROM BIENTHE_SANPHAM WHERE MaSP = ?')->execute([$maSP]);
            $pdo->prepare('DELETE FROM HINHANH_SANPHAM WHERE MaSP = ?')->execute([$maSP]);
            $pdo->prepare('DELETE FROM SANPHAM WHERE MaSP = ?')->execute([$maSP]);
        }
        if ($maDM !== null) {
            $pdo->prepare('DELETE FROM DANHMUC WHERE MaDM = ?')->execute([$maDM]);
        }

        $left = [
            'GIOHANG'   => $pdo->query('SELECT MaKH, MaBienThe, SoLuong FROM GIOHANG ORDER BY MaKH, MaBienThe')
                ->fetchAll(PDO::FETCH_ASSOC),
            'KHACHHANG' => (int)$pdo->query('SELECT COUNT(*) FROM KHACHHANG')->fetchColumn(),
            'SANPHAM'   => (int)$pdo->query('SELECT COUNT(*) FROM SANPHAM')->fetchColumn(),
            'BIENTHE'   => (int)$pdo->query('SELECT COUNT(*) FROM BIENTHE_SANPHAM')->fetchColumn(),
            'HINHANH'   => (int)$pdo->query('SELECT COUNT(*) FROM HINHANH_SANPHAM')->fetchColumn(),
            'DANHMUC'   => (int)$pdo->query('SELECT COUNT(*) FROM DANHMUC')->fetchColumn(),
            'MAUSAC'    => (int)$pdo->query('SELECT COUNT(*) FROM MAUSAC')->fetchColumn(),
            'KICHTHUOC' => (int)$pdo->query('SELECT COUNT(*) FROM KICHTHUOC')->fetchColumn(),
            'TAIKHOAN'  => (int)$pdo->query('SELECT COUNT(*) FROM TAIKHOAN')->fetchColumn(),
        ];
        $cleanOk = $left['GIOHANG'] === $sampleCart
            && $left['KHACHHANG'] === 4
            && $left['SANPHAM'] === 13
            && $left['BIENTHE'] === 30
            && $left['HINHANH'] === 15
            && $left['DANHMUC'] === 5
            && $left['MAUSAC'] === 8
            && $left['KICHTHUOC'] === 13
            && $left['TAIKHOAN'] === 7;
        check('cleanup_ve_du_lieu_mau', $cleanOk);
        echo 'CLEANUP: ' . json_encode($left, JSON_UNESCAPED_UNICODE)
            . ($cleanOk ? " (đúng dữ liệu mẫu)\n" : " (KHÔNG khớp)\n");
    } catch (PDOException $e) {
        echo '[WARN] Cleanup lỗi: ' . $e->getMessage() . PHP_EOL;
    }
}

echo "\nKẾT QUẢ: $passes passed, $fails failed.\n";
exit($fails > 0 ? 1 : 0);

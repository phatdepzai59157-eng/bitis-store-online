<?php
/**
 * tests/test_us16_us17.php
 * Kiểm thử US16 + US17 (Sprint 3) – models/order_model.php:
 *   - getAdminOrders()            (danh sách đơn cho admin + bộ lọc loại/trạng thái/từ khóa)
 *   - updateOnlineOrderStatus()   (Transaction: duyệt đơn TRỪ kho, chuyển trạng thái,
 *                                  chốt THANHTOAN, hủy đơn CỘNG HOÀN kho theo AGENTS §11)
 * Kịch bản bắt buộc: DH002 "Chờ xác nhận" → "Đã xác nhận" (BT006 18 → 16)
 *                    → "Đã hủy" (BT006 cộng hoàn về 18), KHÔNG để lại dấu vết.
 * Chạy:  php tests/test_us16_us17.php
 * Tự động khôi phục dữ liệu mẫu ở cuối script (try/finally) – theo AGENTS §11.
 */

$root = dirname(__DIR__);
require_once $root . '/config/db.php';
require_once $root . '/config/constants.php';
require_once $root . '/includes/helpers.php';
require_once $root . '/models/cart_model.php';
require_once $root . '/models/order_model.php';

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

/** Đọc 1 cột từ 1 bảng theo khóa chính (test helper). */
function colVal(PDO $pdo, string $table, string $pk, string $value, string $col): string
{
    $stmt = $pdo->prepare("SELECT `{$col}` FROM `{$table}` WHERE `{$pk}` = ? LIMIT 1");
    $stmt->execute([$value]);
    $v = $stmt->fetchColumn();

    return $v === false ? '' : (string)$v;
}

/** Trạng thái 1 hóa đơn (test helper). */
function hdStatus(PDO $pdo, string $maHD): string
{
    return colVal($pdo, 'HOADON', 'MaHD', $maHD, 'TrangThai');
}

/** SoLuongTon 1 biến thể (test helper). */
function stockOf(PDO $pdo, string $maBienThe): int
{
    return (int)colVal($pdo, 'BIENTHE_SANPHAM', 'MaBienThe', $maBienThe, 'SoLuongTon');
}

const TEST_MA_KH = 'KHTEST16';

$maKHTest    = null;
$createdMaHD = [];

// ---------- Ảnh chụp dữ liệu mẫu (phải giữ nguyên tuyệt đối) ----------
$sampleCount = [
    'HOADON'    => (int)$pdo->query('SELECT COUNT(*) FROM HOADON')->fetchColumn(),
    'CHITIET'   => (int)$pdo->query('SELECT COUNT(*) FROM CHITIETHOADON')->fetchColumn(),
    'THANHTOAN' => (int)$pdo->query('SELECT COUNT(*) FROM THANHTOAN')->fetchColumn(),
    'KHACHHANG' => (int)$pdo->query('SELECT COUNT(*) FROM KHACHHANG')->fetchColumn(),
    'KHUYENMAI' => (int)$pdo->query('SELECT COUNT(*) FROM KHUYENMAI')->fetchColumn(),
];
$stockSnapshot = $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
    ->fetchAll(PDO::FETCH_KEY_PAIR);
$sampleStatus = $pdo->query('SELECT MaHD, TrangThai FROM HOADON ORDER BY MaHD')
    ->fetchAll(PDO::FETCH_KEY_PAIR);
$sampleMaNV = $pdo->query('SELECT MaHD, MaNV FROM HOADON ORDER BY MaHD')
    ->fetchAll(PDO::FETCH_KEY_PAIR);
$sampleCart = $pdo->query('SELECT MaKH, MaBienThe, SoLuong FROM GIOHANG ORDER BY MaKH, MaBienThe')
    ->fetchAll(PDO::FETCH_ASSOC);
$sampleDh002Pay = $pdo->query("SELECT TrangThai, NgayThanhToan FROM THANHTOAN WHERE MaHD = 'DH002'")
    ->fetch(PDO::FETCH_ASSOC);

try {
    /* ============================================================
     * 1. getAdminOrders – dữ liệu mẫu & bộ lọc (DB còn nguyên)
     * ============================================================ */
    $all = getAdminOrders($pdo);
    check('all_5_don_mau', count($all) === 5
        && array_column($all, 'MaHD') === ['DH002', 'DH001', 'HD003', 'HD002', 'HD001']); // NgayLap DESC

    $dh002 = null;
    $dh001 = null;
    foreach ($all as $row) {
        if ($row['MaHD'] === 'DH002') {
            $dh002 = $row;
        }
        if ($row['MaHD'] === 'DH001') {
            $dh001 = $row;
        }
    }
    check('dh002_fields', $dh002 !== null
        && $dh002['TenKhach'] === 'Lê Hoàng Cường'
        && $dh002['SoDienThoaiKhach'] === '0965432109'
        && $dh002['TenNhanVien'] === null
        && $dh002['LoaiHoaDon'] === 'Trực tuyến'
        && $dh002['TrangThai'] === 'Chờ xác nhận'
        && $dh002['PhuongThucTT'] === 'Chuyển khoản'
        && $dh002['TrangThaiThanhToan'] === 'Chưa thanh toán'
        && (int)$dh002['TongTien'] === 1798000
        && (int)$dh002['SoLuongSanPham'] === 2
        && (int)$dh002['SoDongSanPham'] === 1
        && $dh002['DiaChiGiaoHang'] !== ''
        && $dh002['MaCode'] === null);

    check('dh001_fields', $dh001 !== null
        && $dh001['TenKhach'] === 'Nguyễn Văn An'
        && $dh001['TenNhanVien'] === 'Phạm Minh Anh'
        && $dh001['TrangThaiThanhToan'] === 'Đã thanh toán'
        && $dh001['MaCode'] === 'BITIS10'
        && $dh001['TrangThai'] === 'Hoàn thành');

    $posOrders = getAdminOrders($pdo, ['loai_hoa_don' => ORDER_TYPE_POS]);
    check('loc_tai_quay_3_don', count($posOrders) === 3
        && array_column($posOrders, 'MaHD') === ['HD003', 'HD002', 'HD001']);

    $onlineOrders = getAdminOrders($pdo, ['loai_hoa_don' => ORDER_TYPE_ONLINE]);
    check('loc_truc_tuyen_2_don', count($onlineOrders) === 2
        && array_column($onlineOrders, 'MaHD') === ['DH002', 'DH001']);

    $pending = getAdminOrders($pdo, ['trang_thai' => ORDER_STATUS_PENDING]);
    check('loc_cho_xac_nhan', count($pending) === 1 && $pending[0]['MaHD'] === 'DH002');

    $combined = getAdminOrders($pdo, ['loai_hoa_don' => ORDER_TYPE_ONLINE, 'trang_thai' => ORDER_STATUS_PENDING]);
    check('loc_ket_hop', count($combined) === 1 && $combined[0]['MaHD'] === 'DH002');

    check('loc_kw_mahd', count(getAdminOrders($pdo, ['kw' => 'DH001'])) === 1);
    check('loc_kw_sdt_day_du', count(getAdminOrders($pdo, ['kw' => '0965432109'])) === 1);
    check('loc_kw_sdt_mot_phan', count(getAdminOrders($pdo, ['kw' => '09128000'])) === 1); // KH001 → HD003
    check('loc_kw_khong_khop', getAdminOrders($pdo, ['kw' => 'KHONGCONAY']) === []);
    check('loc_kw_injection', getAdminOrders($pdo, ['kw' => "DH001' OR '1'='1"]) === []);
    check('loc_kw_qua_dai', getAdminOrders($pdo, ['kw' => str_repeat('A', 150)]) === []);
    check('loc_loai_sai', getAdminOrders($pdo, ['loai_hoa_don' => 'XXX']) === []);

    /* ============================================================
     * 2. Tạo khách test + 4 đơn Online "Chờ xác nhận"
     * ============================================================ */
    $stmt = $pdo->prepare('INSERT INTO KHACHHANG (MaKH, HoTen, SoDienThoai, Email, DiaChi)
                           VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([TEST_MA_KH, 'Khách Test US16', '0900000016',
        'testus16@example.com', '16 Hải Thượng Lãn Ông, TP. Huế']);
    $maKHTest = TEST_MA_KH;

    // Đơn A – dùng cho vòng đời Đã xác nhận → Đang giao → Hoàn thành.
    check('cart_a', addToCart($pdo, $maKHTest, 'BT007', 1)['error'] === '');
    $rA = createOnlineOrder($pdo, $maKHTest, 'Địa chỉ test A', PAYMENT_METHOD_COD);
    $createdMaHD[] = $rA['ma_hd'];
    check('don_a_tao', $rA['error'] === '' && hdStatus($pdo, $rA['ma_hd']) === ORDER_STATUS_PENDING);

    // Đơn B – hủy lúc "Chờ xác nhận" (KHÔNG đổi kho).
    check('cart_b', addToCart($pdo, $maKHTest, 'BT001', 1)['error'] === '');
    $rB = createOnlineOrder($pdo, $maKHTest, 'Địa chỉ test B', PAYMENT_METHOD_COD);
    $createdMaHD[] = $rB['ma_hd'];
    check('don_b_tao', $rB['error'] === '' && hdStatus($pdo, $rB['ma_hd']) === ORDER_STATUS_PENDING);

    // Đơn C – duyệt rồi hủy lúc "Đã xác nhận" (CỘNG HOÀN kho).
    check('cart_c', addToCart($pdo, $maKHTest, 'BT002', 1)['error'] === '');
    $rC = createOnlineOrder($pdo, $maKHTest, 'Địa chỉ test C', PAYMENT_METHOD_COD);
    $createdMaHD[] = $rC['ma_hd'];
    check('don_c_tao', $rC['error'] === '');

    // Đơn D – kiểm thiếu kho rồi hủy lúc "Đang giao" (CỘNG HOÀN kho).
    check('cart_d', addToCart($pdo, $maKHTest, 'BT003', 1)['error'] === '');
    $rD = createOnlineOrder($pdo, $maKHTest, 'Địa chỉ test D', PAYMENT_METHOD_COD);
    $createdMaHD[] = $rD['ma_hd'];
    check('don_d_tao', $rD['error'] === '');

    /* ============================================================
     * 3. validate đầu vào & chuyển trạng thái bất hợp lệ
     * ============================================================ */
    $r = updateOnlineOrderStatus($pdo, '', ORDER_STATUS_CONFIRMED, 'NV002');
    check('loi_ma_don_rong', $r['error'] !== '' && str_contains($r['error'], 'Mã đơn hàng'));

    $r = updateOnlineOrderStatus($pdo, 'DH999', ORDER_STATUS_CONFIRMED, 'NV002');
    check('loi_khong_ton_tai', $r['error'] !== '' && str_contains($r['error'], 'không tồn tại'));

    $r = updateOnlineOrderStatus($pdo, 'DH002', ORDER_STATUS_CONFIRMED, '');
    check('loi_thieu_ma_nv', $r['error'] !== '' && str_contains($r['error'], 'nhân viên'));

    $r = updateOnlineOrderStatus($pdo, 'DH002', ORDER_STATUS_CONFIRMED, 'NV999');
    check('loi_ma_nv_ao', $r['error'] !== '' && str_contains($r['error'], 'không tồn tại'));

    $r = updateOnlineOrderStatus($pdo, 'DH002', 'Xyz', 'NV002');
    check('loi_trang_thai_sai', $r['error'] !== '' && str_contains($r['error'], 'không hợp lệ'));

    $r = updateOnlineOrderStatus($pdo, $rB['ma_hd'], ORDER_STATUS_SHIPPING, 'NV002');
    check('loi_cho_xac_nhan_sang_dang_giao', $r['error'] !== ''
        && str_contains($r['error'], 'Không thể chuyển')
        && hdStatus($pdo, $rB['ma_hd']) === ORDER_STATUS_PENDING);

    $r = updateOnlineOrderStatus($pdo, $rB['ma_hd'], ORDER_STATUS_COMPLETED, 'NV002');
    check('loi_cho_xac_nhan_sang_hoan_thanh', $r['error'] !== ''
        && hdStatus($pdo, $rB['ma_hd']) === ORDER_STATUS_PENDING);

    $r = updateOnlineOrderStatus($pdo, $rB['ma_hd'], ORDER_STATUS_PENDING, 'NV002');
    check('loi_trang_thai_giong_nhau', $r['error'] !== ''
        && str_contains($r['error'], 'đang ở trạng thái'));

    /* ============================================================
     * 4. US16 – duyệt đơn A: TRỪ kho
     * ============================================================ */
    $bt007Before = stockOf($pdo, 'BT007');   // 15

    $r = updateOnlineOrderStatus($pdo, $rA['ma_hd'], ORDER_STATUS_CONFIRMED, 'NV002');
    check('us16_duyet_ok', $r['error'] === ''
        && $r['ma_hd'] === $rA['ma_hd']
        && $r['trang_thai'] === ORDER_STATUS_CONFIRMED);
    check('us16_db_trang_thai', hdStatus($pdo, $rA['ma_hd']) === ORDER_STATUS_CONFIRMED);
    check('us16_db_ma_nv_duyet', colVal($pdo, 'HOADON', 'MaHD', $rA['ma_hd'], 'MaNV') === 'NV002');
    check('us16_tru_kho', stockOf($pdo, 'BT007') === $bt007Before - 1);
    check('us16_chua_chot_thanh_toan', colVal($pdo, 'THANHTOAN', 'MaHD', $rA['ma_hd'], 'TrangThai')
        === PAYMENT_STATUS_UNPAID);

    $r = updateOnlineOrderStatus($pdo, $rA['ma_hd'], ORDER_STATUS_CONFIRMED, 'NV002');
    check('us16_duyet_lai_loi', $r['error'] !== '' && str_contains($r['error'], 'đang ở trạng thái'));

    /* ============================================================
     * 5. US17 – A: Đang giao → Hoàn thành (chốt THANHTOAN)
     * ============================================================ */
    $r = updateOnlineOrderStatus($pdo, $rA['ma_hd'], ORDER_STATUS_SHIPPING, 'NV002');
    check('us17_sang_dang_giao', $r['error'] === ''
        && hdStatus($pdo, $rA['ma_hd']) === ORDER_STATUS_SHIPPING
        && stockOf($pdo, 'BT007') === $bt007Before - 1);   // kho đã trừ ở US16, không trừ nữa

    $r = updateOnlineOrderStatus($pdo, $rA['ma_hd'], ORDER_STATUS_COMPLETED, 'NV002');
    check('us17_hoan_thanh', $r['error'] === ''
        && hdStatus($pdo, $rA['ma_hd']) === ORDER_STATUS_COMPLETED);
    check('us17_chot_thanh_toan', colVal($pdo, 'THANHTOAN', 'MaHD', $rA['ma_hd'], 'TrangThai')
        === PAYMENT_STATUS_PAID
        && colVal($pdo, 'THANHTOAN', 'MaHD', $rA['ma_hd'], 'NgayThanhToan') !== '');

    $r = updateOnlineOrderStatus($pdo, $rA['ma_hd'], ORDER_STATUS_SHIPPING, 'NV002');
    check('us17_hoan_thanh_khong_doi_nua', $r['error'] !== ''
        && str_contains($r['error'], 'đã hoàn thành')
        && hdStatus($pdo, $rA['ma_hd']) === ORDER_STATUS_COMPLETED);

    $r = updateOnlineOrderStatus($pdo, $rA['ma_hd'], ORDER_STATUS_CANCELLED, 'NV002');
    check('us17_hoan_thanh_khong_huy_duoc', $r['error'] !== ''
        && hdStatus($pdo, $rA['ma_hd']) === ORDER_STATUS_COMPLETED);

    /* ============================================================
     * 6. US17 – hủy đơn B lúc "Chờ xác nhận": KHÔNG đổi kho
     * ============================================================ */
    $stockBeforeB = $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
        ->fetchAll(PDO::FETCH_KEY_PAIR);

    $r = updateOnlineOrderStatus($pdo, $rB['ma_hd'], ORDER_STATUS_CANCELLED, 'NV002');
    check('us17_huy_cho_xac_nhan', $r['error'] === ''
        && $r['trang_thai'] === ORDER_STATUS_CANCELLED
        && hdStatus($pdo, $rB['ma_hd']) === ORDER_STATUS_CANCELLED);

    $stockAfterB = $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    check('us17_huy_cho_xac_nhan_khong_doi_kho', $stockAfterB === $stockBeforeB);

    check('us17_huy_khong_dot_phap_thanh_toan', colVal($pdo, 'THANHTOAN', 'MaHD', $rB['ma_hd'], 'TrangThai')
        === PAYMENT_STATUS_UNPAID
        && colVal($pdo, 'THANHTOAN', 'MaHD', $rB['ma_hd'], 'NgayThanhToan') === '');

    $r = updateOnlineOrderStatus($pdo, $rB['ma_hd'], ORDER_STATUS_CONFIRMED, 'NV002');
    check('us17_da_huy_khong_duyet_duoc', $r['error'] !== ''
        && str_contains($r['error'], 'đã bị hủy')
        && hdStatus($pdo, $rB['ma_hd']) === ORDER_STATUS_CANCELLED);

    /* ============================================================
     * 7. US16 + US17 – duyệt đơn C rồi hủy lúc "Đã xác nhận": CỘNG HOÀN kho
     * ============================================================ */
    $bt002Before = stockOf($pdo, 'BT002');   // 39

    $r = updateOnlineOrderStatus($pdo, $rC['ma_hd'], ORDER_STATUS_CONFIRMED, 'NV003');
    check('us16_duyet_c', $r['error'] === '' && stockOf($pdo, 'BT002') === $bt002Before - 1);

    $r = updateOnlineOrderStatus($pdo, $rC['ma_hd'], ORDER_STATUS_CANCELLED, 'NV003');
    check('us17_huy_da_xac_nhan', $r['error'] === ''
        && hdStatus($pdo, $rC['ma_hd']) === ORDER_STATUS_CANCELLED
        && stockOf($pdo, 'BT002') === $bt002Before);   // cộng hoàn 1

    /* ============================================================
     * 8. US16 – thiếu kho: rollBack + báo rõ Mã SKU
     * ============================================================ */
    // Đẩy số lượng dòng của đơn D vượt tồn kho thực (BT003 = 29).
    $pdo->prepare('UPDATE CHITIETHOADON SET SoLuong = 9999 WHERE MaHD = ?')
        ->execute([$rD['ma_hd']]);

    $bt003Before = stockOf($pdo, 'BT003');   // 29

    $r = updateOnlineOrderStatus($pdo, $rD['ma_hd'], ORDER_STATUS_CONFIRMED, 'NV002');
    check('us16_thieu_kho_loi', $r['error'] !== ''
        && str_contains($r['error'], 'BEW006600DEN37')
        && str_contains($r['error'], 'không đủ'));
    check('us16_thieu_kho_rollback', hdStatus($pdo, $rD['ma_hd']) === ORDER_STATUS_PENDING
        && stockOf($pdo, 'BT003') === $bt003Before);

    // Trả lại số lượng thật → duyệt rồi hủy lúc "Đang giao" (cộng hoàn).
    $pdo->prepare('UPDATE CHITIETHOADON SET SoLuong = 1 WHERE MaHD = ?')
        ->execute([$rD['ma_hd']]);

    $r = updateOnlineOrderStatus($pdo, $rD['ma_hd'], ORDER_STATUS_CONFIRMED, 'NV002');
    check('us16_duyet_d_sau_khi_du_kho', $r['error'] === ''
        && stockOf($pdo, 'BT003') === $bt003Before - 1);

    $r = updateOnlineOrderStatus($pdo, $rD['ma_hd'], ORDER_STATUS_SHIPPING, 'NV002');
    check('us17_d_sang_dang_giao', $r['error'] === '');

    $r = updateOnlineOrderStatus($pdo, $rD['ma_hd'], ORDER_STATUS_CANCELLED, 'NV002');
    check('us17_huy_dang_giao_cong_hoan', $r['error'] === ''
        && hdStatus($pdo, $rD['ma_hd']) === ORDER_STATUS_CANCELLED
        && stockOf($pdo, 'BT003') === $bt003Before);

    /* ============================================================
     * 9. KỊCH BẢN BẮT BUỘC – DH002: duyệt (trừ BT006) rồi hủy (cộng hoàn)
     * ============================================================ */
    $bt006Before = stockOf($pdo, 'BT006');   // 18
    check('dh002_ban_dau_cho_xac_nhan', hdStatus($pdo, 'DH002') === ORDER_STATUS_PENDING
        && $bt006Before === 18);

    $r = updateOnlineOrderStatus($pdo, 'DH002', ORDER_STATUS_CONFIRMED, 'NV002');
    check('dh002_duyet_ok', $r['error'] === '' && $r['trang_thai'] === ORDER_STATUS_CONFIRMED);
    check('dh002_tru_kho_bt006', stockOf($pdo, 'BT006') === 16);
    check('dh002_db_da_xac_nhan', hdStatus($pdo, 'DH002') === ORDER_STATUS_CONFIRMED
        && colVal($pdo, 'HOADON', 'MaHD', 'DH002', 'MaNV') === 'NV002');

    $r = updateOnlineOrderStatus($pdo, 'DH002', ORDER_STATUS_CANCELLED, 'NV002');
    check('dh002_huy_ok', $r['error'] === '' && $r['trang_thai'] === ORDER_STATUS_CANCELLED);
    check('dh002_cong_hoan_bt006', stockOf($pdo, 'BT006') === 18);
    check('dh002_thanh_toan_khong_doi', colVal($pdo, 'THANHTOAN', 'MaHD', 'DH002', 'TrangThai')
        === PAYMENT_STATUS_UNPAID
        && colVal($pdo, 'THANHTOAN', 'MaHD', 'DH002', 'NgayThanhToan') === '');
} catch (Throwable $e) {
    $fails++;
    echo '[FAIL] Ngoại lệ không mong muốn: ' . $e->getMessage() . PHP_EOL;
} finally {
    /* ---------- KHÔI PHỤC DỮ LIỆU MẪU (bắt buộc theo AGENTS §11) ---------- */
    try {
        // 1) DH002 về đúng trạng thái & nhân viên mẫu ban đầu.
        $pdo->prepare("UPDATE HOADON SET TrangThai = 'Chờ xác nhận', MaNV = NULL WHERE MaHD = 'DH002'")
            ->execute();

        // 2) Xóa đơn test (con trước, mẹ sau – không phụ thuộc ON DELETE CASCADE).
        foreach (array_filter($createdMaHD) as $maHD) {
            foreach (['CHITIETHOADON', 'THANHTOAN', 'HOADON'] as $tbl) {
                $pdo->prepare("DELETE FROM {$tbl} WHERE MaHD = ?")->execute([$maHD]);
            }
        }

        // 3) Xóa khách test (giỏ hàng đã tự xóa khi tạo đơn, xóa lại cho chắc).
        if ($maKHTest !== null) {
            $pdo->prepare('DELETE FROM GIOHANG WHERE MaKH = ?')->execute([$maKHTest]);
            $pdo->prepare('DELETE FROM KHACHHANG WHERE MaKH = ?')->execute([$maKHTest]);
        }

        // 4) Trả tồn kho đúng bằng ảnh chụp ban đầu.
        foreach ($stockSnapshot as $maBienThe => $ton) {
            $pdo->prepare('UPDATE BIENTHE_SANPHAM SET SoLuongTon = ? WHERE MaBienThe = ?')
                ->execute([$ton, $maBienThe]);
        }

        // Verify.
        $left = [
            'HOADON'    => (int)$pdo->query('SELECT COUNT(*) FROM HOADON')->fetchColumn(),
            'CHITIET'   => (int)$pdo->query('SELECT COUNT(*) FROM CHITIETHOADON')->fetchColumn(),
            'THANHTOAN' => (int)$pdo->query('SELECT COUNT(*) FROM THANHTOAN')->fetchColumn(),
            'KHACHHANG' => (int)$pdo->query('SELECT COUNT(*) FROM KHACHHANG')->fetchColumn(),
            'KHUYENMAI' => (int)$pdo->query('SELECT COUNT(*) FROM KHUYENMAI')->fetchColumn(),
        ];
        $stockLeft = $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        $statusLeft = $pdo->query('SELECT MaHD, TrangThai FROM HOADON ORDER BY MaHD')
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        $maNVLeft = $pdo->query('SELECT MaHD, MaNV FROM HOADON ORDER BY MaHD')
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        $cartLeft = $pdo->query('SELECT MaKH, MaBienThe, SoLuong FROM GIOHANG ORDER BY MaKH, MaBienThe')
            ->fetchAll(PDO::FETCH_ASSOC);
        $dh002PayLeft = $pdo->query("SELECT TrangThai, NgayThanhToan FROM THANHTOAN WHERE MaHD = 'DH002'")
            ->fetch(PDO::FETCH_ASSOC);

        $cleanOk = $left === $sampleCount
            && $stockLeft === $stockSnapshot
            && $statusLeft === $sampleStatus
            && $maNVLeft === $sampleMaNV
            && $cartLeft === $sampleCart
            && $dh002PayLeft == $sampleDh002Pay;
        check('cleanup_ve_du_lieu_mau', $cleanOk);
        echo 'CLEANUP: ' . json_encode($left, JSON_UNESCAPED_UNICODE)
            . ' | DH002=' . ($statusLeft['DH002'] ?? '?')
            . ' | kho=' . json_encode($stockLeft)
            . ($cleanOk ? " (đúng dữ liệu mẫu)\n" : " (KHÔNG khớp)\n");
    } catch (PDOException $e) {
        echo '[WARN] Cleanup lỗi: ' . $e->getMessage() . PHP_EOL;
    }
}

echo "\nKẾT QUẢ: $passes passed, $fails failed.\n";
exit($fails > 0 ? 1 : 0);

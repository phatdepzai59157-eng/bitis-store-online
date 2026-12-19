<?php
/**
 * tests/test_us09_us10.php
 * Kiểm thử US09 + US10 (Sprint 2):
 *   US09 – models/order_model.php:
 *     - getOrdersByCustomer()          (danh sách đơn + THANHTOAN + khuyến mãi + tổng SL)
 *     - getOrderDetailForCustomer()    (chỉ xem được đơn của chính mình)
 *     - cancelPendingOrderByCustomer() (chỉ hủy đơn "Chờ xác nhận", KHÔNG đổi tồn kho)
 *   US10 – models/user_model.php:
 *     - updateCustomerProfile()        (validate + chặn trùng SoDienThoai)
 * Chạy:  php tests/test_us09_us10.php
 * Tự động xóa bản ghi test ở cuối script (try/finally) – theo AGENTS §11.
 */

$root = dirname(__DIR__);
require_once $root . '/config/db.php';
require_once $root . '/config/constants.php';
require_once $root . '/includes/helpers.php';
require_once $root . '/models/cart_model.php';
require_once $root . '/models/order_model.php';
require_once $root . '/models/user_model.php';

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

const TEST_MA_KH = 'KHTEST09';

$maKHTest    = null;
$createdMaHD = [];

// ---------- Ảnh chụp dữ liệu mẫu (phải giữ nguyên tuyệt đối) ----------
$sampleCart = $pdo->query('SELECT MaKH, MaBienThe, SoLuong FROM GIOHANG ORDER BY MaKH, MaBienThe')
    ->fetchAll(PDO::FETCH_ASSOC);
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
$sampleMaHD = array_keys($sampleStatus);

try {
    /* ============================================================
     * 1. getOrdersByCustomer – đơn của khách hàng mẫu
     * ============================================================ */
    $kh001Orders = getOrdersByCustomer($pdo, 'KH001');
    check('kh001_1_don', count($kh001Orders) === 1 && $kh001Orders[0]['MaHD'] === 'HD003');
    check('kh001_don_tai_quay', $kh001Orders[0]['LoaiHoaDon'] === 'Tại quầy'
        && $kh001Orders[0]['TrangThai'] === 'Hoàn thành'
        && $kh001Orders[0]['PhuongThucTT'] === 'Tiền mặt'
        && $kh001Orders[0]['TrangThaiThanhToan'] === 'Đã thanh toán'
        && (int)$kh001Orders[0]['TongTien'] === 360000
        && (int)$kh001Orders[0]['SoLuongSanPham'] === 1
        && (int)$kh001Orders[0]['SoDongSanPham'] === 1);

    $kh002Orders = getOrdersByCustomer($pdo, 'KH002');
    check('kh002_dh001_km', count($kh002Orders) === 1
        && $kh002Orders[0]['MaHD'] === 'DH001'
        && $kh002Orders[0]['TrangThai'] === 'Hoàn thành'
        && $kh002Orders[0]['MaCode'] === 'BITIS10'
        && $kh002Orders[0]['TenChuongTrinh'] === 'Giảm 10% Mua Sắm Trực Tuyến'
        && (int)$kh002Orders[0]['SoLuongSanPham'] === 1);

    $kh003Orders = getOrdersByCustomer($pdo, 'KH003');
    check('kh003_dh002_cho_xac_nhan', count($kh003Orders) === 1
        && $kh003Orders[0]['MaHD'] === 'DH002'
        && $kh003Orders[0]['TrangThai'] === 'Chờ xác nhận'
        && $kh003Orders[0]['LoaiHoaDon'] === 'Trực tuyến'
        && $kh003Orders[0]['PhuongThucTT'] === 'Chuyển khoản'
        && $kh003Orders[0]['TrangThaiThanhToan'] === 'Chưa thanh toán'
        && $kh003Orders[0]['NgayThanhToan'] === null
        && (int)$kh003Orders[0]['TongTien'] === 1530000
        && (int)$kh003Orders[0]['SoLuongSanPham'] === 2      // BT006 ×2
        && (int)$kh003Orders[0]['SoDongSanPham'] === 1);

    check('kh004_khong_don', getOrdersByCustomer($pdo, 'KH004') === []);
    check('kh_rong', getOrdersByCustomer($pdo, '') === []);
    check('kh_injection', getOrdersByCustomer($pdo, "KH003' OR '1'='1") === []);

    /* ============================================================
     * 2. getOrderDetailForCustomer – chỉ xem được đơn của chính mình
     * ============================================================ */
    $detail = getOrderDetailForCustomer($pdo, 'DH002', 'KH003');
    check('detail_co_don', $detail !== null && is_array($detail));
    check('detail_keys', $detail !== null && array_keys($detail) === ['ho_don', 'thanhtoan', 'khuyen_mai', 'chi_tiet']);

    $order = $detail['ho_don'];
    check('detail_hoadon', $order['MaHD'] === 'DH002'
        && $order['MaKH'] === 'KH003'
        && $order['MaNV'] === null
        && $order['MaKM'] === null
        && $order['LoaiHoaDon'] === 'Trực tuyến'
        && $order['TrangThai'] === 'Chờ xác nhận'
        && $order['DiaChiGiaoHang'] === '56 Bến Nghé, P. Phú Hội, TP. Huế'
        && (int)$order['TongTien'] === 1530000);

    $pay = $detail['thanhtoan'];
    check('detail_thanhtoan', $pay !== null
        && $pay['PhuongThucTT'] === 'Chuyển khoản'
        && (int)$pay['SoTien'] === 1530000
        && $pay['NgayThanhToan'] === null
        && $pay['TrangThai'] === 'Chưa thanh toán');

    check('detail_khuyenmai_null', $detail['khuyen_mai'] === null);

    $lines = $detail['chi_tiet'];
    check('detail_1_dong', count($lines) === 1);
    $line = $lines[0] ?? [];
    check('detail_dong_sp', ($line['MaBienThe'] ?? '') === 'BT006'
        && (int)($line['SoLuong'] ?? 0) === 2
        && (int)($line['DonGia'] ?? 0) === 765000
        && (int)($line['ChietKhau'] ?? 0) === 0
        && (int)($line['ThanhTien'] ?? 0) === 1530000);
    check('detail_ten_mau_size_sku', ($line['TenSP'] ?? '') !== ''
        && ($line['TenMau'] ?? '') !== ''
        && ($line['TenKT'] ?? '') === '39'
        && ($line['MaSKU'] ?? '') !== ''
        && ($line['MaSP'] ?? '') === 'SP001');

    // Khách khác không xem được đơn này.
    check('detail_sai_chu', getOrderDetailForCustomer($pdo, 'DH002', 'KH001') === null);
    check('detail_sai_chu_test', $maKHTest === null
        || getOrderDetailForCustomer($pdo, 'DH002', $maKHTest) === null);
    check('detail_khong_ton_tai', getOrderDetailForCustomer($pdo, 'DH999', 'KH003') === null);
    check('detail_ma_rong', getOrderDetailForCustomer($pdo, '', 'KH003') === null
        && getOrderDetailForCustomer($pdo, 'DH002', '') === null);
    check('detail_injection', getOrderDetailForCustomer($pdo, "DH002' OR '1'='1", 'KH003') === null);

    /* ============================================================
     * 3. TẠO KHÁCH HÀNG + 2 ĐƠN TEST
     * ============================================================ */
    $stmt = $pdo->prepare('INSERT INTO KHACHHANG (MaKH, HoTen, SoDienThoai, Email, DiaChi)
                           VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([TEST_MA_KH, 'Khách hàng Test US09', '0900000009',
        'testus09@example.com', '9 Hải Thượng Lãn Ông, TP. Huế']);
    $maKHTest = TEST_MA_KH;

    check('add_bt007', addToCart($pdo, $maKHTest, 'BT007', 1)['error'] === '');
    $r1 = createOnlineOrder($pdo, $maKHTest, 'Địa chỉ test 1', 'COD');
    $createdMaHD[] = $r1['ma_hd'];
    check('don_1_tao', $r1['error'] === '' && $r1['tong_tien'] === 640000);

    check('add_bt007_lan_2', addToCart($pdo, $maKHTest, 'BT007', 1)['error'] === '');
    $r2 = createOnlineOrder($pdo, $maKHTest, 'Địa chỉ test 2', 'Chuyển khoản');
    $createdMaHD[] = $r2['ma_hd'];
    check('don_2_tao', $r2['error'] === '' && $r2['ma_hd'] !== $r1['ma_hd']);

    $myOrders = getOrdersByCustomer($pdo, $maKHTest);
    check('2_don_moi_nhat_len_dau', count($myOrders) === 2
        && $myOrders[0]['MaHD'] === $r2['ma_hd']
        && $myOrders[1]['MaHD'] === $r1['ma_hd']);
    check('don_test_cho_xac_nhan', $myOrders[0]['TrangThai'] === 'Chờ xác nhận'
        && $myOrders[1]['TrangThai'] === 'Chờ xác nhận'
        && (int)$myOrders[0]['SoLuongSanPham'] === 1);

    /* ============================================================
     * 4. cancelPendingOrderByCustomer
     * ============================================================ */
    $stockBeforeCancel = $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
        ->fetchAll(PDO::FETCH_KEY_PAIR);

    $r = cancelPendingOrderByCustomer($pdo, $r1['ma_hd'], $maKHTest);
    check('cancel_ok', $r['error'] === ''
        && $r['ma_hd'] === $r1['ma_hd']
        && $r['trang_thai'] === 'Đã hủy');
    check('cancel_db_trang_thai', rowTrangThai($pdo, $r1['ma_hd']) === 'Đã hủy');

    $stockAfterCancel = $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    check('cancel_khong_doi_ton_kho', $stockAfterCancel === $stockBeforeCancel
        && (int)$stockAfterCancel['BT007'] === 15);

    // THANHTOAN không bị đổi (đơn hủy không phải thanh toán).
    $stmt = $pdo->prepare('SELECT TrangThai, NgayThanhToan FROM THANHTOAN WHERE MaHD = ?');
    $stmt->execute([$r1['ma_hd']]);
    $tt = $stmt->fetch();
    check('cancel_thanhtoan_nguyen', $tt !== false && $tt['TrangThai'] === 'Chưa thanh toán'
        && $tt['NgayThanhToan'] === null);

    // Vẫn xem được chi tiết đơn đã hủy.
    $detailDaHuy = getOrderDetailForCustomer($pdo, $r1['ma_hd'], $maKHTest);
    check('xem_don_da_huy', $detailDaHuy !== null
        && $detailDaHuy['ho_don']['TrangThai'] === 'Đã hủy');

    // Hủy lần 2 → chặn.
    $r = cancelPendingOrderByCustomer($pdo, $r1['ma_hd'], $maKHTest);
    check('cancel_lan_2_chan', $r['error'] === 'Chỉ có thể hủy đơn hàng đang ở trạng thái Chờ xác nhận.');

    // Người khác không hủy được đơn (cùng thông báo "không tồn tại").
    $r = cancelPendingOrderByCustomer($pdo, $r2['ma_hd'], 'KH001');
    check('cancel_sai_chu', $r['error'] === 'Đơn hàng không tồn tại.'
        && rowTrangThai($pdo, $r2['ma_hd']) === 'Chờ xác nhận');
    $r = cancelPendingOrderByCustomer($pdo, 'DH002', $maKHTest);
    check('cancel_don_nguoi_khac', $r['error'] === 'Đơn hàng không tồn tại.'
        && rowTrangThai($pdo, 'DH002') === 'Chờ xác nhận');   // mẫu không bị đụng
    $r = cancelPendingOrderByCustomer($pdo, 'DH999', $maKHTest);
    check('cancel_khong_ton_tai', $r['error'] === 'Đơn hàng không tồn tại.');

    // Validate đầu vào.
    check('cancel_ma_rong', cancelPendingOrderByCustomer($pdo, '', $maKHTest)['error']
        === 'Mã đơn hàng không hợp lệ.');
    check('cancel_kh_rong', cancelPendingOrderByCustomer($pdo, $r2['ma_hd'], '')['error']
        === 'Mã khách hàng không hợp lệ.');
    check('cancel_injection', cancelPendingOrderByCustomer($pdo, "DH002' OR '1'='1", 'KH003')['error']
        === 'Đơn hàng không tồn tại.');

    // Đơn mẫu không đổi trạng thái.
    check('mau_khong_bi_huy', $pdo->query("SELECT TrangThai FROM HOADON WHERE MaHD = 'DH002'")
        ->fetchColumn() === 'Chờ xác nhận'
        && $pdo->query("SELECT TrangThai FROM HOADON WHERE MaHD = 'DH001'")
            ->fetchColumn() === 'Hoàn thành');

    // Hủy nốt đơn thứ 2 → danh sách rỗng.
    $r = cancelPendingOrderByCustomer($pdo, $r2['ma_hd'], $maKHTest);
    check('cancel_don_2', $r['error'] === '');
    check('ds_don_sau_huy', count(getOrdersByCustomer($pdo, $maKHTest)) === 2
        && getOrdersByCustomer($pdo, $maKHTest)[0]['TrangThai'] === 'Đã hủy'
        && getOrdersByCustomer($pdo, $maKHTest)[1]['TrangThai'] === 'Đã hủy');

    check('cancel_result_shape', array_keys(cancelResult('Lỗi', 'DH009', 'Đã hủy'))
        === ['error', 'ma_hd', 'trang_thai']);

    /* ============================================================
     * 5. updateCustomerProfile (US10)
     * ============================================================ */
    check('upd_ma_kh_rong', updateCustomerProfile($pdo, '', 'Nguyễn Văn A', '0900000009', '', '')['error']
        === 'Mã khách hàng không hợp lệ.');

    check('upd_ten_rong', updateCustomerProfile($pdo, $maKHTest, '  ', '0900000009', '', '')['error']
        === 'Vui lòng nhập Họ tên.');
    check('upd_ten_qua_dai', updateCustomerProfile($pdo, $maKHTest, str_repeat('A', 101), '0900000009', '', '')['error']
        === 'Họ tên không được vượt quá 100 ký tự.');
    check('upd_sdt_rong', updateCustomerProfile($pdo, $maKHTest, 'Nguyễn Văn A', '', '', '')['error']
        === 'Vui lòng nhập Số điện thoại.');
    check('upd_sdt_sai', updateCustomerProfile($pdo, $maKHTest, 'Nguyễn Văn A', 'abc', '', '')['error']
        === 'Số điện thoại không hợp lệ (VD: 0905123456).');
    check('upd_email_sai', updateCustomerProfile($pdo, $maKHTest, 'Nguyễn Văn A', '0900000009', 'sai-email', '')['error']
        === 'Email không hợp lệ (VD: ten@gmail.com).');
    check('upd_dia_chi_qua_dai', updateCustomerProfile($pdo, $maKHTest, 'Nguyễn Văn A', '0900000009', '', str_repeat('A', 256))['error']
        === 'Địa chỉ không được vượt quá 255 ký tự.');

    // Trùng SĐT với khách KHÁC.
    check('upd_trung_sdt_khac', updateCustomerProfile($pdo, $maKHTest, 'Nguyễn Văn A', '0912800081', '', '')['error']
        === 'Số điện thoại đã được khách hàng khác sử dụng. Vui lòng chọn số khác.');

    // Không tồn tại khách hàng (dùng SĐT chưa ai giữ để chắc chắn
    // nhánh "khách hàng không tồn tại" được chạm tới trước nhánh trùng SĐT).
    check('upd_kh_ao', updateCustomerProfile($pdo, 'KH999', 'Nguyễn Văn A', '0900000098', '', '')['error']
        === 'Không tìm thấy khách hàng để cập nhật.');

    // Giữ nguyên SĐT của chính mình → hợp lệ.
    $r = updateCustomerProfile($pdo, $maKHTest, 'Khách hàng Test US09', '0900000009',
        'testus09@example.com', '9 Hải Thượng Lãn Ông, TP. Huế');
    check('upd_giu_sdt_cua_minh', $r['error'] === '');

    // Cập nhật đầy đủ (email/diaChi rỗng → NULL theo schema).
    $r = updateCustomerProfile($pdo, $maKHTest, 'Khách Hàng Test US09 US10', '0900000009', '', '');
    check('upd_thanh_cong', $r['error'] === '' && $r['ho_ten'] === 'Khách Hàng Test US09 US10');

    $after = getCustomerById($pdo, $maKHTest);
    check('upd_db_luu', $after !== null
        && $after['HoTen'] === 'Khách Hàng Test US09 US10'
        && $after['SoDienThoai'] === '0900000009'
        && $after['Email'] === null          // chuỗi rỗng → NULL
        && $after['DiaChi'] === null);

    // Chuỗi có nháy / HTML vẫn lưu đúng (Prepared Statement).
    $special = "O'Brien <script>alert(1)</script>";
    $r = updateCustomerProfile($pdo, $maKHTest, $special, '0900000009', '', '');
    check('upd_injection', $r['error'] === ''
        && getCustomerById($pdo, $maKHTest)['HoTen'] === $special);

    // Khôi phục giá trị sạch cho bước dọn dẹp.
    updateCustomerProfile($pdo, $maKHTest, 'Khách hàng Test US09', '0900000009', '', '');

    // Khách mẫu KH001 KHÔNG bị đụng tới.
    $kh001 = getCustomerById($pdo, 'KH001');
    check('kh001_profile_nguyen_van', $kh001['HoTen'] === 'Dương Ánh'
        && $kh001['SoDienThoai'] === '0912800081'
        && $kh001['Email'] === 'duonganh.hue@gmail.com'
        && $kh001['DiaChi'] === '88 Phan Bội Châu, P. Trường An, TP. Huế');

    /* ============================================================
     * 6. HỒI QUY DỮ LIỆU MẪU
     * ============================================================ */
    $nowStatus = $pdo->query('SELECT MaHD, TrangThai FROM HOADON ORDER BY MaHD')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    $sampleOnly = array_diff_key($nowStatus, array_flip($createdMaHD));
    check('trang_thai_mau_nguyen_van', $sampleOnly === $sampleStatus);

    $nowCart = $pdo->query('SELECT MaKH, MaBienThe, SoLuong FROM GIOHANG ORDER BY MaKH, MaBienThe')
        ->fetchAll(PDO::FETCH_ASSOC);
    check('gio_mau_nguyen_van', $nowCart === $sampleCart);

    $nowStock = $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    check('ton_kho_nguyen_van', $nowStock === $stockSnapshot);

    check('khuyenmai_nguyen_van', (int)$pdo->query('SELECT COUNT(*) FROM KHUYENMAI')->fetchColumn() === 3);
} catch (Throwable $e) {
    $fails++;
    echo '[FAIL] Ngoại lệ không mong muốn: ' . $e->getMessage() . PHP_EOL;
} finally {
    /* ---------- DỌN DỮ LIỆU TEST (bắt buộc theo AGENTS §11) ---------- */
    try {
        if ($maKHTest !== null) {
            // FK HOADON.KHACHHANG = RESTRICT → xóa hóa đơn trước (CASCADE xóa CTHD + THANHTOAN).
            $pdo->prepare('DELETE FROM HOADON WHERE MaKH = ?')->execute([$maKHTest]);
            $pdo->prepare('DELETE FROM GIOHANG WHERE MaKH = ?')->execute([$maKHTest]);
            $pdo->prepare('DELETE FROM KHACHHANG WHERE MaKH = ?')->execute([$maKHTest]);
        }

        $left = [
            'HOADON'    => (int)$pdo->query('SELECT COUNT(*) FROM HOADON')->fetchColumn(),
            'CHITIET'   => (int)$pdo->query('SELECT COUNT(*) FROM CHITIETHOADON')->fetchColumn(),
            'THANHTOAN' => (int)$pdo->query('SELECT COUNT(*) FROM THANHTOAN')->fetchColumn(),
            'KHACHHANG' => (int)$pdo->query('SELECT COUNT(*) FROM KHACHHANG')->fetchColumn(),
            'KHUYENMAI' => (int)$pdo->query('SELECT COUNT(*) FROM KHUYENMAI')->fetchColumn(),
            'SANPHAM'   => (int)$pdo->query('SELECT COUNT(*) FROM SANPHAM')->fetchColumn(),
            'BIENTHE'   => (int)$pdo->query('SELECT COUNT(*) FROM BIENTHE_SANPHAM')->fetchColumn(),
            'TAIKHOAN'  => (int)$pdo->query('SELECT COUNT(*) FROM TAIKHOAN')->fetchColumn(),
        ];
        $stockLeft = $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        $cartLeft = $pdo->query('SELECT MaKH, MaBienThe, SoLuong FROM GIOHANG ORDER BY MaKH, MaBienThe')
            ->fetchAll(PDO::FETCH_ASSOC);
        $statusLeft = $pdo->query('SELECT MaHD, TrangThai FROM HOADON ORDER BY MaHD')
            ->fetchAll(PDO::FETCH_KEY_PAIR);

        $cleanOk = $left['HOADON'] === $sampleCount['HOADON']
            && $left['CHITIET'] === $sampleCount['CHITIET']
            && $left['THANHTOAN'] === $sampleCount['THANHTOAN']
            && $left['KHACHHANG'] === $sampleCount['KHACHHANG']
            && $left['KHUYENMAI'] === $sampleCount['KHUYENMAI']
            && $left['SANPHAM'] === 13
            && $left['BIENTHE'] === 30
            && $left['TAIKHOAN'] === 7
            && $stockLeft === $stockSnapshot
            && $cartLeft === $sampleCart
            && $statusLeft === $sampleStatus;
        check('cleanup_ve_du_lieu_mau', $cleanOk);
        echo 'CLEANUP: ' . json_encode($left, JSON_UNESCAPED_UNICODE)
            . ' | cart=' . json_encode($cartLeft, JSON_UNESCAPED_UNICODE)
            . ($cleanOk ? " (đúng dữ liệu mẫu)\n" : " (KHÔNG khớp)\n");
    } catch (PDOException $e) {
        echo '[WARN] Cleanup lỗi: ' . $e->getMessage() . PHP_EOL;
    }
}

/** Trạng thái 1 hóa đơn (test helper). */
function rowTrangThai(PDO $pdo, string $maHD): string
{
    $stmt = $pdo->prepare('SELECT TrangThai FROM HOADON WHERE MaHD = ?');
    $stmt->execute([$maHD]);
    $value = $stmt->fetchColumn();

    return $value === false ? '' : (string)$value;
}

echo "\nKẾT QUẢ: $passes passed, $fails failed.\n";
exit($fails > 0 ? 1 : 0);

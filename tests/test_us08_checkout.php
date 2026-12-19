<?php
/**
 * tests/test_us08_checkout.php
 * Kiểm thử US08 (Sprint 2): models/order_model.php – createOnlineOrder()
 *   - Tạo đơn Online: HOADON + CHITIETHOADON + THANHTOAN + xóa GIOHANG (1 Transaction)
 *   - Đơn "Trực tuyến" / "Chờ xác nhận" / MaNV = NULL / TienKhachTra = NULL
 *   - Chốt DonGia, phân bổ ChietKhau, THANHTOAN "Chưa thanh toán"
 *   - TUYỆT ĐỐI KHÔNG trừ BIENTHE_SANPHAM.SoLuongTon
 *   - Chặn: giỏ trống, địa chỉ rỗng, phương thức sai, mã KM hết hạn, tồn kho thiếu
 *   - getCustomerById() (models/user_model.php) – dựng form địa chỉ giao hàng
 * Chạy:  php tests/test_us08_checkout.php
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

/** Lấy 1 dòng theo khóa chính, hoặc [] nếu không thấy. */
function rowById(PDO $pdo, string $table, string $column, string $value): array
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) {
        return [];
    }
    $stmt = $pdo->prepare("SELECT * FROM `{$table}` WHERE `{$column}` = :v LIMIT 1");
    $stmt->execute([':v' => $value]);
    $row = $stmt->fetch();

    return $row === false ? [] : $row;
}

const TEST_MA_KH = 'KHTEST08';   // khách hàng test (xóa ở finally)

$maKHTest = null;   // bật cờ dọn dẹp sau khi đã tạo
$createdMaHD = [];  // các mã đơn test đã tạo (xóa ở finally)
$stockSnapshot = []; // ảnh chụp SoLuongTon trước khi test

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
$sampleMaHD = $pdo->query("SELECT MaHD FROM HOADON WHERE LoaiHoaDon = 'Trực tuyến' ORDER BY MaHD")
    ->fetchAll(PDO::FETCH_COLUMN);

try {
    /* ============================================================
     * 1. getCustomerById() – dựng sẵn địa chỉ giao hàng
     * ============================================================ */
    $kh001 = getCustomerById($pdo, 'KH001');
    check('kh001_co_thong_tin', $kh001 !== null
        && $kh001['HoTen'] === 'Dương Ánh'
        && $kh001['SoDienThoai'] === '0912800081'
        && $kh001['DiaChi'] === '88 Phan Bội Châu, P. Trường An, TP. Huế');
    check('kh002_dia_chi', (getCustomerById($pdo, 'KH002')['DiaChi'] ?? '')
        === '24 Trần Hưng Đạo, P. Phú Hòa, TP. Huế');
    check('kh_ao_null', getCustomerById($pdo, 'KH999') === null);
    check('kh_rong_null', getCustomerById($pdo, '') === null);
    check('kh_injection_null', getCustomerById($pdo, "KH001' OR '1'='1") === null);

    /* ============================================================
     * 2. VALIDATE TRƯỚC KHI MỞ TRANSACTION
     * ============================================================ */
    $addr = '12 Lê Lợi, TP. Huế';

    check('ma_kh_rong', createOnlineOrder($pdo, '', $addr, 'COD')['error']
        === 'Mã khách hàng không hợp lệ.');
    check('dia_chi_rong', createOnlineOrder($pdo, 'KH001', '  ', 'COD')['error']
        === 'Vui lòng nhập địa chỉ giao hàng.');
    check('dia_chi_qua_dai', createOnlineOrder($pdo, 'KH001', str_repeat('A', 256), 'COD')['error']
        === 'Địa chỉ giao hàng không được vượt quá 255 ký tự.');
    check('pttt_sai', createOnlineOrder($pdo, 'KH001', $addr, 'Tiền mặt')['error']
        === 'Vui lòng chọn phương thức thanh toán hợp lệ.');
    check('pttt_rong', createOnlineOrder($pdo, 'KH001', $addr, '')['error']
        === 'Vui lòng chọn phương thức thanh toán hợp lệ.');

    /* ============================================================
     * 3. TẠO KHÁCH HÀNG TEST
     * ============================================================ */
    $stmt = $pdo->prepare('INSERT INTO KHACHHANG (MaKH, HoTen, SoDienThoai, Email, DiaChi)
                           VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([TEST_MA_KH, 'Khách hàng Test US08', '0900000008', 'testus08@example.com',
        '99 Hải Thượng Lãn Ông, TP. Huế']);
    $maKHTest = TEST_MA_KH;

    check('gio_rong_khi_tao', createOnlineOrder($pdo, $maKHTest, $addr, 'COD')['error']
        === 'Giỏ hàng đang trống. Vui lòng thêm sản phẩm trước khi đặt hàng.');

    /* ============================================================
     * 4. ĐƠN A – COD, KHÔNG KHUYẾN MÃI (BT007×2 + BT005×1 = 2.045.000)
     * ============================================================ */
    check('add_bt007_x2', addToCart($pdo, $maKHTest, 'BT007', 2)['error'] === '');
    check('add_bt005_x1', addToCart($pdo, $maKHTest, 'BT005', 1)['error'] === '');
    check('gio_truoc_dat', getCartTotalAmount($pdo, $maKHTest) === 2 * 640000 + 765000);

    $r = createOnlineOrder($pdo, $maKHTest, $addr, 'COD');
    $maHD_A = $r['ma_hd'];
    $createdMaHD[] = $maHD_A;

    check('don_a_thanh_cong', $r['error'] === ''
        && $r['tong_tien'] === 2045000
        && $r['giam_gia'] === 0
        && $r['so_dong'] === 2);
    check('don_a_ma_dh', (bool)preg_match('/^DH\d{3}$/', $maHD_A)
        && !in_array($maHD_A, $sampleMaHD, true));

    $hd = rowById($pdo, 'HOADON', 'MaHD', $maHD_A);
    check('don_a_hoadon', $hd !== []
        && $hd['MaKH'] === $maKHTest
        && $hd['MaNV'] === null                 // đơn Online không có nhân viên lập
        && $hd['MaKM'] === null                 // không dùng khuyến mãi
        && $hd['LoaiHoaDon'] === 'Trực tuyến'
        && $hd['TrangThai'] === 'Chờ xác nhận'  // chờ US16 duyệt & mới trừ kho
        && $hd['TienKhachTra'] === null
        && (int)$hd['TongTien'] === 2045000
        && $hd['DiaChiGiaoHang'] === $addr
        && $hd['NgayLap'] !== null && $hd['NgayLap'] !== '');

    $ctRows = $pdo->prepare('SELECT MaCTHD, MaBienThe, SoLuong, DonGia, ChietKhau
                             FROM CHITIETHOADON WHERE MaHD = :ma_hd ORDER BY MaBienThe');
    $ctRows->execute([':ma_hd' => $maHD_A]);
    $ctRows = $ctRows->fetchAll(PDO::FETCH_ASSOC);

    $ctMap = [];
    foreach ($ctRows as $ct) {
        $ctMap[$ct['MaBienThe']] = $ct;
    }
    $tinhTong = 0;
    foreach ($ctRows as $ct) {
        $tinhTong += (int)$ct['SoLuong'] * (int)$ct['DonGia'] - (int)$ct['ChietKhau'];
    }

    check('don_a_chitiet_2_dong', count($ctRows) === 2
        && isset($ctMap['BT007'], $ctMap['BT005']));
    check('don_a_chot_gia', (int)$ctMap['BT007']['SoLuong'] === 2
        && (int)$ctMap['BT007']['DonGia'] === 640000
        && (int)$ctMap['BT007']['ChietKhau'] === 0
        && (int)$ctMap['BT005']['SoLuong'] === 1
        && (int)$ctMap['BT005']['DonGia'] === 765000
        && (int)$ctMap['BT005']['ChietKhau'] === 0);
    check('don_a_tong_theo_ct', $tinhTong === (int)$hd['TongTien']);
    check('don_a_ma_cthd_moi', (bool)preg_match('/^CTHD\d{3}$/', $ctRows[0]['MaCTHD'] ?? ''));

    $ttRows = $pdo->prepare('SELECT PhuongThucTT, SoTien, NgayThanhToan, TrangThai
                             FROM THANHTOAN WHERE MaHD = :ma_hd');
    $ttRows->execute([':ma_hd' => $maHD_A]);
    $ttRows = $ttRows->fetchAll(PDO::FETCH_ASSOC);
    check('don_a_thanhtoan', count($ttRows) === 1
        && $ttRows[0]['PhuongThucTT'] === 'COD'
        && (int)$ttRows[0]['SoTien'] === 2045000
        && $ttRows[0]['NgayThanhToan'] === null          // chưa thu tiền
        && $ttRows[0]['TrangThai'] === 'Chưa thanh toán');

    check('don_a_gio_rong', getCartByCustomer($pdo, $maKHTest) === []
        && getCartTotalItems($pdo, $maKHTest) === 0);

    /* ============================================================
     * 5. ĐƠN B – CHUYỂN KHOẢN + MÃ BITIS10 (giảm 10%)
     * ============================================================ */
    check('add_bt007_lai', addToCart($pdo, $maKHTest, 'BT007', 1)['error'] === '');

    $r = createOnlineOrder($pdo, $maKHTest, $addr, 'Chuyển khoản', 'BITIS10');
    $maHD_B = $r['ma_hd'];
    $createdMaHD[] = $maHD_B;

    check('don_b_thanh_cong', $r['error'] === ''
        && $r['ma_hd'] !== $maHD_A
        && $r['tong_tien'] === 576000      // 640.000 − 64.000
        && $r['giam_gia'] === 64000
        && $r['so_dong'] === 1);

    $hdB = rowById($pdo, 'HOADON', 'MaHD', $maHD_B);
    check('don_b_hoadon_km', $hdB !== []
        && $hdB['MaKM'] === 'KM002'
        && $hdB['LoaiHoaDon'] === 'Trực tuyến'
        && $hdB['TrangThai'] === 'Chờ xác nhận'
        && $hdB['MaNV'] === null
        && $hdB['TienKhachTra'] === null
        && (int)$hdB['TongTien'] === 576000);

    $ctB = rowById($pdo, 'CHITIETHOADON', 'MaHD', $maHD_B);
    check('don_b_chitiet_chiet_khau', $ctB !== []
        && $ctB['MaBienThe'] === 'BT007'
        && (int)$ctB['SoLuong'] === 1
        && (int)$ctB['DonGia'] === 640000     // chốt giá tại thời điểm mua
        && (int)$ctB['ChietKhau'] === 64000);

    $ttB = rowById($pdo, 'THANHTOAN', 'MaHD', $maHD_B);
    check('don_b_thanhtoan', $ttB !== []
        && $ttB['PhuongThucTT'] === 'Chuyển khoản'
        && (int)$ttB['SoTien'] === 576000
        && $ttB['NgayThanhToan'] === null
        && $ttB['TrangThai'] === 'Chưa thanh toán');

    /* ============================================================
     * 6. TUYỆT ĐỐI KHÔNG TRỪ TỒN KHO (US08 ≠ US16)
     * ============================================================ */
    $stockNow = $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    check('khong_tru_ton_kho', $stockNow === $stockSnapshot);
    check('bt007_van_15', (int)$stockNow['BT007'] === 15);
    check('bt005_van_20', (int)$stockNow['BT005'] === 20);

    /* ============================================================
     * 7. CHẶN – MÃ KM HẾT HẠN / ĐỊA CHỈ RỖNG / PTTT SAI (không tạo đơn)
     * ============================================================ */
    $countBefore = (int)$pdo->query('SELECT COUNT(*) FROM HOADON')->fetchColumn();

    check('add_de_thu', addToCart($pdo, $maKHTest, 'BT007', 1)['error'] === '');

    $r = createOnlineOrder($pdo, $maKHTest, $addr, 'COD', 'SUMMER30');
    check('km_het_han_chan', $r['error'] === 'Mã khuyến mãi đã hết hạn.'
        && $r['ma_hd'] === '');
    check('km_het_han_gio_nguyen', getCartTotalItems($pdo, $maKHTest) === 1);
    check('km_het_han_khong_tao_don', (int)$pdo->query('SELECT COUNT(*) FROM HOADON')->fetchColumn()
        === $countBefore);

    $r = createOnlineOrder($pdo, $maKHTest, '', 'COD');
    check('dia_chi_rong_chan_don', $r['error'] === 'Vui lòng nhập địa chỉ giao hàng.'
        && (int)$pdo->query('SELECT COUNT(*) FROM HOADON')->fetchColumn() === $countBefore);

    $r = createOnlineOrder($pdo, $maKHTest, $addr, 'Tiền mặt');
    check('pttt_sai_chan_don', $r['error'] === 'Vui lòng chọn phương thức thanh toán hợp lệ.'
        && (int)$pdo->query('SELECT COUNT(*) FROM HOADON')->fetchColumn() === $countBefore);

    /* ============================================================
     * 8. CHẶN – TỒN KHO THIẾU (rollBack, không tạo đơn, không đổi kho)
     * ============================================================ */
    // a) BT005: giỏ có 5 đôi mà kho chỉ còn 3 → "chỉ còn 3".
    check('add_bt005_x5', addToCart($pdo, $maKHTest, 'BT005', 5)['error'] === '');
    $pdo->prepare('UPDATE BIENTHE_SANPHAM SET SoLuongTon = 3 WHERE MaBienThe = ?')
        ->execute(['BT005']);

    $r = createOnlineOrder($pdo, $maKHTest, $addr, 'COD');
    check('ton_thieu_chan', str_contains($r['error'], 'chỉ còn 3 đôi trong kho')
        && $r['ma_hd'] === '');
    check('ton_thieu_khong_tao_don', (int)$pdo->query('SELECT COUNT(*) FROM HOADON')->fetchColumn()
        === $countBefore);
    check('ton_thieu_gio_nguyen', getCartTotalItems($pdo, $maKHTest) === 6);   // BT007×1 + BT005×5

    // b) Hết hàng: đặt lại BT005 về kho mẫu rồi hạ BT007 xuống 0
    //    (ORDER BY MaBienThe → BT005 kiểm trước, phải còn đủ mới tới lượt BT007).
    $pdo->exec("UPDATE BIENTHE_SANPHAM SET SoLuongTon = 20 WHERE MaBienThe = 'BT005'");
    $pdo->prepare('UPDATE BIENTHE_SANPHAM SET SoLuongTon = 0 WHERE MaBienThe = ?')
        ->execute(['BT007']);
    $r = createOnlineOrder($pdo, $maKHTest, $addr, 'COD');
    check('het_hang_chan', str_contains($r['error'], 'đã hết hàng') && $r['ma_hd'] === '');
    check('het_hang_khong_tao_don', (int)$pdo->query('SELECT COUNT(*) FROM HOADON')->fetchColumn()
        === $countBefore);

    // Khôi phục tồn kho mẫu.
    $pdo->exec("UPDATE BIENTHE_SANPHAM SET SoLuongTon = 15 WHERE MaBienThe = 'BT007'");
    $pdo->exec("UPDATE BIENTHE_SANPHAM SET SoLuongTon = 20 WHERE MaBienThe = 'BT005'");
    $stockRestored = $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    check('kho_phuc_hoi_mau', $stockRestored === $stockSnapshot);

    /* ============================================================
     * 9. ĐƠN SAU KHI BỊ CHẶN – vẫn đặt được bình thường (không hỏng state)
     * ============================================================ */
    $r = createOnlineOrder($pdo, $maKHTest, $addr, 'COD', 'bitis10');   // chữ thường
    $createdMaHD[] = $r['ma_hd'];
    // Giỏ lúc này: BT007×1 + BT005×5 = 640.000 + 3.825.000 = 4.465.000.
    $subtotalC = 640000 + 5 * 765000;
    $giamC     = (int)round($subtotalC * 10 / 100);
    check('don_c_sau_chan', $r['error'] === ''
        && $r['tong_tien'] === $subtotalC - $giamC
        && $r['giam_gia'] === $giamC);
    check('don_c_gio_rong_tro_lai', getCartByCustomer($pdo, $maKHTest) === []);

    /* ============================================================
     * 10. KHÔNG ẢNH HƯỞNG DỮ LIỆU MẪU
     * ============================================================ */
    $nowCart = $pdo->query('SELECT MaKH, MaBienThe, SoLuong FROM GIOHANG ORDER BY MaKH, MaBienThe')
        ->fetchAll(PDO::FETCH_ASSOC);
    check('gio_mau_nguyen_van', $nowCart === $sampleCart);
    check('kh001_van_1_dong', getCartTotalItems($pdo, 'KH001') === 1);
    check('khuyenmai_nguyen_van', (int)$pdo->query('SELECT COUNT(*) FROM KHUYENMAI')->fetchColumn() === 3);
    check('hoa_don_mau_con_day_du', (int)$pdo->query(
        "SELECT COUNT(*) FROM HOADON WHERE MaHD IN ('HD001','HD002','HD003','DH001','DH002')"
    )->fetchColumn() === 5);

    // Shape kết quả chuẩn.
    $shape = orderResult('Lỗi', 'DH009', 1000, 100, 2);
    check('order_result_shape', array_keys($shape) === ['error', 'ma_hd', 'tong_tien', 'giam_gia', 'so_dong']);
} catch (Throwable $e) {
    $fails++;
    echo '[FAIL] Ngoại lệ không mong muốn: ' . $e->getMessage() . PHP_EOL;
} finally {
    /* ---------- DỌN DỮ LIỆU TEST (bắt buộc theo AGENTS §11) ---------- */
    try {
        // Khôi phục tồn kho trước (phòng khi test đứt giữa chừng).
        $pdo->exec("UPDATE BIENTHE_SANPHAM SET SoLuongTon = 15 WHERE MaBienThe = 'BT007'");
        $pdo->exec("UPDATE BIENTHE_SANPHAM SET SoLuongTon = 20 WHERE MaBienThe = 'BT005'");

        if ($maKHTest !== null) {
            // FK HOADON.KHACHHANG = RESTRICT → xóa hóa đơn trước (CASCADE xóa CTHD + THANHTOAN).
            $stmt = $pdo->prepare('DELETE FROM HOADON WHERE MaKH = ?');
            $stmt->execute([$maKHTest]);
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

        $cleanOk = $left['HOADON'] === $sampleCount['HOADON']
            && $left['CHITIET'] === $sampleCount['CHITIET']
            && $left['THANHTOAN'] === $sampleCount['THANHTOAN']
            && $left['KHACHHANG'] === $sampleCount['KHACHHANG']
            && $left['KHUYENMAI'] === $sampleCount['KHUYENMAI']
            && $left['SANPHAM'] === 13
            && $left['BIENTHE'] === 30
            && $left['TAIKHOAN'] === 7
            && $stockLeft === $stockSnapshot
            && $cartLeft === $sampleCart;
        check('cleanup_ve_du_lieu_mau', $cleanOk);
        echo 'CLEANUP: ' . json_encode($left, JSON_UNESCAPED_UNICODE)
            . ' | cart=' . json_encode($cartLeft, JSON_UNESCAPED_UNICODE)
            . ($cleanOk ? " (đúng dữ liệu mẫu)\n" : " (KHÔNG khớp)\n");
    } catch (PDOException $e) {
        echo '[WARN] Cleanup lỗi: ' . $e->getMessage() . PHP_EOL;
    }
}

echo "\nKẾT QUẢ: $passes passed, $fails failed.\n";
exit($fails > 0 ? 1 : 0);

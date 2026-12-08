<?php
/**
 * tests/test_us22_us26.php
 * Kiểm thử nhanh US22–US26 (Sprint 4) trên database local:
 *   US22 – models/user_model.php: updatePositionSalary, createStaffAccount,
 *          updateStaffInfo, setAccountStatus (chặn tự khóa tài khoản đang đăng nhập).
 *   US23 – models/cart_model.php: savePromotion (MaCode duy nhất, ngày, GiaTriGiam,
 *          PhanTram <= 100, TrangThai tự theo ngày) + getPromotions.
 *   US24 – models/user_model.php: searchCustomersWithStats, getCustomerOrders.
 *   US25 – models/report_model.php: getRevenueSummary, getTopSellingProducts,
 *          getLowStockVariants (không lỗi SQL).
 * Chạy:  php tests/test_us22_us26.php
 * Tự xóa dữ liệu test + khôi phục CHUCVU.LuongCoBan ở cuối (try/finally – AGENTS §11).
 */

$root = dirname(__DIR__);
require_once $root . '/config/db.php';
require_once $root . '/config/constants.php';
require_once $root . '/includes/helpers.php';
require_once $root . '/models/user_model.php';
require_once $root . '/models/cart_model.php';
require_once $root . '/models/report_model.php';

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

// ---------- Ảnh chụp dữ liệu mẫu ----------
$cvSnapshot = $pdo->query('SELECT MaCV, LuongCoBan FROM CHUCVU ORDER BY MaCV')
    ->fetchAll(PDO::FETCH_KEY_PAIR);
$countsSnapshot = [
    'NHANVIEN'  => (int)$pdo->query('SELECT COUNT(*) FROM NHANVIEN')->fetchColumn(),
    'TAIKHOAN'  => (int)$pdo->query('SELECT COUNT(*) FROM TAIKHOAN')->fetchColumn(),
    'KHUYENMAI' => (int)$pdo->query('SELECT COUNT(*) FROM KHUYENMAI')->fetchColumn(),
];

$createdNV = null;
$createdTK = null;
$createdKM = null;

try {
    /* ============================================================
     * 1. US22 – Lương cơ bản theo chức vụ
     * ============================================================ */
    check('luong_cap_nhat_ok', updatePositionSalary($pdo, 'CV03', 7000000) === '');
    $luongCv03 = (int)$pdo->query("SELECT LuongCoBan FROM CHUCVU WHERE MaCV = 'CV03'")->fetchColumn();
    check('luong_db_7000000', $luongCv03 === 7000000);

    check('luong_am_bi_chan', str_contains(updatePositionSalary($pdo, 'CV03', -5), 'lớn hơn hoặc bằng 0'));
    check('luong_cv_khong_ton_tai', str_contains(updatePositionSalary($pdo, 'CV99', 1000), 'không tồn tại'));
    check('luong_thieu_cv', str_contains(updatePositionSalary($pdo, '', 1000), 'chọn chức vụ'));

    /* ============================================================
     * 2. US22 – Thêm nhân viên + tài khoản
     * ============================================================ */
    $args = ['Nguyễn Văn Test', '0909123000', 'test@bitis.vn', '1995-01-01',
             '123 Đường Test', 'CV03', '2026-12-01', 'nhanvien_test_us22', 'matkhau123'];

    check('nv_thieu_ho_ten', str_contains(createStaffAccount($pdo, '', ...array_slice($args, 1))['error'], 'họ tên nhân viên'));
    check('nv_sdt_sai', str_contains(createStaffAccount($pdo, $args[0], 'abc', $args[2], ...array_slice($args, 3))['error'], 'Số điện thoại'));
    check('nv_email_sai', str_contains(createStaffAccount($pdo, $args[0], $args[1], 'sai-mail', ...array_slice($args, 3))['error'], 'Email'));
    check('nv_cv_khong_ton_tai', str_contains(createStaffAccount($pdo, $args[0], $args[1], $args[2], $args[3], $args[4], 'CV99', $args[6], $args[7], $args[8])['error'], 'Chức vụ không tồn tại'));
    check('nv_thieu_ten_dang_nhap', str_contains(createStaffAccount($pdo, $args[0], $args[1], $args[2], $args[3], $args[4], $args[5], $args[6], '', $args[8])['error'], 'tên đăng nhập'));
    check('nv_mat_khau_ngan', str_contains(createStaffAccount($pdo, $args[0], $args[1], $args[2], $args[3], $args[4], $args[5], $args[6], $args[7], '12345')['error'], 'ít nhất 6'));

    $r = createStaffAccount($pdo, ...$args);
    check('nv_tao_ok', $r['error'] === '' && $r['ma_nv'] === 'NV005' && $r['ma_tk'] === 'TK008');
    $createdNV = $r['ma_nv'];
    $createdTK = $r['ma_tk'];

    $nvRow = $pdo->query("SELECT * FROM NHANVIEN WHERE MaNV = 'NV005'")->fetch();
    $tkRow = $pdo->query("SELECT * FROM TAIKHOAN WHERE MaTK = 'TK008'")->fetch();
    check('nv_db_dung', $nvRow !== false && $nvRow['MaCV'] === 'CV03'
        && $nvRow['TrangThai'] === 'Đang làm việc');
    check('tk_db_bcrypt', $tkRow !== false && $tkRow['MaNV'] === 'NV005'
        && $tkRow['MaKH'] === null
        && $tkRow['TrangThai'] === 'Hoạt động'
        && password_verify('matkhau123', $tkRow['MatKhauHash']));

    $r = createStaffAccount($pdo, ...$args);
    check('nv_trung_ten_dang_nhap', str_contains($r['error'], 'đã tồn tại'));

    /* ============================================================
     * 3. US22 – Sửa nhân viên & Khóa/Mở khóa tài khoản
     * ============================================================ */
    check('nv_sua_ok', updateStaffInfo($pdo, 'NV005', 'Nguyễn Văn Test Sửa',
        '0909123001', 'sua@bitis.vn', 'CV04') === '');
    check('nv_sua_thieu_ten', str_contains(updateStaffInfo($pdo, 'NV005', '', '0909123001', '', 'CV04'), 'họ tên nhân viên'));
    check('nv_sua_khong_ton_tai', str_contains(updateStaffInfo($pdo, 'NV999', 'X', '0909123001', '', 'CV04'), 'không tồn tại'));

    check('tk_trang_thai_sai', str_contains(setAccountStatus($pdo, 'TK008', 'Sai Trang Thai', 'TK004'), 'không hợp lệ'));
    check('tk_tu_khoa_bi_chan', str_contains(setAccountStatus($pdo, 'TK004', ACCOUNT_STATUS_LOCKED, 'TK004'), 'đang đăng nhập'));
    check('tk_ma_rong', str_contains(setAccountStatus($pdo, '', ACCOUNT_STATUS_LOCKED, 'TK004'), 'không hợp lệ'));
    check('tk_khong_ton_tai', str_contains(setAccountStatus($pdo, 'TK999', ACCOUNT_STATUS_LOCKED, 'TK004'), 'không tồn tại'));

    check('tk_khoa_ok', setAccountStatus($pdo, 'TK008', ACCOUNT_STATUS_LOCKED, 'TK004') === ''
        && $pdo->query("SELECT TrangThai FROM TAIKHOAN WHERE MaTK = 'TK008'")->fetchColumn() === ACCOUNT_STATUS_LOCKED);
    check('tk_mo_khoa_ok', setAccountStatus($pdo, 'TK008', ACCOUNT_STATUS_ACTIVE, 'TK004') === ''
        && $pdo->query("SELECT TrangThai FROM TAIKHOAN WHERE MaTK = 'TK008'")->fetchColumn() === ACCOUNT_STATUS_ACTIVE);

    /* ============================================================
     * 4. US23 – Mã khuyến mãi
     * ============================================================ */
    $promoOk = ['', 'testus23', 'Chương trình test US23', 'PhanTram', 15, '2026-12-01', '2026-12-31'];

    check('km_thieu_ten', str_contains(savePromotion($pdo, '', 'MOI', '', 'SoTien', 1000, '2026-12-01', '2026-12-31')['error'], 'tên chương trình'));
    check('km_thieu_ma_code', str_contains(savePromotion($pdo, '', '  ', 'Ten CT', 'SoTien', 1000, '2026-12-01', '2026-12-31')['error'], 'mã code'));
    check('km_loai_sai', str_contains(savePromotion($pdo, '', 'AAA', 'Ten CT', 'SaiLoai', 1000, '2026-12-01', '2026-12-31')['error'], 'Loại giảm giá'));
    check('km_gia_tri_0', str_contains(savePromotion($pdo, '', 'AAA', 'Ten CT', 'SoTien', 0, '2026-12-01', '2026-12-31')['error'], 'lớn hơn 0'));
    check('km_phan_tram_150', str_contains(savePromotion($pdo, '', 'AAA', 'Ten CT', 'PhanTram', 150, '2026-12-01', '2026-12-31')['error'], '100%'));
    check('km_ngay_dao', str_contains(savePromotion($pdo, '', 'AAA', 'Ten CT', 'SoTien', 1000, '2026-12-31', '2026-12-01')['error'], 'Ngày kết thúc'));
    check('km_ngay_sai_dinh_dang', str_contains(savePromotion($pdo, '', 'AAA', 'Ten CT', 'SoTien', 1000, 'abc', '2026-12-31')['error'], 'ngày bắt đầu'));
    check('km_trung_ma_code', str_contains(
        savePromotion($pdo, '', 'BITIS50K', 'Ten CT', 'SoTien', 1000, '2026-12-01', '2026-12-31')['error'],
        'đã tồn tại'
    ));

    $r = savePromotion($pdo, ...$promoOk);
    check('km_them_ok', $r['error'] === '' && $r['ma_km'] === 'KM004');
    $createdKM = $r['ma_km'];
    check('km_db_cong_hieu_luc',
        $pdo->query("SELECT TrangThai FROM KHUYENMAI WHERE MaKM = 'KM004'")->fetchColumn() === PROMO_STATUS_ACTIVE);

    $r = savePromotion($pdo, ...$promoOk);
    check('km_trung_lan2', str_contains($r['error'], 'đã tồn tại'));
    check('km_sua_trung_code_khac',
        str_contains(savePromotion($pdo, 'KM001', 'testus23', 'Ten CT', 'SoTien', 1000, '2026-12-01', '2026-12-31')['error'], 'đã tồn tại'));
    check('km_sua_khong_ton_tai',
        str_contains(savePromotion($pdo, 'KM999', 'AAA999', 'Ten CT', 'SoTien', 1000, '2026-12-01', '2026-12-31')['error'], 'không tồn tại'));

    check('km_sua_ok', savePromotion($pdo, 'KM004', 'TESTUS23', 'Chương trình test US23', 'PhanTram', 20, '2026-12-01', '2026-12-31')['error'] === ''
        && (int)$pdo->query("SELECT GiaTriGiam FROM KHUYENMAI WHERE MaKM = 'KM004'")->fetchColumn() === 20);

    // Khoảng ngày quá khứ → TrangThai 'Hết hạn' + cột ảo HetHan = 1.
    savePromotion($pdo, 'KM004', 'TESTUS23', 'Chương trình test US23', 'PhanTram', 20, '2025-01-01', '2025-06-30');
    check('km_het_han_tu_dong',
        $pdo->query("SELECT TrangThai FROM KHUYENMAI WHERE MaKM = 'KM004'")->fetchColumn() === PROMO_STATUS_EXPIRED);
    $promoRow = null;
    foreach (getPromotions($pdo) as $row) {
        if ($row['MaKM'] === 'KM004') {
            $promoRow = $row;
            break;
        }
    }
    check('km_het_han_badge', $promoRow !== null && (int)$promoRow['HetHan'] === 1);

    /* ============================================================
     * 5. US24 – Tra cứu khách hàng & lịch sử mua
     * ============================================================ */
    $rows = searchCustomersWithStats($pdo, 'Dương');
    check('kh_tim_ten', count($rows) >= 1 && $rows[0]['MaKH'] === 'KH001'
        && (int)$rows[0]['SoDon'] === 1 && (float)$rows[0]['TongChiTieu'] === 334000.0);

    $rows = searchCustomersWithStats($pdo, '0987654321');
    check('kh_tim_sdt', count($rows) === 1 && $rows[0]['MaKH'] === 'KH002'
        && (int)$rows[0]['SoDon'] === 1 && (float)$rows[0]['TongChiTieu'] === 809100.0);

    check('kh_khong_thay', searchCustomersWithStats($pdo, 'khongcosotaynay') === []);

    $orders = getCustomerOrders($pdo, 'KH001');
    check('kh_lich_su_mua', count($orders) >= 1 && $orders[0]['MaHD'] === 'HD003'
        && $orders[0]['LoaiHoaDon'] === 'Tại quầy');
    check('kh_lich_su_rong', getCustomerOrders($pdo, '') === []);

    /* ============================================================
     * 6. US25 – Dashboard thống kê & cảnh báo tồn kho
     * ============================================================ */
    $from = '2026-10-01';
    $to   = '2026-12-31';
    $s = getRevenueSummary($pdo, $from, $to);

    check('rep_khong_loi_sql', is_array($s)
        && array_keys($s) === ['doanh_thu_tai_quay', 'doanh_thu_truc_tuyen', 'hoan_tra_trong_ky',
                               'doanh_thu_thuc', 'so_don_cho_xac_nhan', 'tong_tien_nhap']);
    // Dữ liệu mẫu: HD001+HD002+HD003 = 1.023.000 tại quầy; DH001 = 809.100 trực tuyến;
    // PDT001+002+003 = 1.512.100 hoàn trả; DH002 = 1 chờ xác nhận; PN001–004 = 48.950.000.
    check('rep_tai_quay', (float)$s['doanh_thu_tai_quay'] === 1023000.0);
    check('rep_truc_tuyen', (float)$s['doanh_thu_truc_tuyen'] === 809100.0);
    check('rep_hoan_tra', (float)$s['hoan_tra_trong_ky'] === 1512100.0);
    check('rep_doanh_thu_thuc', (float)$s['doanh_thu_thuc'] === 320000.0);
    check('rep_cho_xac_nhan', (int)$s['so_don_cho_xac_nhan'] === 1);
    check('rep_tien_nhap', (float)$s['tong_tien_nhap'] === 48950000.0);

    $top = getTopSellingProducts($pdo, $from, $to, 5);
    check('top_khong_loi_sql', is_array($top) && count($top) >= 1 && count($top) <= 5);
    $sorted = true;
    for ($i = 1; $i < count($top); $i++) {
        if ((int)$top[$i - 1]['SoLuongBan'] < (int)$top[$i]['SoLuongBan']) {
            $sorted = false;
            break;
        }
    }
    check('top_xep_hang_giam_dan', $sorted && isset($top[0]['MaSKU'], $top[0]['DoanhThu']));
    check('top_khoang_rong', getTopSellingProducts($pdo, '2020-01-01', '2020-01-02', 5) === []);

    $low = getLowStockVariants($pdo);
    $expectedLow = (int)$pdo->query(
        'SELECT COUNT(*) FROM BIENTHE_SANPHAM WHERE SoLuongTon <= ' . (int)LOW_STOCK_THRESHOLD
    )->fetchColumn();
    check('low_khong_loi_sql', is_array($low) && count($low) === $expectedLow);
    $allBelow = true;
    foreach ($low as $row) {
        if ((int)$row['SoLuongTon'] > LOW_STOCK_THRESHOLD) {
            $allBelow = false;
            break;
        }
    }
    check('low_duoi_nguong', $allBelow && ($low === [] || isset($low[0]['MaSKU'], $low[0]['SoLuongTon'])));
} catch (Throwable $e) {
    $fails++;
    echo '[FAIL] Ngoại lệ: ' . $e->getMessage() . PHP_EOL;
} finally {
    /* ---------- DỌN DỮ LIỆU TEST + KHÔI PHỤC MẪU ---------- */
    try {
        if ($createdTK !== null) {
            $stmt = $pdo->prepare('DELETE FROM TAIKHOAN WHERE MaTK = ?');
            $stmt->execute([$createdTK]);
        }
        if ($createdNV !== null) {
            $stmt = $pdo->prepare('DELETE FROM NHANVIEN WHERE MaNV = ?');
            $stmt->execute([$createdNV]);
        }
        if ($createdKM !== null) {
            $stmt = $pdo->prepare('DELETE FROM KHUYENMAI WHERE MaKM = ?');
            $stmt->execute([$createdKM]);
        }

        // Khôi phục Lương cơ bản theo chức vụ.
        foreach ($cvSnapshot as $maCV => $luong) {
            $stmt = $pdo->prepare('UPDATE CHUCVU SET LuongCoBan = ? WHERE MaCV = ?');
            $stmt->execute([$luong, $maCV]);
        }

        // Verify 100% dữ liệu mẫu.
        $cvAfter = $pdo->query('SELECT MaCV, LuongCoBan FROM CHUCVU ORDER BY MaCV')
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        $countsAfter = [
            'NHANVIEN'  => (int)$pdo->query('SELECT COUNT(*) FROM NHANVIEN')->fetchColumn(),
            'TAIKHOAN'  => (int)$pdo->query('SELECT COUNT(*) FROM TAIKHOAN')->fetchColumn(),
            'KHUYENMAI' => (int)$pdo->query('SELECT COUNT(*) FROM KHUYENMAI')->fetchColumn(),
        ];
        $cleanOk = $cvAfter === $cvSnapshot && $countsAfter === $countsSnapshot;
        check('cleanup_ve_du_lieu_mau', $cleanOk);
        echo 'CLEANUP: counts=' . json_encode($countsAfter)
            . ' | chucvu=' . json_encode($cvAfter)
            . ($cleanOk ? " (đúng)\n" : " (KHÔNG khớp)\n");
    } catch (PDOException $e) {
        echo '[WARN] Cleanup lỗi: ' . $e->getMessage() . PHP_EOL;
    }
}

echo "\nKẾT QUẢ: $passes passed, $fails failed.\n";
exit($fails > 0 ? 1 : 0);

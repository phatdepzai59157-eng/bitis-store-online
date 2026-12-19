<?php
/**
 * tests/test_pos_order.php
 * Kiểm thử US14 + US15 (Sprint 3 – Lượt A: Model & API):
 *   - models/product_model.php – searchSkuForPos(): tìm theo MaSKU/TenSP,
 *     CHỈ biến thể còn tồn kho (SoLuongTon > 0).
 *   - models/user_model.php – searchCustomerByPhone(): tìm KHACHHANG theo SĐT.
 *   - models/order_model.php – createPosOrder(): HOADON ('Tại quầy' /
 *     'Hoàn thành') + CHITIETHOADON + THANHTOAN ('Đã thanh toán') và
 *     TRỪ BIENTHE_SANPHAM.SoLuongTon NGAY trong 1 Transaction.
 *   - models/order_model.php – getInvoiceForPrint(): đủ thông tin in hóa đơn.
 * Chạy:  php tests/test_pos_order.php
 * Cuối script: cộng hoàn kho + DELETE bản ghi test (finally) – theo AGENTS §11.
 */

$root = dirname(__DIR__);
require_once $root . '/config/db.php';
require_once $root . '/config/constants.php';
require_once $root . '/includes/helpers.php';
require_once $root . '/models/cart_model.php';
require_once $root . '/models/order_model.php';
require_once $root . '/models/user_model.php';
require_once $root . '/models/product_model.php';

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

/** Lấy 1 dòng chi tiết duy nhất của 1 hóa đơn (hoặc []). */
function onlyDetail(PDO $pdo, string $maHD): array
{
    $stmt = $pdo->prepare('SELECT * FROM CHITIETHOADON WHERE MaHD = :ma_hd ORDER BY MaCTHD');
    $stmt->execute([':ma_hd' => $maHD]);
    $rows = $stmt->fetchAll();

    return count($rows) === 1 ? $rows[0] : [];
}

$createdMaHD = [];   // mã đơn POS test đã tạo (xóa ở finally)

// ---------- Ảnh chụp dữ liệu mẫu (phải giữ nguyên tuyệt đối) ----------
$sampleCart = $pdo->query('SELECT MaKH, MaBienThe, SoLuong FROM GIOHANG ORDER BY MaKH, MaBienThe')
    ->fetchAll(PDO::FETCH_ASSOC);
$sampleCount = [
    'HOADON'    => (int)$pdo->query('SELECT COUNT(*) FROM HOADON')->fetchColumn(),
    'CHITIET'   => (int)$pdo->query('SELECT COUNT(*) FROM CHITIETHOADON')->fetchColumn(),
    'THANHTOAN' => (int)$pdo->query('SELECT COUNT(*) FROM THANHTOAN')->fetchColumn(),
    'KHUYENMAI' => (int)$pdo->query('SELECT COUNT(*) FROM KHUYENMAI')->fetchColumn(),
];
$stockSnapshot = $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
    ->fetchAll(PDO::FETCH_KEY_PAIR);
// Chỉ so sánh 5 hóa đơn MẪU (test sẽ tạo thêm đơn HD004, HD005, HD006).
$stmt = $pdo->prepare('SELECT MaHD, TrangThai FROM HOADON
                       WHERE MaHD IN (\'DH001\',\'DH002\',\'HD001\',\'HD002\',\'HD003\')
                       ORDER BY MaHD');
$stmt->execute();
$sampleStatus = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

try {
    /* ============================================================
     * 1. searchSkuForPos() – tìm nhanh SKU (US14)
     * ============================================================ */
    $rows = searchSkuForPos($pdo, 'HSM008602NAD39');   // MaSKU đúng của BT006
    check('sku_ma_dung_1_dong', count($rows) === 1
        && $rows[0]['MaBienThe'] === 'BT006'
        && $rows[0]['MaSKU'] === 'HSM008602NAD39');
    check('sku_cot_day_du', count($rows) === 1
        && array_keys($rows[0]) === ['MaBienThe', 'MaSKU', 'TenSP', 'TenMau', 'TenKT', 'GiaBan', 'SoLuongTon']);
    check('sku_gia_va_ton_int', count($rows) === 1
        && $rows[0]['GiaBan'] === 765000 && is_int($rows[0]['GiaBan'])
        && $rows[0]['SoLuongTon'] === 18 && is_int($rows[0]['SoLuongTon']));
    check('sku_ten_mau_size', count($rows) === 1
        && $rows[0]['TenSP'] === 'Giày Thể Thao Nam Biti\'s Hunter Street HSM008602'
        && $rows[0]['TenMau'] === 'Nâu Đậm' && $rows[0]['TenKT'] === '39');

    $rows = searchSkuForPos($pdo, 'Hunter');   // theo TenSP → SP001, SP006, SP007, SP009, SP013
    $got  = array_column($rows, 'MaBienThe');
    sort($got);
    check('sku_theo_ten_sp', $got === ['BT005', 'BT006', 'BT008', 'BT009', 'BT010',
        'BT011', 'BT012', 'BT013', 'BT017', 'BT018', 'BT028', 'BT029', 'BT030']);

    $rows = searchSkuForPos($pdo, 'sandal');   // LIKE không phân biệt hoa thường
    $got  = array_column($rows, 'MaBienThe');  // SP002 (BT003, BT007) + SP005 (BT004) + SP008–SP012
    sort($got);
    check('sku_hoa_thuong', $got === ['BT003', 'BT004', 'BT007', 'BT014', 'BT015', 'BT016',
        'BT017', 'BT018', 'BT022', 'BT023', 'BT024', 'BT025', 'BT026', 'BT027']);

    check('sku_rong_rong', searchSkuForPos($pdo, '') === []);
    check('sku_khong_khac', searchSkuForPos($pdo, 'khong-ton-tai-xyz-123') === []);
    check('sku_injection_rong', searchSkuForPos($pdo, "x' OR '1'='1") === []);

    // Biến thể hết hàng phải BỊ LOẠI khỏi kết quả tìm kiếm.
    $pdo->exec("UPDATE BIENTHE_SANPHAM SET SoLuongTon = 0 WHERE MaBienThe = 'BT007'");
    check('sku_loai_het_hang', searchSkuForPos($pdo, 'BPW008988DEF38') === []);
    $pdo->exec("UPDATE BIENTHE_SANPHAM SET SoLuongTon = 15 WHERE MaBienThe = 'BT007'");
    $back = searchSkuForPos($pdo, 'BPW008988DEF38');
    check('sku_het_hang_phuc_hoi', count($back) === 1 && $back[0]['MaBienThe'] === 'BT007');

    /* ============================================================
     * 2. searchCustomerByPhone() – tìm khách theo SĐT (US14)
     * ============================================================ */
    $rows = searchCustomerByPhone($pdo, '0987654321');
    check('kh_sdt_dung_1_dong', count($rows) === 1
        && $rows[0]['MaKH'] === 'KH002'
        && $rows[0]['HoTen'] === 'Nguyễn Văn An'
        && $rows[0]['SoDienThoai'] === '0987654321'
        && $rows[0]['DiaChi'] === '24 Trần Hưng Đạo, P. Phú Hòa, TP. Huế');

    $rows = searchCustomerByPhone($pdo, '098765');   // khớp một phần
    check('kh_sdt_mot_phan', count($rows) === 1 && $rows[0]['MaKH'] === 'KH002');

    $rows = searchCustomerByPhone($pdo, '0912800081');
    check('kh_sdt_kh001', count($rows) === 1 && $rows[0]['MaKH'] === 'KH001');

    check('kh_sdt_rong', searchCustomerByPhone($pdo, '') === []);
    check('kh_sdt_khong_co', searchCustomerByPhone($pdo, '0900000000') === []);
    check('kh_sdt_injection', searchCustomerByPhone($pdo, "0987' OR '1'='1") === []);

    /* ============================================================
     * 3. VALIDATE TRƯỚC KHI MỞ TRANSACTION (không để lại dấu vết)
     * ============================================================ */
    $lineOk = [['ma_bien_the' => 'BT006', 'so_luong' => 1]];
    $countBefore = (int)$pdo->query('SELECT COUNT(*) FROM HOADON')->fetchColumn();

    check('pos_ma_nv_rong', createPosOrder($pdo, '', $lineOk, 'Tiền mặt', 1000000)['error']
        === 'Mã nhân viên lập hóa đơn không hợp lệ.');
    check('pos_items_rong', createPosOrder($pdo, 'NV002', [], 'Tiền mặt', 1000000)['error']
        === 'Danh sách sản phẩm bán tại quầy đang trống.');
    check('pos_pttt_sai', createPosOrder($pdo, 'NV002', $lineOk, 'COD', 1000000)['error']
        === 'Vui lòng chọn phương thức thanh toán hợp lệ.');
    check('pos_pttt_rong', createPosOrder($pdo, 'NV002', $lineOk, '', 1000000)['error']
        === 'Vui lòng chọn phương thức thanh toán hợp lệ.');

    check('pos_dong_thieu_bt', createPosOrder($pdo, 'NV002', [['so_luong' => 1]], 'Tiền mặt', 1000000)['error']
        === 'Vui lòng chọn sản phẩm cần bán.');
    check('pos_dong_bt_rong', createPosOrder($pdo, 'NV002', [['ma_bien_the' => '  ', 'so_luong' => 1]],
        'Tiền mặt', 1000000)['error'] === 'Vui lòng chọn sản phẩm cần bán.');
    check('pos_bt_qua_dai', createPosOrder($pdo, 'NV002',
        [['ma_bien_the' => str_repeat('X', 21), 'so_luong' => 1]], 'Tiền mặt', 1000000)['error']
        === 'Mã biến thể sản phẩm không hợp lệ.');

    foreach ([0, -2, 'abc', 1.5, null] as $badQty) {
        check('pos_soluong_sai_' . str_replace('.', '_', (string)$badQty),
            createPosOrder($pdo, 'NV002', [['ma_bien_the' => 'BT006', 'so_luong' => $badQty]],
                'Tiền mặt', 1000000)['error'] === 'Số lượng phải là số nguyên lớn hơn 0.');
    }

    check('pos_bt_khong_ton_tai', createPosOrder($pdo, 'NV002',
        [['ma_bien_the' => 'BT999', 'so_luong' => 1]], 'Tiền mặt', 1000000)['error']
        === 'Sản phẩm không tồn tại hoặc đã bị xóa.');

    check('pos_kh_khong_ton_tai', createPosOrder($pdo, 'NV002', $lineOk, 'Tiền mặt', 1000000,
        'KH999')['error'] === 'Khách hàng không tồn tại.');

    check('pos_tien_mat_khong_phai_so', createPosOrder($pdo, 'NV002', $lineOk, 'Tiền mặt', 'abc')['error']
        === 'Số tiền khách đưa không hợp lệ.');
    check('pos_tien_mat_am', createPosOrder($pdo, 'NV002', $lineOk, 'Tiền mặt', -1000)['error']
        === 'Số tiền khách đưa không hợp lệ.');

    check('pos_km_het_han', createPosOrder($pdo, 'NV002', $lineOk, 'Tiền mặt', 1000000, null, 'SUMMER30')['error']
        === 'Mã khuyến mãi đã hết hạn.');
    check('pos_km_khong_co', createPosOrder($pdo, 'NV002', $lineOk, 'Tiền mặt', 1000000, null, 'KHONGCO')['error']
        === 'Mã khuyến mãi không tồn tại. Vui lòng kiểm tra lại.');

    // Vượt tồn kho (BT005 đang có 20 đôi theo mẫu).
    $r = createPosOrder($pdo, 'NV002', [['ma_bien_the' => 'BT005', 'so_luong' => 21]],
        'Tiền mặt', 50000000);
    check('pos_vuot_ton', $r['error'] === 'Sản phẩm "Giày Thể Thao Nam Biti\'s Hunter Street HSM008602" chỉ còn 20 đôi trong kho.'
        && $r['ma_hd'] === '');

    // Hết hàng (tạm hạ BT007 về 0 rồi khôi phục ngay).
    $pdo->exec("UPDATE BIENTHE_SANPHAM SET SoLuongTon = 0 WHERE MaBienThe = 'BT007'");
    $r = createPosOrder($pdo, 'NV002', [['ma_bien_the' => 'BT007', 'so_luong' => 1]],
        'Tiền mặt', 500000);
    check('pos_het_hang', $r['error'] === 'Sản phẩm "Giày Sandal Nữ Biti\'s Glowy BPW008988" đã hết hàng.'
        && $r['ma_hd'] === '');
    $pdo->exec("UPDATE BIENTHE_SANPHAM SET SoLuongTon = 15 WHERE MaBienThe = 'BT007'");

    // Tiền mặt đưa không đủ (BT006 ×1 = 765.000).
    $r = createPosOrder($pdo, 'NV002', [['ma_bien_the' => 'BT006', 'so_luong' => 1]],
        'Tiền mặt', 500000);
    check('pos_tien_thieu', $r['error'] === 'Số tiền khách đưa không đủ. Cần thu tối thiểu 765.000 ₫.'
        && $r['ma_hd'] === '');

    check('pos_validate_khong_tao_don', (int)$pdo->query('SELECT COUNT(*) FROM HOADON')->fetchColumn()
        === $countBefore);
    check('pos_validate_khong_doi_kho',
        $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
            ->fetchAll(PDO::FETCH_KEY_PAIR) === $stockSnapshot);

    /* ============================================================
     * 4. ĐƠN POS 1 – khách vãng lai, tiền mặt, không khuyến mãi
     *    BT006 ×2 × 765.000 = 1.530.000, khách đưa 2.000.000
     * ============================================================ */
    $r = createPosOrder($pdo, 'NV002', [['ma_bien_the' => 'BT006', 'so_luong' => 2]],
        'Tiền mặt', 2000000);
    $createdMaHD[] = $r['ma_hd'];
    $maHD1 = $r['ma_hd'];

    check('pos1_thanh_cong', $r['error'] === ''
        && preg_match('/^HD\d{3}$/', $maHD1) === 1
        && $r['tong_tien'] === 1530000
        && $r['giam_gia'] === 0
        && $r['so_dong'] === 1);

    $hd1 = rowById($pdo, 'HOADON', 'MaHD', $maHD1);
    check('pos1_hoadon', $hd1 !== []
        && $hd1['LoaiHoaDon'] === 'Tại quầy'
        && $hd1['TrangThai'] === 'Hoàn thành'
        && $hd1['MaNV'] === 'NV002'
        && $hd1['MaKH'] === null                    // khách vãng lai
        && $hd1['MaKM'] === null
        && $hd1['DiaChiGiaoHang'] === null
        && (float)$hd1['TongTien'] === 1530000.0
        && (float)$hd1['TienKhachTra'] === 2000000.0
        && $hd1['NgayLap'] !== null && $hd1['NgayLap'] !== '');

    $ct1 = onlyDetail($pdo, $maHD1);
    check('pos1_chitiet', $ct1 !== []
        && $ct1['MaBienThe'] === 'BT006'
        && (int)$ct1['SoLuong'] === 2
        && (float)$ct1['DonGia'] === 765000.0       // chốt giá lúc bán
        && (float)$ct1['ChietKhau'] === 0.0);

    $tt1 = rowById($pdo, 'THANHTOAN', 'MaHD', $maHD1);
    check('pos1_thanhtoan', $tt1 !== []
        && $tt1['PhuongThucTT'] === 'Tiền mặt'
        && (float)$tt1['SoTien'] === 1530000.0
        && $tt1['TrangThai'] === 'Đã thanh toán'
        && $tt1['NgayThanhToan'] !== null && $tt1['NgayThanhToan'] !== '');

    $stockNow = $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    check('pos1_tru_kho_dung', $stockNow['BT006'] === 16     // 18 − 2
        && $stockNow['BT001'] === 48 && $stockNow['BT005'] === 20 && $stockNow['BT007'] === 15);
    check('pos1_gio_mau_nguyen', $pdo->query('SELECT MaKH, MaBienThe, SoLuong FROM GIOHANG ORDER BY MaKH, MaBienThe')
        ->fetchAll(PDO::FETCH_ASSOC) === $sampleCart);   // POS không đụng GIOHANG

    /* ============================================================
     * 5. ĐƠN POS 2 – khách KH002, mã BITIS50K (−50.000), chuyển khoản
     *    BT005 ×1 (765.000) + BT007 ×1 (640.000) = 1.405.000 → 1.355.000
     * ============================================================ */
    $r = createPosOrder($pdo, 'NV002', [
        ['ma_bien_the' => 'BT005', 'so_luong' => 1],
        ['ma_bien_the' => 'BT007', 'so_luong' => 1],
    ], 'Chuyển khoản', 0, 'KH002', 'BITIS50K');
    $createdMaHD[] = $r['ma_hd'];
    $maHD2 = $r['ma_hd'];

    check('pos2_thanh_cong', $r['error'] === ''
        && preg_match('/^HD\d{3}$/', $maHD2) === 1
        && $r['tong_tien'] === 1355000
        && $r['giam_gia'] === 50000
        && $r['so_dong'] === 2);

    $hd2 = rowById($pdo, 'HOADON', 'MaHD', $maHD2);
    check('pos2_hoadon', $hd2 !== []
        && $hd2['LoaiHoaDon'] === 'Tại quầy'
        && $hd2['TrangThai'] === 'Hoàn thành'
        && $hd2['MaKH'] === 'KH002'
        && $hd2['MaKM'] === 'KM001'
        && $hd2['MaNV'] === 'NV002'
        && $hd2['DiaChiGiaoHang'] === null
        && (float)$hd2['TongTien'] === 1355000.0
        && (float)$hd2['TienKhachTra'] === 1355000.0);   // chuyển khoản = tổng tiền

    // Phân bổ ChietKhau: dòng 1 = round(765.000×50.000/1.405.000) = 27.224;
    // dòng cuối nhận phần dư = 22.776.
    $stmt = $pdo->prepare('SELECT MaBienThe, DonGia, ChietKhau FROM CHITIETHOADON
                           WHERE MaHD = :ma_hd ORDER BY MaCTHD');
    $stmt->execute([':ma_hd' => $maHD2]);
    $ct2 = $stmt->fetchAll();
    check('pos2_2_dong', count($ct2) === 2);
    check('pos2_chiet_khau', $ct2[0]['MaBienThe'] === 'BT005'
        && (float)$ct2[0]['ChietKhau'] === 27224.0
        && $ct2[1]['MaBienThe'] === 'BT007'
        && (float)$ct2[1]['ChietKhau'] === 22776.0);

    $tt2 = rowById($pdo, 'THANHTOAN', 'MaHD', $maHD2);
    check('pos2_thanhtoan', $tt2 !== []
        && $tt2['PhuongThucTT'] === 'Chuyển khoản'
        && (float)$tt2['SoTien'] === 1355000.0
        && $tt2['TrangThai'] === 'Đã thanh toán'
        && $tt2['NgayThanhToan'] !== null);

    $stockNow = $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    check('pos2_tru_kho_dung', $stockNow['BT005'] === 19     // 20 − 1
        && $stockNow['BT007'] === 14                          // 15 − 1
        && $stockNow['BT006'] === 16);

    /* ============================================================
     * 6. ĐƠN POS 3 – dòng trùng biến thể được GỘP, tiền mặt đúng bằng tổng
     *    BT001 ×1 + BT001 ×2 = ×3 × 475.000 = 1.425.000 (đưa đúng 1.425.000)
     * ============================================================ */
    $r = createPosOrder($pdo, 'NV001', [
        ['ma_bien_the' => 'BT001', 'so_luong' => 1],
        ['ma_bien_the' => 'BT001', 'so_luong' => 2],
    ], 'Tiền mặt', 1425000, 'KH001');
    $createdMaHD[] = $r['ma_hd'];
    $maHD3 = $r['ma_hd'];

    check('pos3_gop_dong', $r['error'] === ''
        && $r['so_dong'] === 1                      // gộp thành 1 dòng chi tiết
        && $r['tong_tien'] === 1425000
        && $r['giam_gia'] === 0);

    $ct3 = onlyDetail($pdo, $maHD3);
    check('pos3_chitiet_gop', $ct3 !== []
        && $ct3['MaBienThe'] === 'BT001'
        && (int)$ct3['SoLuong'] === 3);

    $hd3 = rowById($pdo, 'HOADON', 'MaHD', $maHD3);
    check('pos3_tien_mat_dung_bang', $hd3 !== []
        && (float)$hd3['TienKhachTra'] === 1425000.0   // >= tổng → hợp lệ
        && $hd3['MaKH'] === 'KH001'
        && $hd3['MaNV'] === 'NV001');

    $stockNow = $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    check('pos3_tru_kho_dung', $stockNow['BT001'] === 45);   // 48 − 3

    /* ============================================================
     * 7. getInvoiceForPrint() – dữ liệu in hóa đơn
     * ============================================================ */
    $inv = getInvoiceForPrint($pdo, $maHD1);
    check('inv1_keys', $inv !== null
        && array_keys($inv) === ['ho_don', 'khach_hang', 'khuyen_mai', 'thanhtoan', 'chi_tiet']);
    check('inv1_hoadon', $inv['ho_don']['MaHD'] === $maHD1
        && $inv['ho_don']['LoaiHoaDon'] === 'Tại quầy'
        && $inv['ho_don']['TrangThai'] === 'Hoàn thành'
        && (float)$inv['ho_don']['TongTien'] === 1530000.0
        && (float)$inv['ho_don']['TienKhachTra'] === 2000000.0
        && $inv['ho_don']['TenNhanVien'] === 'Nguyễn Thị Thu');
    check('inv1_khach_vang_lai', $inv['khach_hang'] === null);
    check('inv1_khong_km', $inv['khuyen_mai'] === null);
    check('inv1_thanhtoan', $inv['thanhtoan'] !== null
        && $inv['thanhtoan']['PhuongThucTT'] === 'Tiền mặt'
        && $inv['thanhtoan']['TrangThai'] === 'Đã thanh toán');
    check('inv1_chi_tiet', count($inv['chi_tiet']) === 1
        && $inv['chi_tiet'][0]['TenSP'] === 'Giày Thể Thao Nam Biti\'s Hunter Street HSM008602'
        && $inv['chi_tiet'][0]['TenMau'] === 'Nâu Đậm'
        && $inv['chi_tiet'][0]['TenKT'] === '39'
        && $inv['chi_tiet'][0]['MaSKU'] === 'HSM008602NAD39'
        && (int)$inv['chi_tiet'][0]['SoLuong'] === 2
        && (float)$inv['chi_tiet'][0]['DonGia'] === 765000.0
        && (float)$inv['chi_tiet'][0]['ThanhTien'] === 1530000.0);

    $inv = getInvoiceForPrint($pdo, $maHD2);
    check('inv2_khach_km', $inv !== null
        && $inv['khach_hang']['MaKH'] === 'KH002'
        && $inv['khach_hang']['HoTen'] === 'Nguyễn Văn An'
        && $inv['khach_hang']['SoDienThoai'] === '0987654321'
        && $inv['khuyen_mai']['MaKM'] === 'KM001'
        && $inv['khuyen_mai']['MaCode'] === 'BITIS50K'
        && count($inv['chi_tiet']) === 2
        && (float)$inv['ho_don']['TongTien'] === 1355000.0);

    // Hóa đơn mẫu POS (HD003 có khách KH001) và đơn Online (DH002).
    // Lưu ý: trạng thái DH002 do người dùng thay đổi khi test trên trình duyệt
    // (US09) → so sánh theo ảnh chụp lúc bắt đầu test, không hardcode.
    $inv = getInvoiceForPrint($pdo, 'HD003');
    check('inv_hd003_mau', $inv !== null
        && $inv['khach_hang']['HoTen'] === 'Dương Ánh'
        && $inv['khuyen_mai'] === null
        && $inv['thanhtoan']['PhuongThucTT'] === 'Tiền mặt'
        && (float)$inv['thanhtoan']['SoTien'] === 360000.0);
    $inv = getInvoiceForPrint($pdo, 'DH002');
    check('inv_dh002_online', $inv !== null
        && $inv['ho_don']['LoaiHoaDon'] === 'Trực tuyến'
        && $inv['ho_don']['TrangThai'] === $sampleStatus['DH002']
        && $inv['ho_don']['TenNhanVien'] === null        // MaNV = NULL → LEFT JOIN
        && $inv['khach_hang']['MaKH'] === 'KH003'
        && $inv['thanhtoan']['TrangThai'] === 'Chưa thanh toán'
        && count($inv['chi_tiet']) === 1
        && (int)$inv['chi_tiet'][0]['SoLuong'] === 2);

    check('inv_ma_rong_null', getInvoiceForPrint($pdo, '') === null);
    check('inv_khong_ton_tai', getInvoiceForPrint($pdo, 'HD999') === null);
    check('inv_injection', getInvoiceForPrint($pdo, "HD001' OR '1'='1") === null);

    /* ============================================================
     * 8. DỮ LIỆU MẪU KHÔNG BỊ ẢNH HƯỞNG
     * ============================================================ */
    $stmt = $pdo->prepare('SELECT MaHD, TrangThai FROM HOADON
                           WHERE MaHD IN (\'DH001\',\'DH002\',\'HD001\',\'HD002\',\'HD003\')
                           ORDER BY MaHD');
    $stmt->execute();
    $nowSample = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    // Trạng thái 5 đơn mẫu phải GIỐNG ảnh chụp lúc bắt đầu (test không đụng tới).
    check('mau_don_nguyen_trang_thai', $nowSample === $sampleStatus
        && $nowSample['HD001'] === 'Hoàn thành'
        && $nowSample['DH001'] === 'Hoàn thành');
    check('mau_khuyenmai_3', (int)$pdo->query('SELECT COUNT(*) FROM KHUYENMAI')->fetchColumn() === 3);
    check('mau_3_don_pos_con_day', (int)$pdo->query(
        "SELECT COUNT(*) FROM HOADON WHERE MaHD IN ('HD001','HD002','HD003','DH001','DH002')"
    )->fetchColumn() === 5);
    check('mau_gio_nguyen', $pdo->query('SELECT MaKH, MaBienThe, SoLuong FROM GIOHANG ORDER BY MaKH, MaBienThe')
        ->fetchAll(PDO::FETCH_ASSOC) === $sampleCart);
} catch (Throwable $e) {
    $fails++;
    echo '[FAIL] Ngoại lệ không mong muốn: ' . $e->getMessage() . PHP_EOL;
} finally {
    /* ---------- DỌN DỮ LIỆU TEST (bắt buộc theo AGENTS §11) ---------- */
    try {
        // 1) CỘNG HOÀN TỒN KHO về đúng ảnh chụp mẫu.
        foreach ($stockSnapshot as $maBienThe => $ton) {
            $stmt = $pdo->prepare('UPDATE BIENTHE_SANPHAM SET SoLuongTon = :ton
                                   WHERE MaBienThe = :ma_bien_the');
            $stmt->execute([':ton' => $ton, ':ma_bien_the' => $maBienThe]);
        }

        // 2) DELETE các bản ghi test: con trước, mẹ sau.
        foreach (array_filter($createdMaHD) as $maHD) {
            $stmt = $pdo->prepare('DELETE FROM CHITIETHOADON WHERE MaHD = :ma_hd');
            $stmt->execute([':ma_hd' => $maHD]);
            $stmt = $pdo->prepare('DELETE FROM THANHTOAN WHERE MaHD = :ma_hd');
            $stmt->execute([':ma_hd' => $maHD]);
            $stmt = $pdo->prepare('DELETE FROM HOADON WHERE MaHD = :ma_hd');
            $stmt->execute([':ma_hd' => $maHD]);
        }

        $left = [
            'HOADON'    => (int)$pdo->query('SELECT COUNT(*) FROM HOADON')->fetchColumn(),
            'CHITIET'   => (int)$pdo->query('SELECT COUNT(*) FROM CHITIETHOADON')->fetchColumn(),
            'THANHTOAN' => (int)$pdo->query('SELECT COUNT(*) FROM THANHTOAN')->fetchColumn(),
            'KHUYENMAI' => (int)$pdo->query('SELECT COUNT(*) FROM KHUYENMAI')->fetchColumn(),
        ];
        $stockLeft = $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        $cartLeft = $pdo->query('SELECT MaKH, MaBienThe, SoLuong FROM GIOHANG ORDER BY MaKH, MaBienThe')
            ->fetchAll(PDO::FETCH_ASSOC);
        $statusLeft = $pdo->query('SELECT MaHD, TrangThai FROM HOADON
                                   WHERE MaHD IN (\'DH001\',\'DH002\',\'HD001\',\'HD002\',\'HD003\')
                                   ORDER BY MaHD')
            ->fetchAll(PDO::FETCH_KEY_PAIR);

        $cleanOk = $left === $sampleCount
            && $stockLeft === $stockSnapshot
            && $cartLeft === $sampleCart
            && $statusLeft === $sampleStatus;
        check('cleanup_ve_du_lieu_mau', $cleanOk);
        echo 'CLEANUP: ' . json_encode($left, JSON_UNESCAPED_UNICODE)
            . ' | kho=' . json_encode($stockLeft)
            . ($cleanOk ? " (đúng dữ liệu mẫu)\n" : " (KHÔNG khớp)\n");
    } catch (PDOException $e) {
        echo '[WARN] Cleanup lỗi: ' . $e->getMessage() . PHP_EOL;
    }
}

echo "\nKẾT QUẢ: $passes passed, $fails failed.\n";
exit($fails > 0 ? 1 : 0);

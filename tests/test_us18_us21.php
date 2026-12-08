<?php
/**
 * tests/test_us18_us21.php
 * Kiểm thử US18 + US19 + US20 + US21 (Sprint 4):
 *   US18 – models/return_model.php:
 *     - getReturnOrderInfo()        (SoLuongConCoTheTra = SoLuong - đã trả)
 *     - validateReturnEligibility() (3 điều kiện: Hoàn thành / <= 7 ngày / không KM-giảm giá)
 *     - createReturnReceipt()       (Transaction: PDT + CTDT + CỘNG kho khi DuocNhapLaiKho = 1)
 *     - getReturnHistory()
 *   US19 – models/inventory_model.php:
 *     - addSupplier / updateSupplier / setSupplierStatus / getSuppliers(activeOnly)
 *   US20 – models/inventory_model.php:
 *     - createImportReceipt()  (Chờ xác nhận – CHƯA cộng kho)
 *     - confirmImportReceipt() (Chỉ CV01 – CỘNG SoLuongNhap)
 *   US21 – models/inventory_model.php:
 *     - createStockCheck()  (Đang kiểm – TonHeThong tự nạp, bắt buộc LyDo khi lệch – CHƯA đổi kho)
 *     - confirmStockCheck() (Chỉ CV01 – SoLuongTon = TonThucTe)
 * Chạy:  php tests/test_us18_us21.php
 * Tự động xóa bản ghi test + khôi phục tồn kho ở cuối script (try/finally)
 * – theo AGENTS §11.
 */

$root = dirname(__DIR__);
require_once $root . '/config/db.php';
require_once $root . '/config/constants.php';
require_once $root . '/includes/helpers.php';
require_once $root . '/models/return_model.php';
require_once $root . '/models/inventory_model.php';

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

// ---------- Ảnh chụp dữ liệu mẫu (phải giữ nguyên tuyệt đối) ----------
$stockSnapshot = $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
    ->fetchAll(PDO::FETCH_KEY_PAIR);
$countsSnapshot = [
    'HOADON'          => (int)$pdo->query('SELECT COUNT(*) FROM HOADON')->fetchColumn(),
    'CHITIET'         => (int)$pdo->query('SELECT COUNT(*) FROM CHITIETHOADON')->fetchColumn(),
    'PHIEUDOITRA'     => (int)$pdo->query('SELECT COUNT(*) FROM PHIEUDOITRA')->fetchColumn(),
    'CHITIETDOITRA'   => (int)$pdo->query('SELECT COUNT(*) FROM CHITIETDOITRA')->fetchColumn(),
    'NHACUNGCAP'      => (int)$pdo->query('SELECT COUNT(*) FROM NHACUNGCAP')->fetchColumn(),
    'PHIEUNHAP'       => (int)$pdo->query('SELECT COUNT(*) FROM PHIEUNHAP')->fetchColumn(),
    'CHITIETPHIEUNHAP'=> (int)$pdo->query('SELECT COUNT(*) FROM CHITIETPHIEUNHAP')->fetchColumn(),
    'PHIEUKIEMKE'     => (int)$pdo->query('SELECT COUNT(*) FROM PHIEUKIEMKE')->fetchColumn(),
    'CHITIETPHIEUKIEMKE' => (int)$pdo->query('SELECT COUNT(*) FROM CHITIETPHIEUKIEMKE')->fetchColumn(),
];

// Mã test sinh ra – sẽ xóa ở finally.
$createdNCC  = null;
$createdPN   = null;
$createdPKK  = null;
$createdPDT  = [];

$bt007 = (int)$stockSnapshot['BT007'];   // 15
$bt005 = (int)$stockSnapshot['BT005'];   // 20
$bt001 = (int)$stockSnapshot['BT001'];   // 48
$bt002 = (int)$stockSnapshot['BT002'];   // 39
$bt003 = (int)$stockSnapshot['BT003'];   // 29
$bt004 = (int)$stockSnapshot['BT004'];   // 30

function stockOf(PDO $pdo, string $maBienThe): int
{
    $stmt = $pdo->prepare('SELECT SoLuongTon FROM BIENTHE_SANPHAM WHERE MaBienThe = ?');
    $stmt->execute([$maBienThe]);

    return (int)$stmt->fetchColumn();
}

function countOf(PDO $pdo, string $table): int
{
    return (int)$pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
}

try {
    /* ============================================================
     * 1. US18 – getReturnOrderInfo
     * ============================================================ */
    check('info_khong_ma', getReturnOrderInfo($pdo, '') === null);
    check('info_khong_ton_tai', getReturnOrderInfo($pdo, 'HD999') === null);

    // HD002: CTHD003 SoLuong=1, PDT001 đã trả 1 → SoLuongConCoTheTra = 0.
    $infoHD002 = getReturnOrderInfo($pdo, 'HD002');
    check('info_hd002_co_san_pham', $infoHD002 !== null && count($infoHD002['items']) === 1);
    check('info_hd002_da_tra_het',
        $infoHD002 !== null
        && (int)$infoHD002['items'][0]['SoLuong'] === 1
        && (int)$infoHD002['items'][0]['SoLuongConCoTheTra'] === 0);

    // DH002: còn 2 (chưa từng trả) – nhưng TrangThai 'Chờ xác nhận'.
    $infoDH002 = getReturnOrderInfo($pdo, 'DH002');
    check('info_dh002_con_2',
        $infoDH002 !== null
        && (int)$infoDH002['items'][0]['SoLuongConCoTheTra'] === 2);

    /* ============================================================
     * 2. US18 – validateReturnEligibility (3 điều kiện)
     * ============================================================ */
    // Điều kiện 1: chưa Hoàn thành.
    $err = validateReturnEligibility($infoDH002['order'], $infoDH002['items']);
    check('val_dh002_chua_hoan_thanh', str_contains($err, 'đã hoàn thành'));

    // Điều kiện 2: quá 7 ngày (HD002 lập 2026-11-10 – luôn > 7 ngày).
    $err = validateReturnEligibility($infoHD002['order'], $infoHD002['items']);
    check('val_hd002_qua_7_ngay', str_contains($err, '7 ngày'));

    // Điều kiện 3a: MaKM khác NULL → "không được đổi trả" (đơn mới để khỏi dính điều kiện 2).
    $pdo->exec("INSERT INTO HOADON (MaHD, MaKH, MaNV, MaKM, NgayLap, LoaiHoaDon, TongTien, TrangThai)
                VALUES ('HDTEST18C', NULL, 'NV002', 'KM001', NOW(), 'Tại quầy', 500000, 'Hoàn thành')");
    $pdo->exec("INSERT INTO CHITIETHOADON (MaCTHD, MaHD, MaBienThe, SoLuong, DonGia, ChietKhau)
                VALUES ('CTHDT1803', 'HDTEST18C', 'BT001', 1, 500000, 0)");
    $infoC = getReturnOrderInfo($pdo, 'HDTEST18C');
    $err = validateReturnEligibility($infoC['order'], $infoC['items']);
    check('val_co_khuyen_mai_bi_chan', str_contains($err, 'khuyến mãi'));

    // Điều kiện 3b: dòng có ChietKhau > 0 → "không được đổi trả".
    $pdo->exec("INSERT INTO HOADON (MaHD, MaKH, MaNV, MaKM, NgayLap, LoaiHoaDon, TongTien, TrangThai)
                VALUES ('HDTEST18B', NULL, 'NV002', NULL, NOW(), 'Tại quầy', 450000, 'Hoàn thành')");
    $pdo->exec("INSERT INTO CHITIETHOADON (MaCTHD, MaHD, MaBienThe, SoLuong, DonGia, ChietKhau)
                VALUES ('CTHDT1802', 'HDTEST18B', 'BT005', 1, 450000, 50000)");
    $infoB = getReturnOrderInfo($pdo, 'HDTEST18B');
    $err = validateReturnEligibility($infoB['order'], $infoB['items']);
    check('val_giam_gia_bi_chan', str_contains($err, 'giảm giá'));

    // Đơn hợp lệ: Hoàn thành + trong 7 ngày + không KM + không giảm giá.
    $pdo->exec("INSERT INTO HOADON (MaHD, MaKH, MaNV, MaKM, NgayLap, LoaiHoaDon, TongTien, TrangThai)
                VALUES ('HDTEST18', NULL, 'NV002', NULL, NOW(), 'Tại quầy', 1400000, 'Hoàn thành')");
    $pdo->exec("INSERT INTO CHITIETHOADON (MaCTHD, MaHD, MaBienThe, SoLuong, DonGia, ChietKhau)
                VALUES ('CTHDT1801', 'HDTEST18', 'BT007', 2, 500000, 0)");
    $pdo->exec("INSERT INTO CHITIETHOADON (MaCTHD, MaHD, MaBienThe, SoLuong, DonGia, ChietKhau)
                VALUES ('CTHDT1804', 'HDTEST18', 'BT005', 1, 400000, 0)");
    $infoOK = getReturnOrderInfo($pdo, 'HDTEST18');
    $err = validateReturnEligibility($infoOK['order'], $infoOK['items']);
    check('val_don_hop_le', $err === '');
    check('info_hdtest_con_2_1',
        (int)$infoOK['items'][0]['SoLuongConCoTheTra'] === 2
        && (int)$infoOK['items'][1]['SoLuongConCoTheTra'] === 1);

    /* ============================================================
     * 3. US18 – createReturnReceipt (validate + Transaction + cộng kho)
     * ============================================================ */
    $cntPDT0 = countOf($pdo, 'PHIEUDOITRA');

    $r = createReturnReceipt($pdo, '', 'NV002', 'Ly do', [['ma_cthd' => 'CTHDT1801', 'so_luong_tra' => '1', 'tinh_trang_sp' => 'OK', 'duoc_nhap_lai_kho' => true]]);
    check('ret_ma_don_rong', str_contains($r['error'], 'nhập mã hóa đơn'));

    $r = createReturnReceipt($pdo, 'HD999', 'NV002', 'Ly do', [['ma_cthd' => 'X', 'so_luong_tra' => '1', 'tinh_trang_sp' => 'OK', 'duoc_nhap_lai_kho' => true]]);
    check('ret_khong_ton_tai', str_contains($r['error'], 'không tồn tại'));

    $r = createReturnReceipt($pdo, 'HDTEST18', 'NV999', 'Ly do', [['ma_cthd' => 'CTHDT1801', 'so_luong_tra' => '1', 'tinh_trang_sp' => 'OK', 'duoc_nhap_lai_kho' => true]]);
    check('ret_nv_ao', str_contains($r['error'], 'Nhân viên'));

    $r = createReturnReceipt($pdo, 'HDTEST18', 'NV002', 'Ly do', []);
    check('ret_khong_dong_nao', str_contains($r['error'], 'ít nhất một sản phẩm'));

    $r = createReturnReceipt($pdo, 'HDTEST18', 'NV002', 'Ly do', [['ma_cthd' => 'CTHDX999', 'so_luong_tra' => '1', 'tinh_trang_sp' => 'OK', 'duoc_nhap_lai_kho' => true]]);
    check('ret_dong_sai', str_contains($r['error'], 'không thuộc hóa đơn'));

    $r = createReturnReceipt($pdo, 'HDTEST18', 'NV002', 'Ly do', [['ma_cthd' => 'CTHDT1801', 'so_luong_tra' => 'abc', 'tinh_trang_sp' => 'OK', 'duoc_nhap_lai_kho' => true]]);
    check('ret_sl_sai', str_contains($r['error'], 'Số lượng trả không hợp lệ'));

    $r = createReturnReceipt($pdo, 'HDTEST18', 'NV002', 'Ly do', [['ma_cthd' => 'CTHDT1801', 'so_luong_tra' => '1', 'tinh_trang_sp' => '', 'duoc_nhap_lai_kho' => true]]);
    check('ret_thieu_tinh_trang', str_contains($r['error'], 'tình trạng sản phẩm'));

    // Trả vượt số lượng còn có thể trả (mới bán 2, chưa trả gì → thử trả 5).
    $r = createReturnReceipt($pdo, 'HDTEST18', 'NV002', 'Ly do', [['ma_cthd' => 'CTHDT1801', 'so_luong_tra' => '5', 'tinh_trang_sp' => 'OK', 'duoc_nhap_lai_kho' => true]]);
    check('ret_tra_vuot', str_contains($r['error'], 'tối đa 2'));

    check('ret_loi_khong_tao_phieu', countOf($pdo, 'PHIEUDOITRA') === $cntPDT0);

    // Hợp lệ: trả 1 BT007, DuocNhapLaiKho = 1 → CỘNG kho.
    $r = createReturnReceipt($pdo, 'HDTEST18', 'NV002', 'Khach tra loi keo nhe', [
        ['ma_cthd' => 'CTHDT1801', 'so_luong_tra' => '1', 'tinh_trang_sp' => 'Lỗi keo nhẹ nhà sản xuất', 'duoc_nhap_lai_kho' => true],
    ]);
    check('ret_tao_phieu_1', $r['error'] === '' && $r['ma_pdt'] === 'PDT004');
    check('ret_so_tien_hoan_1', $r['so_tien_hoan'] === 500000.0 || $r['so_tien_hoan'] === 500000);
    check('ret_cong_kho_bt007', stockOf($pdo, 'BT007') === $bt007 + 1);

    $pdt = $pdo->query("SELECT * FROM PHIEUDOITRA WHERE MaPDT = 'PDT004'")->fetch();
    check('ret_db_phieu_1', $pdt !== false
        && $pdt['MaHD'] === 'HDTEST18'
        && $pdt['MaNV'] === 'NV002'
        && $pdt['TrangThai'] === 'Đã hoàn tất'
        && (int)$pdt['SoTienHoan'] === 500000);
    $ctdt = $pdo->query("SELECT * FROM CHITIETDOITRA WHERE MaPDT = 'PDT004'")->fetch();
    check('ret_db_chi_tiet_1', $ctdt !== false
        && $ctdt['MaCTHD'] === 'CTHDT1801'
        && (int)$ctdt['SoLuongTra'] === 1
        && (int)$ctdt['DuocNhapLaiKho'] === 1);

    // SoLuongConCoTheTra sau khi trả 1: 2 - 1 = 1.
    $infoOK = getReturnOrderInfo($pdo, 'HDTEST18');
    check('ret_con_tra_sau_tra_1', (int)$infoOK['items'][0]['SoLuongConCoTheTra'] === 1);

    // Trả tiếp 1 → còn 0, cộng thêm 1 kho.
    $r = createReturnReceipt($pdo, 'HDTEST18', 'NV002', 'Khach doi lay', [
        ['ma_cthd' => 'CTHDT1801', 'so_luong_tra' => '1', 'tinh_trang_sp' => 'Nguyên tem', 'duoc_nhap_lai_kho' => true],
    ]);
    check('ret_tao_phieu_2', $r['error'] === '' && $r['ma_pdt'] === 'PDT005');
    check('ret_cong_kho_bt007_lan2', stockOf($pdo, 'BT007') === $bt007 + 2);
    $infoOK = getReturnOrderInfo($pdo, 'HDTEST18');
    check('ret_con_tra_0', (int)$infoOK['items'][0]['SoLuongConCoTheTra'] === 0);

    // Trả tiếp → lỗi (đã hết).
    $r = createReturnReceipt($pdo, 'HDTEST18', 'NV002', 'Ly do', [
        ['ma_cthd' => 'CTHDT1801', 'so_luong_tra' => '1', 'tinh_trang_sp' => 'OK', 'duoc_nhap_lai_kho' => true],
    ]);
    check('ret_het_hang_bi_chan', str_contains($r['error'], 'tối đa 0'));

    // DuocNhapLaiKho = 0 → KHÔNG cộng kho (BT005).
    $r = createReturnReceipt($pdo, 'HDTEST18', 'NV002', 'Hang hong khong ban lai', [
        ['ma_cthd' => 'CTHDT1804', 'so_luong_tra' => '1', 'tinh_trang_sp' => 'Hỏng hoàn toàn', 'duoc_nhap_lai_kho' => false],
    ]);
    check('ret_tao_phieu_3_khong_cong_kho', $r['error'] === ''
        && stockOf($pdo, 'BT005') === $bt005
        && $r['so_tien_hoan'] == 400000);

    // Đơn có KM / giảm giá / chưa hoàn thành → bị chặn khi tạo phiếu.
    $r = createReturnReceipt($pdo, 'HDTEST18C', 'NV002', 'Ly do', [
        ['ma_cthd' => 'CTHDT1803', 'so_luong_tra' => '1', 'tinh_trang_sp' => 'OK', 'duoc_nhap_lai_kho' => true],
    ]);
    check('ret_khuyen_mai_bi_chan', str_contains($r['error'], 'khuyến mãi'));

    $r = createReturnReceipt($pdo, 'HDTEST18B', 'NV002', 'Ly do', [
        ['ma_cthd' => 'CTHDT1802', 'so_luong_tra' => '1', 'tinh_trang_sp' => 'OK', 'duoc_nhap_lai_kho' => true],
    ]);
    check('ret_giam_gia_bi_chan', str_contains($r['error'], 'giảm giá'));

    $r = createReturnReceipt($pdo, 'DH002', 'NV002', 'Ly do', [
        ['ma_cthd' => 'CTHD006', 'so_luong_tra' => '1', 'tinh_trang_sp' => 'OK', 'duoc_nhap_lai_kho' => true],
    ]);
    check('ret_chua_hoan_thanh_bi_chan', str_contains($r['error'], 'đã hoàn thành'));

    /* ============================================================
     * 4. US18 – getReturnHistory
     * ============================================================ */
    $history = getReturnHistory($pdo);
    $pdtIds  = array_column($history, 'MaPDT');
    check('history_co_phieu_moi', in_array('PDT004', $pdtIds, true)
        && in_array('PDT005', $pdtIds, true)
        && in_array('PDT006', $pdtIds, true)
        && in_array('PDT001', $pdtIds, true));
    check('history_nhan_vien', $history[0]['HoTen'] !== ''
        && $pdtIds[0] === 'PDT006');   // Mới nhất trước (mới lập 3 phiếu: 004 → 005 → 006).

    /* ============================================================
     * 5. US19 – Nhà cung cấp
     * ============================================================ */
    $r = addSupplier($pdo, '', '0909123456', '', '');
    check('ncc_thieu_ten', str_contains($r['error'], 'tên nhà cung cấp'));

    $r = addSupplier($pdo, 'NCC Test US19', 'abc', '', '');
    check('ncc_sdt_sai', str_contains($r['error'], 'Số điện thoại'));

    $r = addSupplier($pdo, 'NCC Test US19', '0909123456', 'sai-email', '');
    check('ncc_email_sai', str_contains($r['error'], 'Email'));

    $r = addSupplier($pdo, 'NCC Test US19', '0909123456', 'test@bitis.vn', '123 Test Đường');
    check('ncc_them_ok', $r['error'] === '' && $r['ma_ncc'] !== null);
    $createdNCC = $r['ma_ncc'];

    $r = addSupplier($pdo, 'NCC Test US19', '0909123457', 'test2@bitis.vn', '');
    check('ncc_trung_ten', str_contains($r['error'], 'đã tồn tại'));

    $ncc = getSupplierById($pdo, $createdNCC);
    check('ncc_doc_du_lieu', $ncc !== null
        && $ncc['TenNCC'] === 'NCC Test US19'
        && $ncc['TrangThai'] === SUPPLIER_STATUS_ACTIVE);

    $err = updateSupplier($pdo, $createdNCC, '', '0909123456', '', '');
    check('ncc_sua_thieu_ten', str_contains($err, 'tên nhà cung cấp'));

    $err = updateSupplier($pdo, 'NCC999', 'NCC Khac', '0909123456', '', '');
    check('ncc_sua_khong_ton_tai', str_contains($err, 'không tồn tại'));

    $err = updateSupplier($pdo, $createdNCC, 'NCC Test US19 Sua', '0909123456', 'sua@bitis.vn', '456 Sửa Đường');
    check('ncc_sua_ok', $err === '');

    // Đổi trạng thái → 'Ngưng': không còn hiện ở danh sách active (form nhập kho).
    $err = setSupplierStatus($pdo, $createdNCC, 'Sai Trang Thai');
    check('ncc_trang_thai_sai', str_contains($err, 'không hợp lệ'));

    $err = setSupplierStatus($pdo, $createdNCC, SUPPLIER_STATUS_INACTIVE);
    check('ncc_ngung_ok', $err === '');
    $activeIds = array_column(getSuppliers($pdo, true), 'MaNCC');
    check('ncc_ngung_khong_hien_active', !in_array($createdNCC, $activeIds, true)
        && in_array('NCC01', $activeIds, true)
        && in_array('NCC02', $activeIds, true));

    $err = setSupplierStatus($pdo, $createdNCC, SUPPLIER_STATUS_ACTIVE);
    check('ncc_hop_tac_lai', $err === '' && in_array($createdNCC, array_column(getSuppliers($pdo, true), 'MaNCC'), true));

    /* ============================================================
     * 6. US20 – Phiếu nhập kho
     * ============================================================ */
    $cntPN0  = countOf($pdo, 'PHIEUNHAP');
    $cntCTPN0 = countOf($pdo, 'CHITIETPHIEUNHAP');

    // NCC 'Ngưng' không được tạo phiếu nhập.
    setSupplierStatus($pdo, $createdNCC, SUPPLIER_STATUS_INACTIVE);
    $r = createImportReceipt($pdo, $createdNCC, 'NV003', 'Nhap thu nghiem', [
        ['ma_bien_the' => 'BT001', 'so_luong' => '5', 'don_gia' => '150000'],
    ]);
    check('pn_ncc_ngung_bi_chan', str_contains($r['error'], 'Ngưng'));
    setSupplierStatus($pdo, $createdNCC, SUPPLIER_STATUS_ACTIVE);

    $r = createImportReceipt($pdo, 'NCC999', 'NV003', '', [
        ['ma_bien_the' => 'BT001', 'so_luong' => '5', 'don_gia' => '150000'],
    ]);
    check('pn_ncc_khong_ton_tai', str_contains($r['error'], 'nhà cung cấp'));

    $r = createImportReceipt($pdo, $createdNCC, 'NV003', '', []);
    check('pn_khong_dong', str_contains($r['error'], 'ít nhất một sản phẩm'));

    $r = createImportReceipt($pdo, $createdNCC, 'NV003', '', [['ma_bien_the' => '', 'so_luong' => '5', 'don_gia' => '150000']]);
    check('pn_dong_trong', str_contains($r['error'], 'chọn sản phẩm'));

    $r = createImportReceipt($pdo, $createdNCC, 'NV003', '', [['ma_bien_the' => 'BT001', 'so_luong' => '0', 'don_gia' => '150000']]);
    check('pn_sl_sai', str_contains($r['error'], 'Số lượng nhập'));

    $r = createImportReceipt($pdo, $createdNCC, 'NV003', '', [['ma_bien_the' => 'BT001', 'so_luong' => '5', 'don_gia' => '-1000']]);
    check('pn_gia_am', str_contains($r['error'], 'Đơn giá nhập'));

    $r = createImportReceipt($pdo, $createdNCC, 'NV003', '', [['ma_bien_the' => 'BT999', 'so_luong' => '5', 'don_gia' => '150000']]);
    check('pn_bien_the_ao', str_contains($r['error'], 'không tồn tại'));

    // Hợp lệ: 5×150.000 + 3×100.000 = 1.050.000 – CHƯA cộng kho.
    $r = createImportReceipt($pdo, $createdNCC, 'NV003', 'Nhap lo thu nghiem US20', [
        ['ma_bien_the' => 'BT001', 'so_luong' => '5', 'don_gia' => '150000'],
        ['ma_bien_the' => 'BT002', 'so_luong' => '3', 'don_gia' => '100000'],
    ]);
    check('pn_tao_ok', $r['error'] === '' && $r['ma_pn'] !== null);
    $createdPN = $r['ma_pn'];
    check('pn_ma_tiep_theo', $createdPN === 'PN005');
    check('pn_chua_cong_kho', stockOf($pdo, 'BT001') === $bt001 && stockOf($pdo, 'BT002') === $bt002);

    $detail = getImportReceiptDetail($pdo, $createdPN);
    check('pn_db_trang_thai', $detail !== null
        && $detail['receipt']['TrangThai'] === IMPORT_STATUS_PENDING
        && (int)$detail['receipt']['TongTienNhap'] === 1050000
        && count($detail['items']) === 2);

    // Xác nhận (mô phỏng CV01) → CỘNG kho.
    $r = confirmImportReceipt($pdo, $createdPN);
    check('pn_xac_nhan_ok', $r['error'] === '' && $r['ma_pn'] === $createdPN);
    check('pn_cong_kho', stockOf($pdo, 'BT001') === $bt001 + 5
        && stockOf($pdo, 'BT002') === $bt002 + 3);

    $detail = getImportReceiptDetail($pdo, $createdPN);
    check('pn_sau_xac_nhan', $detail['receipt']['TrangThai'] === IMPORT_STATUS_DONE);

    // Chốt lần 2 → lỗi; phiếu không tồn tại → lỗi.
    $r = confirmImportReceipt($pdo, $createdPN);
    check('pn_xac_nhan_lan2', str_contains($r['error'], 'trước đó'));
    $r = confirmImportReceipt($pdo, 'PN999');
    check('pn_khong_ton_tai', str_contains($r['error'], 'không tồn tại'));

    $receipts = getImportReceipts($pdo);
    check('pn_danh_sach_5', count($receipts) === $cntPN0 + 1);

    /* ============================================================
     * 7. US21 – Phiếu kiểm kê kho
     * ============================================================ */
    $cntPKK0   = countOf($pdo, 'PHIEUKIEMKE');
    $cntCTKK0  = countOf($pdo, 'CHITIETPHIEUKIEMKE');

    $r = createStockCheck($pdo, 'NV999', '', [
        ['ma_bien_the' => 'BT003', 'ton_thuc_te' => '29', 'ly_do' => ''],
    ]);
    check('kk_nv_ao', str_contains($r['error'], 'Nhân viên'));

    $r = createStockCheck($pdo, 'NV003', '', []);
    check('kk_khong_dong', str_contains($r['error'], 'ít nhất một'));

    $r = createStockCheck($pdo, 'NV003', '', [
        ['ma_bien_the' => 'BT999', 'ton_thuc_te' => '5', 'ly_do' => ''],
    ]);
    check('kk_bien_the_ao', str_contains($r['error'], 'không tồn tại'));

    $r = createStockCheck($pdo, 'NV003', '', [
        ['ma_bien_the' => 'BT003', 'ton_thuc_te' => '29', 'ly_do' => ''],
        ['ma_bien_the' => 'BT003', 'ton_thuc_te' => '28', 'ly_do' => 'Trung dong'],
    ]);
    check('kk_trung_bien_the', str_contains($r['error'], 'bị trùng'));

    $r = createStockCheck($pdo, 'NV003', '', [
        ['ma_bien_the' => 'BT003', 'ton_thuc_te' => '-1', 'ly_do' => ''],
    ]);
    check('kk_ton_am', str_contains($r['error'], 'lớn hơn hoặc bằng 0'));

    // Lệch tồn nhưng thiếu lý do → bắt buộc có LyDoChenhLech.
    $r = createStockCheck($pdo, 'NV003', '', [
        ['ma_bien_the' => 'BT003', 'ton_thuc_te' => '27', 'ly_do' => ''],
    ]);
    check('kk_lech_thieu_ly_do', str_contains($r['error'], 'lý do chênh lệch'));

    // Hợp lệ: BT003 lệch 29→27 (có lý do), BT004 khớp 30→30 – CHƯA đổi kho.
    $r = createStockCheck($pdo, 'NV003', 'Kiem ke thu nghiem US21', [
        ['ma_bien_the' => 'BT003', 'ton_thuc_te' => '27', 'ly_do' => 'Hư 2 đôi không đạt chuẩn bán'],
        ['ma_bien_the' => 'BT004', 'ton_thuc_te' => '30', 'ly_do' => ''],
    ]);
    check('kk_tao_ok', $r['error'] === '' && $r['ma_pkk'] !== null);
    $createdPKK = $r['ma_pkk'];
    check('kk_ma_tiep_theo', $createdPKK === 'PKK002');
    check('kk_chua_doi_kho', stockOf($pdo, 'BT003') === $bt003 && stockOf($pdo, 'BT004') === $bt004);

    $detail = getStockCheckDetail($pdo, $createdPKK);
    check('kk_db_trang_thai', $detail !== null
        && $detail['receipt']['TrangThai'] === CHECK_STATUS_IN_PROGRESS);
    // TonHeThong tự nạp từ SoLuongTon (không nhận từ client).
    check('kk_ton_he_thong_tu_nap',
        (int)$detail['items'][0]['TonHeThong'] === $bt003
        && (int)$detail['items'][0]['TonThucTe'] === 27
        && $detail['items'][0]['LyDoChenhLech'] !== null
        && (int)$detail['items'][1]['TonHeThong'] === $bt004
        && (int)$detail['items'][1]['TonThucTe'] === 30
        && $detail['items'][1]['LyDoChenhLech'] === null);

    // Chốt (mô phỏng CV01) → SoLuongTon = TonThucTe.
    $r = confirmStockCheck($pdo, $createdPKK);
    check('kk_chot_ok', $r['error'] === '' && $r['ma_pkk'] === $createdPKK);
    check('kk_cap_nhat_kho', stockOf($pdo, 'BT003') === 27 && stockOf($pdo, 'BT004') === 30);

    $detail = getStockCheckDetail($pdo, $createdPKK);
    check('kk_sau_chot', $detail['receipt']['TrangThai'] === CHECK_STATUS_DONE);

    // Chốt lần 2 → lỗi; phiếu không tồn tại → lỗi.
    $r = confirmStockCheck($pdo, $createdPKK);
    check('kk_chot_lan2', str_contains($r['error'], 'trước đó'));
    $r = confirmStockCheck($pdo, 'PKK999');
    check('kk_khong_ton_tai', str_contains($r['error'], 'không tồn tại'));

    $checks = getStockChecks($pdo);
    check('kk_danh_sach_2', count($checks) === $cntPKK0 + 1);

    // Đảm bảo số bản ghi tạo thêm đúng như kỳ vọng (dọn sạch ở finally).
    check('kk_phieu_tao_du', countOf($pdo, 'PHIEUNHAP') === $cntPN0 + 1
        && countOf($pdo, 'CHITIETPHIEUNHAP') === $cntCTPN0 + 2
        && countOf($pdo, 'PHIEUKIEMKE') === $cntPKK0 + 1
        && countOf($pdo, 'CHITIETPHIEUKIEMKE') === $cntCTKK0 + 2);
} catch (Throwable $e) {
    $fails++;
    echo '[FAIL] Ngoại lệ: ' . $e->getMessage() . PHP_EOL;
} finally {
    /* ---------- DỌN DỮ LIỆU TEST + KHÔI PHỤC MẪU ---------- */
    try {
        // US18: xóa phiếu đổi trả & đơn test (theo đúng thứ tự khóa ngoại).
        $pdo->exec("DELETE FROM CHITIETDOITRA WHERE MaCTHD LIKE 'CTHDT18%'");
        $pdo->exec("DELETE FROM PHIEUDOITRA WHERE MaHD LIKE 'HDTEST18%'");
        $pdo->exec("DELETE FROM CHITIETHOADON WHERE MaHD LIKE 'HDTEST18%'");
        $pdo->exec("DELETE FROM HOADON WHERE MaHD LIKE 'HDTEST18%'");

        // US20: xóa phiếu nhập test.
        if ($createdPN !== null) {
            $stmt = $pdo->prepare('DELETE FROM CHITIETPHIEUNHAP WHERE MaPN = ?');
            $stmt->execute([$createdPN]);
            $stmt = $pdo->prepare('DELETE FROM PHIEUNHAP WHERE MaPN = ?');
            $stmt->execute([$createdPN]);
        }

        // US21: xóa phiếu kiểm kê test.
        if ($createdPKK !== null) {
            $stmt = $pdo->prepare('DELETE FROM CHITIETPHIEUKIEMKE WHERE MaPKK = ?');
            $stmt->execute([$createdPKK]);
            $stmt = $pdo->prepare('DELETE FROM PHIEUKIEMKE WHERE MaPKK = ?');
            $stmt->execute([$createdPKK]);
        }

        // US19: xóa nhà cung cấp test (sau khi đã xóa PN – FK RESTRICT).
        if ($createdNCC !== null) {
            $stmt = $pdo->prepare('DELETE FROM NHACUNGCAP WHERE MaNCC = ?');
            $stmt->execute([$createdNCC]);
        }

        // Khôi phục toàn bộ tồn kho về ảnh chụp mẫu.
        foreach ($stockSnapshot as $maBienThe => $ton) {
            $stmt = $pdo->prepare('UPDATE BIENTHE_SANPHAM SET SoLuongTon = ? WHERE MaBienThe = ?');
            $stmt->execute([$ton, $maBienThe]);
        }

        // Verify 100% dữ liệu mẫu.
        $stockAfter = $pdo->query('SELECT MaBienThe, SoLuongTon FROM BIENTHE_SANPHAM ORDER BY MaBienThe')
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        $countsAfter = [
            'HOADON'          => countOf($pdo, 'HOADON'),
            'CHITIET'         => countOf($pdo, 'CHITIETHOADON'),
            'PHIEUDOITRA'     => countOf($pdo, 'PHIEUDOITRA'),
            'CHITIETDOITRA'   => countOf($pdo, 'CHITIETDOITRA'),
            'NHACUNGCAP'      => countOf($pdo, 'NHACUNGCAP'),
            'PHIEUNHAP'       => countOf($pdo, 'PHIEUNHAP'),
            'CHITIETPHIEUNHAP'=> countOf($pdo, 'CHITIETPHIEUNHAP'),
            'PHIEUKIEMKE'     => countOf($pdo, 'PHIEUKIEMKE'),
            'CHITIETPHIEUKIEMKE' => countOf($pdo, 'CHITIETPHIEUKIEMKE'),
        ];

        $cleanOk = $stockAfter === $stockSnapshot && $countsAfter === $countsSnapshot;
        check('cleanup_ve_du_lieu_mau', $cleanOk);
        echo 'CLEANUP: counts=' . json_encode($countsAfter)
            . ' | kho=' . json_encode($stockAfter)
            . ($cleanOk ? " (đúng)\n" : " (KHÔNG khớp)\n");
    } catch (PDOException $e) {
        echo '[WARN] Cleanup lỗi: ' . $e->getMessage() . PHP_EOL;
    }
}

echo "\nKẾT QUẢ: $passes passed, $fails failed.\n";
exit($fails > 0 ? 1 : 0);

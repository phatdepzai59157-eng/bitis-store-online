<?php
/**
 * tests/test_us12.php
 * Kiểm thử US12 (Lượt A – Model): các hàm Sản phẩm / Biến thể SKU / Hình ảnh
 * trong models/product_model.php.
 * Chạy:  php tests/test_us12.php
 * Tự động DELETE bản ghi test ở cuối script (try/finally) – theo AGENTS §11.
 */

$root = dirname(__DIR__);
require_once $root . '/config/db.php';
require_once $root . '/includes/helpers.php';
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

$maSP = null;   // sản phẩm test (sinh tự động qua saveProduct)

/*
 * DỮ LIỆU MẪU CÓ THỂ ĐANG BỊ CHỈNH TAY (SP001.TrangThai = 'Tạm ẩn' thay vì
 * 'Đang bán' như database.sql). Chuẩn hóa tạm thời để kiểm thử xác định,
 * rồi khôi phục đúng giá trị người dùng đang có trong finally bên dưới.
 */
$sp001Original = (string)$pdo->query("SELECT TrangThai FROM SANPHAM WHERE MaSP = 'SP001'")->fetchColumn();
if ($sp001Original !== 'Đang bán') {
    echo '[WARN] SP001.TrangThai trong DB đang là "' . $sp001Original
        . '" (database.sql ghi "Đang bán"). Test chuẩn hóa tạm thời rồi sẽ khôi phục.' . PHP_EOL;
    $pdo->prepare("UPDATE SANPHAM SET TrangThai = 'Đang bán' WHERE MaSP = 'SP001'")->execute();
}

try {
    /* ============================================================
     * 1. getProductsWithSummary – dữ liệu mẫu
     * ============================================================ */
    $all = getProductsWithSummary($pdo);
    check('summary_so_luong_13', count($all) === 13);

    $byMa = array_column($all, null, 'MaSP');

    $sp1 = $byMa['SP001'] ?? null;
    check('summary_sp001_ten_dm', ($sp1['TenDM'] ?? '') === "Giày Thể Thao Biti's Hunter");
    check('summary_sp001_anh_dai_dien',
        ($sp1['AnhDaiDien'] ?? '') === 'assets/images/products/hsm008602_trang.webp');
    check('summary_sp001_tong_ton', (int)($sp1['TongTon'] ?? -1) === 38);   // BT005=20 + BT006=18
    check('summary_sp001_so_bien_the', (int)($sp1['SoLuongBienThe'] ?? -1) === 2);
    check('summary_sp001_gia', (int)($sp1['GiaBan'] ?? -1) === 765000);

    $sp2 = $byMa['SP002'] ?? null;
    check('summary_sp002_tong_ton', (int)($sp2['TongTon'] ?? -1) === 44);   // BT003=29 + BT007=15
    check('summary_sp002_anh_dai_dien',
        ($sp2['AnhDaiDien'] ?? '') === 'assets/images/products/bpw008988_den.webp');

    // SP003 có 1 biến thể BT002 (39)
    $sp3 = $byMa['SP003'] ?? null;
    check('summary_sp003_tong_ton', (int)($sp3['TongTon'] ?? -1) === 39);
    check('summary_sp003_so_bien_the', (int)($sp3['SoLuongBienThe'] ?? -1) === 1);

    /* --- tìm theo TenSP --- */
    $r = getProductsWithSummary($pdo, 'Sandal');
    check('summary_kw_ten_sp', count($r) === 6);   // SP002, SP005, SP008, SP009, SP011, SP012

    /* --- tìm theo MaSKU --- */
    $r = getProductsWithSummary($pdo, 'HSM008602');
    check('summary_kw_ma_sku', count($r) === 1 && $r[0]['MaSP'] === 'SP001');

    $r = getProductsWithSummary($pdo, 'BPW008988');
    check('summary_kw_ma_sku_2', count($r) === 1 && $r[0]['MaSP'] === 'SP002');

    $r = getProductsWithSummary($pdo, 'khong_ton_tai_xyz');
    check('summary_kw_khong_khop', count($r) === 0);

    /* --- lọc danh mục --- */
    $r = getProductsWithSummary($pdo, '', 'DM05');
    check('summary_loc_dm05', count($r) === 3);    // SP003 + SP004 + SP010

    $r = getProductsWithSummary($pdo, '', 'DM03');
    check('summary_loc_dm03_1', count($r) === 1);  // SP013

    $r = getProductsWithSummary($pdo, '', 'DM999');
    check('summary_loc_dm_khong_ton_tai', count($r) === 0);

    /* --- kết hợp keyword + danh mục --- */
    $r = getProductsWithSummary($pdo, 'Sandal', 'DM04');
    check('summary_kw_va_dm', count($r) === 3
        && in_array('SP005', array_column($r, 'MaSP'), true));   // SP005, SP011, SP012

    $r = getProductsWithSummary($pdo, 'Sandal', 'DM02');
    check('summary_kw_va_dm_2', count($r) === 3
        && in_array('SP002', array_column($r, 'MaSP'), true));   // SP002, SP008, SP009

    /* ============================================================
     * 2. getProductById
     * ============================================================ */
    $sp = getProductById($pdo, 'SP001');
    check('product_by_id_ok', $sp !== null);
    check('product_by_id_ten', ($sp['TenSP'] ?? '') === "Giày Thể Thao Nam Biti's Hunter Street HSM008602");
    check('product_by_id_ten_dm', ($sp['TenDM'] ?? '') === "Giày Thể Thao Biti's Hunter");
    check('product_by_id_ma_dm', ($sp['MaDM'] ?? '') === 'DM01');
    check('product_by_id_thuong_hieu', ($sp['ThuongHieu'] ?? '') === "Biti's Hunter");
    check('product_by_id_trang_thai', ($sp['TrangThai'] ?? '') === 'Đang bán');
    check('product_by_id_khong_ton_tai', getProductById($pdo, 'SP999') === null);

    /* ============================================================
     * 3. getVariantsByProduct
     * ============================================================ */
    $vars = getVariantsByProduct($pdo, 'SP001');
    check('variants_sp001_2', count($vars) === 2);
    // Sắp xếp theo MaMau → M02 (Trắng, S40, BT005) trước M04 (Nâu Đậm, S39, BT006)
    check('variants_sp001_dau_tien', ($vars[0]['MaBienThe'] ?? '') === 'BT005');
    check('variants_sp001_mau_dau', ($vars[0]['TenMau'] ?? '') === 'Trắng' && ($vars[0]['TenKT'] ?? '') === '40');
    check('variants_sp001_ton_dau', (int)($vars[0]['SoLuongTon'] ?? -1) === 20);
    check('variants_sp001_thu_hai', ($vars[1]['MaBienThe'] ?? '') === 'BT006');
    check('variants_sp001_sku', ($vars[1]['MaSKU'] ?? '') === 'HSM008602NAD39');

    check('variants_sp_khong_ton_tai_rong', getVariantsByProduct($pdo, 'SP999') === []);

    /* ============================================================
     * 4. getImagesByProduct
     * ============================================================ */
    $imgs = getImagesByProduct($pdo, 'SP001');
    check('images_sp001_2', count($imgs) === 2);
    check('images_sp001_dau_la_dai_dien', (int)($imgs[0]['LaAnhDaiDien'] ?? -1) === 1);
    check('images_sp001_mau_dau', ($imgs[0]['TenMau'] ?? '') === 'Trắng');
    check('images_sp001_duong_dan', ($imgs[0]['DuongDanAnh'] ?? '')
        === 'assets/images/products/hsm008602_trang.webp');
    check('images_sp001_thu_hai_khong_dai_dien', (int)($imgs[1]['LaAnhDaiDien'] ?? -1) === 0);
    check('images_sp001_ma_mau_thu_hai', ($imgs[1]['MaMau'] ?? '') === 'M04');

    $imgs2 = getImagesByProduct($pdo, 'SP002');
    check('images_sp002_1', count($imgs2) === 1 && (int)$imgs2[0]['LaAnhDaiDien'] === 1);
    check('images_sp_khong_ton_tai_rong', getImagesByProduct($pdo, 'SP999') === []);

    /* ============================================================
     * 5. searchVariantsQuick (US13) – trên dữ liệu mẫu
     * ============================================================ */
    $allVar = searchVariantsQuick($pdo);
    check('quick_tat_ca_30', count($allVar) === 30);

    $r = searchVariantsQuick($pdo, 'Hunter');
    check('quick_kw_ten_sp', count($r) === 13);   // SP001(2) + SP006(3) + SP007(3) + SP009(2) + SP013(3)

    $r = searchVariantsQuick($pdo, 'HSM008602');
    check('quick_kw_ma_sku', count($r) === 2);

    $r = searchVariantsQuick($pdo, 'khong_ton_tai_xyz');
    check('quick_kw_khong_khop', count($r) === 0);

    $r = searchVariantsQuick($pdo, '', 'M01');
    check('quick_loc_mau', count($r) === 9);     // BT002, BT003, BT007 + BT008, BT013, BT014, BT017, BT021, BT023

    $r = searchVariantsQuick($pdo, '', '', 'S39');
    check('quick_loc_size', count($r) === 7);    // BT001, BT002, BT006 + BT008, BT011, BT014, BT017

    $r = searchVariantsQuick($pdo, '', 'M01', 'S39');
    check('quick_loc_mau_va_size', count($r) === 4);   // BT002, BT008, BT014, BT017

    $r = searchVariantsQuick($pdo, 'Hunter', 'M04');   // keyword + maMau
    check('quick_kw_va_mau', count($r) === 2
        && in_array('HSM008602NAD39', array_column($r, 'MaSKU'), true));   // BT006 + BT011

    $row = searchVariantsQuick($pdo, 'HSM008602NAD39')[0] ?? [];
    check('quick_dong_day_du', ($row['TenSP'] ?? '') !== ''
        && (int)($row['GiaBan'] ?? -1) === 765000
        && ($row['TenMau'] ?? '') === 'Nâu Đậm'
        && ($row['TenKT'] ?? '') === '39'
        && ($row['TenDM'] ?? '') !== ''
        && ($row['TrangThaiSP'] ?? '') === 'Đang bán'
        && (int)($row['SoLuongTon'] ?? -1) === 18);

    /* ============================================================
     * 6. saveProduct – thêm mới
     * ============================================================ */
    $dataNew = [
        'ma_sp'       => '',
        'ma_dm'       => 'DM01',
        'ten_sp'      => 'Sản phẩm Test US12',
        'thuong_hieu' => '',
        'gia_ban'     => '250000.4',
        'mo_ta'       => '',
        'trang_thai'  => '',
    ];
    $r = saveProduct($pdo, $dataNew);
    check('save_add_thanh_cong', $r['error'] === '' && str_starts_with((string)$r['ma_sp'], 'SP'));
    $maSP = $r['ma_sp'];
    check('save_add_ma_lech_mau', $maSP !== 'SP001');

    $row = getProductById($pdo, $maSP);
    check('save_add_ton_tai', $row !== null);
    check('save_add_ten', ($row['TenSP'] ?? '') === 'Sản phẩm Test US12');
    check('save_add_thuong_hieu_mac_dinh', ($row['ThuongHieu'] ?? '') === "Biti's");
    check('save_add_trang_thai_mac_dinh', ($row['TrangThai'] ?? '') === PRODUCT_STATUS_SELLING);
    check('save_add_gia_lam_tron', (int)($row['GiaBan'] ?? -1) === 250000);
    check('save_add_mo_ta_null', $row['MoTa'] === null);

    /* --- validate --- */
    $bad = $dataNew;
    $bad['ma_dm'] = '';
    check('save_err_chua_chon_dm', str_contains(saveProduct($pdo, $bad)['error'], 'Vui lòng chọn danh mục'));

    $bad = $dataNew;
    $bad['ma_dm'] = 'DM999';
    check('save_err_dm_khong_ton_tai', str_contains(saveProduct($pdo, $bad)['error'], 'Danh mục không tồn tại'));

    $bad = $dataNew;
    $bad['ten_sp'] = '';
    check('save_err_ten_rong', str_contains(saveProduct($pdo, $bad)['error'], 'Vui lòng nhập Tên sản phẩm'));

    $bad = $dataNew;
    $bad['ten_sp'] = str_repeat('A', 151);
    check('save_err_ten_qua_dai', str_contains(saveProduct($pdo, $bad)['error'], 'tối đa 150 ký tự'));

    $bad = $dataNew;
    $bad['thuong_hieu'] = str_repeat('B', 101);
    check('save_err_thuong_hieu_qua_dai', str_contains(saveProduct($pdo, $bad)['error'], 'tối đa 100 ký tự'));

    $bad = $dataNew;
    $bad['gia_ban'] = '';
    check('save_err_gia_rong', str_contains(saveProduct($pdo, $bad)['error'], 'Vui lòng nhập Giá bán'));

    $bad = $dataNew;
    $bad['gia_ban'] = '-1';
    check('save_err_gia_am', str_contains(saveProduct($pdo, $bad)['error'], 'lớn hơn hoặc bằng 0'));

    $bad = $dataNew;
    $bad['gia_ban'] = 'abc';
    check('save_err_gia_khong_phai_so', str_contains(saveProduct($pdo, $bad)['error'], 'lớn hơn hoặc bằng 0'));

    $bad = $dataNew;
    $bad['trang_thai'] = 'xyz';
    check('save_err_trang_thai', str_contains(saveProduct($pdo, $bad)['error'], 'Trạng thái sản phẩm không hợp lệ'));

    $bad = $dataNew;
    $bad['ma_sp'] = 'SP999';
    check('save_err_cap_nhat_khong_ton_tai',
        str_contains(saveProduct($pdo, $bad)['error'], 'Không tìm thấy sản phẩm cần cập nhật'));

    /* --- cập nhật --- */
    $upd = $dataNew;
    $upd['ma_sp']        = $maSP;
    $upd['ten_sp']       = 'Sản phẩm Test US12 v2';
    $upd['ma_dm']        = 'DM02';
    $upd['gia_ban']      = '300000';
    $upd['thuong_hieu']  = "Biti's Test";
    $upd['mo_ta']        = 'Mo ta US12';
    $upd['trang_thai']   = PRODUCT_STATUS_HIDDEN;
    $r = saveProduct($pdo, $upd);
    check('save_update_thanh_cong', $r['error'] === '' && $r['ma_sp'] === $maSP);

    $row = getProductById($pdo, $maSP);
    check('save_update_da_luu', ($row['TenSP'] ?? '') === 'Sản phẩm Test US12 v2'
        && ($row['MaDM'] ?? '') === 'DM02'
        && (int)($row['GiaBan'] ?? -1) === 300000
        && ($row['ThuongHieu'] ?? '') === "Biti's Test"
        && ($row['TrangThai'] ?? '') === PRODUCT_STATUS_HIDDEN
        && ($row['MoTa'] ?? '') === 'Mo ta US12');

    /* ============================================================
     * 7. addVariant
     * ============================================================ */
    $r = addVariant($pdo, $maSP, 'M01', 'S34', 'TESTUS12SKU1', 5);
    check('variant_add_ok', $r['error'] === '' && str_starts_with((string)$r['ma_bien_the'], 'BT'));
    $maBT1 = $r['ma_bien_the'];
    check('variant_add_ma_tiep_teo', $maBT1 === 'BT031');

    $r = addVariant($pdo, $maSP, 'M02', 'S37', 'TESTUS12SKU2', 0);
    check('variant_add_ton_0', $r['error'] === '' && $r['ma_bien_the'] === 'BT032');
    $maBT2 = $r['ma_bien_the'];

    check('variant_sp_khong_ton_tai',
        str_contains(addVariant($pdo, 'SP999', 'M01', 'S34', 'X1', 1)['error'], 'Sản phẩm không tồn tại'));
    check('variant_mau_khong_ton_tai',
        str_contains(addVariant($pdo, $maSP, 'M99', 'S34', 'X2', 1)['error'], 'Màu sắc không tồn tại'));
    check('variant_size_khong_ton_tai',
        str_contains(addVariant($pdo, $maSP, 'M01', 'S99', 'X3', 1)['error'], 'Kích cỡ không tồn tại'));
    check('variant_sku_rong',
        str_contains(addVariant($pdo, $maSP, 'M01', 'S34', '   ', 1)['error'], 'Vui lòng nhập Mã SKU'));
    check('variant_sku_qua_dai',
        str_contains(addVariant($pdo, $maSP, 'M01', 'S34', str_repeat('K', 51), 1)['error'], 'tối đa 50 ký tự'));

    check('variant_ton_rong',
        str_contains(addVariant($pdo, $maSP, 'M01', 'S34', 'SKU_RONG', '')['error'], 'Vui lòng nhập Số lượng tồn'));
    check('variant_ton_am',
        str_contains(addVariant($pdo, $maSP, 'M01', 'S34', 'SKU_AM', '-1')['error'], 'lớn hơn hoặc bằng 0'));
    check('variant_ton_khong_nguyen',
        str_contains(addVariant($pdo, $maSP, 'M01', 'S34', 'SKU_SO', 'abc')['error'], 'số nguyên lớn hơn hoặc bằng 0'));

    // Trùng MaSKU (của BT006 trên SP001).
    check('variant_trung_sku',
        str_contains(addVariant($pdo, $maSP, 'M01', 'S37', 'HSM008602NAD39', 1)['error'], 'đã tồn tại'));

    // Trùng cặp (MaSP, MaMau, MaKT) – đã có TESTUS12SKU1 ở (M01, S34).
    check('variant_trung_cap',
        str_contains(addVariant($pdo, $maSP, 'M01', 'S34', 'SKU_MOI', 1)['error'], 'đã có biến thể'));

    // Kiểm tra DB: đúng 2 biến thể mới, không có bản ghi lỗi nào bị lọt.
    $vars = getVariantsByProduct($pdo, $maSP);
    check('variant_db_dung_2', count($vars) === 2);
    check('variant_db_ton', array_sum(array_map(static fn (array $v): int => (int)$v['SoLuongTon'], $vars)) === 5);

    /* ============================================================
     * 8. addProductImage
     * ============================================================ */
    // 8.1 Ảnh thường.
    $r = addProductImage($pdo, $maSP, 'M01', 'assets/images/products/test_us12_a.jpg', 0);
    check('image_add_thuong_ok', $r['error'] === '' && str_starts_with((string)$r['ma_hinh_anh'], 'HA'));
    $ha1 = $r['ma_hinh_anh'];
    check('image_add_ma_tiep_teo', $ha1 === 'HA016');

    // 8.2 Ảnh đại diện → ảnh cũ của cùng MaSP phải reset về 0.
    $r = addProductImage($pdo, $maSP, 'M02', 'assets/images/products/test_us12_b.jpg', 1);
    check('image_add_dai_dien_ok', $r['error'] === '' && $r['ma_hinh_anh'] === 'HA017');
    $ha2 = $r['ma_hinh_anh'];

    $imgs = getImagesByProduct($pdo, $maSP);
    check('image_chi_co_1_dai_dien', count(array_filter($imgs, static fn (array $i): bool => (int)$i['LaAnhDaiDien'] === 1)) === 1);
    $byHa = array_column($imgs, null, 'MaHinhAnh');
    check('image_anh_cu_da_reset', (int)($byHa[$ha1]['LaAnhDaiDien'] ?? -1) === 0);
    check('image_anh_moi_la_dai_dien', (int)($byHa[$ha2]['LaAnhDaiDien'] ?? -1) === 1);

    // 8.3 Ảnh đại diện thứ 2 → chỉ ảnh mới nhất là đại diện.
    $r = addProductImage($pdo, $maSP, null, 'assets/images/products/test_us12_c.jpg', 1);
    check('image_add_dai_dien_2_ok', $r['error'] === '' && $r['ma_hinh_anh'] === 'HA018');
    $ha3 = $r['ma_hinh_anh'];

    $imgs = getImagesByProduct($pdo, $maSP);
    check('image_van_chi_1_dai_dien',
        count(array_filter($imgs, static fn (array $i): bool => (int)$i['LaAnhDaiDien'] === 1)) === 1);
    $byHa = array_column($imgs, null, 'MaHinhAnh');
    check('image_anh_moi_nhat_la_dai_dien', (int)($byHa[$ha3]['LaAnhDaiDien'] ?? -1) === 1);
    check('image_anh_truoc_do_reset', (int)($byHa[$ha2]['LaAnhDaiDien'] ?? -1) === 0);
    check('image_mau_rong_duoc_chap_nhan', $byHa[$ha3]['MaMau'] === null);

    // 8.4 validate
    check('image_sp_khong_ton_tai',
        str_contains(addProductImage($pdo, 'SP999', 'M01', 'x.jpg', 0)['error'], 'Sản phẩm không tồn tại'));
    check('image_mau_khong_ton_tai',
        str_contains(addProductImage($pdo, $maSP, 'M99', 'x.jpg', 0)['error'], 'Màu sắc không tồn tại'));
    check('image_duong_dan_rong',
        str_contains(addProductImage($pdo, $maSP, 'M01', '', 0)['error'], 'Vui lòng nhập Đường dẫn ảnh'));
    check('image_duong_dan_qua_dai',
        str_contains(addProductImage($pdo, $maSP, 'M01', str_repeat('x', 501), 0)['error'], 'tối đa 500 ký tự'));

    // Lỗi validate không được phép đụng tới dữ liệu đã có.
    $imgs = getImagesByProduct($pdo, $maSP);
    check('image_loi_khong_anh_huong', count($imgs) === 3);

    // 8.5 Dữ liệu mẫu không bị tác động.
    $imgs = getImagesByProduct($pdo, 'SP001');
    check('image_mau_sp001_nguyen_vien', count($imgs) === 2 && (int)$imgs[0]['LaAnhDaiDien'] === 1
        && $imgs[0]['MaHinhAnh'] === 'HA001');

    /* ============================================================
     * 9. searchVariantsQuick với dữ liệu test
     * ============================================================ */
    $r = searchVariantsQuick($pdo, 'TESTUS12SKU');
    check('quick_tim_sku_test', count($r) === 2);
    $r = searchVariantsQuick($pdo, '', 'M01', 'S34');
    check('quick_loc_mau_size_test', count($r) === 1 && $r[0]['MaSKU'] === 'TESTUS12SKU1');

    /* ============================================================
     * 10. getProductsWithSummary sau khi có biến thể mới
     * ============================================================ */
    $r = getProductsWithSummary($pdo, '', 'DM02');
    $found = null;
    foreach ($r as $p) {
        if ($p['MaSP'] === $maSP) {
            $found = $p;
        }
    }
    check('summary_sp_test_co_dong', $found !== null);
    check('summary_sp_test_tong_ton', $found !== null && (int)$found['TongTon'] === 5);
    check('summary_sp_test_so_bien_the', $found !== null && (int)$found['SoLuongBienThe'] === 2);
    check('summary_sp_test_anh_dai_dien',
        $found !== null && $found['AnhDaiDien'] === 'assets/images/products/test_us12_c.jpg');
} catch (Throwable $e) {
    $fails++;
    echo '[FAIL] Ngoại lệ không mong muốn: ' . $e->getMessage() . PHP_EOL;
} finally {
    /* ---------- DỌN DỮ LIỆU TEST (bắt buộc theo AGENTS §11) ---------- */
    try {
        // Khôi phục đúng trạng thái SP001 mà người dùng đang có.
        if ($sp001Original !== 'Đang bán') {
            $pdo->prepare("UPDATE SANPHAM SET TrangThai = ? WHERE MaSP = 'SP001'")
                ->execute([$sp001Original]);
            echo '[INFO] Đã khôi phục SP001.TrangThai = "' . $sp001Original . '".' . PHP_EOL;
        }

        if ($maSP !== null) {
            // Thứ tự: bản ghi tham chiếu trước (FK BIENTHE = RESTRICT).
            $pdo->prepare('DELETE FROM BIENTHE_SANPHAM WHERE MaSP = ?')->execute([$maSP]);
            $pdo->prepare('DELETE FROM HINHANH_SANPHAM WHERE MaSP = ?')->execute([$maSP]);
            $pdo->prepare('DELETE FROM SANPHAM WHERE MaSP = ?')->execute([$maSP]);
        }

        $left = [
            'SANPHAM'   => (int)$pdo->query('SELECT COUNT(*) FROM SANPHAM')->fetchColumn(),
            'BIENTHE'   => (int)$pdo->query('SELECT COUNT(*) FROM BIENTHE_SANPHAM')->fetchColumn(),
            'HINHANH'   => (int)$pdo->query('SELECT COUNT(*) FROM HINHANH_SANPHAM')->fetchColumn(),
            'DANHMUC'   => (int)$pdo->query('SELECT COUNT(*) FROM DANHMUC')->fetchColumn(),
            'MAUSAC'    => (int)$pdo->query('SELECT COUNT(*) FROM MAUSAC')->fetchColumn(),
            'KICHTHUOC' => (int)$pdo->query('SELECT COUNT(*) FROM KICHTHUOC')->fetchColumn(),
        ];
        $expected = [
            'SANPHAM' => 13, 'BIENTHE' => 30, 'HINHANH' => 15,
            'DANHMUC' => 5, 'MAUSAC' => 8, 'KICHTHUOC' => 13,
        ];
        $cleanOk = $left === $expected;
        check('cleanup_ve_du_lieu_mau', $cleanOk);
        echo 'CLEANUP: ' . json_encode($left, JSON_UNESCAPED_UNICODE)
            . ($cleanOk ? " (đúng dữ liệu mẫu)\n" : " (KHÔNG khớp " . json_encode($expected) . ")\n");
    } catch (PDOException $e) {
        echo '[WARN] Cleanup lỗi: ' . $e->getMessage() . PHP_EOL;
    }
}

echo "\nKẾT QUẢ: $passes passed, $fails failed.\n";
exit($fails > 0 ? 1 : 0);

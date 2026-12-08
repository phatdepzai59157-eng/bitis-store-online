<?php
/**
 * tests/test_us05.php
 * Kiểm thử US05 (Sprint 2): các hàm chi tiết sản phẩm trong models/product_model.php
 *   - getVariantByAttributes()
 *   - getColorsByProduct() / getSizesByProduct()
 *   - getImagesByProduct() (kèm MaMau – dùng để đổi ảnh theo màu)
 * Chạy:  php tests/test_us05.php
 * Tự động DELETE bản ghi test ở cuối script (try/finally) – theo AGENTS §11.
 */

$root = dirname(__DIR__);
require_once $root . '/config/db.php';
require_once $root . '/config/constants.php';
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

$maSP = null;   // sản phẩm test
$maDM = null;   // danh mục test

/*
 * DỮ LIỆU MẪU CÓ THỂ ĐANG BỊ CHỈNH TAY (SP001.TrangThai = 'Tạm ẩn' thay vì
 * 'Đang bán' như database.sql). Chuẩn hóa tạm thời rồi khôi phục trong finally.
 */
$sp001Original = (string)$pdo->query("SELECT TrangThai FROM SANPHAM WHERE MaSP = 'SP001'")->fetchColumn();
if ($sp001Original !== 'Đang bán') {
    echo '[WARN] SP001.TrangThai trong DB đang là "' . $sp001Original
        . '" (database.sql ghi "Đang bán"). Test chuẩn hóa tạm thời rồi sẽ khôi phục.' . PHP_EOL;
    $pdo->prepare("UPDATE SANPHAM SET TrangThai = 'Đang bán' WHERE MaSP = 'SP001'")->execute();
}

try {
    /* ============================================================
     * 1. getVariantByAttributes – dữ liệu mẫu
     * ============================================================ */
    // SP001: BT005 (Trắng, 40, 20 đôi) và BT006 (Đen, 39, 18 đôi).
    $v = getVariantByAttributes($pdo, 'SP001', 'M02', 'S40');
    check('va_tra_ve_mang', is_array($v));
    check('va_sp001_trang_40', $v !== false
        && $v['MaBienThe'] === 'BT005'
        && $v['MaSKU'] === 'DSM075033TRG40'
        && (int)$v['SoLuongTon'] === 20);

    $v = getVariantByAttributes($pdo, 'SP001', 'M01', 'S39');
    check('va_sp001_den_39', $v !== false
        && $v['MaBienThe'] === 'BT006'
        && $v['MaSKU'] === 'DSM075033DEN39'
        && (int)$v['SoLuongTon'] === 18);

    // Chỉ đúng 3 khóa theo yêu cầu.
    $v = getVariantByAttributes($pdo, 'SP001', 'M01', 'S39');
    check('va_dung_3_khoa', $v !== false && array_keys($v) === ['MaBienThe', 'MaSKU', 'SoLuongTon']);

    // Các tổ hợp KHÔNG tồn tại → false.
    check('va_sai_cap_mau_size', getVariantByAttributes($pdo, 'SP001', 'M01', 'S40') === false);
    check('va_sai_cap_size_mau', getVariantByAttributes($pdo, 'SP001', 'M02', 'S39') === false);
    check('va_mau_khong_cua_sp', getVariantByAttributes($pdo, 'SP001', 'M03', 'S39') === false);
    check('va_size_khong_cua_sp', getVariantByAttributes($pdo, 'SP001', 'S34', 'S39') === false);
    check('va_sp_khong_ton_tai', getVariantByAttributes($pdo, 'SP999', 'M01', 'S39') === false);

    // Tham số rỗng / thiếu → false (không lỗi PHP).
    check('va_ma_sp_rong', getVariantByAttributes($pdo, '', 'M01', 'S39') === false);
    check('va_ma_mau_rong', getVariantByAttributes($pdo, 'SP001', '', 'S39') === false);
    check('va_ma_kt_rong', getVariantByAttributes($pdo, 'SP001', 'M01', '') === false);
    check('va_tat_ca_rong', getVariantByAttributes($pdo, '', '', '') === false);
    check('va_dau_cach', getVariantByAttributes($pdo, '  SP001  ', ' M01 ', ' S39 ') !== false);

    // SQL injection phải trả false chứ không trả dữ liệu.
    check('va_sql_injection', getVariantByAttributes($pdo, "SP001' OR '1'='1", 'M01', 'S39') === false);

    // Sản phẩm khác.
    check('va_sp002_den_37', getVariantByAttributes($pdo, 'SP002', 'M01', 'S37') !== false
        && getVariantByAttributes($pdo, 'SP002', 'M01', 'S37')['MaBienThe'] === 'BT003'
        && (int)getVariantByAttributes($pdo, 'SP002', 'M01', 'S37')['SoLuongTon'] === 29);
    check('va_sp002_trang_38', getVariantByAttributes($pdo, 'SP002', 'M02', 'S38')['MaBienThe'] === 'BT007');
    check('va_sp005_cam_34', getVariantByAttributes($pdo, 'SP005', 'M03', 'S34')['MaBienThe'] === 'BT004'
        && (int)getVariantByAttributes($pdo, 'SP005', 'M03', 'S34')['SoLuongTon'] === 30);

    // Bất biến thể nào trong DB cũng tra ngược lại được.
    $allVariants = $pdo->query('SELECT MaSP, MaMau, MaKT, MaBienThe, MaSKU, SoLuongTon FROM BIENTHE_SANPHAM')
        ->fetchAll(PDO::FETCH_ASSOC);
    $roundTripOk = true;
    foreach ($allVariants as $row) {
        $found = getVariantByAttributes($pdo, $row['MaSP'], $row['MaMau'], $row['MaKT']);
        if ($found === false
            || $found['MaBienThe'] !== $row['MaBienThe']
            || $found['MaSKU'] !== $row['MaSKU']
            || (int)$found['SoLuongTon'] !== (int)$row['SoLuongTon']) {
            $roundTripOk = false;
            echo '       → lệch tại ' . $row['MaBienThe'] . "\n";
        }
    }
    check('va_luot_qua_toan_bo_' . count($allVariants) . '_bien_the', $roundTripOk && count($allVariants) === 7);

    /* ============================================================
     * 2. getColorsByProduct
     * ============================================================ */
    $c = getColorsByProduct($pdo, 'SP001');
    check('colors_sp001_2', count($c) === 2);
    check('colors_sp001_sap_xep', $c[0]['MaMau'] === 'M01' && $c[0]['TenMau'] === 'Đen'
        && $c[1]['MaMau'] === 'M02' && $c[1]['TenMau'] === 'Trắng');

    $c = getColorsByProduct($pdo, 'SP002');
    check('colors_sp002_2', count($c) === 2 && $c[0]['MaMau'] === 'M01' && $c[1]['MaMau'] === 'M02');

    $c = getColorsByProduct($pdo, 'SP003');
    check('colors_sp003_1', count($c) === 1 && $c[0]['MaMau'] === 'M01' && $c[0]['TenMau'] === 'Đen');

    $c = getColorsByProduct($pdo, 'SP005');
    check('colors_sp005_cam', count($c) === 1 && $c[0]['MaMau'] === 'M03' && $c[0]['TenMau'] === 'Cam');

    check('colors_sp_khong_ton_tai', getColorsByProduct($pdo, 'SP999') === []);
    check('colors_ma_rong', getColorsByProduct($pdo, '') === []);

    // Khác getColors(): getColors() lấy toàn bộ 4 màu, hàm này chỉ màu của SP.
    check('colors_khac_getColors_chung', count(getColors($pdo)) === 4 && count(getColorsByProduct($pdo, 'SP003')) === 1);

    /* ============================================================
     * 3. getSizesByProduct (sắp tăng dần theo số size)
     * ============================================================ */
    $s = getSizesByProduct($pdo, 'SP001');
    check('sizes_sp001_2', count($s) === 2);
    check('sizes_sp001_sap_xep', $s[0]['MaKT'] === 'S39' && $s[0]['TenKT'] === '39'
        && $s[1]['MaKT'] === 'S40' && $s[1]['TenKT'] === '40');

    $s = getSizesByProduct($pdo, 'SP002');
    check('sizes_sp002_2', count($s) === 2 && $s[0]['MaKT'] === 'S37' && $s[1]['MaKT'] === 'S38');

    $s = getSizesByProduct($pdo, 'SP005');
    check('sizes_sp005_1', count($s) === 1 && $s[0]['MaKT'] === 'S34' && $s[0]['TenKT'] === '34');

    check('sizes_sp_khong_ton_tai', getSizesByProduct($pdo, 'SP999') === []);
    check('sizes_ma_rong', getSizesByProduct($pdo, '') === []);

    // SP003/SP004 có 1 màu + 1 size → đúng 1 tổ hợp (khác SP001: 2×2 nhưng chỉ 2 tổ hợp thật).
    check('sizes_khac_getSizes_chung', count(getSizes($pdo)) === 5 && count(getSizesByProduct($pdo, 'SP003')) === 1);

    /* ============================================================
     * 4. getImagesByProduct – kèm MaMau (đổi ảnh theo màu)
     * ============================================================ */
    $imgs = getImagesByProduct($pdo, 'SP001');
    check('images_sp001_2', count($imgs) === 2);
    $byMau = [];
    foreach ($imgs as $img) {
        if ($img['MaMau'] !== null) {
            $byMau[$img['MaMau']] = $img['DuongDanAnh'];
        }
    }
    check('images_anh_theo_mau_day_du', isset($byMau['M01'], $byMau['M02']));
    check('images_anh_m02_trang', $byMau['M02'] === 'assets/images/products/hunter_street_trang.jpg');
    check('images_anh_m01_den', $byMau['M01'] === 'assets/images/products/hunter_street_den.jpg');
    check('images_dai_dien_la_m02', (int)$imgs[0]['LaAnhDaiDien'] === 1 && $imgs[0]['MaMau'] === 'M02');

    // SP002 có ảnh M01 (đại diện) + M02.
    $imgs = getImagesByProduct($pdo, 'SP002');
    $maus = array_values(array_filter(array_column($imgs, 'MaMau')));
    check('images_sp002_2_mau', count($imgs) === 2 && in_array('M01', $maus, true) && in_array('M02', $maus, true));

    // SP003 chỉ có 1 ảnh (không có ảnh màu khác) – JS phải giữ nguyên ảnh khi chọn màu không có ảnh.
    check('images_sp003_1', count(getImagesByProduct($pdo, 'SP003')) === 1);

    /* ============================================================
     * 5. Tích hợp: tổ hợp màu×size với biến thể thật
     * ============================================================ */
    // SP001: 2 màu × 2 size = 4 tổ hợp nhưng chỉ 2 biến thể thật.
    $realCombos = [];
    foreach (getVariantsByProduct($pdo, 'SP001') as $v) {
        $realCombos[] = $v['MaMau'] . ':' . $v['MaKT'];
    }
    sort($realCombos);
    check('combo_sp001_dung_2', $realCombos === ['M01:S39', 'M02:S40']);

    // Mọi tổ hợp "thật" phải tra ra đúng biến thể; tổ hợp ảo phải false.
    foreach ($realCombos as $combo) {
        [$mau, $kt] = explode(':', $combo);
        check('combo_that_tra_ve_' . $combo, getVariantByAttributes($pdo, 'SP001', $mau, $kt) !== false);
    }
    check('combo_ao_false', getVariantByAttributes($pdo, 'SP001', 'M01', 'S40') === false
        && getVariantByAttributes($pdo, 'SP001', 'M02', 'S39') === false);

    // Màu/size của SP005 chỉ có đúng 1 biến thể.
    check('sp005_1_mau_1_size', count(getColorsByProduct($pdo, 'SP005')) === 1
        && count(getSizesByProduct($pdo, 'SP005')) === 1);

    /* ============================================================
     * 6. Tạo dữ liệu test: SP có biến thể tồn kho 0 (Hết hàng)
     * ============================================================ */
    $r = addCategory($pdo, 'DM Test US05', '');
    check('tao_dm_test', $r['error'] === '');
    $maDM = $r['ma_dm'];

    $r = saveProduct($pdo, [
        'ma_sp' => '', 'ma_dm' => $maDM, 'ten_sp' => 'SP Test US05',
        'thuong_hieu' => '', 'gia_ban' => '100000', 'mo_ta' => '', 'trang_thai' => '',
    ]);
    check('tao_sp_test', $r['error'] === '');
    $maSP = $r['ma_sp'];

    $r = addVariant($pdo, $maSP, 'M04', 'S38', 'TESTUS05SKU1', 0);
    check('tao_bien_the_ton_0', $r['error'] === '');

    $v = getVariantByAttributes($pdo, $maSP, 'M04', 'S38');
    check('bien_the_ton_0_tra_ve_0', $v !== false && (int)$v['SoLuongTon'] === 0);
    check('bien_the_ton_0_van_found', $v !== false);   // JS sẽ đọc SoLuongTon <= 0 → "Hết hàng"

    check('sp_test_1_mau', count(getColorsByProduct($pdo, $maSP)) === 1);
    check('sp_test_1_size', count(getSizesByProduct($pdo, $maSP)) === 1);
    check('sp_test_combo_dung', getVariantByAttributes($pdo, $maSP, 'M04', 'S38') !== false);
    check('sp_test_combo_sai', getVariantByAttributes($pdo, $maSP, 'M04', 'S39') === false);

    // Thêm biến thể thứ 2 → màu/size tăng lên.
    $r = addVariant($pdo, $maSP, 'M01', 'S39', 'TESTUS05SKU2', 5);
    check('tao_bien_the_2', $r['error'] === '');
    check('sp_test_2_mau_2_size', count(getColorsByProduct($pdo, $maSP)) === 2
        && count(getSizesByProduct($pdo, $maSP)) === 2);
    check('sp_test_combo_1_false', getVariantByAttributes($pdo, $maSP, 'M04', 'S39') === false);
    check('sp_test_combo_2_true', getVariantByAttributes($pdo, $maSP, 'M01', 'S38') === false
        && getVariantByAttributes($pdo, $maSP, 'M01', 'S39') !== false);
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
            $pdo->prepare('DELETE FROM BIENTHE_SANPHAM WHERE MaSP = ?')->execute([$maSP]);
            $pdo->prepare('DELETE FROM HINHANH_SANPHAM WHERE MaSP = ?')->execute([$maSP]);
            $pdo->prepare('DELETE FROM SANPHAM WHERE MaSP = ?')->execute([$maSP]);
        }
        if ($maDM !== null) {
            $pdo->prepare('DELETE FROM DANHMUC WHERE MaDM = ?')->execute([$maDM]);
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
            'SANPHAM' => 5, 'BIENTHE' => 7, 'HINHANH' => 7,
            'DANHMUC' => 5, 'MAUSAC' => 4, 'KICHTHUOC' => 5,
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

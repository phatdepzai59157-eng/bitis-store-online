<?php
/**
 * tests/test_us11.php
 * Kiểm thử US11 – Quản lý Danh mục / Màu sắc / Kích cỡ (models/product_model.php).
 * Chạy trực tiếp trên database local:  php tests/test_us11.php
 * Tự động DELETE toàn bộ bản ghi test ở cuối script (try/finally) – theo AGENTS §11.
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

// Mã test tĩnh để dọn dẹp chắc chắn (không trùng dữ liệu mẫu).
const TEST_SP  = 'SPTESTUS11';
const TEST_BT  = 'BTTESTUS11';
const TEST_SKU = 'TESTUS11SKU43';

$maDM  = null;   // danh mục test giai đoạn 1
$maDM2 = null;   // danh mục test giai đoạn 5 (kèm sản phẩm)
$maMau = null;   // màu test
$maKT  = null;   // size test

try {
    /* ============================================================
     * 1. ĐỌC DỮ LIỆU MẪU
     * ============================================================ */
    $cats = getCategories($pdo);
    check('dm_danh_sach', count($cats) === 5);

    $soSP = array_column($cats, 'SoLuongSP', 'MaDM');
    check('dm01_so_san_pham_1', ($soSP['DM01'] ?? -1) === 1);
    check('dm03_so_san_pham_0', ($soSP['DM03'] ?? -1) === 0);
    check('dm05_so_san_pham_2', ($soSP['DM05'] ?? -1) === 2);

    $dm01 = getCategoryById($pdo, 'DM01');
    check('dm01_ten', $dm01 !== null && $dm01['TenDM'] === "Giày Thể Thao Biti's Hunter");
    check('dm01_trang_thai', $dm01 !== null && $dm01['TrangThai'] === CATEGORY_STATUS_VISIBLE);
    check('dm_khong_ton_tai', getCategoryById($pdo, 'DM999') === null);

    $colors = getColors($pdo);
    check('mau_danh_sach_4', count($colors) === 4);
    $soBienThe = array_column($colors, 'SoLuongBienThe', 'MaMau');
    check('m01_so_bien_the_3', ($soBienThe['M01'] ?? -1) === 3);   // BT002, BT003, BT007
    check('m04_so_bien_the_2', ($soBienThe['M04'] ?? -1) === 2);   // BT001, BT006
    check('mau_m01_ten', (getColorById($pdo, 'M01')['TenMau'] ?? '') === 'Đen');
    check('mau_khong_ton_tai', getColorById($pdo, 'M99') === null);

    $sizes = getSizes($pdo);
    check('size_danh_sach_5', count($sizes) === 5);
    check('size_sap_xep_tang_dan', $sizes[0]['TenKT'] === '34' && $sizes[4]['TenKT'] === '40');
    $soBienTheKT = array_column($sizes, 'SoLuongBienThe', 'MaKT');
    check('s39_so_bien_the_3', ($soBienTheKT['S39'] ?? -1) === 3);
    check('size_s34_ten', (getSizeById($pdo, 'S34')['TenKT'] ?? '') === '34');
    check('size_khong_ton_tai', getSizeById($pdo, 'S99') === null);

    /* ============================================================
     * 2. DANHMUC – thêm / trùng / validate
     * ============================================================ */
    $r = addCategory($pdo, 'Danh mục Test US11', 'Mô tả test US11');
    check('dm_add_thanh_cong', $r['error'] === '' && str_starts_with((string)$r['ma_dm'], 'DM'));
    $maDM = $r['ma_dm'];
    check('dm_add_ma_lech_mau', $maDM !== 'DM01');
    check('dm_add_trang_thai_mac_dinh', getCategoryById($pdo, $maDM)['TrangThai'] === CATEGORY_STATUS_VISIBLE);

    check('dm_add_trung_ten', str_contains(addCategory($pdo, 'Danh mục Test US11', null)['error'], 'đã tồn tại'));
    check('dm_add_ten_rong', str_contains(addCategory($pdo, '', null)['error'], 'Vui lòng nhập Tên danh mục'));
    check('dm_add_ten_qua_dai', str_contains(addCategory($pdo, str_repeat('A', 101), null)['error'], 'tối đa 100 ký tự'));
    check('dm_add_mo_ta_qua_dai', str_contains(addCategory($pdo, 'Tên Hợp Lệ', str_repeat('B', 256))['error'], 'tối đa 255 ký tự'));

    check('dm_ten_tontai', isCategoryNameExists($pdo, 'Giày Sandal') === true);
    check('dm_ten_khong_tontai', isCategoryNameExists($pdo, 'Ten khong ton tai xyz') === false);

    /* ============================================================
     * 3. DANHMUC – sửa
     * ============================================================ */
    check('dm_update_thanh_cong', updateCategory($pdo, $maDM, 'Danh mục Test US11 v2', 'Mo ta v2') === '');
    check('dm_update_da_luu', (getCategoryById($pdo, $maDM)['TenDM'] ?? '') === 'Danh mục Test US11 v2');
    check('dm_update_trung_ten', str_contains(updateCategory($pdo, $maDM, 'Giày Sandal', null), 'đã tồn tại'));
    check('dm_update_khong_ton_tai', str_contains(updateCategory($pdo, 'DM999', 'Ten Moi', null), 'Không tìm thấy'));

    /* ============================================================
     * 4. DANHMUC – đổi trạng thái
     * ============================================================ */
    check('dm_status_an', setCategoryStatus($pdo, $maDM, CATEGORY_STATUS_HIDDEN) === '');
    check('dm_status_da_an', getCategoryById($pdo, $maDM)['TrangThai'] === 'Tạm ẩn');
    check('dm_status_hien_lai', setCategoryStatus($pdo, $maDM, CATEGORY_STATUS_VISIBLE) === '');
    check('dm_status_da_hien', getCategoryById($pdo, $maDM)['TrangThai'] === 'Đang hiển thị');
    check('dm_status_gia_tri_sai', str_contains(setCategoryStatus($pdo, $maDM, 'Bi Mat'), 'không hợp lệ'));

    /* ============================================================
     * 5. XÓA DANHMUC – chặn khi có sản phẩm, cho phép khi trống
     * ============================================================ */
    check('dm_delete_co_sp_bi_chan', str_contains(deleteCategory($pdo, 'DM01'), 'Không thể xóa danh mục'));
    check('dm_delete_dm01_con_song', getCategoryById($pdo, 'DM01') !== null);
    check('dm_delete_khong_ton_tai', str_contains(deleteCategory($pdo, 'DM999'), 'Không tìm thấy danh mục'));

    /* ============================================================
     * 6. MAUSAC – thêm / sửa / xóa
     * ============================================================ */
    $r = addColor($pdo, 'Bac Test US11');
    check('mau_add_thanh_cong', $r['error'] === '' && str_starts_with((string)$r['ma_mau'], 'M'));
    $maMau = $r['ma_mau'];
    check('mau_add_ma_tiep_teo', $maMau === 'M05');

    check('mau_add_trung_ten', str_contains(addColor($pdo, 'Bac Test US11')['error'], 'đã tồn tại'));
    check('mau_add_ten_rong', str_contains(addColor($pdo, '   ')['error'], 'Vui lòng nhập Tên màu sắc'));
    check('mau_add_ten_qua_dai', str_contains(addColor($pdo, str_repeat('X', 51))['error'], 'tối đa 50 ký tự'));

    check('mau_update_thanh_cong', updateColor($pdo, $maMau, 'Bac Test US11 v2') === '');
    check('mau_update_da_luu', (getColorById($pdo, $maMau)['TenMau'] ?? '') === 'Bac Test US11 v2');
    check('mau_update_trung_ten', str_contains(updateColor($pdo, $maMau, 'Đen'), 'đã tồn tại'));
    check('mau_update_khong_ton_tai', str_contains(updateColor($pdo, 'M99', 'Ten Moi'), 'Không tìm thấy'));

    check('mau_delete_khong_ton_tai', str_contains(deleteColor($pdo, 'M99'), 'Không tìm thấy màu sắc'));

    /* ============================================================
     * 7. KICHTHUOC – thêm / sửa / xóa
     * ============================================================ */
    $r = addSize($pdo, '41');
    check('size_add_thanh_cong', $r['error'] === '' && $r['ma_kt'] === 'S41');
    $maKT = $r['ma_kt'];

    check('size_add_trung', str_contains(addSize($pdo, '41')['error'], 'đã tồn tại'));
    check('size_add_ten_rong', str_contains(addSize($pdo, '')['error'], 'Vui lòng nhập Kích cỡ'));
    check('size_add_qua_dai', str_contains(addSize($pdo, str_repeat('9', 10))['error'], 'tối đa 9 ký tự'));

    check('size_update_thanh_cong', updateSize($pdo, 'S41', '42') === '');
    check('size_update_ma_moi', getSizeById($pdo, 'S42') !== null && getSizeById($pdo, 'S41') === null);
    check('size_update_da_luu', (getSizeById($pdo, 'S42')['TenKT'] ?? '') === '42');
    check('size_update_trung_size_cu', str_contains(updateSize($pdo, 'S42', '34'), 'đã tồn tại'));
    check('size_update_khong_ton_tai', str_contains(updateSize($pdo, 'S99', '45'), 'Không tìm thấy'));
    $maKT = 'S42';

    check('size_delete_thanh_cong', deleteSize($pdo, 'S42') === '');
    check('size_delete_da_xoa', getSizeById($pdo, 'S42') === null);
    $maKT = null;

    check('size_delete_khong_ton_tai', str_contains(deleteSize($pdo, 'S99'), 'Không tìm thấy kích cỡ'));

    /* ============================================================
     * 8. XÓA MÀU / SIZE CÓ BIẾN THỂ → PHẢI BỊ CHẶN
     * ============================================================ */
    check('mau_delete_co_bien_the_bi_chan', str_contains(deleteColor($pdo, 'M01'), 'Không thể xóa màu sắc'));
    check('mau_delete_m01_con_song', getColorById($pdo, 'M01') !== null);
    check('size_delete_co_bien_the_bi_chan', str_contains(deleteSize($pdo, 'S34'), 'Không thể xóa kích cỡ'));
    check('size_delete_s34_con_song', getSizeById($pdo, 'S34') !== null);

    /* ============================================================
     * 9. TÍCH HỢP: danh mục + sản phẩm + biến thể
     *    - Chặn xóa danh mục / size khi có bản ghi tham chiếu
     *    - Sửa size → MaKT mới CASCADE sang BIENTHE_SANPHAM
     * ============================================================ */
    $r = addCategory($pdo, 'Danh mục Cascade US11', null);
    $maDM2 = $r['ma_dm'];
    check('cascade_add_danh_muc', $r['error'] === '');

    $stmt = $pdo->prepare(
        'INSERT INTO SANPHAM (MaSP, MaDM, TenSP, GiaBan) VALUES (:ma_sp, :ma_dm, :ten_sp, :gia_ban)'
    );
    $stmt->execute([
        ':ma_sp'  => TEST_SP,
        ':ma_dm'  => $maDM2,
        ':ten_sp' => 'San pham Test US11',
        ':gia_ban' => 100000,
    ]);

    $r = addSize($pdo, '43');
    check('cascade_add_size', $r['error'] === '' && $r['ma_kt'] === 'S43');
    $maKT = 'S43';

    $stmt = $pdo->prepare(
        'INSERT INTO BIENTHE_SANPHAM (MaBienThe, MaSP, MaMau, MaKT, MaSKU, SoLuongTon)
         VALUES (:ma_bt, :ma_sp, :ma_mau, :ma_kt, :ma_sku, :so_luong)'
    );
    $stmt->execute([
        ':ma_bt'     => TEST_BT,
        ':ma_sp'     => TEST_SP,
        ':ma_mau'    => 'M01',
        ':ma_kt'     => 'S43',
        ':ma_sku'    => TEST_SKU,
        ':so_luong'  => 5,
    ]);
    check('cascade_tao_bien_the', true);

    check('cascade_delete_dm_bi_chan', str_contains(deleteCategory($pdo, $maDM2), 'Không thể xóa danh mục'));
    check('cascade_delete_size_bi_chan', str_contains(deleteSize($pdo, 'S43'), 'Không thể xóa kích cỡ'));

    // Sửa size 43 → 44: BIENTHE_SANPHAM.MaKT phải tự cập nhật (ON UPDATE CASCADE).
    check('cascade_update_size', updateSize($pdo, 'S43', '44') === '');
    $maKT = 'S44';
    $stmt = $pdo->prepare('SELECT MaKT FROM BIENTHE_SANPHAM WHERE MaBienThe = :ma_bt');
    $stmt->execute([':ma_bt' => TEST_BT]);
    check('cascade_bien_the_theo_ma_kt', $stmt->fetchColumn() === 'S44');
    check('cascade_size_moi_ton_tai', getSizeById($pdo, 'S44') !== null);
} catch (Throwable $e) {
    $fails++;
    echo '[FAIL] Ngoại lệ không mong muốn: ' . $e->getMessage() . PHP_EOL;
} finally {
    /* ---------- DỌN DỮ LIỆU TEST (bắt buộc theo AGENTS §11) ---------- */
    try {
        // Thứ tự: bản ghi tham chiếu trước, bản ghi được tham chiếu sau.
        $pdo->prepare('DELETE FROM BIENTHE_SANPHAM WHERE MaBienThe = ?')->execute([TEST_BT]);
        $pdo->prepare('DELETE FROM SANPHAM WHERE MaSP = ?')->execute([TEST_SP]);

        if ($maDM !== null) {
            $pdo->prepare('DELETE FROM DANHMUC WHERE MaDM = ?')->execute([$maDM]);
        }
        if ($maDM2 !== null) {
            $pdo->prepare('DELETE FROM DANHMUC WHERE MaDM = ?')->execute([$maDM2]);
        }
        if ($maMau !== null) {
            $pdo->prepare('DELETE FROM MAUSAC WHERE MaMau = ?')->execute([$maMau]);
        }
        if ($maKT !== null) {
            $pdo->prepare('DELETE FROM KICHTHUOC WHERE MaKT = ?')->execute([$maKT]);
        }
        // Xóa nốt các mã có thể phát sinh nếu test đứt giữa chừng.
        $pdo->exec("DELETE FROM KICHTHUOC WHERE MaKT IN ('S41','S42','S43','S44')");
        $pdo->exec("DELETE FROM MAUSAC WHERE TenMau IN ('Bac Test US11','Bac Test US11 v2')");
        $pdo->exec("DELETE FROM DANHMUC WHERE TenDM IN ('Danh mục Test US11','Danh mục Test US11 v2','Danh mục Cascade US11')");

        $left = [
            'DANHMUC'  => (int)$pdo->query('SELECT COUNT(*) FROM DANHMUC')->fetchColumn(),
            'MAUSAC'   => (int)$pdo->query('SELECT COUNT(*) FROM MAUSAC')->fetchColumn(),
            'KICHTHUOC'=> (int)$pdo->query('SELECT COUNT(*) FROM KICHTHUOC')->fetchColumn(),
            'SANPHAM'  => (int)$pdo->query('SELECT COUNT(*) FROM SANPHAM')->fetchColumn(),
            'BIENTHE'  => (int)$pdo->query('SELECT COUNT(*) FROM BIENTHE_SANPHAM')->fetchColumn(),
        ];
        $expected = ['DANHMUC' => 5, 'MAUSAC' => 4, 'KICHTHUOC' => 5, 'SANPHAM' => 5, 'BIENTHE' => 7];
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

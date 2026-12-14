<?php
/**
 * tests/test_us04.php
 * Kiểm thử US04 (Sprint 2): getStorefrontProducts() trong models/product_model.php
 * và getProductImageUrl() trong includes/helpers.php.
 * Chạy:  php tests/test_us04.php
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

$maSP = null;    // sản phẩm test
$maDM = null;    // danh mục test

/*
 * DỮ LIỆU MẪU CÓ THỂ ĐANG BỊ CHỈNH TAY (ví dụ SP001.TrangThai = 'Tạm ẩn'
 * thay vì 'Đang bán' như database.sql). Test chuẩn hóa SP001 về đúng mẫu
 * để kiểm thử xác định, rồi KHÔNG làm thay đổi dữ liệu người dùng:
 * giá trị gốc được khôi phục trong finally bên dưới.
 */
$sp001Original = (string)$pdo->query("SELECT TrangThai FROM SANPHAM WHERE MaSP = 'SP001'")->fetchColumn();
if ($sp001Original !== 'Đang bán') {
    echo '[WARN] SP001.TrangThai trong DB đang là "' . $sp001Original
        . '" (database.sql ghi "Đang bán"). Test chuẩn hóa tạm thời rồi sẽ khôi phục.' . PHP_EOL;
    $pdo->prepare("UPDATE SANPHAM SET TrangThai = 'Đang bán' WHERE MaSP = 'SP001'")->execute();
}

try {
    /* ============================================================
     * 1. Không bộ lọc – chỉ SP đang bán & DM đang hiển thị
     * ============================================================ */
    $all = getStorefrontProducts($pdo);
    check('khong_loc_dung_5', count($all) === 5);
    check('khong_loc_tat_ca_dang_ban', count(array_filter($all, static fn (array $p): bool => $p['TrangThai'] === 'Đang bán')) === 5);

    $byMa = array_column($all, null, 'MaSP');

    // Ảnh đại diện.
    check('anh_dai_dien_sp001', $byMa['SP001']['AnhDaiDien'] === 'assets/images/products/hsm008602_trang.webp');
    check('anh_dai_dien_sp002', $byMa['SP002']['AnhDaiDien'] === 'assets/images/products/bpw008988_den.webp');
    check('anh_dai_dien_sp005', $byMa['SP005']['AnhDaiDien'] === 'assets/images/products/beg007700_xanhlacay.webp');

    // GiaBan đã gồm VAT – chỉ đọc nguyên giá, không cộng thêm.
    check('gia_sp001_nguyen', (int)$byMa['SP001']['GiaBan'] === 765000);
    check('gia_sp004_nguyen', (int)$byMa['SP004']['GiaBan'] === 475000);

    // TongTonKho = tổng SoLuongTon mọi biến thể.
    check('ton_sp001_38', (int)$byMa['SP001']['TongTonKho'] === 38);   // 20 + 18
    check('ton_sp002_44', (int)$byMa['SP002']['TongTonKho'] === 44);   // 29 + 15
    check('ton_sp003_39', (int)$byMa['SP003']['TongTonKho'] === 39);
    check('ton_sp004_48', (int)$byMa['SP004']['TongTonKho'] === 48);
    check('ton_sp005_30', (int)$byMa['SP005']['TongTonKho'] === 30);

    // Kèm tên danh mục.
    check('ten_dm_sp003', $byMa['SP003']['TenDM'] === 'Dép Quai Ngang & Dép Kẹp');

    /* ============================================================
     * 2. keyword (tìm theo TenSP)
     * ============================================================ */
    check('kw_hunter_1', count(getStorefrontProducts($pdo, ['keyword' => 'Hunter'])) === 1);
    check('kw_dep_2', count(getStorefrontProducts($pdo, ['keyword' => 'Dép Nữ'])) === 1
        && count(getStorefrontProducts($pdo, ['keyword' => 'Dép'])) === 2);
    check('kw_sandal_2', count(getStorefrontProducts($pdo, ['keyword' => 'Sandal'])) === 2);
    check('kw_ho_ten_hoa_5', count(getStorefrontProducts($pdo, ['keyword' => 'BITI'])) === 5); // TenSP đều chứa "Biti's"
    check('kw_khong_khop_0', count(getStorefrontProducts($pdo, ['keyword' => 'khongtontai999'])) === 0);
    check('kw_dau_cach_1', count(getStorefrontProducts($pdo, ['keyword' => '  Hunter  '])) === 1);

    /* ============================================================
     * 3. ma_dm
     * ============================================================ */
    check('dm_dm05_2', count(getStorefrontProducts($pdo, ['ma_dm' => 'DM05'])) === 2);
    check('dm_dm01_1', count(getStorefrontProducts($pdo, ['ma_dm' => 'DM01'])) === 1);
    check('dm_dm03_0', count(getStorefrontProducts($pdo, ['ma_dm' => 'DM03'])) === 0);   // chưa có SP
    check('dm_khong_ton_tai_0', count(getStorefrontProducts($pdo, ['ma_dm' => 'DM999'])) === 0);

    /* ============================================================
     * 4. min_price / max_price
     * ============================================================ */
    check('gia_tu_300k_4', count(getStorefrontProducts($pdo, ['min_price' => '300000'])) === 4);  // SP001, SP002, SP004, SP005
    check('gia_den_250k_1', count(getStorefrontProducts($pdo, ['max_price' => '250000'])) === 1);  // SP003
    check('khoang_gia_1', count(getStorefrontProducts($pdo, ['min_price' => '300000', 'max_price' => '400000'])) === 1); // SP005

    $r = getStorefrontProducts($pdo, ['min_price' => '765000', 'max_price' => '765000']);
    check('gia_bien_gioi_1', count($r) === 1 && $r[0]['MaSP'] === 'SP001');

    // Giá trị không phải số → bỏ lọc (vẫn 5).
    check('gia_khong_phai_so_bo_loc', count(getStorefrontProducts($pdo, ['min_price' => 'abc'])) === 5);
    check('gia_am_bo_loc', count(getStorefrontProducts($pdo, ['max_price' => '-100'])) === 5);

    /* ============================================================
     * 5. ma_mau / ma_kt
     * ============================================================ */
    check('mau_m01_2', count(getStorefrontProducts($pdo, ['ma_mau' => 'M01'])) === 2);   // SP002, SP003
    check('mau_m02_1', count(getStorefrontProducts($pdo, ['ma_mau' => 'M02'])) === 1);   // SP001
    check('mau_m03_1', count(getStorefrontProducts($pdo, ['ma_mau' => 'M03'])) === 1);   // SP005
    check('mau_khong_ton_tai_0', count(getStorefrontProducts($pdo, ['ma_mau' => 'M99'])) === 0);

    check('kt_s39_3', count(getStorefrontProducts($pdo, ['ma_kt' => 'S39'])) === 3);     // SP001, SP003, SP004
    check('kt_s40_1', count(getStorefrontProducts($pdo, ['ma_kt' => 'S40'])) === 1);     // SP001
    check('kt_s38_1', count(getStorefrontProducts($pdo, ['ma_kt' => 'S38'])) === 1);     // SP002
    check('kt_s37_1', count(getStorefrontProducts($pdo, ['ma_kt' => 'S37'])) === 1);     // SP002
    check('kt_khong_ton_tai_0', count(getStorefrontProducts($pdo, ['ma_kt' => 'S99'])) === 0);

    // Có lọc màu/size → TongTonKho chỉ tính biến thể KHỚP lọc.
    $r = getStorefrontProducts($pdo, ['ma_kt' => 'S39']);
    $map = array_column($r, null, 'MaSP');
    check('ton_theo_size_sp001_18', (int)$map['SP001']['TongTonKho'] === 18);
    check('ton_theo_size_sp003_39', (int)$map['SP003']['TongTonKho'] === 39);

    $r = getStorefrontProducts($pdo, ['ma_mau' => 'M01', 'ma_kt' => 'S39']);
    $map = array_column($r, null, 'MaSP');
    check('mau_va_size_1', count($r) === 1);   // chỉ SP003 (BT002)
    check('mau_va_size_ton_sp003_39', (int)$map['SP003']['TongTonKho'] === 39);

    /* ============================================================
     * 6. Ghép đồng thời nhiều bộ lọc
     * ============================================================ */
    check('tat_ca_bo_loc_0', count(getStorefrontProducts($pdo, [
        'keyword' => 'Hunter', 'ma_dm' => 'DM05', 'min_price' => '100000',
        'max_price' => '200000', 'ma_mau' => 'M01', 'ma_kt' => 'S39',
    ])) === 0);

    check('kw_va_dm_1', count(getStorefrontProducts($pdo, ['keyword' => 'Sandal', 'ma_dm' => 'DM04'])) === 1);

    check('kw_gia_va_mau_1', count(getStorefrontProducts($pdo, [
        'keyword' => 'Dép', 'max_price' => '250000', 'ma_mau' => 'M01',
    ])) === 1);   // SP003 (Dép Nữ 225.000, màu M01)

    check('dm_gia_va_size_1', count(getStorefrontProducts($pdo, [
        'ma_dm' => 'DM01', 'min_price' => '700000', 'ma_kt' => 'S40',
    ])) === 1);   // SP001 (765.000, size S40)

    check('loc_rong_khong_anh_huong', count(getStorefrontProducts($pdo, [
        'keyword' => '', 'ma_dm' => '', 'min_price' => '', 'max_price' => '',
        'ma_mau' => '', 'ma_kt' => '',
    ])) === 5);

    /* ============================================================
     * 7. Loại SP ngừng bán / danh mục bị ẩn
     * ============================================================ */
    // Tạo danh mục test.
    $r = addCategory($pdo, 'DM Test US04', '');
    check('tao_dm_test', $r['error'] === '' && str_starts_with((string)$r['ma_dm'], 'DM'));
    $maDM = $r['ma_dm'];

    // Ẩn danh mục → SP trong đó không được hiển thị.
    check('an_dm_test', setCategoryStatus($pdo, $maDM, CATEGORY_STATUS_HIDDEN) === '');

    $r = saveProduct($pdo, [
        'ma_sp' => '', 'ma_dm' => $maDM, 'ten_sp' => 'SP Test US04',
        'thuong_hieu' => '', 'gia_ban' => '500000', 'mo_ta' => '', 'trang_thai' => '',
    ]);
    check('tao_sp_test', $r['error'] === '' && str_starts_with((string)$r['ma_sp'], 'SP'));
    $maSP = $r['ma_sp'];

    $r = getStorefrontProducts($pdo);
    check('dm_an_khong_hien_thi', count($r) === 5 && !in_array($maSP, array_column($r, 'MaSP'), true));

    // Hiện danh mục → SP Đang bán hiển thị.
    check('hien_dm_test', setCategoryStatus($pdo, $maDM, CATEGORY_STATUS_VISIBLE) === '');
    $r = getStorefrontProducts($pdo);
    check('dm_hien_thi_thi_sp_hien', count($r) === 6 && in_array($maSP, array_column($r, 'MaSP'), true));

    // Ẩn sản phẩm → biến mất khỏi storefront.
    $r = saveProduct($pdo, [
        'ma_sp' => $maSP, 'ma_dm' => $maDM, 'ten_sp' => 'SP Test US04',
        'thuong_hieu' => '', 'gia_ban' => '500000', 'mo_ta' => '',
        'trang_thai' => PRODUCT_STATUS_HIDDEN,
    ]);
    check('an_sp_test', $r['error'] === '');
    $r = getStorefrontProducts($pdo);
    check('sp_tam_an_khong_hien', count($r) === 5 && !in_array($maSP, array_column($r, 'MaSP'), true));

    // SP Tạm ẩn vẫn KHÔNG lọt qua bộ lọc từ khóa.
    check('sp_tam_an_khong_loc_duoc', count(getStorefrontProducts($pdo, ['keyword' => 'SP Test US04'])) === 0);

    /* ============================================================
     * 8. getProductImageUrl()
     * ============================================================ */
    // a) File không tồn tại → "" (tránh 404).
    $missing = 'assets/images/products/hunter_street_trang.jpg';
    $existsOnDisk = is_file($root . '/' . $missing);
    $url = getProductImageUrl($missing);
    if ($existsOnDisk) {
        check('anh_ton_tai_tra_ve_url', $url === BASE_URL . '/' . $missing);
    } else {
        check('anh_thieu_tra_ve_rong', $url === '');
    }

    // b) File thật → URL đầy đủ.
    $tmpRel = 'assets/images/products/__us04_test.png';
    $tmpAbs = $root . '/' . $tmpRel;
    file_put_contents($tmpAbs, 'test');
    check('anh_co_that_tra_ve_url', getProductImageUrl($tmpRel) === BASE_URL . '/' . $tmpRel);

    // c) Ảnh chưa từng tồn tại → "" (không tạo link 404).
    check('anh_chua_ton_tai_tra_ve_rong', getProductImageUrl('assets/images/products/chua_ton_tai.jpg') === '');

    // d) Chặn đường dẫn ngoài assets/images/ và chặn "../".
    check('chan_duong_dan_ngoai', getProductImageUrl('config/db.php') === '');
    check('chan_duong_dan_toi_goc', getProductImageUrl('/etc/passwd') === '');
    check('chan_path_traversal', getProductImageUrl('assets/images/../../config/db.php') === '');
    check('chan_truyen_vao', getProductImageUrl('../config/db.php') === '');

    // e) Rỗng / null.
    check('anh_rong', getProductImageUrl('') === '');
    check('anh_null', getProductImageUrl(null) === '');

    @unlink($tmpAbs);
} catch (Throwable $e) {
    $fails++;
    echo '[FAIL] Ngoại lệ không mong muốn: ' . $e->getMessage() . PHP_EOL;
} finally {
    /* ---------- DỌN DỮ LIỆU TEST (bắt buộc theo AGENTS §11) ---------- */
    try {
        // Khôi phục đúng trạng thái SP001 mà người dùng đang có (không làm mất thay đổi tay).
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
        @unlink($root . '/assets/images/products/__us04_test.png');

        $left = [
            'SANPHAM'   => (int)$pdo->query('SELECT COUNT(*) FROM SANPHAM')->fetchColumn(),
            'BIENTHE'   => (int)$pdo->query('SELECT COUNT(*) FROM BIENTHE_SANPHAM')->fetchColumn(),
            'HINHANH'   => (int)$pdo->query('SELECT COUNT(*) FROM HINHANH_SANPHAM')->fetchColumn(),
            'DANHMUC'   => (int)$pdo->query('SELECT COUNT(*) FROM DANHMUC')->fetchColumn(),
            'MAUSAC'    => (int)$pdo->query('SELECT COUNT(*) FROM MAUSAC')->fetchColumn(),
            'KICHTHUOC' => (int)$pdo->query('SELECT COUNT(*) FROM KICHTHUOC')->fetchColumn(),
        ];
        $expected = [
            'SANPHAM' => 5, 'BIENTHE' => 7, 'HINHANH' => 6,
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

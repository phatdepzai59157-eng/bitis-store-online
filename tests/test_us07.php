<?php
/**
 * tests/test_us07.php
 * Kiểm thử US07 (Sprint 2): validatePromoCode() trong models/cart_model.php
 *   - Tìm mã KHÔNG phân biệt hoa thường
 *   - Trạng thái / khoảng ngày (không tồn tại, hết hạn, chưa đến ngày)
 *   - Tính giảm theo LoaiGiam (PhanTram / SoTien) + chặn không vượt tổng tiền
 *   - Tích hợp với getCartTotalAmount() (tổng tiền lấy từ GIOHANG)
 * Chạy:  php tests/test_us07.php
 * Tự động xóa bản ghi test ở cuối script (try/finally) – theo AGENTS §11.
 */

$root = dirname(__DIR__);
require_once $root . '/config/db.php';
require_once $root . '/config/constants.php';
require_once $root . '/includes/helpers.php';
require_once $root . '/models/cart_model.php';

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

/** So sánh mảng kết quả không hợp lệ. */
function isInvalid(array $r, string $message): bool
{
    return $r['valid'] === false
        && ($r['message'] ?? '') === $message
        && !isset($r['discount_amount'])
        && !isset($r['final_total']);
}

$samplePromos = $pdo->query('SELECT MaKM, MaCode, TenChuongTrinh, LoaiGiam, GiaTriGiam,
                                    NgayBatDau, NgayKetThuc, TrangThai
                             FROM KHUYENMAI ORDER BY MaKM')->fetchAll(PDO::FETCH_ASSOC);
$today = date('Y-m-d');

$createdMaKM = [];   // mã test sẽ xóa ở finally

try {
    /* ============================================================
     * 1. MÃ MẪU BITIS10 (PhanTram 10% – 2026-11-01 → 2026-12-31)
     * ============================================================ */
    // Kiểm tra BITIS10 có đang trong ngày áp dụng không (phụ thuộc ngày chạy test).
    $bitis10InDate = ($today >= '2026-11-01' && $today <= '2026-12-31');

    $r = validatePromoCode($pdo, 'BITIS10', 100000);
    check('bitis10_valid', $r['valid'] === true);
    check('bitis10_shape', array_keys($r) === ['valid', 'promo', 'discount_amount', 'final_total']);
    check('bitis10_promo_keys', array_keys($r['promo'] ?? []) === [
        'MaKM', 'MaCode', 'TenChuongTrinh', 'LoaiGiam', 'GiaTriGiam', 'NgayBatDau', 'NgayKetThuc', 'TrangThai',
    ]);
    check('bitis10_thong_tin', ($r['promo']['MaKM'] ?? '') === 'KM002'
        && ($r['promo']['MaCode'] ?? '') === 'BITIS10'
        && ($r['promo']['TenChuongTrinh'] ?? '') === 'Giảm 10% Mua Sắm Trực Tuyến'
        && ($r['promo']['LoaiGiam'] ?? '') === 'PhanTram'
        && (int)($r['promo']['GiaTriGiam'] ?? 0) === 10
        && ($r['promo']['TrangThai'] ?? '') === 'Còn hiệu lực');
    check('bitis10_giam_10p', $r['discount_amount'] === 10000 && $r['final_total'] === 90000);

    // Không phân biệt hoa thường + bỏ khoảng trắng.
    $rLower = validatePromoCode($pdo, 'bitis10', 100000);
    check('bitis10_chu_thuong_valid', $rLower['valid'] === true
        && $rLower['discount_amount'] === 10000 && $rLower['final_total'] === 90000);
    check('bitis10_hoa_hon_valid', validatePromoCode($pdo, 'BiTiS10', 100000)['valid'] === true);
    $rSpace = validatePromoCode($pdo, '  BITIS10  ', 100000);
    check('bitis10_bo_cach', $rSpace['valid'] === true && $rSpace['discount_amount'] === 10000);

    // Làm tròn % (round) và các biên nhỏ.
    check('bitis10_lam_tron_99999', validatePromoCode($pdo, 'BITIS10', 99999)['discount_amount'] === 10000
        && validatePromoCode($pdo, 'BITIS10', 99999)['final_total'] === 89999);
    check('bitis10_giam_0_khi_qua_nho', validatePromoCode($pdo, 'BITIS10', 3)['discount_amount'] === 0
        && validatePromoCode($pdo, 'BITIS10', 3)['final_total'] === 3);

    // Nếu ngày chạy test nằm ngoài khoảng áp dụng → phải báo đúng lý do.
    if (!$bitis10InDate) {
        $r = validatePromoCode($pdo, 'BITIS10', 100000);
        check('bitis10_ngoai_khoang_ngay', $r['valid'] === false
            && (str_contains($r['message'], 'chưa đến ngày áp dụng') || str_contains($r['message'], 'hết hạn vào ngày')));
    }

    /* ============================================================
     * 2. MÃ MẪU BITIS50K (SoTien 50.000) – chặn không vượt tổng tiền
     * ============================================================ */
    $r = validatePromoCode($pdo, 'BITIS50K', 100000);
    check('bitis50k_valid', $r['valid'] === true
        && $r['promo']['LoaiGiam'] === 'SoTien'
        && (int)$r['promo']['GiaTriGiam'] === 50000);
    check('bitis50k_giam_50000', $r['discount_amount'] === 50000 && $r['final_total'] === 50000);

    // Giảm 50.000 nhưng tổng chỉ 40.000 → giảm tối đa 40.000, tổng sau giảm = 0 (không âm).
    $r = validatePromoCode($pdo, 'BITIS50K', 40000);
    check('bitis50k_chan_vuot_tong', $r['discount_amount'] === 40000 && $r['final_total'] === 0);
    $r = validatePromoCode($pdo, 'BITIS50K', 30000);
    check('bitis50k_tong_30000', $r['discount_amount'] === 30000 && $r['final_total'] === 0);

    /* ============================================================
     * 3. MÃ MẪU SUMMER30 (Hết hạn) + mã sai
     * ============================================================ */
    $r = validatePromoCode($pdo, 'SUMMER30', 100000);
    check('summer30_het_han', isInvalid($r, 'Mã khuyến mãi đã hết hạn.'));

    $r = validatePromoCode($pdo, 'KHONGTONTAI', 100000);
    check('ma_khong_ton_tai', isInvalid($r, 'Mã khuyến mãi không tồn tại. Vui lòng kiểm tra lại.'));
    check('ma_rong', isInvalid(validatePromoCode($pdo, '', 100000), 'Vui lòng nhập mã khuyến mãi.'));
    check('ma_khoang_cach', isInvalid(validatePromoCode($pdo, '   ', 100000), 'Vui lòng nhập mã khuyến mãi.'));
    check('ma_qua_dai', isInvalid(validatePromoCode($pdo, str_repeat('A', 51), 100000),
        'Mã khuyến mãi không tồn tại. Vui lòng kiểm tra lại.'));
    check('ma_injection', isInvalid(validatePromoCode($pdo, "BITIS10' OR '1'='1", 100000),
        'Mã khuyến mãi không tồn tại. Vui lòng kiểm tra lại.'));
    check('ma_xss', isInvalid(validatePromoCode($pdo, '<script>alert(1)</script>', 100000),
        'Mã khuyến mãi không tồn tại. Vui lòng kiểm tra lại.'));

    /* ============================================================
     * 4. TỔNG TIỀN KHÔNG HỢP LỆ
     * ============================================================ */
    check('tong_0', isInvalid(validatePromoCode($pdo, 'BITIS10', 0),
        'Tổng tiền phải lớn hơn 0 để áp dụng mã khuyến mãi.'));
    check('tong_am', isInvalid(validatePromoCode($pdo, 'BITIS10', -5000),
        'Tổng tiền phải lớn hơn 0 để áp dụng mã khuyến mãi.'));
    check('tong_chu', isInvalid(validatePromoCode($pdo, 'BITIS10', 'abc'),
        'Tổng tiền phải lớn hơn 0 để áp dụng mã khuyến mãi.'));
    check('tong_chuoi_so', validatePromoCode($pdo, 'BITIS10', '100000')['discount_amount'] === 10000);

    /* ============================================================
     * 5. MÃ TEST: trạng thái + khoảng ngày
     * ============================================================ */
    $insertPromo = function (string $maKM, string $maCode, string $loai, int $giaTri,
                             string $tu, string $den, string $trangThai) use ($pdo, &$createdMaKM): void {
        $stmt = $pdo->prepare('INSERT INTO KHUYENMAI
                               (MaKM, MaCode, TenChuongTrinh, LoaiGiam, GiaTriGiam,
                                NgayBatDau, NgayKetThuc, TrangThai)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$maKM, $maCode, 'Chương trình test US07 ' . $maCode, $loai, $giaTri, $tu, $den, $trangThai]);
        $createdMaKM[] = $maKM;
    };

    // a) Chưa đến ngày áp dụng.
    $insertPromo('US07FUTURE', 'US07FUTURE', 'SoTien', 20000,
        date('Y-m-d', strtotime('+30 days')), date('Y-m-d', strtotime('+60 days')), PROMO_STATUS_ACTIVE);
    $r = validatePromoCode($pdo, 'US07FUTURE', 100000);
    check('ma_chua_den_ngay', isInvalid($r, 'Mã khuyến mãi chưa đến ngày áp dụng (bắt đầu từ '
        . date('Y-m-d', strtotime('+30 days')) . ').'));

    // b) Đã qua ngày kết thúc nhưng TrangThai vẫn 'Còn hiệu lực'.
    $insertPromo('US07PAST', 'US07PAST', 'PhanTram', 20,
        date('Y-m-d', strtotime('-60 days')), date('Y-m-d', strtotime('-30 days')), PROMO_STATUS_ACTIVE);
    $r = validatePromoCode($pdo, 'US07PAST', 100000);
    check('ma_qua_ngay_ket_thuc', isInvalid($r, 'Mã khuyến mãi đã hết hạn vào ngày '
        . date('Y-m-d', strtotime('-30 days')) . '.'));

    // c) Trạng thái khác 'Còn hiệu lực' (ngay cả khi ngày vẫn còn hiệu lực).
    $insertPromo('US07STOP', 'US07STOP', 'SoTien', 10000,
        date('Y-m-d', strtotime('-10 days')), date('Y-m-d', strtotime('+10 days')), 'Tạm ngưng');
    $r = validatePromoCode($pdo, 'US07STOP', 100000);
    check('ma_ngung_hoat_dong', isInvalid($r, 'Mã khuyến mãi hiện không còn hiệu lực.'));

    // d) Mã test hợp lệ → dùng cho kiểm tra tính tiền.
    $insertPromo('US07OK', 'US07OK', 'SoTien', 20000,
        date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('+10 days')), PROMO_STATUS_ACTIVE);
    $r = validatePromoCode($pdo, 'us07ok', 100000);
    check('ma_test_hop_le', $r['valid'] === true
        && $r['discount_amount'] === 20000 && $r['final_total'] === 80000);

    // e) Ưu tiên kiểm tra TrangThai trước khoảng ngày.
    $insertPromo('US07BOTH', 'US07BOTH', 'SoTien', 10000,
        date('Y-m-d', strtotime('+30 days')), date('Y-m-d', strtotime('+60 days')), PROMO_STATUS_EXPIRED);
    $createdMaKM[] = 'US07BOTH';
    check('uu_tien_trang_thai', isInvalid(validatePromoCode($pdo, 'US07BOTH', 100000),
        'Mã khuyến mãi đã hết hạn.'));

    /* ============================================================
     * 6. TÍCH HỢP VỚI GIỎ HÀNG THẬT (KH001: BT007 ×1 = 640.000)
     * ============================================================ */
    $subtotalKh001 = getCartTotalAmount($pdo, 'KH001');
    check('kh001_tong_640000', $subtotalKh001 === 640000);

    $r = validatePromoCode($pdo, 'BITIS10', $subtotalKh001);
    check('kh001_bitis10', $r['valid'] === true
        && $r['discount_amount'] === 64000 && $r['final_total'] === 576000);

    $r = validatePromoCode($pdo, 'BITIS50K', $subtotalKh001);
    check('kh001_bitis50k', $r['valid'] === true
        && $r['discount_amount'] === 50000 && $r['final_total'] === 590000);

    // Giỏ trống (KH004) → không áp dụng được mã.
    check('kh004_khong_ap_dung', validatePromoCode($pdo, 'BITIS10', getCartTotalAmount($pdo, 'KH004'))['valid'] === false);

    /* ============================================================
     * 7. KHÔNG GHI DỮ LIỆU (hàm chỉ đọc)
     * ============================================================ */
    $nowPromos = $pdo->query('SELECT MaKM, MaCode, TenChuongTrinh, LoaiGiam, GiaTriGiam,
                                     NgayBatDau, NgayKetThuc, TrangThai
                              FROM KHUYENMAI ORDER BY MaKM')->fetchAll(PDO::FETCH_ASSOC);
    $sampleOnly = array_values(array_filter($nowPromos, static function ($row) use ($createdMaKM) {
        return !in_array($row['MaKM'], $createdMaKM, true);
    }));
    check('khuyenmai_mau_nguyen_van', $sampleOnly === $samplePromos);

    // Badge giỏ hàng US06 không bị ảnh hưởng.
    check('us06_khong_hoi_quy', getCartTotalItems($pdo, 'KH001') === 1
        && count(getCartByCustomer($pdo, 'KH001')) === 1);
} catch (Throwable $e) {
    $fails++;
    echo '[FAIL] Ngoại lệ không mong muốn: ' . $e->getMessage() . PHP_EOL;
} finally {
    /* ---------- DỌN DỮ LIỆU TEST (bắt buộc theo AGENTS §11) ---------- */
    try {
        if ($createdMaKM !== []) {
            $in = implode(',', array_fill(0, count($createdMaKM), '?'));
            $pdo->prepare("DELETE FROM KHUYENMAI WHERE MaKM IN ($in)")->execute($createdMaKM);
        }

        $left = [
            'KHUYENMAI' => $pdo->query('SELECT MaKM, MaCode, TenChuongTrinh, LoaiGiam, GiaTriGiam,
                                               NgayBatDau, NgayKetThuc, TrangThai
                                        FROM KHUYENMAI ORDER BY MaKM')->fetchAll(PDO::FETCH_ASSOC),
            'GIOHANG'   => $pdo->query('SELECT MaKH, MaBienThe, SoLuong FROM GIOHANG ORDER BY MaKH, MaBienThe')
                ->fetchAll(PDO::FETCH_ASSOC),
            'HOADON'    => (int)$pdo->query('SELECT COUNT(*) FROM HOADON')->fetchColumn(),
            'SANPHAM'   => (int)$pdo->query('SELECT COUNT(*) FROM SANPHAM')->fetchColumn(),
            'TAIKHOAN'  => (int)$pdo->query('SELECT COUNT(*) FROM TAIKHOAN')->fetchColumn(),
        ];
        $cleanOk = $left['KHUYENMAI'] === $samplePromos
            && $left['GIOHANG'] === [
                ['MaKH' => 'KH001', 'MaBienThe' => 'BT007', 'SoLuong' => 1],
                ['MaKH' => 'KH002', 'MaBienThe' => 'BT005', 'SoLuong' => 1],
                ['MaKH' => 'KH003', 'MaBienThe' => 'BT001', 'SoLuong' => 2],
            ]
            && $left['HOADON'] === 5
            && $left['SANPHAM'] === 13
            && $left['TAIKHOAN'] === 7;
        check('cleanup_ve_du_lieu_mau', $cleanOk);
        echo 'CLEANUP: ' . json_encode($left, JSON_UNESCAPED_UNICODE)
            . ($cleanOk ? " (đúng dữ liệu mẫu)\n" : " (KHÔNG khớp)\n");
    } catch (PDOException $e) {
        echo '[WARN] Cleanup lỗi: ' . $e->getMessage() . PHP_EOL;
    }
}

echo "\nKẾT QUẢ: $passes passed, $fails failed.\n";
exit($fails > 0 ? 1 : 0);

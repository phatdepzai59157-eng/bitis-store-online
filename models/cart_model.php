<?php
/**
 * models/cart_model.php
 * Giỏ hàng trực tuyến (US06) – bảng GIOHANG (khóa chính kép MaKH + MaBienThe).
 *
 * Quy tắc (AGENTS §4.2):
 * - Chỉ chứa hàm PDO, nhận $pdo làm tham số đầu tiên.
 * - Không chứa mã HTML, không đọc $_POST / $_GET.
 * - Toàn bộ giá trị truyền bằng PDO Prepared Statement.
 * - Hàm ghi dữ liệu trả mảng:
 *     ['error' => '' nếu thành công | chuỗi thông báo lỗi tiếng Việt,
 *      'so_luong' => số lượng hiện có của biến thể đó trong giỏ (0 nếu không biết)]
 * - Các hàm cộng/trừ tồn kho đọc và ghi cùng lúc được bọc transaction
 *   (SELECT ... FOR UPDATE) để không thể vượt BIENTHE_SANPHAM.SoLuongTon
 *   khi 2 tab trình duyệt cùng tăng số lượng.
 *
 * Lưu ý giá: SANPHAM.GiaBan ĐÃ bao gồm thuế GTGT 8% – không cộng thêm VAT.
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/helpers.php';

/** Trạng thái khuyến mãi đang chạy (database.sql: DEFAULT 'Còn hiệu lực'). */
const PROMO_STATUS_ACTIVE  = 'Còn hiệu lực';
const PROMO_STATUS_EXPIRED = 'Hết hạn';

/* ============================================================
 * 0. PHÂN LOẠI KHUYẾN MÃI & ĐẾM LƯỢT SỬ DỤNG
 * ============================================================ */

/** Mã Flash Sale: FLASHSALE* hoặc FS_* (không phân biệt hoa thường). */
function isFlashSalePromoCode(string $maCode): bool
{
    $code = strtoupper(trim($maCode));

    return str_starts_with($code, 'FLASHSALE') || str_starts_with($code, 'FS_');
}

/** Mã Thanh lý: TL_* hoặc THANHLY* (không phân biệt hoa thường). */
function isClearancePromoCode(string $maCode): bool
{
    $code = strtoupper(trim($maCode));

    return str_starts_with($code, 'TL_') || str_starts_with($code, 'THANHLY');
}

/**
 * Đếm số đơn hàng đã dùng mã khuyến mãi (bỏ qua đơn 'Đã hủy').
 * Dùng cho hạn mức Flash Sale và cột "Lượt đã dùng" ở admin/promotions.php.
 */
function getPromoUsedCount(PDO $pdo, string $maKM): int
{
    $maKM = trim($maKM);
    if ($maKM === '') {
        return 0;
    }

    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM HOADON
         WHERE MaKM = ? AND TrangThai <> 'Đã hủy'"
    );
    $stmt->execute([$maKM]);

    return (int)$stmt->fetchColumn();
}

/**
 * Kiểm tra toàn bộ sản phẩm trong giỏ đã mang tag [Flash Sale] trực tiếp chưa.
 * Dùng để chặn áp thêm mã FLASHSALE* hoặc FS_* gây giảm giá chồng 2 lần.
 */
function cartItemsAllFlashSale(?array $cartItems): bool
{
    if ($cartItems === null || $cartItems === []) {
        return false;
    }

    foreach ($cartItems as $item) {
        $moTa = null;
        if (is_array($item)) {
            $moTa = $item['MoTa'] ?? ($item['mo_ta'] ?? null);
        }
        $meta = parseProductBadgeMeta($moTa === null ? null : (string)$moTa);
        if ($meta['type'] !== 'flash_sale') {
            return false;
        }
    }

    return true;
}

/**
 * Lấy MoTa sản phẩm theo danh sách mã biến thể (dùng cho POS check_promo).
 *
 * @param array<int, string> $maBienTheList
 * @return array<int, array{MaBienThe: string, MoTa: string|null}>
 */
function getProductMetaByVariants(PDO $pdo, array $maBienTheList): array
{
    $ids = [];
    foreach ($maBienTheList as $id) {
        $id = trim((string)$id);
        if ($id !== '') {
            $ids[$id] = true;
        }
    }
    if ($ids === []) {
        return [];
    }

    $ids          = array_keys($ids);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt         = $pdo->prepare(
        "SELECT bt.MaBienThe, sp.MoTa
         FROM BIENTHE_SANPHAM bt
         JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
         WHERE bt.MaBienThe IN ($placeholders)"
    );
    $stmt->execute($ids);

    return $stmt->fetchAll();
}

/**
 * Kết quả chuẩn của các hàm ghi giỏ hàng.
 */
function cartResult(string $error, int $soLuong = 0): array
{
    return [
        'error'     => $error,
        'so_luong'  => $soLuong,
    ];
}

/* ============================================================
 * 1. ĐỌC GIỎ HÀNG
 * ============================================================ */

/**
 * Danh sách sản phẩm trong giỏ của 1 khách hàng.
 * JOIN: GIOHANG → BIENTHE_SANPHAM → SANPHAM → DANHMUC → MAUSAC → KICHTHUOC
 *       và ảnh hiển thị (ưu tiên ảnh đúng màu của biến thể, không có thì lấy ảnh đại diện).
 *
 * @return array Each row: MaBienThe, MaSP, TenSP, TenDM, TrangThaiSP,
 *               MaMau, TenMau, MaKT, TenKT, MaSKU, SoLuongTon,
 *               GiaBan, SoLuong, ThanhTien, DuongDanAnh.
 */
function getCartByCustomer(PDO $pdo, string $maKH): array
{
    $maKH = trim($maKH);
    if ($maKH === '') {
        return [];
    }

    $sql = 'SELECT gh.MaBienThe,
                   gh.SoLuong,
                   bt.MaSP,
                   bt.MaMau,
                   ms.TenMau,
                   bt.MaKT,
                   kt.TenKT,
                   bt.MaSKU,
                   bt.SoLuongTon,
                   sp.TenSP,
                   sp.MoTa,
                   sp.TrangThai AS TrangThaiSP,
                   sp.GiaBan,
                   dm.TenDM,
                   (gh.SoLuong * sp.GiaBan) AS ThanhTien,
                   ha.DuongDanAnh
            FROM GIOHANG gh
            JOIN BIENTHE_SANPHAM bt ON bt.MaBienThe = gh.MaBienThe
            JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
            JOIN DANHMUC dm ON dm.MaDM = sp.MaDM
            JOIN MAUSAC ms ON ms.MaMau = bt.MaMau
            JOIN KICHTHUOC kt ON kt.MaKT = bt.MaKT
            LEFT JOIN HINHANH_SANPHAM ha ON ha.MaHinhAnh = (
                SELECT ha2.MaHinhAnh
                FROM HINHANH_SANPHAM ha2
                WHERE ha2.MaSP = sp.MaSP
                ORDER BY (ha2.MaMau = bt.MaMau) DESC, ha2.LaAnhDaiDien DESC, ha2.MaHinhAnh ASC
                LIMIT 1
            )
            WHERE gh.MaKH = :ma_kh
            ORDER BY sp.MaSP, bt.MaMau, bt.MaKT';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':ma_kh' => $maKH]);

    return $stmt->fetchAll();
}

/**
 * Tổng số lượng sản phẩm trong giỏ (tổng các dòng) – dùng cho badge trên navbar.
 */
function getCartTotalItems(PDO $pdo, string $maKH): int
{
    $maKH = trim($maKH);
    if ($maKH === '') {
        return 0;
    }

    $stmt = $pdo->prepare('SELECT COALESCE(SUM(gh.SoLuong), 0)
                           FROM GIOHANG gh
                           WHERE gh.MaKH = :ma_kh');
    $stmt->execute([':ma_kh' => $maKH]);

    return (int)$stmt->fetchColumn();
}

/**
 * Tổng tiền tạm tính của giỏ hàng: Σ (SoLuong × SANPHAM.GiaBan).
 * GiaBan đã gồm VAT 8% nên kết quả là số tiền khách thực trả.
 */
function getCartTotalAmount(PDO $pdo, string $maKH): int
{
    $maKH = trim($maKH);
    if ($maKH === '') {
        return 0;
    }

    $sql = 'SELECT COALESCE(SUM(gh.SoLuong * sp.GiaBan), 0)
            FROM GIOHANG gh
            JOIN BIENTHE_SANPHAM bt ON bt.MaBienThe = gh.MaBienThe
            JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
            WHERE gh.MaKH = :ma_kh';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':ma_kh' => $maKH]);

    return (int)$stmt->fetchColumn();
}

/* ============================================================
 * 2. THÊM VÀO GIỎ HÀNG
 * ============================================================ */

/**
 * Thêm (hoặc cộng dồn) 1 biến thể vào giỏ hàng.
 * Chặn khi: số lượng <= 0, biến thể không tồn tại, hoặc tổng số lượng
 * vượt quá BIENTHE_SANPHAM.SoLuongTon.
 *
 * @return array ['error' => '' | '...', 'so_luong' => tổng số lượng của biến thể này trong giỏ]
 */
function addToCart(PDO $pdo, string $maKH, string $maBienThe, int $soLuong): array
{
    $maKH      = trim($maKH);
    $maBienThe = trim($maBienThe);

    if ($maKH === '') {
        return cartResult('Mã khách hàng không hợp lệ.');
    }
    if ($maBienThe === '') {
        return cartResult('Vui lòng chọn Màu sắc và Kích cỡ trước khi thêm vào giỏ hàng.');
    }
    if ($soLuong <= 0) {
        return cartResult('Số lượng phải là số nguyên lớn hơn 0.');
    }

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        // Khóa dòng biến thể để đọc tồn kho nhất quán trong toàn giao dịch.
        $stmt = $pdo->prepare('SELECT SoLuongTon
                               FROM BIENTHE_SANPHAM
                               WHERE MaBienThe = :ma_bien_the
                               FOR UPDATE');
        $stmt->execute([':ma_bien_the' => $maBienThe]);
        $ton = $stmt->fetchColumn();

        if ($ton === false) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return cartResult('Sản phẩm không tồn tại hoặc đã bị xóa.');
        }
        $ton = (int)$ton;

        // Số lượng hiện có của biến thể này trong giỏ (0 nếu chưa có).
        $stmt = $pdo->prepare('SELECT SoLuong
                               FROM GIOHANG
                               WHERE MaKH = :ma_kh AND MaBienThe = :ma_bien_the
                               FOR UPDATE');
        $stmt->execute([':ma_kh' => $maKH, ':ma_bien_the' => $maBienThe]);
        $current = (int)($stmt->fetchColumn() ?: 0);

        $newTotal = $current + $soLuong;

        if ($ton <= 0) {
            $error = 'Sản phẩm này đã hết hàng.';
        } elseif ($newTotal > $ton) {
            $error = 'Chỉ còn ' . $ton . ' đôi trong kho cho sản phẩm này.';
        } else {
            if ($current === 0) {
                $stmt = $pdo->prepare('INSERT INTO GIOHANG (MaKH, MaBienThe, SoLuong)
                                       VALUES (:ma_kh, :ma_bien_the, :so_luong)');
            } else {
                $stmt = $pdo->prepare('UPDATE GIOHANG
                                       SET SoLuong = :so_luong
                                       WHERE MaKH = :ma_kh AND MaBienThe = :ma_bien_the');
            }
            $stmt->execute([
                ':ma_kh'        => $maKH,
                ':ma_bien_the'  => $maBienThe,
                ':so_luong'     => $newTotal,
            ]);
            $error = '';
        }

        if ($ownTransaction) {
            $pdo->commit();
        }

        return cartResult($error, $error === '' ? $newTotal : $current);
    } catch (PDOException $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/* ============================================================
 * 3. CẬP NHẬT / XÓA GIỎ HÀNG
 * ============================================================ */

/**
 * Đặt lại số lượng của 1 dòng giỏ hàng.
 * Chặn khi: soLuong <= 0, dòng không tồn tại, hoặc vượt SoLuongTon.
 *
 * @return array ['error' => '' | '...', 'so_luong' => số lượng sau khi cập nhật]
 */
function updateCartItem(PDO $pdo, string $maKH, string $maBienThe, int $soLuong): array
{
    $maKH      = trim($maKH);
    $maBienThe = trim($maBienThe);

    if ($maKH === '') {
        return cartResult('Mã khách hàng không hợp lệ.');
    }
    if ($maBienThe === '') {
        return cartResult('Mã biến thể sản phẩm không hợp lệ.');
    }
    if ($soLuong <= 0) {
        return cartResult('Số lượng phải là số nguyên lớn hơn 0. Nhấn "Xóa" nếu bạn muốn bỏ sản phẩm khỏi giỏ.');
    }

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        // Khóa dòng biến thể để đọc tồn kho nhất quán.
        $stmt = $pdo->prepare('SELECT SoLuongTon
                               FROM BIENTHE_SANPHAM
                               WHERE MaBienThe = :ma_bien_the
                               FOR UPDATE');
        $stmt->execute([':ma_bien_the' => $maBienThe]);
        $ton = $stmt->fetchColumn();

        if ($ton === false) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return cartResult('Sản phẩm không tồn tại hoặc đã bị xóa.');
        }
        $ton = (int)$ton;

        // Khóa dòng giỏ hàng cần cập nhật.
        $stmt = $pdo->prepare('SELECT SoLuong
                               FROM GIOHANG
                               WHERE MaKH = :ma_kh AND MaBienThe = :ma_bien_the
                               FOR UPDATE');
        $stmt->execute([':ma_kh' => $maKH, ':ma_bien_the' => $maBienThe]);
        $current = $stmt->fetchColumn();

        if ($current === false) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return cartResult('Sản phẩm không có trong giỏ hàng.');
        }

        if ($ton <= 0) {
            $error = 'Sản phẩm này đã hết hàng.';
        } elseif ($soLuong > $ton) {
            $error = 'Chỉ còn ' . $ton . ' đôi trong kho cho sản phẩm này.';
        } else {
            $stmt = $pdo->prepare('UPDATE GIOHANG
                                   SET SoLuong = :so_luong
                                   WHERE MaKH = :ma_kh AND MaBienThe = :ma_bien_the');
            $stmt->execute([
                ':ma_kh'       => $maKH,
                ':ma_bien_the' => $maBienThe,
                ':so_luong'    => $soLuong,
            ]);
            $error = '';
        }

        if ($ownTransaction) {
            $pdo->commit();
        }

        return cartResult($error, $error === '' ? $soLuong : (int)$current);
    } catch (PDOException $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Xóa 1 biến thể khỏi giỏ hàng.
 *
 * @return array ['error' => '' | '...', 'so_luong' => 0]
 */
function removeCartItem(PDO $pdo, string $maKH, string $maBienThe): array
{
    $maKH      = trim($maKH);
    $maBienThe = trim($maBienThe);

    if ($maKH === '') {
        return cartResult('Mã khách hàng không hợp lệ.');
    }
    if ($maBienThe === '') {
        return cartResult('Mã biến thể sản phẩm không hợp lệ.');
    }

    $stmt = $pdo->prepare('DELETE FROM GIOHANG
                           WHERE MaKH = :ma_kh AND MaBienThe = :ma_bien_the');
    $stmt->execute([':ma_kh' => $maKH, ':ma_bien_the' => $maBienThe]);

    if ($stmt->rowCount() === 0) {
        return cartResult('Sản phẩm không có trong giỏ hàng.');
    }

    return cartResult('');
}

/**
 * Xóa toàn bộ giỏ hàng của khách (idempotent: giỏ đã rỗng vẫn trả thành công).
 *
 * @return array ['error' => '' | '...', 'so_luong' => 0]
 */
function clearCart(PDO $pdo, string $maKH): array
{
    $maKH = trim($maKH);
    if ($maKH === '') {
        return cartResult('Mã khách hàng không hợp lệ.');
    }

    $stmt = $pdo->prepare('DELETE FROM GIOHANG WHERE MaKH = :ma_kh');
    $stmt->execute([':ma_kh' => $maKH]);

    return cartResult('');
}

/* ============================================================
 * 4. KHUYENMAI – Kiểm tra & tính mã khuyến mãi (US07)
 * ============================================================ */

/**
 * Kiểm tra mã khuyến mãi và tính số tiền giảm cho1 đơn hàng.
 *
 * Quy tắc:
 * - Tìm theo MaCode KHÔNG phân biệt hoa thường.
 * - Hợp lệ khi: tồn tại, TrangThai = 'Còn hiệu lực' và hôm nay nằm trong
 *   [NgayBatDau, NgayKetThuc].
 * - PhanTram → discount = round($subtotal × GiaTriGiam / 100)
 *   SoTien   → discount = GiaTriGiam
 * - discount luôn bị chặn không vượt $subtotal (tổng sau giảm không bao giờ âm).
 *
 * @param int|string $subtotal Tổng tiền CHƯA giảm (lấy từ GIOHANG, không tin client).
 * @param array|null $cartItems Danh sách dòng giỏ hàng (có MoTa) để chống giảm chồng.
 * @return array
 *   - Không hợp lệ: ['valid' => false, 'message' => '...']
 *   - Hợp lệ:       ['valid' => true,
 *                    'promo' => ['MaKM','MaCode','TenChuongTrinh','LoaiGiam',
 *                               'GiaTriGiam','NgayBatDau','NgayKetThuc','TrangThai'],
 *                    'discount_amount' => int,
 *                    'final_total'     => int]
 */
function validatePromoCode(PDO $pdo, string $maCode, $subtotal, ?array $cartItems = null): array
{
    $maCode = trim($maCode);
    if ($maCode === '') {
        return ['valid' => false, 'message' => 'Vui lòng nhập mã khuyến mãi.'];
    }
    // MaCode VARCHAR(50) theo schema – mã dài hơn chắc chắn không tồn tại.
    if (mb_strlen($maCode) > 50) {
        return ['valid' => false, 'message' => 'Mã khuyến mãi không tồn tại. Vui lòng kiểm tra lại.'];
    }

    $subtotal = (int)$subtotal;
    if ($subtotal <= 0) {
        return ['valid' => false, 'message' => 'Tổng tiền phải lớn hơn 0 để áp dụng mã khuyến mãi.'];
    }

    // Không phân biệt hoa thường: UPPER ở cả hai phía (an toàn với mọi collation).
    $sql = 'SELECT km.MaKM,
                   km.MaCode,
                   km.TenChuongTrinh,
                   km.LoaiGiam,
                   km.GiaTriGiam,
                   km.NgayBatDau,
                   km.NgayKetThuc,
                   km.TrangThai
            FROM KHUYENMAI km
            WHERE UPPER(km.MaCode) = UPPER(:ma_code)
            LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':ma_code' => $maCode]);
    $promo = $stmt->fetch();

    if ($promo === false) {
        return ['valid' => false, 'message' => 'Mã khuyến mãi không tồn tại. Vui lòng kiểm tra lại.'];
    }

    // 1) Trạng thái của mã.
    if ($promo['TrangThai'] !== PROMO_STATUS_ACTIVE) {
        $message = ($promo['TrangThai'] === PROMO_STATUS_EXPIRED)
            ? 'Mã khuyến mãi đã hết hạn.'
            : 'Mã khuyến mãi hiện không còn hiệu lực.';
        return ['valid' => false, 'message' => $message];
    }

    // 2) Khoảng ngày áp dụng (so sánh chuỗi YYYY-MM-DD là đúng thứ tự).
    $today = date('Y-m-d');
    if ($today < $promo['NgayBatDau']) {
        return [
            'valid'   => false,
            'message' => 'Mã khuyến mãi chưa đến ngày áp dụng (bắt đầu từ ' . $promo['NgayBatDau'] . ').',
        ];
    }
    // Ngày kết thúc vẫn có hiệu lực đến hết 23:59:59 cùng ngày.
    $now       = date('Y-m-d H:i:s');
    $endOfTime = (string)$promo['NgayKetThuc'] . ' 23:59:59';
    if ($now > $endOfTime) {
        return [
            'valid'   => false,
            'message' => 'Mã khuyến mãi đã hết hạn vào ngày ' . $promo['NgayKetThuc'] . '.',
        ];
    }

    // 2b) Flash Sale: chặn giảm chồng + hạn mức suất ưu đãi.
    if (isFlashSalePromoCode((string)$promo['MaCode'])) {
        if (cartItemsAllFlashSale($cartItems)) {
            return [
                'valid'   => false,
                'message' => 'Sản phẩm đã áp dụng giá Flash Sale trực tiếp',
            ];
        }
        $usedCount = getPromoUsedCount($pdo, (string)$promo['MaKM']);
        if ($usedCount >= FLASH_SALE_DEFAULT_QUOTA) {
            return [
                'valid'   => false,
                'message' => 'Mã Flash Sale đã hết suất ưu đãi (' . $usedCount . '/' . FLASH_SALE_DEFAULT_QUOTA . ').',
            ];
        }
    }

    // 3) Tính số tiền giảm theo LoaiGiam.
    $giaTri = (int)$promo['GiaTriGiam'];
    if ($giaTri <= 0) {
        return ['valid' => false, 'message' => 'Mã khuyến mãi không hợp lệ. Vui lòng liên hệ cửa hàng.'];
    }

    if ($promo['LoaiGiam'] === 'PhanTram') {
        $discount = (int)round($subtotal * $giaTri / 100);
    } elseif ($promo['LoaiGiam'] === 'SoTien') {
        $discount = $giaTri;
    } else {
        // Không xảy ra nhờ CHECK constraint, nhưng vẫn chặn an toàn.
        return ['valid' => false, 'message' => 'Loại giảm giá của mã khuyến mãi không hợp lệ.'];
    }

    // Không bao giờ giảm vượt tổng tiền → tổng sau giảm >= 0.
    if ($discount > $subtotal) {
        $discount = $subtotal;
    }
    if ($discount < 0) {
        $discount = 0;
    }

    return [
        'valid'           => true,
        'promo'           => [
            'MaKM'           => (string)$promo['MaKM'],
            'MaCode'         => (string)$promo['MaCode'],
            'TenChuongTrinh' => (string)$promo['TenChuongTrinh'],
            'LoaiGiam'       => (string)$promo['LoaiGiam'],
            'GiaTriGiam'     => $giaTri,
            'NgayBatDau'     => (string)$promo['NgayBatDau'],
            'NgayKetThuc'    => (string)$promo['NgayKetThuc'],
            'TrangThai'      => (string)$promo['TrangThai'],
        ],
        'discount_amount' => $discount,
        'final_total'     => $subtotal - $discount,
    ];
}

/* ============================================================
 * US23 – Quản lý Mã khuyến mãi (Sprint 4)
 * ============================================================ */

/** Loại giảm giá (KHUYENMAI.LoaiGiam – khớp CHECK constraint). */
const PROMO_TYPE_PERCENT = 'PhanTram';
const PROMO_TYPE_AMOUNT  = 'SoTien';

/**
 * Danh sách khuyến mãi kèm cột ảo HetHan:
 * HetHan = 1 nếu ngày hiện tại > NgayKetThuc (hiển thị badge hết hạn trên UI).
 */
function getPromotions(PDO $pdo): array
{
    $today = date('Y-m-d');

    return $pdo->query(
        "SELECT km.*,
                CASE WHEN km.NgayKetThuc < '{$today}' THEN 1 ELSE 0 END AS HetHan
         FROM KHUYENMAI km
         ORDER BY km.NgayBatDau DESC, km.MaKM DESC"
    )->fetchAll();
}

/**
 * Lấy 1 khuyến mãi theo mã MaKM. @return array|null
 */
function getPromotionById(PDO $pdo, string $maKM): ?array
{
    $maKM = trim($maKM);
    if ($maKM === '') {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM KHUYENMAI WHERE MaKM = ? LIMIT 1');
    $stmt->execute([$maKM]);
    $row = $stmt->fetch();

    return $row === false ? null : $row;
}

/**
 * Thêm / sửa khuyến mãi (US23).
 * Quy tắc validate:
 * - MaCode duy nhất (bỏ qua chính mình khi sửa), TenChuongTrinh bắt buộc.
 * - NgayKetThuc >= NgayBatDau (cả 2 đúng định dạng YYYY-MM-DD).
 * - GiaTriGiam > 0; nếu LoaiGiam = 'PhanTram' thì GiaTriGiam <= 100.
 * - TrangThai tự tính: ngày hiện tại > NgayKetThuc → 'Hết hạn', ngược lại 'Còn hiệu lực'.
 *
 * @param string $maKM Mã khuyến mãi – rỗng = thêm mới (sinh KMxxx), khác rỗng = sửa.
 * @return array ['error' => '' | '...', 'ma_km' => '...' | null]
 */
function savePromotion(
    PDO $pdo,
    string $maKM,
    string $maCode,
    string $tenChuongTrinh,
    string $loaiGiam,
    $giaTriGiam,
    string $ngayBatDau,
    string $ngayKetThuc
): array {
    $result        = ['error' => '', 'ma_km' => null];
    $maKM          = trim($maKM);
    $maCode        = strtoupper(trim($maCode));
    $tenChuongTrinh = trim($tenChuongTrinh);
    $loaiGiam      = trim($loaiGiam);
    $ngayBatDau    = trim($ngayBatDau);
    $ngayKetThuc   = trim($ngayKetThuc);

    // ---------- Validate đầu vào ----------
    $error = validateRequired($tenChuongTrinh, 'tên chương trình khuyến mãi');
    if ($error === '') {
        $error = validateRequired($maCode, 'mã code khuyến mãi');
    }
    if ($error === '' && mb_strlen($maCode) > 50) {
        $error = 'Mã code không được vượt quá 50 ký tự.';
    }
    if ($error !== '') {
        $result['error'] = $error;
        return $result;
    }

    if (!in_array($loaiGiam, [PROMO_TYPE_PERCENT, PROMO_TYPE_AMOUNT], true)) {
        $result['error'] = 'Loại giảm giá không hợp lệ (PhanTram hoặc SoTien).';
        return $result;
    }

    $giaTri = filter_var($giaTriGiam, FILTER_VALIDATE_INT);
    if ($giaTri === false || $giaTri <= 0) {
        $result['error'] = 'Giá trị giảm phải là số nguyên lớn hơn 0.';
        return $result;
    }
    if ($loaiGiam === PROMO_TYPE_PERCENT && $giaTri > 100) {
        $result['error'] = 'Giá trị giảm theo phần trăm không được vượt quá 100%.';
        return $result;
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ngayBatDau)) {
        $result['error'] = 'Vui lòng chọn ngày bắt đầu hợp lệ.';
        return $result;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ngayKetThuc)) {
        $result['error'] = 'Vui lòng chọn ngày kết thúc hợp lệ.';
        return $result;
    }
    // So sánh chuỗi YYYY-MM-DD là đúng thứ tự.
    if ($ngayKetThuc < $ngayBatDau) {
        $result['error'] = 'Ngày kết thúc phải lớn hơn hoặc bằng ngày bắt đầu.';
        return $result;
    }

    // ---------- Chặn trùng MaCode (cột UNIQUE, không phân biệt hoa thường) ----------
    $sql    = 'SELECT MaKM FROM KHUYENMAI WHERE UPPER(MaCode) = UPPER(?)';
    $params = [$maCode];
    if ($maKM !== '') {
        $sql .= ' AND MaKM <> ?';
        $params[] = $maKM;
    }
    $sql .= ' LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    if ($stmt->fetch() !== false) {
        $result['error'] = 'Mã code "' . $maCode . '" đã tồn tại.';
        return $result;
    }

    // ---------- Trạng thái tự theo ngày ----------
    $trangThai = (date('Y-m-d') > $ngayKetThuc)
        ? PROMO_STATUS_EXPIRED
        : PROMO_STATUS_ACTIVE;

    try {
        if ($maKM === '') {
            // Thêm mới.
            $maKM = generateCode($pdo, 'KHUYENMAI', 'MaKM', 'KM');
            $stmt = $pdo->prepare(
                'INSERT INTO KHUYENMAI (MaKM, MaCode, TenChuongTrinh, LoaiGiam, GiaTriGiam, NgayBatDau, NgayKetThuc, TrangThai)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $maKM, $maCode, $tenChuongTrinh, $loaiGiam,
                $giaTri, $ngayBatDau, $ngayKetThuc, $trangThai,
            ]);
        } else {
            // Sửa – phải tồn tại.
            if (getPromotionById($pdo, $maKM) === null) {
                $result['error'] = 'Khuyến mãi không tồn tại.';
                return $result;
            }
            $stmt = $pdo->prepare(
                'UPDATE KHUYENMAI
                 SET MaCode = ?, TenChuongTrinh = ?, LoaiGiam = ?, GiaTriGiam = ?,
                     NgayBatDau = ?, NgayKetThuc = ?, TrangThai = ?
                 WHERE MaKM = ?'
            );
            $stmt->execute([
                $maCode, $tenChuongTrinh, $loaiGiam, $giaTri,
                $ngayBatDau, $ngayKetThuc, $trangThai, $maKM,
            ]);
        }

        $result['ma_km'] = $maKM;
        return $result;
    } catch (PDOException $e) {
        error_log('US23 savePromotion: ' . $e->getMessage());
        $result['error'] = 'Không thể lưu khuyến mãi (lỗi dữ liệu). Vui lòng thử lại.';
        return $result;
    }
}

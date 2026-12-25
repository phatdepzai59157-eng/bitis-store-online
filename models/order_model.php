<?php
/**
 * models/order_model.php
 * Xác nhận đặt hàng trực tuyến (US08 – Sprint 2): tạo HOADON + CHITIETHOADON + THANHTOAN.
 * Lịch sử & hủy đơn của khách hàng (US09 – Sprint 2).
 * Bán hàng tại quầy POS (US14 + US15 – Sprint 3): lập hóa đơn TRỪ KHO NGAY.
 * Quản lý & cập nhật trạng thái đơn Online (US16 + US17 – Sprint 3):
 *   duyệt đơn (trừ kho), chuyển Đang giao / Hoàn thành (chốt thanh toán)
 *   và hủy đơn (cộng hoàn kho nếu đã từng trừ).
 *
 * Quy tắc (AGENTS §4.2 & §11):
 * - Chỉ chứa hàm PDO, nhận $pdo làm tham số đầu tiên, không chứa mã HTML.
 * - Toàn bộ giá trị truyền bằng PDO Prepared Statement.
 * - Nghiệp vụ ghi 3 bảng + xóa giỏ hàng bọc trong Transaction
 *   (beginTransaction / commit / rollBack) – SELECT ... FOR UPDATE để khóa
 *   dòng giỏ & tồn kho, không thể đặt vượt BIENTHE_SANPHAM.SoLuongTon khi
 *   2 phiên cùng đặt hàng.
 * - Quy tắc trừ SoLuongTon (AGENTS §11):
 *     + Đặt hàng Online (US08): đơn "Chờ xác nhận" → CHƯA trừ kho (US16 mới trừ).
 *     + Duyệt đơn Online (US16): "Chờ xác nhận" → "Đã xác nhận" → TRỪ KHO
 *       trong Transaction (khóa FOR UPDATE từng biến thể, chặn nếu thiếu).
 *     + Hủy đơn Online (US17): hủy lúc "Chờ xác nhận" thì KHÔNG đổi kho;
 *       hủy lúc "Đã xác nhận" / "Đang giao" → CỘNG HOÀN SoLuongTon.
 *     + Chốt "Đang giao" → "Hoàn thành" (US17): THANHTOAN → "Đã thanh toán".
 *     + Bán tại quầy POS (US15): lập hóa đơn "Hoàn thành" → TRỪ KHO NGAY
 *       trong cùng Transaction (FOR UPDATE từng biến thể trước khi trừ).
 * - Giá bán ĐÃ bao gồm thuế GTGT 8% – không cộng thêm VAT.
 *
 * Trả về mảng (orderResult):
 *   ['error' => '' nếu thành công | thông báo lỗi tiếng Việt,
 *    'ma_hd' => mã đơn vừa tạo ('' nếu lỗi),
 *    'tong_tien' => tổng tiền khách phải trả sau khuyến mãi,
 *    'giam_gia'  => số tiền được giảm,
 *    'so_dong'   => số dòng chi tiết]
 */

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/cart_model.php';   // validatePromoCode() – US07

/** Trạng thái đơn đặt hàng trực tuyến (chờ nhân viên duyệt ở US16). */
const ORDER_STATUS_PENDING    = 'Chờ xác nhận';
const ORDER_STATUS_CONFIRMED  = 'Đã xác nhận';
const ORDER_STATUS_SHIPPING   = 'Đang giao';
const ORDER_STATUS_COMPLETED  = 'Hoàn thành';
const ORDER_STATUS_CANCELLED  = 'Đã hủy';
/** Loại hóa đơn theo CHECK constraint của bảng HOADON. */
const ORDER_TYPE_ONLINE       = 'Trực tuyến';
const ORDER_TYPE_POS          = 'Tại quầy';
/** Trạng thái giao dịch THANHTOAN. */
const PAYMENT_STATUS_UNPAID   = 'Chưa thanh toán';
const PAYMENT_STATUS_PAID     = 'Đã thanh toán';
/** Phương thức thanh toán đơn Online. */
const PAYMENT_METHOD_COD      = 'COD';
const PAYMENT_METHOD_BANK     = 'Chuyển khoản';
/** Phương thức thanh toán tại quầy POS (US15). */
const PAYMENT_METHOD_CASH     = 'Tiền mặt';

/**
 * Kết quả chuẩn của hàm hủy đơn (US09).
 */
function cancelResult(string $error, string $maHD = '', string $trangThai = ''): array
{
    return [
        'error'      => $error,
        'ma_hd'      => $maHD,
        'trang_thai' => $trangThai,
    ];
}

/**
 * Kết quả chuẩn của hàm tạo đơn.
 */
function orderResult(
    string $error,
    string $maHD = '',
    int $tongTien = 0,
    int $giamGia = 0,
    int $soDong = 0
): array {
    return [
        'error'     => $error,
        'ma_hd'     => $maHD,
        'tong_tien' => $tongTien,
        'giam_gia'  => $giamGia,
        'so_dong'   => $soDong,
    ];
}

/**
 * Ghép chuỗi người nhận lưu vào HOADON.DiaChiGiaoHang theo định dạng chuẩn:
 *   "[Tên người nhận] - [SĐT người nhận] | [Địa chỉ chi tiết]"
 * (trang hiển thị tách lại bằng parseReceiverAddress() trong includes/helpers.php).
 */
function formatReceiverAddress(string $tenNguoiNhan, string $sdtNguoiNhan, string $diaChi): string
{
    return trim($tenNguoiNhan) . ' - ' . trim($sdtNguoiNhan) . ' | ' . trim($diaChi);
}

/**
 * Tạo 1 đơn hàng trực tuyến (COD / Chuyển khoản) từ giỏ hàng hiện tại.
 *
 * Các bước (toàn bộ trong 1 Transaction):
 *  1. Validate địa chỉ giao hàng + thông tin người nhận + phương thức thanh toán.
 *  2. Khóa & đọc giỏ hàng của khách (FOR UPDATE); giỏ trống → lỗi.
 *  3. Kiểm tra lại tồn kho lần cuối cho từng biến thể; không đủ → rollBack.
 *  4. Nếu có $maCode → validatePromoCode() xác nhận lại số tiền giảm & MaKM.
 *  5. Sinh MaHD (tiền tố DH), ghi HOADON (Trực tuyến / Chờ xác nhận,
 *     MaNV = NULL, TienKhachTra = NULL, TongTien = tổng sau giảm).
 *  6. Ghi từng dòng CHITIETHOADON (sinh MaCTHD, DonGia chốt, ChietKhau
 *     phân bổ theo tỷ trọng – dòng cuối nhận phần làm tròn còn lại).
 *  7. Ghi THANHTOAN (sinh MaTT, PhuongThucTT COD/Chuyển khoản,
 *     NgayThanhToan = NULL, TrangThai = 'Chưa thanh toán').
 *  8. Xóa sạch GIOHANG của khách.
 *  9. KHÔNG đụng BIENTHE_SANPHAM.SoLuongTon.
 *
 * @param string $maCode Mã khuyến mãi ('' nếu không dùng).
 * @param string $tenNguoiNhan Tên người nhận (client/checkout.php truyền vào;
 *                             rỗng + $sdtNguoiNhan rỗng → giữ địa chỉ thuần như cũ).
 * @param string $sdtNguoiNhan SĐT người nhận, 9–11 chữ số.
 * @return array Xem orderResult().
 */
function createOnlineOrder(
    PDO $pdo,
    string $maKH,
    string $diaChiGiaoHang,
    string $phuongThucTT,
    string $maCode = '',
    string $tenNguoiNhan = '',
    string $sdtNguoiNhan = ''
): array {
    $maKH           = trim($maKH);
    $diaChiGiaoHang = trim($diaChiGiaoHang);
    $phuongThucTT   = trim($phuongThucTT);
    $maCode         = trim($maCode);
    $tenNguoiNhan   = trim($tenNguoiNhan);
    $sdtNguoiNhan   = trim($sdtNguoiNhan);

    // ---------- Validate đầu vào (trước khi mở Transaction) ----------
    if ($maKH === '') {
        return orderResult('Mã khách hàng không hợp lệ.');
    }
    if ($diaChiGiaoHang === '') {
        return orderResult('Vui lòng nhập địa chỉ giao hàng.');
    }

    // Thông tin người nhận: có truyền (bình thường từ checkout) → bắt buộc
    // hợp lệ và ghép vào DiaChiGiaoHang; không truyền (gọi nội bộ/test cũ)
    // → giữ nguyên địa chỉ thuần như trước đây.
    if ($tenNguoiNhan !== '' || $sdtNguoiNhan !== '') {
        if ($tenNguoiNhan === '') {
            return orderResult('Vui lòng nhập tên người nhận.');
        }
        if ($sdtNguoiNhan === '') {
            return orderResult('Vui lòng nhập số điện thoại người nhận.');
        }
        if (!preg_match('/^[0-9]{9,11}$/', $sdtNguoiNhan)) {
            return orderResult('Số điện thoại người nhận không hợp lệ (9–11 chữ số).');
        }
        $diaChiGiaoHang = formatReceiverAddress($tenNguoiNhan, $sdtNguoiNhan, $diaChiGiaoHang);
    }

    if (mb_strlen($diaChiGiaoHang) > 255) {
        return orderResult('Địa chỉ giao hàng không được vượt quá 255 ký tự.');
    }
    if (!in_array($phuongThucTT, [PAYMENT_METHOD_COD, PAYMENT_METHOD_BANK], true)) {
        return orderResult('Vui lòng chọn phương thức thanh toán hợp lệ.');
    }

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        // ---------- 2. Khóa & đọc giỏ hàng (kèm giá + tồn kho) ----------
        // FOR UPDATE: khóa dòng GIOHANG + BIENTHE_SANPHAM trong suốt giao dịch.
        $sql = 'SELECT g.MaBienThe,
                       g.SoLuong,
                       bt.SoLuongTon,
                       sp.TenSP,
                       sp.MoTa,
                       sp.GiaBan
                FROM GIOHANG g
                JOIN BIENTHE_SANPHAM bt ON bt.MaBienThe = g.MaBienThe
                JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
                WHERE g.MaKH = :ma_kh
                ORDER BY g.MaBienThe
                FOR UPDATE';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':ma_kh' => $maKH]);
        $rows = $stmt->fetchAll();

        if ($rows === []) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return orderResult('Giỏ hàng đang trống. Vui lòng thêm sản phẩm trước khi đặt hàng.');
        }

        // ---------- 3. Kiểm tra lại tồn kho lần cuối ----------
        $subtotal = 0;
        foreach ($rows as $row) {
            $ton    = (int)$row['SoLuongTon'];
            $soLieu = (int)$row['SoLuong'];

            if ($ton <= 0) {
                if ($ownTransaction) {
                    $pdo->rollBack();
                }
                return orderResult('Sản phẩm "' . $row['TenSP'] . '" đã hết hàng. Vui lòng xóa khỏi giỏ hàng.');
            }
            if ($soLieu > $ton) {
                if ($ownTransaction) {
                    $pdo->rollBack();
                }
                return orderResult('Sản phẩm "' . $row['TenSP'] . '" chỉ còn ' . $ton . ' đôi trong kho.');
            }

            $subtotal += $soLieu * (int)$row['GiaBan'];
        }

        // ---------- 4. Xác nhận lại mã khuyến mãi ----------
        $maKM     = null;
        $discount = 0;

        if ($maCode !== '') {
            $promoResult = validatePromoCode($pdo, $maCode, $subtotal, $rows);

            if ($promoResult['valid'] !== true) {
                if ($ownTransaction) {
                    $pdo->rollBack();
                }
                return orderResult($promoResult['message']);
            }

            $maKM     = $promoResult['promo']['MaKM'];
            $discount = (int)$promoResult['discount_amount'];
        }

        // ---------- Phân bổ ChietKhau theo từng dòng (dòng cuối nhận phần dư) ----------
        $chietKhauList = [];
        $allocated     = 0;
        $lineCount     = count($rows);

        foreach ($rows as $i => $row) {
            $lineAmount = (int)$row['SoLuong'] * (int)$row['GiaBan'];

            if ($discount <= 0) {
                $chietKhauList[$i] = 0;
                continue;
            }

            if ($i < $lineCount - 1) {
                $chiet = (int)round($lineAmount * $discount / $subtotal);
            } else {
                $chiet = $discount - $allocated;   // dòng cuối nhận phần làm tròn còn lại
            }

            // Không bao giờ chiết khấu vượt dòng tiền của chính nó.
            if ($chiet > $lineAmount) {
                $chiet = $lineAmount;
            }
            if ($chiet < 0) {
                $chiet = 0;
            }

            $chietKhauList[$i] = $chiet;
            $allocated        += $chiet;
        }

        $tongTien = $subtotal - $allocated;

        // THANHTOAN.SoTien có CHECK SoTien > 0 (database.sql) → tổng sau giảm
        // phải luôn lớn hơn 0 (trường hợp giảm bằng tổng tiền chỉ xảy ra khi
        // mã giảm vượt giá trị giỏ tối thiểu).
        if ($tongTien <= 0) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return orderResult('Tổng tiền đơn hàng sau khuyến mãi phải lớn hơn 0. Vui lòng điều chỉnh giỏ hàng.');
        }

        // ---------- 5. Sinh mã & ghi HOADON ----------
        $maHD = generateCode($pdo, 'HOADON', 'MaHD', 'DH');

        $stmt = $pdo->prepare('INSERT INTO HOADON
                               (MaHD, MaKH, MaNV, MaKM, LoaiHoaDon, DiaChiGiaoHang,
                                TongTien, TienKhachTra, TrangThai)
                               VALUES (:ma_hd, :ma_kh, NULL, :ma_km, :loai_hd, :dia_chi,
                                       :tong_tien, NULL, :trang_thai)');
        $stmt->execute([
            ':ma_hd'      => $maHD,
            ':ma_kh'      => $maKH,
            ':ma_km'      => $maKM,          // NULL nếu không dùng khuyến mãi
            ':loai_hd'    => ORDER_TYPE_ONLINE,
            ':dia_chi'    => $diaChiGiaoHang,
            ':tong_tien'  => $tongTien,
            ':trang_thai' => ORDER_STATUS_PENDING,
        ]);

        // ---------- 6. Ghi từng dòng CHITIETHOADON ----------
        $soDong = 0;
        foreach ($rows as $i => $row) {
            $maCTHD = generateCode($pdo, 'CHITIETHOADON', 'MaCTHD', 'CTHD');

            $stmt = $pdo->prepare('INSERT INTO CHITIETHOADON
                                   (MaCTHD, MaHD, MaBienThe, SoLuong, DonGia, ChietKhau)
                                   VALUES (:ma_cthd, :ma_hd, :ma_bien_the, :so_luong,
                                           :don_gia, :chiet_khau)');
            $stmt->execute([
                ':ma_cthd'     => $maCTHD,
                ':ma_hd'       => $maHD,
                ':ma_bien_the' => $row['MaBienThe'],
                ':so_luong'    => (int)$row['SoLuong'],
                ':don_gia'     => (int)$row['GiaBan'],   // chốt giá tại thời điểm mua
                ':chiet_khau'  => $chietKhauList[$i],
            ]);
            $soDong++;
        }

        // ---------- 7. Ghi THANHTOAN ----------
        $maTT = generateCode($pdo, 'THANHTOAN', 'MaTT', 'TT');

        $stmt = $pdo->prepare('INSERT INTO THANHTOAN
                               (MaTT, MaHD, PhuongThucTT, SoTien, NgayThanhToan, TrangThai)
                               VALUES (:ma_tt, :ma_hd, :phuong_thuc, :so_tien,
                                       NULL, :trang_thai)');
        $stmt->execute([
            ':ma_tt'        => $maTT,
            ':ma_hd'        => $maHD,
            ':phuong_thuc'  => $phuongThucTT,
            ':so_tien'      => $tongTien,
            ':trang_thai'   => PAYMENT_STATUS_UNPAID,
        ]);

        // ---------- 8. Xóa sạch giỏ hàng ----------
        $stmt = $pdo->prepare('DELETE FROM GIOHANG WHERE MaKH = :ma_kh');
        $stmt->execute([':ma_kh' => $maKH]);

        // ---------- 9. KHÔNG trừ SoLuongTon (US16 mới trừ kho) ----------

        if ($ownTransaction) {
            $pdo->commit();
        }

        return orderResult('', $maHD, $tongTien, $allocated, $soDong);
    } catch (PDOException $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/* ============================================================
 * US09 – LỊCH SỬ ĐƠN HÀNG CỦA KHÁCH HÀNG
 * ============================================================ */

/**
 * Danh sách đơn hàng của 1 khách hàng (mới nhất lên đầu).
 * Kèm trạng thái giao dịch THANHTOAN, mã khuyến mãi và tổng số sản phẩm.
 *
 * @param string $trangThai Lọc đúng 1 trạng thái ('' = tất cả – Chặng 3).
 * @param string $kw        Tìm kiếm theo MaHD, phân biệt hoa/thường (Chặng 3).
 * @return array Each row: MaHD, MaKH, MaKM, NgayLap, LoaiHoaDon, DiaChiGiaoHang,
 *               TongTien, TienKhachTra, TrangThai, PhuongThucTT,
 *               TrangThaiThanhToan, NgayThanhToan, SoTienDaThu,
 *               MaCode, TenChuongTrinh, SoLuongSanPham, SoDongSanPham.
 */
function getOrdersByCustomer(PDO $pdo, string $maKH, string $trangThai = '', string $kw = ''): array
{
    $maKH = trim($maKH);
    if ($maKH === '') {
        return [];
    }

    $sql = 'SELECT h.MaHD,
                   h.MaKH,
                   h.MaKM,
                   h.NgayLap,
                   h.LoaiHoaDon,
                   h.DiaChiGiaoHang,
                   h.TongTien,
                   h.TienKhachTra,
                   h.TrangThai,
                   tt.PhuongThucTT,
                   tt.TrangThai AS TrangThaiThanhToan,
                   tt.NgayThanhToan,
                   tt.SoTien AS SoTienDaThu,
                   km.MaCode,
                   km.TenChuongTrinh,
                   COALESCE(ct.SoLuongSanPham, 0) AS SoLuongSanPham,
                   COALESCE(ct.SoDongSanPham, 0) AS SoDongSanPham
            FROM HOADON h
            LEFT JOIN THANHTOAN tt ON tt.MaHD = h.MaHD
            LEFT JOIN KHUYENMAI km ON km.MaKM = h.MaKM
            LEFT JOIN (
                SELECT MaHD,
                       SUM(SoLuong) AS SoLuongSanPham,
                       COUNT(*) AS SoDongSanPham
                FROM CHITIETHOADON
                GROUP BY MaHD
            ) ct ON ct.MaHD = h.MaHD
            WHERE h.MaKH = :ma_kh';

    $params = [':ma_kh' => $maKH];

    if ($trangThai !== '') {
        $sql .= ' AND h.TrangThai = :trang_thai';
        $params[':trang_thai'] = $trangThai;
    }
    if ($kw !== '') {
        $sql .= ' AND h.MaHD LIKE :kw';
        $params[':kw'] = '%' . $kw . '%';
    }

    $sql .= ' ORDER BY h.NgayLap DESC, h.MaHD DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * Đếm số đơn của 1 khách hàng theo từng trạng thái (Chặng 3) –
 * dùng cho badge trên thanh tab trang client/orders.php.
 *
 * @return array<string, int> ['Chờ xác nhận' => 2, 'Đã xác nhận' => 1, ...]
 *                             (chỉ có key của trạng thái đang có đơn).
 */
function countOrdersByCustomerByStatus(PDO $pdo, string $maKH): array
{
    $maKH = trim($maKH);
    if ($maKH === '') {
        return [];
    }

    $stmt = $pdo->prepare(
        'SELECT h.TrangThai, COUNT(*) AS SoLuong
         FROM HOADON h
         WHERE h.MaKH = :ma_kh
         GROUP BY h.TrangThai'
    );
    $stmt->execute([':ma_kh' => $maKH]);

    $counts = [];
    foreach ($stmt->fetchAll() as $row) {
        $counts[(string)$row['TrangThai']] = (int)$row['SoLuong'];
    }

    return $counts;
}

/**
 * Chi tiết 1 đơn hàng cho khách hàng xem.
 * KHÔNG cho khách xem đơn của người khác: điều kiện `h.MaKH = :ma_kh`
 * nằm ngay trong câu SELECT (không phải kiểm tra sau khi đọc).
 *
 * @param string $maHD Mã hóa đơn.
 * @param string $maKH Mã khách hàng ĐANG đăng nhập (từ $_SESSION['ma_kh']).
 * @return array|null ['ho_don' => row HOADON,
 *                     'thanhtoan' => row THANHTOAN | null,
 *                     'khuyen_mai' => row KHUYENMAI | null,
 *                     'chi_tiet' => [row CHITIETHOADON + TenSP, TenMau, TenKT,
 *                                    MaSKU, DuongDanAnh...]] – null nếu không
 *                     tồn tại hoặc không thuộc khách hàng này.
 */
function getOrderDetailForCustomer(PDO $pdo, string $maHD, string $maKH): ?array
{
    $maHD = trim($maHD);
    $maKH = trim($maKH);
    if ($maHD === '' || $maKH === '') {
        return null;
    }

    // 1. Hóa đơn – chỉ lấy được đơn CHÍNH chủ sở hữu.
    $stmt = $pdo->prepare('SELECT * FROM HOADON WHERE MaHD = :ma_hd AND MaKH = :ma_kh LIMIT 1');
    $stmt->execute([':ma_hd' => $maHD, ':ma_kh' => $maKH]);
    $order = $stmt->fetch();

    if ($order === false) {
        return null;
    }

    // 2. Giao dịch thanh toán (mỗi đơn có tối đa 1 dòng).
    $stmt = $pdo->prepare('SELECT * FROM THANHTOAN WHERE MaHD = :ma_hd LIMIT 1');
    $stmt->execute([':ma_hd' => $maHD]);
    $payment = $stmt->fetch();
    $payment = ($payment === false) ? null : $payment;

    // 3. Khuyến mãi (nếu đơn có MaKM).
    $promo = null;
    if (($order['MaKM'] ?? '') !== '') {
        $stmt = $pdo->prepare('SELECT * FROM KHUYENMAI WHERE MaKM = :ma_km LIMIT 1');
        $stmt->execute([':ma_km' => $order['MaKM']]);
        $row = $stmt->fetch();
        $promo = ($row === false) ? null : $row;
    }

    // 4. Chi tiết từng dòng (kèm tên giày, màu, size, SKU và ảnh).
    $sql = 'SELECT ct.MaCTHD,
                   ct.MaBienThe,
                   ct.SoLuong,
                   ct.DonGia,
                   ct.ChietKhau,
                   (ct.SoLuong * ct.DonGia) AS ThanhTien,
                   bt.MaSP,
                   bt.MaSKU,
                   ms.TenMau,
                   kt.TenKT,
                   sp.TenSP,
                   ha.DuongDanAnh
            FROM CHITIETHOADON ct
            JOIN BIENTHE_SANPHAM bt ON bt.MaBienThe = ct.MaBienThe
            JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
            JOIN MAUSAC ms ON ms.MaMau = bt.MaMau
            JOIN KICHTHUOC kt ON kt.MaKT = bt.MaKT
            LEFT JOIN HINHANH_SANPHAM ha ON ha.MaHinhAnh = (
                SELECT ha2.MaHinhAnh
                FROM HINHANH_SANPHAM ha2
                WHERE ha2.MaSP = sp.MaSP
                ORDER BY (ha2.MaMau = bt.MaMau) DESC, ha2.LaAnhDaiDien DESC, ha2.MaHinhAnh ASC
                LIMIT 1
            )
            WHERE ct.MaHD = :ma_hd
            ORDER BY sp.MaSP, bt.MaMau, bt.MaKT';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':ma_hd' => $maHD]);

    return [
        'ho_don'     => $order,
        'thanhtoan'  => $payment,
        'khuyen_mai' => $promo,
        'chi_tiet'   => $stmt->fetchAll(),
    ];
}

/**
 * Khách hàng tự hủy đơn hàng của mình (US09).
 *
 * Quy tắc (AGENTS §11):
 * - Chỉ hủy được đơn THUỘC về $maKH và đang ở trạng thái 'Chờ xác nhận'.
 *   Đơn của người khác → trả cùng lỗi "không tồn tại" để không tiết lộ
 *   sự tồn tại của đơn hàng người khác.
 * - Chuyển 'Chờ xác nhận' → 'Đã hủy' trong Transaction (SELECT ... FOR UPDATE
 *   để 2 lần bấm cùng lúc không hủy được 2 lần).
 * - TUYỆT ĐỐI KHÔNG đổi BIENTHE_SANPHAM.SoLuongTon: đơn 'Chờ xác nhận'
 *   CHƯA từng trừ kho nên không cần cộng hoàn (US16 mới trừ kho).
 *
 * @return array ['error' => '' | '...', 'ma_hd' => ..., 'trang_thai' => ...]
 */
function cancelPendingOrderByCustomer(PDO $pdo, string $maHD, string $maKH): array
{
    $maHD = trim($maHD);
    $maKH = trim($maKH);

    if ($maKH === '') {
        return cancelResult('Mã khách hàng không hợp lệ.');
    }
    if ($maHD === '') {
        return cancelResult('Mã đơn hàng không hợp lệ.');
    }

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        // Khóa dòng hóa đơn trong suốt giao dịch.
        $stmt = $pdo->prepare('SELECT TrangThai
                               FROM HOADON
                               WHERE MaHD = :ma_hd AND MaKH = :ma_kh
                               FOR UPDATE');
        $stmt->execute([':ma_hd' => $maHD, ':ma_kh' => $maKH]);
        $trangThai = $stmt->fetchColumn();

        if ($trangThai === false) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return cancelResult('Đơn hàng không tồn tại.');
        }

        if ($trangThai !== ORDER_STATUS_PENDING) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return cancelResult('Chỉ có thể hủy đơn hàng đang ở trạng thái Chờ xác nhận.');
        }

        $stmt = $pdo->prepare('UPDATE HOADON SET TrangThai = :trang_thai
                               WHERE MaHD = :ma_hd AND MaKH = :ma_kh AND TrangThai = :cu');
        $stmt->execute([
            ':trang_thai' => ORDER_STATUS_CANCELLED,
            ':ma_hd'      => $maHD,
            ':ma_kh'      => $maKH,
            ':cu'         => ORDER_STATUS_PENDING,
        ]);

        if ($ownTransaction) {
            $pdo->commit();
        }

        return cancelResult('', $maHD, ORDER_STATUS_CANCELLED);
    } catch (PDOException $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/* ============================================================
 * US14 + US15 – BÁN HÀNG TẠI QUẦY POS
 * ============================================================ */

/**
 * Lập hóa đơn bán tại quầy POS (US15): thu tiền và TRỪ KHO NGAY LẬP TỨC.
 *
 * Các bước (toàn bộ trong 1 Transaction):
 *  1. Validate đầu vào: nhân viên lập đơn, danh sách dòng bán, phương thức
 *     thanh toán, từng dòng (biến thể + số lượng), tiền khách đưa (Tiền mặt).
 *  2. Kiểm khách hàng (nếu có) còn tồn tại; khách vãng lai → MaKH = NULL.
 *  3. Khóa & đọc từng biến thể (SELECT ... FOR UPDATE) kèm SANPHAM.GiaBan;
 *     biến thể không tồn tại / hết hàng / vượt tồn → rollBack.
 *  4. Nếu có $maCode → validatePromoCode() tính giảm giá & lấy MaKM.
 *  5. Phân bổ ChietKhau theo tỷ trọng từng dòng (dòng cuối nhận phần dư).
 *  6. Tiền mặt: bắt buộc $tienKhachTra >= tổng tiền sau khuyến mãi.
 *  7. Sinh MaHD (tiền tố HD), ghi HOADON (LoaiHoaDon = 'Tại quầy',
 *     TrangThai = 'Hoàn thành', DiaChiGiaoHang = NULL,
 *     TienKhachTra = tiền khách đưa / bằng tổng tiền nếu chuyển khoản).
 *  8. Ghi từng dòng CHITIETHOADON (DonGia chốt, ChietKhau phân bổ).
 *  9. Ghi THANHTOAN (NgayThanhToan = NOW(), TrangThai = 'Đã thanh toán').
 * 10. TRỪ BIENTHE_SANPHAM.SoLuongTon cho từng biến thể (đã khóa ở bước 3).
 *
 * @param array  $items        Dòng bán: [['ma_bien_the' => 'BT001', 'so_luong' => 2], ...]
 *                             (dòng trùng biến thể được gộp cộng dồn số lượng).
 * @param string $phuongThucTT 'Tiền mặt' | 'Chuyển khoản'.
 * @param int|float|string $tienKhachTra Tiền khách đưa (bắt buộc >= tổng tiền
 *                             với 'Tiền mặt'; 'Chuyển khoản' thì lưu bằng tổng tiền).
 * @param string|null $maKH    Mã khách hàng (NULL / '' = khách vãng lai).
 * @param string $maCode       Mã khuyến mãi ('' nếu không dùng).
 * @return array Xem orderResult().
 */
function createPosOrder(
    PDO $pdo,
    string $maNV,
    array $items,
    string $phuongThucTT,
    $tienKhachTra,
    ?string $maKH = null,
    string $maCode = ''
): array {
    $maNV         = trim($maNV);
    $phuongThucTT = trim($phuongThucTT);
    $maCode       = trim($maCode);
    $maKH         = trim((string)($maKH ?? ''));

    // ---------- 1. Validate đầu vào (trước khi mở Transaction) ----------
    if ($maNV === '') {
        return orderResult('Mã nhân viên lập hóa đơn không hợp lệ.');
    }
    if ($items === []) {
        return orderResult('Danh sách sản phẩm bán tại quầy đang trống.');
    }
    if (!in_array($phuongThucTT, [PAYMENT_METHOD_CASH, PAYMENT_METHOD_BANK], true)) {
        return orderResult('Vui lòng chọn phương thức thanh toán hợp lệ.');
    }

    // Gộp số lượng theo từng biến thể (2 dòng cùng biến thể → 1 dòng chi tiết).
    $qtyByVariant = [];
    foreach ($items as $item) {
        $maBienThe = is_array($item) ? trim((string)($item['ma_bien_the'] ?? '')) : '';

        if ($maBienThe === '') {
            return orderResult('Vui lòng chọn sản phẩm cần bán.');
        }
        if (strlen($maBienThe) > 20) {   // BIENTHE_SANPHAM.MaBienThe VARCHAR(20)
            return orderResult('Mã biến thể sản phẩm không hợp lệ.');
        }

        $soLuong = filter_var(is_array($item) ? ($item['so_luong'] ?? null) : null, FILTER_VALIDATE_INT);
        if ($soLuong === false || $soLuong < 1) {
            return orderResult('Số lượng phải là số nguyên lớn hơn 0.');
        }

        $qtyByVariant[$maBienThe] = ($qtyByVariant[$maBienThe] ?? 0) + $soLuong;
    }

    // Tiền mặt: tiền khách đưa phải là số >= 0 (kiểm đủ tiền SAU khi có tổng).
    $cashAmount = 0.0;
    if ($phuongThucTT === PAYMENT_METHOD_CASH) {
        if (!is_numeric($tienKhachTra) || (float)$tienKhachTra < 0) {
            return orderResult('Số tiền khách đưa không hợp lệ.');
        }
        $cashAmount = (float)$tienKhachTra;
    }

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        // ---------- 2. Khách hàng (nếu có) còn tồn tại không? ----------
        if ($maKH !== '') {
            $stmt = $pdo->prepare('SELECT 1 FROM KHACHHANG WHERE MaKH = :ma_kh LIMIT 1');
            $stmt->execute([':ma_kh' => $maKH]);
            if ($stmt->fetchColumn() === false) {
                if ($ownTransaction) {
                    $pdo->rollBack();
                }
                return orderResult('Khách hàng không tồn tại.');
            }
        }

        // ---------- 3. Khóa & kiểm tồn kho từng biến thể (FOR UPDATE) ----------
        $lines    = [];   // ['ma_bien_the', 'so_luong', 'gia_ban', 'ten_sp', 'MoTa']
        $subtotal = 0;

        foreach ($qtyByVariant as $maBienThe => $soLuong) {
            $sql = 'SELECT bt.SoLuongTon,
                           sp.TenSP,
                           sp.MoTa,
                           sp.GiaBan
                    FROM BIENTHE_SANPHAM bt
                    JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
                    WHERE bt.MaBienThe = :ma_bien_the
                    FOR UPDATE';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':ma_bien_the' => $maBienThe]);
            $row = $stmt->fetch();

            if ($row === false) {
                if ($ownTransaction) {
                    $pdo->rollBack();
                }
                return orderResult('Sản phẩm không tồn tại hoặc đã bị xóa.');
            }

            $ton = (int)$row['SoLuongTon'];
            if ($ton <= 0) {
                if ($ownTransaction) {
                    $pdo->rollBack();
                }
                return orderResult('Sản phẩm "' . $row['TenSP'] . '" đã hết hàng.');
            }
            if ($soLuong > $ton) {
                if ($ownTransaction) {
                    $pdo->rollBack();
                }
                return orderResult('Sản phẩm "' . $row['TenSP'] . '" chỉ còn ' . $ton . ' đôi trong kho.');
            }

            $giaBan  = (int)$row['GiaBan'];   // chốt giá tại thời điểm bán
            $lines[] = [
                'ma_bien_the' => $maBienThe,
                'so_luong'    => $soLuong,
                'gia_ban'     => $giaBan,
                'ten_sp'      => (string)$row['TenSP'],
                'MoTa'        => $row['MoTa'],
            ];
            $subtotal += $soLuong * $giaBan;
        }

        // ---------- 4. Xác nhận lại mã khuyến mãi ----------
        $maKM     = null;
        $discount = 0;

        if ($maCode !== '') {
            $promoResult = validatePromoCode($pdo, $maCode, $subtotal, $lines);

            if ($promoResult['valid'] !== true) {
                if ($ownTransaction) {
                    $pdo->rollBack();
                }
                return orderResult($promoResult['message']);
            }

            $maKM     = $promoResult['promo']['MaKM'];
            $discount = (int)$promoResult['discount_amount'];
        }

        // ---------- Phân bổ ChietKhau theo từng dòng (dòng cuối nhận phần dư) ----------
        $chietKhauList = [];
        $allocated     = 0;
        $lineCount     = count($lines);

        foreach ($lines as $i => $line) {
            $lineAmount = $line['so_luong'] * $line['gia_ban'];

            if ($discount <= 0) {
                $chietKhauList[$i] = 0;
                continue;
            }

            if ($i < $lineCount - 1) {
                $chiet = (int)round($lineAmount * $discount / $subtotal);
            } else {
                $chiet = $discount - $allocated;   // dòng cuối nhận phần làm tròn còn lại
            }

            if ($chiet > $lineAmount) {
                $chiet = $lineAmount;
            }
            if ($chiet < 0) {
                $chiet = 0;
            }

            $chietKhauList[$i] = $chiet;
            $allocated        += $chiet;
        }

        $finalTotal = $subtotal - $allocated;

        // THANHTOAN.SoTien có CHECK SoTien > 0 (database.sql).
        if ($finalTotal <= 0) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return orderResult('Tổng tiền đơn hàng sau khuyến mãi phải lớn hơn 0. Vui lòng kiểm tra lại.');
        }

        // ---------- 6. Tiền mặt: bắt buộc khách đưa đủ tiền ----------
        if ($phuongThucTT === PAYMENT_METHOD_CASH && $cashAmount < $finalTotal) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return orderResult('Số tiền khách đưa không đủ. Cần thu tối thiểu ' . formatVND($finalTotal) . '.');
        }

        // ---------- 7. Sinh mã & ghi HOADON ----------
        $maHD = generateCode($pdo, 'HOADON', 'MaHD', 'HD');

        // Chuyển khoản: TienKhachTra lưu bằng tổng tiền (như mẫu HD002).
        $tienGhiNhan = ($phuongThucTT === PAYMENT_METHOD_CASH) ? (int)$cashAmount : $finalTotal;

        $stmt = $pdo->prepare('INSERT INTO HOADON
                               (MaHD, MaKH, MaNV, MaKM, LoaiHoaDon, DiaChiGiaoHang,
                                TongTien, TienKhachTra, TrangThai)
                               VALUES (:ma_hd, :ma_kh, :ma_nv, :ma_km, :loai_hd, NULL,
                                       :tong_tien, :tien_khach_tra, :trang_thai)');
        $stmt->execute([
            ':ma_hd'          => $maHD,
            ':ma_kh'          => ($maKH === '') ? null : $maKH,
            ':ma_nv'          => $maNV,
            ':ma_km'          => $maKM,
            ':loai_hd'        => ORDER_TYPE_POS,
            ':tong_tien'      => $finalTotal,
            ':tien_khach_tra' => $tienGhiNhan,
            ':trang_thai'     => ORDER_STATUS_COMPLETED,
        ]);

        // ---------- 8. Ghi từng dòng CHITIETHOADON ----------
        foreach ($lines as $i => $line) {
            $maCTHD = generateCode($pdo, 'CHITIETHOADON', 'MaCTHD', 'CTHD');

            $stmt = $pdo->prepare('INSERT INTO CHITIETHOADON
                                   (MaCTHD, MaHD, MaBienThe, SoLuong, DonGia, ChietKhau)
                                   VALUES (:ma_cthd, :ma_hd, :ma_bien_the, :so_luong,
                                           :don_gia, :chiet_khau)');
            $stmt->execute([
                ':ma_cthd'     => $maCTHD,
                ':ma_hd'       => $maHD,
                ':ma_bien_the' => $line['ma_bien_the'],
                ':so_luong'    => $line['so_luong'],
                ':don_gia'     => $line['gia_ban'],
                ':chiet_khau'  => $chietKhauList[$i],
            ]);
        }

        // ---------- 9. Ghi THANHTOAN (đã thu tiền ngay tại quầy) ----------
        $maTT = generateCode($pdo, 'THANHTOAN', 'MaTT', 'TT');

        $stmt = $pdo->prepare('INSERT INTO THANHTOAN
                               (MaTT, MaHD, PhuongThucTT, SoTien, NgayThanhToan, TrangThai)
                               VALUES (:ma_tt, :ma_hd, :phuong_thuc, :so_tien,
                                       :ngay_tt, :trang_thai)');
        $stmt->execute([
            ':ma_tt'       => $maTT,
            ':ma_hd'       => $maHD,
            ':phuong_thuc' => $phuongThucTT,
            ':so_tien'     => $finalTotal,
            ':ngay_tt'     => date('Y-m-d H:i:s'),
            ':trang_thai'  => PAYMENT_STATUS_PAID,
        ]);

        // ---------- 10. TRỪ NGAY BIENTHE_SANPHAM.SoLuongTon ----------
        // Dòng đã khóa FOR UPDATE ở bước 3 → không thể bán vượt tồn kho
        // khi 2 quầy cùng bán cùng biến thể.
        foreach ($lines as $line) {
            $stmt = $pdo->prepare('UPDATE BIENTHE_SANPHAM
                                   SET SoLuongTon = SoLuongTon - :so_luong
                                   WHERE MaBienThe = :ma_bien_the
                                     AND SoLuongTon >= :so_luong_kiem');
            $stmt->execute([
                ':so_luong'      => $line['so_luong'],
                ':ma_bien_the'   => $line['ma_bien_the'],
                ':so_luong_kiem' => $line['so_luong'],
            ]);

            if ($stmt->rowCount() !== 1) {
                // Không xảy ra nhờ FOR UPDATE – rollBack để không bán âm kho.
                throw new PDOException('Trừ tồn kho thất bại cho biến thể ' . $line['ma_bien_the']);
            }
        }

        if ($ownTransaction) {
            $pdo->commit();
        }

        return orderResult('', $maHD, $finalTotal, $allocated, count($lines));
    } catch (PDOException $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Lấy đầy đủ dữ liệu 1 hóa đơn để in (US15 – admin/invoice_print.php).
 *
 * @param string $maHD Mã hóa đơn (POS hoặc Online).
 * @return array|null [
 *     'ho_don'     => row HOADON + TenNhanVien (LEFT JOIN NHANVIEN),
 *     'khach_hang' => row KHACHHANG | null (khách vãng lai → null),
 *     'khuyen_mai' => row KHUYENMAI | null (đơn không dùng KM → null),
 *     'thanhtoan'  => row THANHTOAN | null,
 *     'chi_tiet'   => [row CHITIETHOADON + TenSP, MaSKU, TenMau, TenKT,
 *                      ThanhTien, DuongDanAnh...]
 * ] – null nếu mã hóa đơn rỗng hoặc không tồn tại.
 */
function getInvoiceForPrint(PDO $pdo, string $maHD): ?array
{
    $maHD = trim($maHD);
    if ($maHD === '') {
        return null;
    }

    // 1. Hóa đơn + tên nhân viên lập (đơn Online có MaNV = NULL → LEFT JOIN).
    $sql = 'SELECT h.*,
                   nv.HoTen AS TenNhanVien
            FROM HOADON h
            LEFT JOIN NHANVIEN nv ON nv.MaNV = h.MaNV
            WHERE h.MaHD = :ma_hd
            LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':ma_hd' => $maHD]);
    $order = $stmt->fetch();

    if ($order === false) {
        return null;
    }

    // 2. Khách hàng (nếu có).
    $customer = null;
    if (($order['MaKH'] ?? '') !== '') {
        $stmt = $pdo->prepare('SELECT MaKH, HoTen, SoDienThoai, Email, DiaChi
                               FROM KHACHHANG
                               WHERE MaKH = :ma_kh
                               LIMIT 1');
        $stmt->execute([':ma_kh' => $order['MaKH']]);
        $row = $stmt->fetch();
        $customer = ($row === false) ? null : $row;
    }

    // 3. Khuyến mãi (nếu đơn có MaKM).
    $promo = null;
    if (($order['MaKM'] ?? '') !== '') {
        $stmt = $pdo->prepare('SELECT * FROM KHUYENMAI WHERE MaKM = :ma_km LIMIT 1');
        $stmt->execute([':ma_km' => $order['MaKM']]);
        $row = $stmt->fetch();
        $promo = ($row === false) ? null : $row;
    }

    // 4. Giao dịch thanh toán (mỗi đơn có tối đa 1 dòng).
    $stmt = $pdo->prepare('SELECT * FROM THANHTOAN WHERE MaHD = :ma_hd LIMIT 1');
    $stmt->execute([':ma_hd' => $maHD]);
    $payment = $stmt->fetch();
    $payment = ($payment === false) ? null : $payment;

    // 5. Chi tiết từng dòng (kèm tên giày, màu, size, SKU và ảnh).
    $sql = 'SELECT ct.MaCTHD,
                   ct.MaBienThe,
                   ct.SoLuong,
                   ct.DonGia,
                   ct.ChietKhau,
                   (ct.SoLuong * ct.DonGia) AS ThanhTien,
                   bt.MaSP,
                   bt.MaSKU,
                   ms.TenMau,
                   kt.TenKT,
                   sp.TenSP,
                   ha.DuongDanAnh
            FROM CHITIETHOADON ct
            JOIN BIENTHE_SANPHAM bt ON bt.MaBienThe = ct.MaBienThe
            JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
            JOIN MAUSAC ms ON ms.MaMau = bt.MaMau
            JOIN KICHTHUOC kt ON kt.MaKT = bt.MaKT
            LEFT JOIN HINHANH_SANPHAM ha ON ha.MaHinhAnh = (
                SELECT ha2.MaHinhAnh
                FROM HINHANH_SANPHAM ha2
                WHERE ha2.MaSP = sp.MaSP
                ORDER BY (ha2.MaMau = bt.MaMau) DESC, ha2.LaAnhDaiDien DESC, ha2.MaHinhAnh ASC
                LIMIT 1
            )
            WHERE ct.MaHD = :ma_hd
            ORDER BY sp.MaSP, bt.MaMau, bt.MaKT';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':ma_hd' => $maHD]);

    return [
        'ho_don'     => $order,
        'khach_hang' => $customer,
        'khuyen_mai' => $promo,
        'thanhtoan'  => $payment,
        'chi_tiet'   => $stmt->fetchAll(),
    ];
}

/* ============================================================
 * US16 + US17 – QUẢN LÝ & CẬP NHẬT TRẠNG THÁI ĐƠN ONLINE
 * ============================================================ */

/**
 * Kết quả chuẩn của hàm cập nhật trạng thái đơn (US16 + US17).
 * Cùng shape với cancelResult() để trang admin xử lý thống nhất.
 */
function statusResult(string $error, string $maHD = '', string $trangThai = ''): array
{
    return [
        'error'      => $error,
        'ma_hd'      => $maHD,
        'trang_thai' => $trangThai,
    ];
}

/**
 * Danh sách hóa đơn cho khu vực quản trị (US16 + US17 – admin/orders.php).
 *
 * Kèm tên khách hàng, SĐT, tên nhân viên lập/duyệt (MaNV), giao dịch
 * THANHTOAN, mã khuyến mãi và tổng số sản phẩm / số dòng chi tiết.
 *
 * @param array $filters Bộ lọc tùy chọn (bỏ trống = lấy toàn bộ):
 *   - 'loai_hoa_don' => 'Trực tuyến' | 'Tại quầy' | '' (mặc định '' = tất cả)
 *   - 'trang_thai'   => ORDER_STATUS_* | '' (mặc định '' = tất cả)
 *   - 'kw'           => từ khóa khớp MaHOADON hoặc SoDienThoai khách hàng
 * @return array Each row: MaHD, MaKH, MaNV, MaKM, NgayLap, LoaiHoaDon,
 *               DiaChiGiaoHang, TongTien, TienKhachTra, TrangThai,
 *               TenKhach, SoDienThoaiKhach, TenNhanVien, PhuongThucTT,
 *               TrangThaiThanhToan, SoTien, MaCode,
 *               SoLuongSanPham, SoDongSanPham.
 */
function getAdminOrders(PDO $pdo, array $filters = []): array
{
    $loaiHoaDon = trim((string)($filters['loai_hoa_don'] ?? ''));
    $trangThai  = trim((string)($filters['trang_thai'] ?? ''));
    $kw         = trim((string)($filters['kw'] ?? ''));

    // Từ khóa quá dài chắc chắn không khớp mã đơn (VARCHAR 20) hay SĐT (VARCHAR 15).
    if (mb_strlen($kw) > 100) {
        return [];
    }

    $sql = 'SELECT h.MaHD,
                   h.MaKH,
                   h.MaNV,
                   h.MaKM,
                   h.NgayLap,
                   h.LoaiHoaDon,
                   h.DiaChiGiaoHang,
                   h.TongTien,
                   h.TienKhachTra,
                   h.TrangThai,
                   kh.HoTen AS TenKhach,
                   kh.SoDienThoai AS SoDienThoaiKhach,
                   nv.HoTen AS TenNhanVien,
                   tt.PhuongThucTT,
                   tt.TrangThai AS TrangThaiThanhToan,
                   tt.SoTien,
                   km.MaCode,
                   COALESCE(ct.SoLuongSanPham, 0) AS SoLuongSanPham,
                   COALESCE(ct.SoDongSanPham, 0) AS SoDongSanPham
            FROM HOADON h
            LEFT JOIN KHACHHANG kh ON kh.MaKH = h.MaKH
            LEFT JOIN NHANVIEN nv ON nv.MaNV = h.MaNV
            LEFT JOIN THANHTOAN tt ON tt.MaHD = h.MaHD
            LEFT JOIN KHUYENMAI km ON km.MaKM = h.MaKM
            LEFT JOIN (
                SELECT MaHD,
                       SUM(SoLuong) AS SoLuongSanPham,
                       COUNT(*) AS SoDongSanPham
                FROM CHITIETHOADON
                GROUP BY MaHD
            ) ct ON ct.MaHD = h.MaHD
            WHERE 1 = 1';

    $params = [];

    if ($loaiHoaDon !== '') {
        $sql .= ' AND h.LoaiHoaDon = :loai_hoa_don';
        $params[':loai_hoa_don'] = $loaiHoaDon;
    }
    if ($trangThai !== '') {
        $sql .= ' AND h.TrangThai = :trang_thai';
        $params[':trang_thai'] = $trangThai;
    }
    if ($kw !== '') {
        // PDO_ATTR_EMULATE_PREPARES = false → không dùng lại cùng 1 tên tham số.
        $sql .= ' AND (h.MaHD LIKE :kw1 OR kh.SoDienThoai LIKE :kw2)';
        $params[':kw1'] = '%' . $kw . '%';
        $params[':kw2'] = '%' . $kw . '%';
    }

    $sql .= ' ORDER BY h.NgayLap DESC, h.MaHD DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * Đếm số đơn theo từng trạng thái với cùng bộ lọc loại hóa đơn + từ khóa
 * như getAdminOrders (Chặng 3) – dùng cho badge trên thanh tab
 * admin/orders.php.
 *
 * @param array $filters Nhận 'loai_hoa_don' và 'kw' (KHÔNG lọc trang_thai –
 *                       đếm để hiện số trên MỌI tab).
 * @return array<string, int> ['Chờ xác nhận' => 1, ...] – chỉ key đang có đơn.
 */
function countAdminOrdersByStatus(PDO $pdo, array $filters = []): array
{
    $loaiHoaDon = trim((string)($filters['loai_hoa_don'] ?? ''));
    $kw         = trim((string)($filters['kw'] ?? ''));

    if (mb_strlen($kw) > 100) {
        return [];
    }

    $sql = 'SELECT h.TrangThai, COUNT(*) AS SoLuong
            FROM HOADON h
            LEFT JOIN KHACHHANG kh ON kh.MaKH = h.MaKH
            WHERE 1 = 1';

    $params = [];

    if ($loaiHoaDon !== '') {
        $sql .= ' AND h.LoaiHoaDon = :loai_hoa_don';
        $params[':loai_hoa_don'] = $loaiHoaDon;
    }
    if ($kw !== '') {
        $sql .= ' AND (h.MaHD LIKE :kw1 OR kh.SoDienThoai LIKE :kw2)';
        $params[':kw1'] = '%' . $kw . '%';
        $params[':kw2'] = '%' . $kw . '%';
    }

    $sql .= ' GROUP BY h.TrangThai';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $counts = [];
    foreach ($stmt->fetchAll() as $row) {
        $counts[(string)$row['TrangThai']] = (int)$row['SoLuong'];
    }

    return $counts;
}

/**
 * Cập nhật trạng thái đơn hàng Online cho nhân viên (US16 + US17).
 *
 * Toàn bộ trong 1 Transaction (SELECT ... FOR UPDATE dòng HOADON):
 *  1. Validate mã đơn, mã nhân viên, trạng thái đích.
 *  2. Chặn đơn đã 'Hoàn thành' hoặc 'Đã hủy' (trạng thái kết thúc).
 *  3. Chỉ nhận các chuyển trạng thái hợp lệ:
 *       'Chờ xác nhận' → 'Đã xác nhận' | 'Đã hủy'
 *       'Đã xác nhận'  → 'Đang giao'   | 'Đã hủy'
 *       'Đang giao'    → 'Hoàn thành'  | 'Đã hủy'
 *  4. US16 ('Chờ xác nhận' → 'Đã xác nhận'):
 *       Khóa FOR UPDATE từng biến thể trong CHITIETHOADON (theo thứ tự
 *       MaBienThe – tránh deadlock); biến thể nào SoLuongTon < SoLuong →
 *       rollBack và báo rõ Mã SKU thiếu; đủ → TRỪ SoLuongTon, ghi
 *       HOADON.TrangThai + HOADON.MaNV (nhân viên duyệt).
 *  5. US17:
 *       'Đã xác nhận' → 'Đang giao' : chỉ đổi TrangThai (kho đã trừ ở US16).
 *       'Đang giao'   → 'Hoàn thành': đổi TrangThai + THANHTOAN.TrangThai
 *                       = 'Đã thanh toán', THANHTOAN.NgayThanhToan = NOW().
 *       → 'Đã hủy':
 *         + Từ 'Chờ xác nhận'  : chỉ đổi TrangThai, KHÔNG đổi tồn kho
 *           (đơn chưa từng trừ kho).
 *         + Từ 'Đã xác nhận' / 'Đang giao': đổi TrangThai + CỘNG HOÀN
 *           SoLuongTon cho từng biến thể.
 *
 * @return array ['error' => '' | '...', 'ma_hd' => ..., 'trang_thai' => ...]
 *               (xem statusResult()).
 */
function updateOnlineOrderStatus(PDO $pdo, string $maHD, string $newStatus, string $maNV): array
{
    $maHD      = trim($maHD);
    $newStatus = trim($newStatus);
    $maNV      = trim($maNV);

    if ($maHD === '') {
        return statusResult('Mã đơn hàng không hợp lệ.');
    }
    if ($maNV === '') {
        return statusResult('Mã nhân viên thực hiện không hợp lệ.');
    }

    $allowedStatuses = [
        ORDER_STATUS_PENDING,
        ORDER_STATUS_CONFIRMED,
        ORDER_STATUS_SHIPPING,
        ORDER_STATUS_COMPLETED,
        ORDER_STATUS_CANCELLED,
    ];
    if (!in_array($newStatus, $allowedStatuses, true)) {
        return statusResult('Trạng thái đơn hàng không hợp lệ.');
    }

    // Nhân viên phải tồn tại (FK HOADON.NHANVIEN) – kiểm trước khi vào Transaction.
    $stmt = $pdo->prepare('SELECT 1 FROM NHANVIEN WHERE MaNV = :ma_nv LIMIT 1');
    $stmt->execute([':ma_nv' => $maNV]);
    if ($stmt->fetchColumn() === false) {
        return statusResult('Nhân viên không tồn tại.');
    }

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        // Khóa dòng hóa đơn trong suốt giao dịch (2 thao tác song song không đua nhau).
        $stmt = $pdo->prepare('SELECT TrangThai
                               FROM HOADON
                               WHERE MaHD = :ma_hd
                               FOR UPDATE');
        $stmt->execute([':ma_hd' => $maHD]);
        $current = $stmt->fetchColumn();

        if ($current === false) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return statusResult('Đơn hàng không tồn tại.');
        }

        // Trạng thái kết thúc – không cho đổi nữa.
        if ($current === ORDER_STATUS_COMPLETED) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return statusResult('Đơn hàng đã hoàn thành. Không thể thay đổi trạng thái.');
        }
        if ($current === ORDER_STATUS_CANCELLED) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return statusResult('Đơn hàng đã bị hủy. Không thể thay đổi trạng thái.');
        }
        if ($newStatus === $current) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return statusResult('Đơn hàng đang ở trạng thái "' . $current . '". Không thể chuyển sang chính trạng thái đó.');
        }

        // Chỉ nhận các chuyển trạng thái hợp lệ theo quy trình US16 + US17.
        $allowedTransitions = [
            ORDER_STATUS_PENDING   => [ORDER_STATUS_CONFIRMED, ORDER_STATUS_CANCELLED],
            ORDER_STATUS_CONFIRMED => [ORDER_STATUS_SHIPPING, ORDER_STATUS_CANCELLED],
            ORDER_STATUS_SHIPPING  => [ORDER_STATUS_COMPLETED, ORDER_STATUS_CANCELLED],
        ];
        if (!isset($allowedTransitions[$current])
            || !in_array($newStatus, $allowedTransitions[$current], true)
        ) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return statusResult('Không thể chuyển đơn hàng từ trạng thái "' . $current . '" sang "' . $newStatus . '".');
        }

        /* ---------- US16: 'Chờ xác nhận' → 'Đã xác nhận' (trừ kho) ---------- */
        if ($current === ORDER_STATUS_PENDING && $newStatus === ORDER_STATUS_CONFIRMED) {
            // Đọc chi tiết đơn (thứ tự MaBienThe cố định – tránh deadlock khi 2 qu duyệt cùng lúc).
            $stmt = $pdo->prepare('SELECT ct.MaBienThe, ct.SoLuong
                                   FROM CHITIETHOADON ct
                                   WHERE ct.MaHD = :ma_hd
                                   ORDER BY ct.MaBienThe');
            $stmt->execute([':ma_hd' => $maHD]);
            $lines = $stmt->fetchAll();

            if ($lines === []) {
                if ($ownTransaction) {
                    $pdo->rollBack();
                }
                return statusResult('Đơn hàng không có sản phẩm nào để xử lý.');
            }

            // Khóa & kiểm tồn kho từng biến thể TRƯỚC khi trừ.
            foreach ($lines as $line) {
                $stmt = $pdo->prepare('SELECT bt.MaSKU, bt.SoLuongTon
                                       FROM BIENTHE_SANPHAM bt
                                       WHERE bt.MaBienThe = :ma_bien_the
                                       FOR UPDATE');
                $stmt->execute([':ma_bien_the' => $line['MaBienThe']]);
                $variant = $stmt->fetch();

                if ($variant === false) {
                    if ($ownTransaction) {
                        $pdo->rollBack();
                    }
                    return statusResult('Một sản phẩm trong đơn không còn tồn tại. Vui lòng kiểm tra lại.');
                }

                $ton = (int)$variant['SoLuongTon'];
                $can = (int)$line['SoLuong'];
                if ($ton < $can) {
                    if ($ownTransaction) {
                        $pdo->rollBack();
                    }
                    return statusResult(
                        'Mã SKU "' . $variant['MaSKU'] . '" chỉ còn ' . $ton
                        . ' đôi, không đủ ' . $can . ' đôi để xác nhận đơn.'
                    );
                }
            }

            // Đủ kho toàn bộ → trừ từng biến thể (dòng đã khóa FOR UPDATE ở trên).
            foreach ($lines as $line) {
                $stmt = $pdo->prepare('UPDATE BIENTHE_SANPHAM
                                       SET SoLuongTon = SoLuongTon - :tru
                                       WHERE MaBienThe = :ma_bien_the
                                         AND SoLuongTon >= :tra_lai');
                $stmt->execute([
                    ':tru'         => (int)$line['SoLuong'],
                    ':ma_bien_the' => $line['MaBienThe'],
                    ':tra_lai'     => (int)$line['SoLuong'],
                ]);
                if ($stmt->rowCount() !== 1) {
                    throw new PDOException('Trừ tồn kho thất bại cho biến thể ' . $line['MaBienThe'] . '.');
                }
            }

            $stmt = $pdo->prepare('UPDATE HOADON
                                   SET TrangThai = :trang_thai,
                                       MaNV = :ma_nv
                                   WHERE MaHD = :ma_hd
                                     AND TrangThai = :trang_thai_cu');
            $stmt->execute([
                ':trang_thai'    => ORDER_STATUS_CONFIRMED,
                ':ma_nv'         => $maNV,
                ':ma_hd'         => $maHD,
                ':trang_thai_cu' => ORDER_STATUS_PENDING,
            ]);
            if ($stmt->rowCount() !== 1) {
                throw new PDOException('Cập nhật trạng thái đơn hàng thất bại (US16).');
            }

            if ($ownTransaction) {
                $pdo->commit();
            }

            return statusResult('', $maHD, ORDER_STATUS_CONFIRMED);
        }

        /* ---------- US17: 'Đã xác nhận' → 'Đang giao' ---------- */
        if ($current === ORDER_STATUS_CONFIRMED && $newStatus === ORDER_STATUS_SHIPPING) {
            $stmt = $pdo->prepare('UPDATE HOADON
                                   SET TrangThai = :trang_thai
                                   WHERE MaHD = :ma_hd AND TrangThai = :trang_thai_cu');
            $stmt->execute([
                ':trang_thai'    => ORDER_STATUS_SHIPPING,
                ':ma_hd'         => $maHD,
                ':trang_thai_cu' => ORDER_STATUS_CONFIRMED,
            ]);
            if ($stmt->rowCount() !== 1) {
                throw new PDOException('Cập nhật trạng thái đơn hàng thất bại (Đang giao).');
            }

            if ($ownTransaction) {
                $pdo->commit();
            }

            return statusResult('', $maHD, ORDER_STATUS_SHIPPING);
        }

        /* ---------- US17: 'Đang giao' → 'Hoàn thành' (chốt thanh toán) ---------- */
        if ($current === ORDER_STATUS_SHIPPING && $newStatus === ORDER_STATUS_COMPLETED) {
            $stmt = $pdo->prepare('UPDATE HOADON
                                   SET TrangThai = :trang_thai
                                   WHERE MaHD = :ma_hd AND TrangThai = :trang_thai_cu');
            $stmt->execute([
                ':trang_thai'    => ORDER_STATUS_COMPLETED,
                ':ma_hd'         => $maHD,
                ':trang_thai_cu' => ORDER_STATUS_SHIPPING,
            ]);
            if ($stmt->rowCount() !== 1) {
                throw new PDOException('Cập nhật trạng thái đơn hàng thất bại (Hoàn thành).');
            }

            // Chốt giao dịch thanh toán của đơn.
            $stmt = $pdo->prepare('UPDATE THANHTOAN
                                   SET TrangThai = :trang_thai,
                                       NgayThanhToan = NOW()
                                   WHERE MaHD = :ma_hd');
            $stmt->execute([
                ':trang_thai' => PAYMENT_STATUS_PAID,
                ':ma_hd'      => $maHD,
            ]);
            if ($stmt->rowCount() !== 1) {
                if ($ownTransaction) {
                    $pdo->rollBack();
                }
                return statusResult('Không tìm thấy giao dịch thanh toán của đơn hàng. Vui lòng kiểm tra lại.');
            }

            if ($ownTransaction) {
                $pdo->commit();
            }

            return statusResult('', $maHD, ORDER_STATUS_COMPLETED);
        }

        /* ---------- US17: chuyển sang 'Đã hủy' ---------- */
        if ($newStatus === ORDER_STATUS_CANCELLED) {
            // Từ 'Đã xác nhận' / 'Đang giao' → đơn đã từng trừ kho → CỘNG HOÀN.
            if ($current === ORDER_STATUS_CONFIRMED || $current === ORDER_STATUS_SHIPPING) {
                $stmt = $pdo->prepare('SELECT ct.MaBienThe, ct.SoLuong
                                       FROM CHITIETHOADON ct
                                       WHERE ct.MaHD = :ma_hd
                                       ORDER BY ct.MaBienThe');
                $stmt->execute([':ma_hd' => $maHD]);
                $lines = $stmt->fetchAll();

                if ($lines === []) {
                    if ($ownTransaction) {
                        $pdo->rollBack();
                    }
                    return statusResult('Đơn hàng không có sản phẩm nào để xử lý.');
                }

                foreach ($lines as $line) {
                    // Khóa dòng tồn kho (thứ tự MaBienThe – tránh deadlock).
                    $stmt = $pdo->prepare('SELECT 1
                                           FROM BIENTHE_SANPHAM
                                           WHERE MaBienThe = :ma_bien_the
                                           FOR UPDATE');
                    $stmt->execute([':ma_bien_the' => $line['MaBienThe']]);
                    if ($stmt->fetchColumn() === false) {
                        if ($ownTransaction) {
                            $pdo->rollBack();
                        }
                        return statusResult('Một sản phẩm trong đơn không còn tồn tại. Vui lòng kiểm tra lại.');
                    }

                    $stmt = $pdo->prepare('UPDATE BIENTHE_SANPHAM
                                           SET SoLuongTon = SoLuongTon + :cong
                                           WHERE MaBienThe = :ma_bien_the');
                    $stmt->execute([
                        ':cong'        => (int)$line['SoLuong'],
                        ':ma_bien_the' => $line['MaBienThe'],
                    ]);
                    if ($stmt->rowCount() !== 1) {
                        throw new PDOException('Cộng hoàn tồn kho thất bại cho biến thể ' . $line['MaBienThe'] . '.');
                    }
                }
            }
            // Từ 'Chờ xác nhận' → đơn CHƯA từng trừ kho → KHÔNG đổi tồn kho.

            $stmt = $pdo->prepare('UPDATE HOADON
                                   SET TrangThai = :trang_thai
                                   WHERE MaHD = :ma_hd AND TrangThai = :trang_thai_cu');
            $stmt->execute([
                ':trang_thai'    => ORDER_STATUS_CANCELLED,
                ':ma_hd'         => $maHD,
                ':trang_thai_cu' => $current,
            ]);
            if ($stmt->rowCount() !== 1) {
                throw new PDOException('Cập nhật trạng thái đơn hàng thất bại (Đã hủy).');
            }

            if ($ownTransaction) {
                $pdo->commit();
            }

            return statusResult('', $maHD, ORDER_STATUS_CANCELLED);
        }

        // Không rơi vào nhánh nào (mọi trường hợp đã xử lý ở trên).
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return statusResult('Không thể chuyển đơn hàng từ trạng thái "' . $current . '" sang "' . $newStatus . '".');
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/* ============================================================
 * Chặng 4 – Xác nhận tiền chuyển khoản (admin/orders.php)
 * ============================================================ */

/**
 * Xác nhận đã thu tiền cho 1 đơn hàng (Chặng 4 – đối soát chuyển khoản):
 *   THANHTOAN.TrangThai    = 'Đã thanh toán'
 *   THANHTOAN.NgayThanhToan = NOW()
 * cho đơn CHƯA bị hủy (HOADON.TrangThai <> 'Đã hủy') – đặc biệt đơn
 * 'Chuyển khoản' khách đã chuyển tiền nhưng nhân viên chưa đối soát.
 *
 * Quy tắc (AGENTS §4.2 & §11):
 * - CHỈ đổi THANHTOAN: KHÔNG đổi HOADON.TrangThai và
 *   KHÔNG đụng BIENTHE_SANPHAM.SoLuongTon (xác nhận tiền không ảnh hưởng kho).
 * - Toàn bộ trong 1 Transaction: khóa FOR UPDATE dòng HOADON + THANHTOAN
 *   để 2 thao tác song song (xác nhận tiền / hủy đơn) không đua nhau.
 * - Đơn đã 'Đã thanh toán' → báo lỗi, KHÔNG ghi đè NgayThanhToan.
 *
 * @param string $maHD Mã hóa đơn cần xác nhận thu tiền.
 * @return array statusResult(): ['error' => '' nếu thành công | thông báo
 *               lỗi tiếng Việt, 'ma_hd' => mã đơn,
 *               'trang_thai' => PAYMENT_STATUS_PAID ('' nếu lỗi)].
 */
function confirmOnlinePayment(PDO $pdo, string $maHD): array
{
    $maHD = trim($maHD);
    if ($maHD === '') {
        return statusResult('Mã đơn hàng không hợp lệ.');
    }

    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        // Khóa & đọc trạng thái đơn (chặn đua với duyệt/hủy đơn).
        $stmt = $pdo->prepare('SELECT TrangThai
                               FROM HOADON
                               WHERE MaHD = :ma_hd
                               FOR UPDATE');
        $stmt->execute([':ma_hd' => $maHD]);
        $orderStatus = $stmt->fetchColumn();

        if ($orderStatus === false) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return statusResult('Đơn hàng không tồn tại.');
        }
        if ($orderStatus === ORDER_STATUS_CANCELLED) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return statusResult('Đơn hàng đã bị hủy. Không thể xác nhận thu tiền.');
        }

        // Khóa dòng thanh toán của đơn.
        $stmt = $pdo->prepare('SELECT TrangThai
                               FROM THANHTOAN
                               WHERE MaHD = :ma_hd
                               FOR UPDATE');
        $stmt->execute([':ma_hd' => $maHD]);
        $payStatus = $stmt->fetchColumn();

        if ($payStatus === false) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return statusResult('Đơn hàng chưa có giao dịch thanh toán.');
        }
        if ($payStatus === PAYMENT_STATUS_PAID) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return statusResult('Đơn hàng đã được xác nhận thu tiền trước đó.');
        }

        // Cập nhật có điều kiện (WHERE kép) – an toàn khi 2 phiên cùng bấm.
        $stmt = $pdo->prepare('UPDATE THANHTOAN
                               SET TrangThai = :trang_thai,
                                   NgayThanhToan = NOW()
                               WHERE MaHD = :ma_hd
                                 AND TrangThai = :trang_thai_cu');
        $stmt->execute([
            ':trang_thai'    => PAYMENT_STATUS_PAID,
            ':ma_hd'         => $maHD,
            ':trang_thai_cu' => PAYMENT_STATUS_UNPAID,
        ]);

        if ($stmt->rowCount() === 0) {
            if ($ownTransaction) {
                $pdo->rollBack();
            }
            return statusResult('Không thể xác nhận thu tiền cho đơn hàng này.');
        }

        if ($ownTransaction) {
            $pdo->commit();
        }

        return statusResult('', $maHD, PAYMENT_STATUS_PAID);
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

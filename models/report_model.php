<?php
/**
 * models/report_model.php
 * US25 – Dashboard Thống kê & Cảnh báo SKU (Sprint 4).
 *
 * Quy tắc (AGENTS §4.2):
 * - Chỉ chứa hàm PDO, nhận $pdo làm tham số đầu tiên, không chứa mã HTML.
 * - Toàn bộ tham số truyền bằng PDO Prepared Statement.
 * - Chỉ đọc dữ liệu (SELECT) – không có Transaction vì không đổi tồn kho.
 *
 * Công thức doanh thu thực (AGENTS §11):
 *   Doanh thu thực = SUM(HOADON.TongTien)  – đơn 'Hoàn thành', tách 'Tại quầy' vs 'Trực tuyến'
 *                   − SUM(PHIEUDOITRA.SoTienHoan) – phiếu 'Đã hoàn tất'
 *   (cả hai vế lọc theo khoảng ngày: NgayLap / NgayTiepNhan).
 */

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../config/constants.php';

/**
 * Tổng hợp báo cáo theo khoảng ngày (US25).
 *
 * @param string $from Ngày bắt đầu YYYY-MM-DD.
 * @param string $to   Ngày kết thúc YYYY-MM-DD.
 * @return array{
 *   doanh_thu_tai_quay: float, doanh_thu_truc_tuyen: float,
 *   hoan_tra_trong_ky: float,  doanh_thu_thuc: float,
 *   so_don_cho_xac_nhan: int,  tong_tien_nhap: float
 * }
 */
function getRevenueSummary(PDO $pdo, string $from, string $to): array
{
    // 1) Doanh thu theo loại hóa đơn – chỉ đơn 'Hoàn thành'.
    $stmt = $pdo->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN LoaiHoaDon = 'Tại quầy'  THEN TongTien ELSE 0 END), 0) AS TaiQuay,
            COALESCE(SUM(CASE WHEN LoaiHoaDon = 'Trực tuyến' THEN TongTien ELSE 0 END), 0) AS TrucTuyen
         FROM HOADON
         WHERE TrangThai = 'Hoàn thành'
           AND DATE(NgayLap) BETWEEN :from AND :to"
    );
    $stmt->execute([':from' => $from, ':to' => $to]);
    $revenue = $stmt->fetch();

    $taiQuay    = (float)($revenue['TaiQuay'] ?? 0);
    $trucTuyen  = (float)($revenue['TrucTuyen'] ?? 0);

    // 2) Hoàn trả đổi trả trong kỳ – phiếu 'Đã hoàn tất'.
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(SoTienHoan), 0) AS HoanTra
         FROM PHIEUDOITRA
         WHERE TrangThai = 'Đã hoàn tất'
           AND DATE(NgayTiepNhan) BETWEEN :from AND :to"
    );
    $stmt->execute([':from' => $from, ':to' => $to]);
    $hoanTra = (float)$stmt->fetchColumn();

    // 3) Đơn Chờ xác nhận (chờ duyệt – chưa trừ kho) trong kỳ.
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM HOADON
         WHERE TrangThai = 'Chờ xác nhận'
           AND DATE(NgayLap) BETWEEN :from AND :to"
    );
    $stmt->execute([':from' => $from, ':to' => $to]);
    $soDonCho = (int)$stmt->fetchColumn();

    // 4) Tổng tiền nhập kho – phiếu 'Đã nhập kho' trong kỳ.
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(TongTienNhap), 0) FROM PHIEUNHAP
         WHERE TrangThai = 'Đã nhập kho'
           AND DATE(NgayNhap) BETWEEN :from AND :to"
    );
    $stmt->execute([':from' => $from, ':to' => $to]);
    $tongTienNhap = (float)$stmt->fetchColumn();

    return [
        'doanh_thu_tai_quay'   => $taiQuay,
        'doanh_thu_truc_tuyen' => $trucTuyen,
        'hoan_tra_trong_ky'    => $hoanTra,
        'doanh_thu_thuc'       => $taiQuay + $trucTuyen - $hoanTra,
        'so_don_cho_xac_nhan'  => $soDonCho,
        'tong_tien_nhap'       => $tongTienNhap,
    ];
}

/**
 * Top sản phẩm bán chạy theo khoảng ngày (US25) – từ CHITIETHOADON
 * của hóa đơn 'Hoàn thành', xếp theo số lượng bán giảm dần.
 *
 * @param int $limit Số dòng (mặc định 5).
 * @return array Each row: MaSKU, TenSP, TenMau, TenKT, SoLuongBan, DoanhThu.
 */
function getTopSellingProducts(PDO $pdo, string $from, string $to, int $limit = 5): array
{
    if ($limit < 1) {
        $limit = 5;
    }

    $stmt = $pdo->prepare(
        "SELECT bt.MaSKU, sp.TenSP, ms.TenMau, kt.TenKT,
                SUM(ct.SoLuong) AS SoLuongBan,
                SUM(ct.SoLuong * ct.DonGia - ct.ChietKhau) AS DoanhThu
         FROM CHITIETHOADON ct
         JOIN HOADON hd ON hd.MaHD = ct.MaHD
         JOIN BIENTHE_SANPHAM bt ON bt.MaBienThe = ct.MaBienThe
         JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
         JOIN MAUSAC ms ON ms.MaMau = bt.MaMau
         JOIN KICHTHUOC kt ON kt.MaKT = bt.MaKT
         WHERE hd.TrangThai = 'Hoàn thành'
           AND DATE(hd.NgayLap) BETWEEN :from AND :to
         GROUP BY bt.MaSKU, sp.TenSP, ms.TenMau, kt.TenKT
         ORDER BY SoLuongBan DESC, DoanhThu DESC
         LIMIT {$limit}"
    );
    $stmt->execute([':from' => $from, ':to' => $to]);

    return $stmt->fetchAll();
}

/**
 * Danh sách cảnh báo SKU tồn kho thấp (US25):
 * BIENTHE_SANPHAM.SoLuongTon <= LOW_STOCK_THRESHOLD (10 đôi).
 *
 * @return array Each row: MaBienThe, MaSKU, TenSP, TenMau, TenKT, SoLuongTon.
 */
function getLowStockVariants(PDO $pdo): array
{
    $threshold = (int)LOW_STOCK_THRESHOLD;

    $stmt = $pdo->prepare(
        'SELECT bt.MaBienThe, bt.MaSKU, bt.SoLuongTon,
                sp.TenSP, ms.TenMau, kt.TenKT
         FROM BIENTHE_SANPHAM bt
         JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
         JOIN MAUSAC ms ON ms.MaMau = bt.MaMau
         JOIN KICHTHUOC kt ON kt.MaKT = bt.MaKT
         WHERE bt.SoLuongTon <= :threshold
         ORDER BY bt.SoLuongTon ASC, bt.MaSKU ASC'
    );
    $stmt->execute([':threshold' => $threshold]);

    return $stmt->fetchAll();
}

/**
 * Danh sách sản phẩm có ít nhất một biến thể tồn kho thấp (tổng hợp theo sản phẩm).
 *
 * Mỗi sản phẩm chỉ xuất hiện một dòng (đếm DISTINCT theo MaSP ở cấp sản phẩm);
 * Dashboard không hiển thị màu sắc / kích thước cho danh sách cảnh báo này.
 *
 * @return array Each row: MaSP, TenSP, SoBienTheThap, TongBienThe,
 *               TonThapNhat, SoLuongTon.
 */
function getLowStockProducts(PDO $pdo): array
{
    $threshold = (int)LOW_STOCK_THRESHOLD;

    $stmt = $pdo->prepare(
        'SELECT sp.MaSP, sp.TenSP,
                SUM(CASE WHEN bt.SoLuongTon <= :threshold_count THEN 1 ELSE 0 END) AS SoBienTheThap,
                COUNT(*) AS TongBienThe,
                MIN(bt.SoLuongTon) AS TonThapNhat
         FROM SANPHAM sp
         JOIN BIENTHE_SANPHAM bt ON bt.MaSP = sp.MaSP
         GROUP BY sp.MaSP, sp.TenSP
         HAVING MIN(bt.SoLuongTon) <= :threshold_having
         ORDER BY TonThapNhat ASC, sp.TenSP ASC'
    );
    $stmt->execute([
        ':threshold_count'  => $threshold,
        ':threshold_having' => $threshold,
    ]);

    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row['SoBienTheThap'] = (int)$row['SoBienTheThap'];
        $row['TongBienThe']   = (int)$row['TongBienThe'];
        $row['TonThapNhat']   = (int)$row['TonThapNhat'];
        // Tương thích tên cột tồn kho cũ khi đọc dữ liệu tổng hợp theo sản phẩm.
        $row['SoLuongTon']    = $row['TonThapNhat'];
    }
    unset($row);

    return $rows;
}

/* ============================================================
 * CHẶNG 3 – Bổ sung Dashboard (hàm MỚI, không sửa hàm cũ)
 * ============================================================ */

/**
 * Lợi nhuận gộp ước tính theo khoảng ngày (Chặng 3).
 *
 *   Lợi nhuận gộp = Doanh thu thực − Giá vốn hàng bán
 *   Giá vốn hàng bán = Σ (SL bán trong kỳ × giá vốn nhập bình gia quyền
 *                        của biến thể đó – lấy từ CHITIETPHIEUNHAP
 *                        của phiếu "Đã nhập kho").
 *
 * Lưu ý "ước tính": không điều chỉnh hoàn trả đổi trả trong phần giá vốn.
 *
 * @param string $from Ngày bắt đầu YYYY-MM-DD.
 * @param string $to   Ngày kết thúc YYYY-MM-DD.
 * @return array{
 *   doanh_thu_thuc: float, gia_von_hang_ban: float,
 *   loi_nhuan_gop: float, so_duong_ban: int
 * }
 */
function getGrossProfitSummary(PDO $pdo, string $from, string $to): array
{
    // 1) Doanh thu thực – tái sử dụng hàm US25 (không sửa đổi).
    $doanhThuThuc = (float)getRevenueSummary($pdo, $from, $to)['doanh_thu_thuc'];

    // 2) Giá vốn hàng bán trong kỳ.
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(ct.SoLuong * COALESCE(gia.von_binh_quan, 0)), 0) AS GiaVonHangBan,
                COALESCE(SUM(ct.SoLuong), 0) AS SoLuongBan
         FROM CHITIETHOADON ct
         JOIN HOADON hd ON hd.MaHD = ct.MaHD
         JOIN BIENTHE_SANPHAM bt ON bt.MaBienThe = ct.MaBienThe
         LEFT JOIN (
             SELECT ctpn.MaBienThe,
                    SUM(ctpn.SoLuongNhap * ctpn.DonGiaNhap)
                        / NULLIF(SUM(ctpn.SoLuongNhap), 0) AS von_binh_quan
             FROM CHITIETPHIEUNHAP ctpn
             JOIN PHIEUNHAP pn ON pn.MaPN = ctpn.MaPN
             WHERE pn.TrangThai = 'Đã nhập kho'
             GROUP BY ctpn.MaBienThe
         ) gia ON gia.MaBienThe = bt.MaBienThe
         WHERE hd.TrangThai = 'Hoàn thành'
           AND DATE(hd.NgayLap) BETWEEN :from AND :to"
    );
    $stmt->execute([':from' => $from, ':to' => $to]);
    $row = $stmt->fetch() ?: [];

    $giaVon     = (float)($row['GiaVonHangBan'] ?? 0);
    $soLuongBan = (int)($row['SoLuongBan'] ?? 0);

    return [
        'doanh_thu_thuc'   => $doanhThuThuc,
        'gia_von_hang_ban' => $giaVon,
        'loi_nhuan_gop'    => $doanhThuThuc - $giaVon,
        'so_duong_ban'     => $soLuongBan,
    ];
}

/**
 * Biến động Nhập – Xuất – Tồn theo từng biến thể SKU (Chặng 3).
 *
 * - Nhập : SL nhập trong kỳ (PHIEUNHAP "Đã nhập kho").
 * - Xuất : SL bán trong kỳ (HOADON "Hoàn thành").
 * - Tồn  : BIENTHE_SANPHAM.SoLuongTon hiện tại.
 *
 * @param string $from Ngày bắt đầu YYYY-MM-DD.
 * @param string $to   Ngày kết thúc YYYY-MM-DD.
 * @return array Each row: MaSKU, TenSP, TenMau, TenKT,
 *               SoLuongNhap, SoLuongXuat, SoLuongTon.
 */
function getStockMovementBySku(PDO $pdo, string $from, string $to): array
{
    // Dùng 4 tên tham số riêng vì PDO ATTR_EMULATE_PREPARES = false
    // không cho dùng lại cùng một tên placeholder.
    $stmt = $pdo->prepare(
        "SELECT bt.MaSKU,
                sp.TenSP,
                ms.TenMau,
                kt.TenKT,
                bt.SoLuongTon,
                COALESCE(nhap.SoLuongNhap, 0) AS SoLuongNhap,
                COALESCE(xuat.SoLuongXuat, 0) AS SoLuongXuat
         FROM BIENTHE_SANPHAM bt
         JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
         JOIN MAUSAC ms ON ms.MaMau = bt.MaMau
         JOIN KICHTHUOC kt ON kt.MaKT = bt.MaKT
         LEFT JOIN (
             SELECT ctpn.MaBienThe, SUM(ctpn.SoLuongNhap) AS SoLuongNhap
             FROM CHITIETPHIEUNHAP ctpn
             JOIN PHIEUNHAP pn ON pn.MaPN = ctpn.MaPN
             WHERE pn.TrangThai = 'Đã nhập kho'
               AND DATE(pn.NgayNhap) BETWEEN :from_nhap AND :to_nhap
             GROUP BY ctpn.MaBienThe
         ) nhap ON nhap.MaBienThe = bt.MaBienThe
         LEFT JOIN (
             SELECT ct.MaBienThe, SUM(ct.SoLuong) AS SoLuongXuat
             FROM CHITIETHOADON ct
             JOIN HOADON hd ON hd.MaHD = ct.MaHD
             WHERE hd.TrangThai = 'Hoàn thành'
               AND DATE(hd.NgayLap) BETWEEN :from_xuat AND :to_xuat
             GROUP BY ct.MaBienThe
         ) xuat ON xuat.MaBienThe = bt.MaBienThe
         ORDER BY bt.MaSKU"
    );
    $stmt->execute([
        ':from_nhap' => $from,
        ':to_nhap'   => $to,
        ':from_xuat' => $from,
        ':to_xuat'   => $to,
    ]);

    return $stmt->fetchAll();
}

/**
 * Xu hướng doanh thu theo từng ngày (Chặng 3 – hàm MỚI, không sửa hàm cũ).
 *
 * Nhóm theo DATE(NgayLap) từ hóa đơn HOADON.TrangThai = 'Hoàn thành'
 * trong khoảng lọc – dùng để vẽ biểu đồ đường xu hướng kinh doanh.
 *
 * @param string $fromDate Ngày bắt đầu YYYY-MM-DD.
 * @param string $toDate   Ngày kết thúc YYYY-MM-DD.
 * @return array Each row: Ngay (Y-m-d), DoanhThu (float) – chỉ ngày có doanh thu.
 */
function getDailyRevenueTrend(PDO $pdo, string $fromDate, string $toDate): array
{
    $stmt = $pdo->prepare(
        "SELECT DATE(NgayLap) AS Ngay,
                COALESCE(SUM(TongTien), 0) AS DoanhThu
         FROM HOADON
         WHERE TrangThai = 'Hoàn thành'
           AND DATE(NgayLap) BETWEEN :from AND :to
         GROUP BY DATE(NgayLap)
         ORDER BY Ngay"
    );
    $stmt->execute([':from' => $fromDate, ':to' => $toDate]);

    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row['DoanhThu'] = (float)$row['DoanhThu'];
    }
    unset($row);

    return $rows;
}

/**
 * Xu hướng doanh thu theo từng tháng trong một năm (Chặng A – Phần 4).
 *
 * Nhóm theo MONTH(NgayLap) từ hóa đơn HOADON.TrangThai = 'Hoàn thành'
 * và luôn trả đủ 12 tháng T1–T12 (tháng chưa có doanh thu có DoanhThu = 0)
 * để vẽ biểu đồ đường khi báo cáo ở chế độ "Năm".
 *
 * @param int|string $year Năm dương lịch (ví dụ 2026).
 * @return array<int, array{Thang:int, DoanhThu:float}> 12 phần tử, Thang 1..12.
 */
function getMonthlyRevenueTrend(PDO $pdo, int|string $year): array
{
    $year = (int)$year;
    $stmt = $pdo->prepare(
        "SELECT MONTH(NgayLap) AS Thang,
                COALESCE(SUM(TongTien), 0) AS DoanhThu
         FROM HOADON
         WHERE TrangThai = 'Hoàn thành'
           AND YEAR(NgayLap) = :year
         GROUP BY MONTH(NgayLap)
         ORDER BY Thang"
    );
    $stmt->execute([':year' => $year]);

    $byMonth = [];
    foreach ($stmt->fetchAll() as $row) {
        $byMonth[(int)$row['Thang']] = (float)$row['DoanhThu'];
    }

    $trend = [];
    for ($month = 1; $month <= 12; $month++) {
        $trend[] = [
            'Thang'    => $month,
            'DoanhThu' => $byMonth[$month] ?? 0.0,
        ];
    }

    return $trend;
}

/**
 * Cơ cấu doanh thu theo loại hình bán hàng (Chặng A – Phần 4).
 *
 * Chỉ tính hóa đơn 'Hoàn thành' (doanh thu bán hàng trước hoàn trả), phân loại
 * theo TỪNG DÒNG CHI TIẾT để hóa đơn có nhiều loại sản phẩm không bị trộn:
 *   - Sản phẩm có MoTa bắt đầu "[Flash Sale"         → Flash Sale
 *   - Sản phẩm có MoTa bắt đầu "[Thanh Lý" (không dấu) → Thanh lý
 *   - Hoặc đơn dùng mã KM có MaCode FLASHSALE* / FS_*  → Flash Sale
 *   - Hoặc đơn dùng mã KM có MaCode TL_* / THANHLY*   → Thanh lý
 *   - Còn lại                                        → Bán thường
 *
 * Thứ tự ưu tiên: nhãn trên sản phẩm trước, sau đó mới tới mã khuyến mãi của
 * hóa đơn; nhờ CASE duy nhất nên ba nhóm luôn tách biệt và không bị tính trùng.
 *
 * @param string $from Ngày bắt đầu YYYY-MM-DD.
 * @param string $to   Ngày kết thúc YYYY-MM-DD.
 * @return array{ban_thuong:float, flash_sale:float, thanh_ly:float, tong:float}
 */
function getRevenueBySaleType(PDO $pdo, string $from, string $to): array
{
    $stmt = $pdo->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN t.sale_type = 'regular'    THEN t.line_total ELSE 0 END), 0) AS BanThuong,
            COALESCE(SUM(CASE WHEN t.sale_type = 'flash_sale' THEN t.line_total ELSE 0 END), 0) AS FlashSale,
            COALESCE(SUM(CASE WHEN t.sale_type = 'clearance'  THEN t.line_total ELSE 0 END), 0) AS ThanhLy
         FROM (
             SELECT (ct.SoLuong * ct.DonGia - ct.ChietKhau) AS line_total,
                    CASE
                        WHEN sp.MoTa LIKE '[Flash Sale%' THEN 'flash_sale'
                        WHEN sp.MoTa LIKE '[Thanh Lý%'   THEN 'clearance'
                        WHEN LEFT(UPPER(COALESCE(km.MaCode, '')), 9) = 'FLASHSALE'
                          OR LEFT(UPPER(COALESCE(km.MaCode, '')), 3) = 'FS_'
                        THEN 'flash_sale'
                        WHEN LEFT(UPPER(COALESCE(km.MaCode, '')), 3) = 'TL_'
                          OR LEFT(UPPER(COALESCE(km.MaCode, '')), 8) = 'THANHLY'
                        THEN 'clearance'
                        ELSE 'regular'
                    END AS sale_type
             FROM CHITIETHOADON ct
             JOIN HOADON hd ON hd.MaHD = ct.MaHD
             JOIN BIENTHE_SANPHAM bt ON bt.MaBienThe = ct.MaBienThe
             JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
             LEFT JOIN KHUYENMAI km ON km.MaKM = hd.MaKM
             WHERE hd.TrangThai = 'Hoàn thành'
               AND DATE(hd.NgayLap) BETWEEN :from AND :to
         ) t"
    );
    $stmt->execute([':from' => $from, ':to' => $to]);
    $row = $stmt->fetch() ?: [];

    $banThuong = (float)($row['BanThuong'] ?? 0);
    $flashSale = (float)($row['FlashSale'] ?? 0);
    $thanhLy   = (float)($row['ThanhLy'] ?? 0);

    return [
        'ban_thuong' => $banThuong,
        'flash_sale' => $flashSale,
        'thanh_ly'   => $thanhLy,
        'tong'       => $banThuong + $flashSale + $thanhLy,
    ];
}

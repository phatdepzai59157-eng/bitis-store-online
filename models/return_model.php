<?php
/**
 * models/return_model.php
 * Đổi trả tại quầy trong vòng 07 ngày (US18 – Sprint 4).
 *
 * Quy tắc (AGENTS §4.2 & §11):
 * - Chỉ chứa hàm PDO, nhận $pdo làm tham số đầu tiên, không chứa mã HTML.
 * - Toàn bộ giá trị truyền bằng PDO Prepared Statement.
 * - Lập PHIEUDOITRA (TrangThai = 'Đã hoàn tất') + CHITIETDOITRA trong
 *   Transaction; nếu CHITIETDOITRA.DuocNhapLaiKho = 1 thì tự động CỘNG
 *   SoLuongTra vào BIENTHE_SANPHAM.SoLuongTon (khóa FOR UPDATE trước khi cộng).
 * - 3 điều kiện đổi trả (RETURN_DAYS_LIMIT = 7 ngày):
 *     1) HOADON.TrangThai = 'Hoàn thành';
 *     2) số ngày từ HOADON.NgayLap <= 7;
 *     3) không phải hàng giảm giá: HOADON.MaKM IS NULL
 *        và mọi CHITIETHOADON.ChietKhau = 0.
 * - SoLuongConCoTheTra = SoLuong - tổng SoLuongTra của các phiếu
 *   PHIEUDOITRA "Đã hoàn tất" (chưa trả + đã trả = SoLuong).
 * - SoTienHoan = SUM(SoLuongTra * DonGia) (DonGia lấy từ CSDL, không nhận
 *   giá trị từ client).
 *
 * Quy ước trả về:
 *   getReturnOrderInfo()        → ['order' => ..., 'items' => [...]] | null (không tồn tại).
 *   validateReturnEligibility() → '' nếu hợp lệ | thông báo lỗi tiếng Việt.
 *   createReturnReceipt()       → ['error' => '' | '...', 'ma_pdt' => '', 'so_tien_hoan' => 0, 'so_dong' => 0].
 *   getReturnHistory()          → danh sách phiếu đổi trả kèm nhân viên.
 */

require_once __DIR__ . '/../config/constants.php';   // RETURN_DAYS_LIMIT
require_once __DIR__ . '/../includes/helpers.php';   // generateCode()

/** Trạng thái phiếu đổi trả (database.sql: DEFAULT 'Đã hoàn tất'). */
const RETURN_RECEIPT_STATUS_DONE = 'Đã hoàn tất';

/**
 * Lấy thông tin hóa đơn để đổi trả kèm danh sách chi tiết sản phẩm
 * và số lượng CÒN CÓ THỂ TRẢ của từng dòng.
 *
 * SoLuongConCoTheTra = SoLuong - tổng SoLuongTra ở CHITIETDOITRA
 * thuộc các PHIEUDOITRA có TrangThai = 'Đã hoàn tất'.
 *
 * @return array|null ['order' => dòng HOADON + tên khách, 'items' => [...]] | null nếu không tồn tại.
 */
function getReturnOrderInfo(PDO $pdo, string $maHD): ?array
{
    $maHD = trim($maHD);
    if ($maHD === '') {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT hd.MaHD, hd.MaKH, hd.MaNV, hd.MaKM, hd.NgayLap, hd.LoaiHoaDon,
                hd.TongTien, hd.TrangThai,
                kh.HoTen AS TenKH, kh.SoDienThoai
         FROM HOADON hd
         LEFT JOIN KHACHHANG kh ON kh.MaKH = hd.MaKH
         WHERE hd.MaHD = ?
         LIMIT 1'
    );
    $stmt->execute([$maHD]);
    $order = $stmt->fetch();
    if ($order === false) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT cthd.MaCTHD, cthd.MaBienThe, cthd.SoLuong, cthd.DonGia, cthd.ChietKhau,
                sp.TenSP, bt.MaSKU, ms.TenMau, kt.TenKT,
                (cthd.SoLuong - COALESCE((
                    SELECT SUM(ctdt.SoLuongTra)
                    FROM CHITIETDOITRA ctdt
                    JOIN PHIEUDOITRA pdt ON pdt.MaPDT = ctdt.MaPDT
                    WHERE ctdt.MaCTHD = cthd.MaCTHD
                      AND pdt.TrangThai = ?
                ), 0)) AS SoLuongConCoTheTra
         FROM CHITIETHOADON cthd
         JOIN BIENTHE_SANPHAM bt ON bt.MaBienThe = cthd.MaBienThe
         JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
         JOIN MAUSAC ms ON ms.MaMau = bt.MaMau
         JOIN KICHTHUOC kt ON kt.MaKT = bt.MaKT
         WHERE cthd.MaHD = ?
         ORDER BY cthd.MaCTHD'
    );
    $stmt->execute([RETURN_RECEIPT_STATUS_DONE, $maHD]);

    return [
        'order' => $order,
        'items' => $stmt->fetchAll(),
    ];
}

/**
 * Kiểm tra 3 điều kiện đổi trả (US18).
 *
 * @param array $order Dòng HOADON (getReturnOrderInfo()['order']).
 * @param array $items Danh sách CHITIETHOADON kèm SoLuongConCoTheTra.
 * @return string Chuỗi lỗi tiếng Việt đầu tiên gặp phải, hoặc "" nếu hợp lệ.
 */
function validateReturnEligibility(array $order, array $items): string
{
    // Điều kiện 1: chỉ hóa đơn đã hoàn thành.
    if ($order['TrangThai'] !== 'Hoàn thành') {
        return 'Chỉ đổi trả được hóa đơn đã hoàn thành (trạng thái hiện tại: '
            . $order['TrangThai'] . ').';
    }

    // Điều kiện 2: trong vòng RETURN_DAYS_LIMIT (07) ngày kể từ NgayLap.
    $ngayLap   = new DateTime((string)$order['NgayLap']);
    $soNgay    = (int)$ngayLap->diff(new DateTime('now'))->days;
    if ($soNgay > RETURN_DAYS_LIMIT) {
        return 'Hóa đơn đã lập ngày ' . $ngayLap->format('d/m/Y')
            . ' – đã quá ' . RETURN_DAYS_LIMIT . ' ngày đổi trả (chỉ áp dụng trong '
            . RETURN_DAYS_LIMIT . ' ngày kể từ ngày lập).';
    }

    // Điều kiện 3a: không áp khuyến mãi.
    if ($order['MaKM'] !== null && $order['MaKM'] !== '') {
        return 'Hóa đơn có áp dụng khuyến mãi (mã ' . $order['MaKM']
            . '), không được đổi trả.';
    }

    // Điều kiện 3b: không dòng nào bị chiết khấu.
    foreach ($items as $item) {
        if ((float)$item['ChietKhau'] > 0) {
            return 'Hóa đơn có mặt hàng được giảm giá (mã SP ' . $item['MaSKU']
                . '), không được đổi trả.';
        }
    }

    return '';
}

/**
 * Lập phiếu đổi trả tại quầy (US18) – Transaction:
 *   1. Kiểm tra lại 3 điều kiện + validate từng dòng trả.
 *   2. Khóa FOR UPDATE dòng CHITIETHOADON của hóa đơn (chặn 2 phiếu đổi trả
 *      song song trả vượt số lượng).
 *   3. INSERT PHIEUDOITRA ('Đã hoàn tất') + INSERT CHITIETDOITRA.
 *   4. Với dòng DuocNhapLaiKho = 1: khóa FOR UPDATE BIENTHE_SANPHAM rồi
 *      CỘNG SoLuongTra vào SoLuongTon.
 *
 * @param array $lines Mỗi dòng:
 *   ['ma_cthd' => string, 'so_luong_tra' => string|int,
 *    'tinh_trang_sp' => string, 'duoc_nhap_lai_kho' => bool]
 * @return array ['error' => '' | '...', 'ma_pdt' => '', 'so_tien_hoan' => 0, 'so_dong' => 0]
 */
function createReturnReceipt(
    PDO $pdo,
    string $maHD,
    string $maNV,
    string $lyDoChung,
    array $lines
): array {
    $result = ['error' => '', 'ma_pdt' => '', 'so_tien_hoan' => 0, 'so_dong' => 0];

    $maHD      = trim($maHD);
    $maNV      = trim($maNV);
    $lyDoChung = trim($lyDoChung);

    if ($maHD === '') {
        $result['error'] = 'Vui lòng nhập mã hóa đơn cần đổi trả.';
        return $result;
    }
    if ($maNV === '') {
        $result['error'] = 'Thiếu thông tin nhân viên lập phiếu đổi trả.';
        return $result;
    }
    if ($lines === []) {
        $result['error'] = 'Vui lòng chọn ít nhất một sản phẩm để đổi trả.';
        return $result;
    }

    // Nhân viên lập phiếu phải tồn tại (khóa ngoại PHIEUDOITRA.MaNV).
    $stmt = $pdo->prepare('SELECT MaNV FROM NHANVIEN WHERE MaNV = ? LIMIT 1');
    $stmt->execute([$maNV]);
    if ($stmt->fetch() === false) {
        $result['error'] = 'Nhân viên lập phiếu không tồn tại.';
        return $result;
    }

    // Thông tin hóa đơn + 3 điều kiện đổi trả.
    $info = getReturnOrderInfo($pdo, $maHD);
    if ($info === null) {
        $result['error'] = 'Mã hóa đơn không tồn tại.';
        return $result;
    }
    $eligibility = validateReturnEligibility($info['order'], $info['items']);
    if ($eligibility !== '') {
        $result['error'] = $eligibility;
        return $result;
    }

    // Map MaCTHD → dòng chi tiết để validate.
    $itemByCTHD = [];
    foreach ($info['items'] as $item) {
        $itemByCTHD[$item['MaCTHD']] = $item;
    }

    // Validate từng dòng trả (chuẩn hóa về mảng hợp lệ).
    $validLines = [];
    foreach ($lines as $line) {
        $maCTHD = trim((string)($line['ma_cthd'] ?? ''));
        $rawQty = trim((string)($line['so_luong_tra'] ?? ''));

        // Dòng không chọn (số lượng rỗng / 0) → bỏ qua.
        if ($maCTHD === '' || $rawQty === '' || $rawQty === '0') {
            continue;
        }
        if (!isset($itemByCTHD[$maCTHD])) {
            $result['error'] = 'Dòng sản phẩm không thuộc hóa đơn ' . $maHD . '.';
            return $result;
        }
        $soLuongTra = filter_var($rawQty, FILTER_VALIDATE_INT);
        if ($soLuongTra === false || $soLuongTra < 0) {
            $result['error'] = 'Số lượng trả không hợp lệ (phải là số nguyên lớn hơn 0).';
            return $result;
        }

        $item = $itemByCTHD[$maCTHD];
        $tinhTrang = trim((string)($line['tinh_trang_sp'] ?? ''));
        if ($tinhTrang === '') {
            $result['error'] = 'Vui lòng nhập tình trạng sản phẩm cho mã SP '
                . $item['MaSKU'] . '.';
            return $result;
        }
        if ($soLuongTra > (int)$item['SoLuongConCoTheTra']) {
            $result['error'] = 'Mã SP ' . $item['MaSKU'] . ': chỉ có thể trả tối đa '
                . (int)$item['SoLuongConCoTheTra'] . ' (đã bán ' . (int)$item['SoLuong']
                . ', đã trả trước đó ' . ((int)$item['SoLuong'] - (int)$item['SoLuongConCoTheTra']) . ').';
            return $result;
        }

        $validLines[] = [
            'ma_cthd'           => $maCTHD,
            'so_luong_tra'      => $soLuongTra,
            'tinh_trang_sp'     => $tinhTrang,
            'duoc_nhap_lai_kho' => !empty($line['duoc_nhap_lai_kho']),
            'ma_bien_the'       => (string)$item['MaBienThe'],
            'don_gia'           => (float)$item['DonGia'],
            'ma_sku'            => (string)$item['MaSKU'],
        ];
    }

    if ($validLines === []) {
        $result['error'] = 'Vui lòng chọn ít nhất một sản phẩm để đổi trả (số lượng lớn hơn 0).';
        return $result;
    }

    // SoTienHoan = SUM(SoLuongTra * DonGia).
    $soTienHoan = 0;
    foreach ($validLines as $line) {
        $soTienHoan += $line['so_luong_tra'] * $line['don_gia'];
    }

    $pdo->beginTransaction();
    try {
        // 1. Khóa dòng chi tiết hóa đơn (thứ tự MaCTHD cố định – tránh deadlock).
        $stmt = $pdo->prepare(
            'SELECT MaCTHD, SoLuong
             FROM CHITIETHOADON
             WHERE MaHD = ?
             ORDER BY MaCTHD
             FOR UPDATE'
        );
        $stmt->execute([$maHD]);
        $lockedSoLuong = [];
        foreach ($stmt->fetchAll() as $row) {
            $lockedSoLuong[$row['MaCTHD']] = (int)$row['SoLuong'];
        }

        // 2. Đã trả (phiếu 'Đã hoàn tất') – đọc SAU khi đã khóa → tính lại
        //    SoLuongConCoTheTra để chặn trả vượt trong trường hợp 2 phiếu chạy song song.
        $stmt = $pdo->prepare(
            'SELECT ctdt.MaCTHD, COALESCE(SUM(ctdt.SoLuongTra), 0) AS DaTra
             FROM CHITIETDOITRA ctdt
             JOIN PHIEUDOITRA pdt ON pdt.MaPDT = ctdt.MaPDT
             WHERE pdt.TrangThai = ?
             GROUP BY ctdt.MaCTHD'
        );
        $stmt->execute([RETURN_RECEIPT_STATUS_DONE]);
        $daTraByCTHD = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

        foreach ($validLines as $line) {
            $conTra = ($lockedSoLuong[$line['ma_cthd']] ?? 0)
                - (int)($daTraByCTHD[$line['ma_cthd']] ?? 0);
            if ($line['so_luong_tra'] > $conTra) {
                $pdo->rollBack();
                $result['error'] = 'Mã SP ' . $line['ma_sku']
                    . ': số lượng trả vượt số lượng còn có thể trả (' . $conTra . ').';
                return $result;
            }
        }

        // 3. Khóa FOR UPDATE các biến thể được cộng kho (thứ tự MaBienThe cố định).
        $maBienTheList = [];
        foreach ($validLines as $line) {
            if ($line['duoc_nhap_lai_kho']) {
                $maBienTheList[$line['ma_bien_the']] = true;
            }
        }
        $maBienTheList = array_keys($maBienTheList);
        sort($maBienTheList);

        if ($maBienTheList !== []) {
            $ph = implode(',', array_fill(0, count($maBienTheList), '?'));
            $stmt = $pdo->prepare(
                "SELECT MaBienThe FROM BIENTHE_SANPHAM WHERE MaBienThe IN ({$ph}) FOR UPDATE"
            );
            $stmt->execute($maBienTheList);
            $stmt->fetchAll();
        }

        // 4. INSERT PHIEUDOITRA.
        $maPDT = generateCode($pdo, 'PHIEUDOITRA', 'MaPDT', 'PDT');
        $stmt  = $pdo->prepare(
            'INSERT INTO PHIEUDOITRA (MaPDT, MaHD, MaNV, LyDoChung, SoTienHoan, TrangThai)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $maPDT,
            $maHD,
            $maNV,
            $lyDoChung !== '' ? $lyDoChung : null,
            $soTienHoan,
            RETURN_RECEIPT_STATUS_DONE,
        ]);

        // 5. INSERT CHITIETDOITRA + cộng kho (nếu DuocNhapLaiKho = 1).
        $stmtInsert = $pdo->prepare(
            'INSERT INTO CHITIETDOITRA (MaCTDT, MaPDT, MaCTHD, SoLuongTra, TinhTrangSP, DuocNhapLaiKho)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmtStock = $pdo->prepare(
            'UPDATE BIENTHE_SANPHAM
             SET SoLuongTon = SoLuongTon + ?
             WHERE MaBienThe = ?'
        );

        foreach ($validLines as $line) {
            $maCTDT = generateCode($pdo, 'CHITIETDOITRA', 'MaCTDT', 'CTDT');
            $stmtInsert->execute([
                $maCTDT,
                $maPDT,
                $line['ma_cthd'],
                $line['so_luong_tra'],
                $line['tinh_trang_sp'],
                $line['duoc_nhap_lai_kho'] ? 1 : 0,
            ]);

            if ($line['duoc_nhap_lai_kho']) {
                $stmtStock->execute([$line['so_luong_tra'], $line['ma_bien_the']]);
            }
        }

        $pdo->commit();

        $result['ma_pdt']       = $maPDT;
        $result['so_tien_hoan'] = $soTienHoan;
        $result['so_dong']      = count($validLines);

        return $result;
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('US18 createReturnReceipt: ' . $ex->getMessage());
        $result['error'] = 'Lỗi hệ thống khi lập phiếu đổi trả. Vui lòng thử lại.';
        return $result;
    }
}

/**
 * Danh sách phiếu đổi trả kèm tên nhân viên và số lượng đã trả.
 * @return array Danh sách PHIEUDOITRA, mới nhất trước.
 */
function getReturnHistory(PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT pdt.MaPDT, pdt.MaHD, pdt.MaNV, nv.HoTen, pdt.NgayTiepNhan,
                pdt.LyDoChung, pdt.SoTienHoan, pdt.TrangThai,
                (SELECT COUNT(*) FROM CHITIETDOITRA c WHERE c.MaPDT = pdt.MaPDT) AS SoDongSP,
                (SELECT COALESCE(SUM(c.SoLuongTra), 0) FROM CHITIETDOITRA c WHERE c.MaPDT = pdt.MaPDT) AS SoLuongTraTong
         FROM PHIEUDOITRA pdt
         JOIN NHANVIEN nv ON nv.MaNV = pdt.MaNV
         ORDER BY pdt.NgayTiepNhan DESC, pdt.MaPDT DESC'
    );

    return $stmt->fetchAll();
}

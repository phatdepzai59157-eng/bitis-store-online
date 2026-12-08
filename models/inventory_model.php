<?php
/**
 * models/inventory_model.php
 * US19 – Quản lý Nhà cung cấp (CRUD NHACUNGCAP, Sprint 4).
 * US20 – Phiếu nhập kho (PHIEUNHAP + CHITIETPHIEUNHAP, Sprint 4).
 * US21 – Phiếu kiểm kê kho (PHIEUKIEMKE + CHITIETPHIEUKIEMKE, Sprint 4).
 *
 * Quy tắc (AGENTS §4.2 & §11):
 * - Chỉ chứa hàm PDO, nhận $pdo làm tham số đầu tiên, không chứa mã HTML.
 * - Toàn bộ giá trị truyền bằng PDO Prepared Statement.
 * - Mọi nghiệp vụ cộng/cập nhật BIENTHE_SANPHAM.SoLuongTon bắt buộc bọc
 *   Transaction (beginTransaction / commit / rollBack), khóa FOR UPDATE theo
 *   thứ tự MaBienThe cố định để tránh deadlock.
 * - US20: CV01/CV04 lập phiếu "Chờ xác nhận" → CHƯA cộng kho; chỉ khi
 *   CV01 xác nhận mới đổi "Đã nhập kho" và CỘNG SoLuongNhap.
 * - US21: CV01/CV04 lập phiếu "Đang kiểm" (TonHeThong tự nạp từ SoLuongTon,
 *   TonThucTe != TonHeThong bắt buộc có LyDoChenhLech) → CHƯA đổi kho; chỉ
 *   khi CV01 chốt mới đổi "Đã hoàn tất" và SoLuongTon = TonThucTe.
 *
 * Quy ước trả về:
 *   Hàm ghi dữ liệu trả '' nếu thành công hoặc chuỗi lỗi tiếng Việt.
 *   Hàm sinh mã tự động trả mảng ['error' => '' | '...', 'ma_*' => '...' | null].
 */

require_once __DIR__ . '/../includes/helpers.php';

/** Trạng thái nhà cung cấp (NHACUNGCAP.TrangThai). */
const SUPPLIER_STATUS_ACTIVE   = 'Đang hợp tác';
const SUPPLIER_STATUS_INACTIVE = 'Ngưng';
/** Trạng thái phiếu nhập kho (PHIEUNHAP.TrangThai). */
const IMPORT_STATUS_PENDING = 'Chờ xác nhận';
const IMPORT_STATUS_DONE    = 'Đã nhập kho';
/** Trạng thái phiếu kiểm kê (PHIEUKIEMKE.TrangThai). */
const CHECK_STATUS_IN_PROGRESS = 'Đang kiểm';
const CHECK_STATUS_DONE        = 'Đã hoàn tất';

/* ============================================================
 * 1. NHACUNGCAP – Nhà cung cấp (US19)
 * ============================================================ */

/**
 * Danh sách nhà cung cấp.
 * @param bool $activeOnly true = chỉ lấy nhà cung cấp 'Đang hợp tác'
 *                         (dùng cho form nhập kho – loại 'Ngưng' không hiện).
 */
function getSuppliers(PDO $pdo, bool $activeOnly = false): array
{
    if ($activeOnly) {
        $stmt = $pdo->prepare(
            'SELECT * FROM NHACUNGCAP WHERE TrangThai = ? ORDER BY MaNCC'
        );
        $stmt->execute([SUPPLIER_STATUS_ACTIVE]);

        return $stmt->fetchAll();
    }

    return $pdo->query('SELECT * FROM NHACUNGCAP ORDER BY MaNCC')->fetchAll();
}

/**
 * Lấy 1 nhà cung cấp theo mã. @return array|null
 */
function getSupplierById(PDO $pdo, string $maNCC): ?array
{
    $maNCC = trim($maNCC);
    if ($maNCC === '') {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM NHACUNGCAP WHERE MaNCC = ? LIMIT 1');
    $stmt->execute([$maNCC]);
    $row = $stmt->fetch();

    return $row === false ? null : $row;
}

/**
 * Thêm nhà cung cấp mới – mã tự sinh (NCC003...).
 * @return array ['error' => '' | '...', 'ma_ncc' => '...' | null]
 */
function addSupplier(
    PDO $pdo,
    string $tenNCC,
    string $soDienThoai,
    string $email,
    string $diaChi
): array {
    $result = ['error' => '', 'ma_ncc' => null];

    $tenNCC     = trim($tenNCC);
    $soDienThoai = trim($soDienThoai);
    $email      = trim($email);
    $diaChi     = trim($diaChi);

    $error = validateRequired($tenNCC, 'tên nhà cung cấp');
    if ($error === '') {
        $error = validatePhone($soDienThoai);
    }
    if ($error === '') {
        $error = validateEmail($email);
    }
    if ($error !== '') {
        $result['error'] = $error;
        return $result;
    }

    // Chặn trùng tên nhà cung cấp.
    $stmt = $pdo->prepare('SELECT MaNCC FROM NHACUNGCAP WHERE TenNCC = ? LIMIT 1');
    $stmt->execute([$tenNCC]);
    if ($stmt->fetch() !== false) {
        $result['error'] = 'Nhà cung cấp "' . $tenNCC . '" đã tồn tại.';
        return $result;
    }

    $maNCC = generateCode($pdo, 'NHACUNGCAP', 'MaNCC', 'NCC');
    $stmt  = $pdo->prepare(
        'INSERT INTO NHACUNGCAP (MaNCC, TenNCC, SoDienThoai, Email, DiaChi, TrangThai)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$maNCC, $tenNCC, $soDienThoai, $email !== '' ? $email : null, $diaChi !== '' ? $diaChi : null, SUPPLIER_STATUS_ACTIVE]);

    $result['ma_ncc'] = $maNCC;
    return $result;
}

/**
 * Cập nhật nhà cung cấp. Trả '' nếu thành công, ngược lại chuỗi lỗi tiếng Việt.
 */
function updateSupplier(
    PDO $pdo,
    string $maNCC,
    string $tenNCC,
    string $soDienThoai,
    string $email,
    string $diaChi
): string {
    $maNCC = trim($maNCC);
    if (getSupplierById($pdo, $maNCC) === null) {
        return 'Nhà cung cấp không tồn tại.';
    }

    $tenNCC      = trim($tenNCC);
    $soDienThoai = trim($soDienThoai);
    $email       = trim($email);
    $diaChi      = trim($diaChi);

    $error = validateRequired($tenNCC, 'tên nhà cung cấp');
    if ($error === '') {
        $error = validatePhone($soDienThoai);
    }
    if ($error === '') {
        $error = validateEmail($email);
    }
    if ($error !== '') {
        return $error;
    }

    // Chặn trùng tên (bỏ qua chính nó).
    $stmt = $pdo->prepare('SELECT MaNCC FROM NHACUNGCAP WHERE TenNCC = ? AND MaNCC <> ? LIMIT 1');
    $stmt->execute([$tenNCC, $maNCC]);
    if ($stmt->fetch() !== false) {
        return 'Nhà cung cấp "' . $tenNCC . '" đã tồn tại.';
    }

    $stmt = $pdo->prepare(
        'UPDATE NHACUNGCAP
         SET TenNCC = ?, SoDienThoai = ?, Email = ?, DiaChi = ?
         WHERE MaNCC = ?'
    );
    $stmt->execute([$tenNCC, $soDienThoai, $email !== '' ? $email : null, $diaChi !== '' ? $diaChi : null, $maNCC]);

    return '';
}

/**
 * Đổi trạng thái nhà cung cấp: 'Đang hợp tác' | 'Ngưng'.
 * Nhà cung cấp 'Ngưng' sẽ KHÔNG hiện ở form nhập kho (US20).
 */
function setSupplierStatus(PDO $pdo, string $maNCC, string $trangThai): string
{
    $maNCC = trim($maNCC);
    if (getSupplierById($pdo, $maNCC) === null) {
        return 'Nhà cung cấp không tồn tại.';
    }
    if (!in_array($trangThai, [SUPPLIER_STATUS_ACTIVE, SUPPLIER_STATUS_INACTIVE], true)) {
        return 'Trạng thái nhà cung cấp không hợp lệ.';
    }

    $stmt = $pdo->prepare('UPDATE NHACUNGCAP SET TrangThai = ? WHERE MaNCC = ?');
    $stmt->execute([$trangThai, $maNCC]);

    return '';
}

/* ============================================================
 * 2. PHIEUNHAP – Phiếu nhập kho (US20)
 * ============================================================ */

/**
 * Danh sách phiếu nhập kèm tên nhà cung cấp / nhân viên và tổng số dòng.
 */
function getImportReceipts(PDO $pdo): array
{
    return $pdo->query(
        'SELECT pn.MaPN, pn.MaNCC, pn.MaNV, pn.NgayNhap, pn.TongTienNhap,
                pn.GhiChu, pn.TrangThai,
                ncc.TenNCC, nv.HoTen,
                (SELECT COUNT(*) FROM CHITIETPHIEUNHAP c WHERE c.MaPN = pn.MaPN) AS SoDong,
                (SELECT COALESCE(SUM(c.SoLuongNhap), 0) FROM CHITIETPHIEUNHAP c WHERE c.MaPN = pn.MaPN) AS TongSoLuong
         FROM PHIEUNHAP pn
         JOIN NHACUNGCAP ncc ON ncc.MaNCC = pn.MaNCC
         JOIN NHANVIEN nv ON nv.MaNV = pn.MaNV
         ORDER BY pn.NgayNhap DESC, pn.MaPN DESC'
    )->fetchAll();
}

/**
 * Chi tiết 1 phiếu nhập: thông tin đầu phiếu + danh sách dòng hàng.
 * @return array ['receipt' => ..., 'items' => [...]] | null
 */
function getImportReceiptDetail(PDO $pdo, string $maPN): ?array
{
    $maPN = trim($maPN);
    if ($maPN === '') {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT pn.*, ncc.TenNCC, ncc.SoDienThoai AS SDTNCC, nv.HoTen
         FROM PHIEUNHAP pn
         JOIN NHACUNGCAP ncc ON ncc.MaNCC = pn.MaNCC
         JOIN NHANVIEN nv ON nv.MaNV = pn.MaNV
         WHERE pn.MaPN = ?
         LIMIT 1'
    );
    $stmt->execute([$maPN]);
    $receipt = $stmt->fetch();
    if ($receipt === false) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT c.MaCTPN, c.MaBienThe, c.SoLuongNhap, c.DonGiaNhap,
                bt.MaSKU, sp.TenSP, ms.TenMau, kt.TenKT, bt.SoLuongTon
         FROM CHITIETPHIEUNHAP c
         JOIN BIENTHE_SANPHAM bt ON bt.MaBienThe = c.MaBienThe
         JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
         JOIN MAUSAC ms ON ms.MaMau = bt.MaMau
         JOIN KICHTHUOC kt ON kt.MaKT = bt.MaKT
         WHERE c.MaPN = ?
         ORDER BY c.MaCTPN'
    );
    $stmt->execute([$maPN]);

    return ['receipt' => $receipt, 'items' => $stmt->fetchAll()];
}

/**
 * Danh sách biến thể SKU để chọn trong form lập phiếu nhập / kiểm kê.
 */
function getVariantsForImport(PDO $pdo): array
{
    return $pdo->query(
        'SELECT bt.MaBienThe, bt.MaSKU, bt.SoLuongTon,
                sp.TenSP, ms.TenMau, kt.TenKT
         FROM BIENTHE_SANPHAM bt
         JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
         JOIN MAUSAC ms ON ms.MaMau = bt.MaMau
         JOIN KICHTHUOC kt ON kt.MaKT = bt.MaKT
         ORDER BY sp.TenSP, ms.TenMau, kt.TenKT'
    )->fetchAll();
}

/**
 * Lập phiếu nhập kho (US20) – trạng thái 'Chờ xác nhận', CHƯA cộng kho.
 * Transaction: INSERT PHIEUNHAP + INSERT CHITIETPHIEUNHAP.
 *
 * @param array $lines Mỗi dòng:
 *   ['ma_bien_the' => string, 'so_luong' => int|string, 'don_gia' => int|float|string]
 * @return array ['error' => '' | '...', 'ma_pn' => '...' | null]
 */
function createImportReceipt(
    PDO $pdo,
    string $maNCC,
    string $maNV,
    string $ghiChu,
    array $lines
): array {
    $result = ['error' => '', 'ma_pn' => null];

    $maNCC  = trim($maNCC);
    $maNV   = trim($maNV);
    $ghiChu = trim($ghiChu);

    if ($maNV === '') {
        $result['error'] = 'Thiếu thông tin nhân viên lập phiếu.';
        return $result;
    }

    // Nhà cung cấp phải tồn tại và đang 'Đang hợp tác' ('Ngưng' không được nhập).
    $ncc = getSupplierById($pdo, $maNCC);
    if ($ncc === null) {
        $result['error'] = 'Vui lòng chọn nhà cung cấp.';
        return $result;
    }
    if ($ncc['TrangThai'] !== SUPPLIER_STATUS_ACTIVE) {
        $result['error'] = 'Nhà cung cấp "' . $ncc['TenNCC']
            . '" đang ở trạng thái Ngưng hợp tác, không thể nhập kho.';
        return $result;
    }

    // Validate từng dòng hàng.
    if ($lines === []) {
        $result['error'] = 'Vui lòng thêm ít nhất một sản phẩm vào phiếu nhập.';
        return $result;
    }

    $validLines = [];
    foreach ($lines as $line) {
        $maBienThe = trim((string)($line['ma_bien_the'] ?? ''));
        if ($maBienThe === '') {
            continue;   // Bỏ dòng trống (người dùng bấm thêm dòng nhưng chưa chọn SP).
        }

        $soLuong = filter_var($line['so_luong'] ?? null, FILTER_VALIDATE_INT);
        if ($soLuong === false || $soLuong <= 0) {
            $result['error'] = 'Số lượng nhập phải là số nguyên lớn hơn 0.';
            return $result;
        }
        $donGia = filter_var($line['don_gia'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($donGia === false || $donGia < 0) {
            $result['error'] = 'Đơn giá nhập phải là số lớn hơn hoặc bằng 0.';
            return $result;
        }

        // Biến thể phải tồn tại.
        $stmt = $pdo->prepare('SELECT MaBienThe FROM BIENTHE_SANPHAM WHERE MaBienThe = ? LIMIT 1');
        $stmt->execute([$maBienThe]);
        if ($stmt->fetch() === false) {
            $result['error'] = 'Biến thể sản phẩm "' . $maBienThe . '" không tồn tại.';
            return $result;
        }

        $validLines[] = [
            'ma_bien_the' => $maBienThe,
            'so_luong'    => $soLuong,
            'don_gia'     => (float)$donGia,
        ];
    }

    if ($validLines === []) {
        $result['error'] = 'Vui lòng chọn sản phẩm cho từng dòng nhập.';
        return $result;
    }

    // TongTienNhap = SUM(SoLuongNhap * DonGiaNhap).
    $tongTien = 0;
    foreach ($validLines as $line) {
        $tongTien += $line['so_luong'] * $line['don_gia'];
    }

    $pdo->beginTransaction();
    try {
        $maPN = generateCode($pdo, 'PHIEUNHAP', 'MaPN', 'PN');
        $stmt = $pdo->prepare(
            'INSERT INTO PHIEUNHAP (MaPN, MaNCC, MaNV, TongTienNhap, GhiChu, TrangThai)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $maPN,
            $maNCC,
            $maNV,
            $tongTien,
            $ghiChu !== '' ? $ghiChu : null,
            IMPORT_STATUS_PENDING,   // Chờ xác nhận – CHƯA cộng kho.
        ]);

        $stmtInsert = $pdo->prepare(
            'INSERT INTO CHITIETPHIEUNHAP (MaCTPN, MaPN, MaBienThe, SoLuongNhap, DonGiaNhap)
             VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($validLines as $line) {
            $maCTPN = generateCode($pdo, 'CHITIETPHIEUNHAP', 'MaCTPN', 'CTPN');
            $stmtInsert->execute([$maCTPN, $maPN, $line['ma_bien_the'], $line['so_luong'], $line['don_gia']]);
        }

        $pdo->commit();
        $result['ma_pn'] = $maPN;
        return $result;
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('US20 createImportReceipt: ' . $ex->getMessage());
        $result['error'] = 'Lỗi hệ thống khi lập phiếu nhập. Vui lòng thử lại.';
        return $result;
    }
}

/**
 * Xác nhận nhập kho (US20) – CHỈ CV01 (trang admin kiểm vai trò trước khi gọi).
 * 'Chờ xác nhận' → 'Đã nhập kho' + CỘNG SoLuongNhap vào SoLuongTon.
 * Transaction + FOR UPDATE khóa dòng phiếu và từng biến thể (thứ tự MaBienThe).
 *
 * @return array ['error' => '' | '...', 'ma_pn' => '']
 */
function confirmImportReceipt(PDO $pdo, string $maPN): array
{
    $result = ['error' => '', 'ma_pn' => ''];
    $maPN   = trim($maPN);

    if ($maPN === '') {
        $result['error'] = 'Mã phiếu nhập không hợp lệ.';
        return $result;
    }

    $pdo->beginTransaction();
    try {
        // Khóa dòng phiếu nhập.
        $stmt = $pdo->prepare(
            'SELECT MaPN, TrangThai FROM PHIEUNHAP WHERE MaPN = ? FOR UPDATE'
        );
        $stmt->execute([$maPN]);
        $receipt = $stmt->fetch();
        if ($receipt === false) {
            $pdo->rollBack();
            $result['error'] = 'Phiếu nhập không tồn tại.';
            return $result;
        }
        if ($receipt['TrangThai'] === IMPORT_STATUS_DONE) {
            $pdo->rollBack();
            $result['error'] = 'Phiếu nhập ' . $maPN . ' đã được xác nhận trước đó.';
            return $result;
        }
        if ($receipt['TrangThai'] !== IMPORT_STATUS_PENDING) {
            $pdo->rollBack();
            $result['error'] = 'Chỉ xác nhận được phiếu ở trạng thái "'
                . IMPORT_STATUS_PENDING . '".';
            return $result;
        }

        // Đọc dòng hàng và khóa FOR UPDATE từng biến thể (thứ tự MaBienThe).
        $stmt = $pdo->prepare(
            'SELECT MaBienThe, SoLuongNhap FROM CHITIETPHIEUNHAP WHERE MaPN = ? ORDER BY MaBienThe'
        );
        $stmt->execute([$maPN]);
        $detail = $stmt->fetchAll();
        if ($detail === []) {
            $pdo->rollBack();
            $result['error'] = 'Phiếu nhập không có dòng hàng nào.';
            return $result;
        }

        $maBienTheList = array_values(array_unique(array_column($detail, 'MaBienThe')));
        sort($maBienTheList);
        $ph = implode(',', array_fill(0, count($maBienTheList), '?'));
        $stmt = $pdo->prepare(
            "SELECT MaBienThe FROM BIENTHE_SANPHAM WHERE MaBienThe IN ({$ph}) FOR UPDATE"
        );
        $stmt->execute($maBienTheList);
        $stmt->fetchAll();

        // Cập nhật trạng thái phiếu.
        $stmt = $pdo->prepare('UPDATE PHIEUNHAP SET TrangThai = ? WHERE MaPN = ?');
        $stmt->execute([IMPORT_STATUS_DONE, $maPN]);

        // CỘNG kho theo từng dòng.
        $stmt = $pdo->prepare(
            'UPDATE BIENTHE_SANPHAM
             SET SoLuongTon = SoLuongTon + ?
             WHERE MaBienThe = ?'
        );
        foreach ($detail as $row) {
            $stmt->execute([(int)$row['SoLuongNhap'], $row['MaBienThe']]);
        }

        $pdo->commit();
        $result['ma_pn'] = $maPN;
        return $result;
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('US20 confirmImportReceipt: ' . $ex->getMessage());
        $result['error'] = 'Lỗi hệ thống khi xác nhận nhập kho. Vui lòng thử lại.';
        return $result;
    }
}

/* ============================================================
 * 3. PHIEUKIEMKE – Phiếu kiểm kê kho (US21)
 * ============================================================ */

/**
 * Danh sách phiếu kiểm kê kèm tên nhân viên và số dòng.
 */
function getStockChecks(PDO $pdo): array
{
    return $pdo->query(
        'SELECT pkk.MaPKK, pkk.MaNV, pkk.NgayKiemKe, pkk.GhiChu, pkk.TrangThai,
                nv.HoTen,
                (SELECT COUNT(*) FROM CHITIETPHIEUKIEMKE c WHERE c.MaPKK = pkk.MaPKK) AS SoDong,
                (SELECT COALESCE(SUM(ABS(c.TonThucTe - c.TonHeThong)), 0)
                 FROM CHITIETPHIEUKIEMKE c WHERE c.MaPKK = pkk.MaPKK) AS TongChenhLech
         FROM PHIEUKIEMKE pkk
         JOIN NHANVIEN nv ON nv.MaNV = pkk.MaNV
         ORDER BY pkk.NgayKiemKe DESC, pkk.MaPKK DESC'
    )->fetchAll();
}

/**
 * Chi tiết 1 phiếu kiểm kê: đầu phiếu + từng dòng (TonHeThong / TonThucTe / LyDo).
 * @return array ['receipt' => ..., 'items' => [...]] | null
 */
function getStockCheckDetail(PDO $pdo, string $maPKK): ?array
{
    $maPKK = trim($maPKK);
    if ($maPKK === '') {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT pkk.*, nv.HoTen
         FROM PHIEUKIEMKE pkk
         JOIN NHANVIEN nv ON nv.MaNV = pkk.MaNV
         WHERE pkk.MaPKK = ?
         LIMIT 1'
    );
    $stmt->execute([$maPKK]);
    $receipt = $stmt->fetch();
    if ($receipt === false) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT c.MaCTKK, c.MaBienThe, c.TonHeThong, c.TonThucTe, c.LyDoChenhLech,
                bt.MaSKU, sp.TenSP, ms.TenMau, kt.TenKT
         FROM CHITIETPHIEUKIEMKE c
         JOIN BIENTHE_SANPHAM bt ON bt.MaBienThe = c.MaBienThe
         JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
         JOIN MAUSAC ms ON ms.MaMau = bt.MaMau
         JOIN KICHTHUOC kt ON kt.MaKT = bt.MaKT
         WHERE c.MaPKK = ?
         ORDER BY c.MaCTKK'
    );
    $stmt->execute([$maPKK]);

    return ['receipt' => $receipt, 'items' => $stmt->fetchAll()];
}

/**
 * Lập phiếu kiểm kê (US21) – trạng thái 'Đang kiểm', CHƯA đổi kho.
 * TonHeThong tự nạp từ BIENTHE_SANPHAM.SoLuongTon (không nhận từ client).
 * TonThucTe != TonHeThong → bắt buộc có LyDoChenhLech.
 * Transaction: INSERT PHIEUKIEMKE + INSERT CHITIETPHIEUKIEMKE.
 *
 * @param array $lines Mỗi dòng:
 *   ['ma_bien_the' => string, 'ton_thuc_te' => int|string, 'ly_do' => string]
 * @return array ['error' => '' | '...', 'ma_pkk' => '...' | null]
 */
function createStockCheck(
    PDO $pdo,
    string $maNV,
    string $ghiChu,
    array $lines
): array {
    $result = ['error' => '', 'ma_pkk' => null];

    $maNV   = trim($maNV);
    $ghiChu = trim($ghiChu);

    if ($maNV === '') {
        $result['error'] = 'Thiếu thông tin nhân viên lập phiếu kiểm kê.';
        return $result;
    }
    if ($lines === []) {
        $result['error'] = 'Vui lòng chọn ít nhất một biến thể sản phẩm để kiểm kê.';
        return $result;
    }

    // Nhân viên lập phiếu phải tồn tại (khóa ngoại PHIEUKIEMKE.MaNV).
    $stmt = $pdo->prepare('SELECT MaNV FROM NHANVIEN WHERE MaNV = ? LIMIT 1');
    $stmt->execute([$maNV]);
    if ($stmt->fetch() === false) {
        $result['error'] = 'Nhân viên lập phiếu kiểm kê không tồn tại.';
        return $result;
    }

    // Đọc TonHeThong từ CSDL cho từng dòng (không tin giá trị client gửi lên).
    $validLines = [];
    $seen       = [];
    foreach ($lines as $line) {
        $maBienThe = trim((string)($line['ma_bien_the'] ?? ''));
        if ($maBienThe === '') {
            continue;
        }
        if (isset($seen[$maBienThe])) {
            $result['error'] = 'Biến thể "' . $maBienThe . '" bị trùng trong phiếu kiểm kê.';
            return $result;
        }
        $seen[$maBienThe] = true;

        $stmt = $pdo->prepare(
            'SELECT SoLuongTon FROM BIENTHE_SANPHAM WHERE MaBienThe = ? LIMIT 1'
        );
        $stmt->execute([$maBienThe]);
        $tonHeThong = $stmt->fetchColumn();
        if ($tonHeThong === false) {
            $result['error'] = 'Biến thể sản phẩm "' . $maBienThe . '" không tồn tại.';
            return $result;
        }
        $tonHeThong = (int)$tonHeThong;

        $tonThucTe = filter_var($line['ton_thuc_te'] ?? null, FILTER_VALIDATE_INT);
        if ($tonThucTe === false || $tonThucTe < 0) {
            $result['error'] = 'Tồn thực tế của "' . $maBienThe
                . '" phải là số nguyên lớn hơn hoặc bằng 0.';
            return $result;
        }

        $lyDo = trim((string)($line['ly_do'] ?? ''));
        if ($tonThucTe !== $tonHeThong && $lyDo === '') {
            $result['error'] = 'Tồn thực tế (' . $tonThucTe . ') khác tồn hệ thống ('
                . $tonHeThong . ') cho biến thể "' . $maBienThe
                . '" – bắt buộc nhập lý do chênh lệch.';
            return $result;
        }

        $validLines[] = [
            'ma_bien_the'  => $maBienThe,
            'ton_he_thong' => $tonHeThong,
            'ton_thuc_te'  => $tonThucTe,
            'ly_do'        => $lyDo,
        ];
    }

    if ($validLines === []) {
        $result['error'] = 'Vui lòng chọn sản phẩm cho từng dòng kiểm kê.';
        return $result;
    }

    $pdo->beginTransaction();
    try {
        $maPKK = generateCode($pdo, 'PHIEUKIEMKE', 'MaPKK', 'PKK');
        $stmt  = $pdo->prepare(
            'INSERT INTO PHIEUKIEMKE (MaPKK, MaNV, GhiChu, TrangThai)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            $maPKK,
            $maNV,
            $ghiChu !== '' ? $ghiChu : null,
            CHECK_STATUS_IN_PROGRESS,
        ]);

        $stmtInsert = $pdo->prepare(
            'INSERT INTO CHITIETPHIEUKIEMKE (MaCTKK, MaPKK, MaBienThe, TonHeThong, TonThucTe, LyDoChenhLech)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($validLines as $line) {
            $maCTKK = generateCode($pdo, 'CHITIETPHIEUKIEMKE', 'MaCTKK', 'CTKK');
            $stmtInsert->execute([
                $maCTKK,
                $maPKK,
                $line['ma_bien_the'],
                $line['ton_he_thong'],
                $line['ton_thuc_te'],
                $line['ly_do'] !== '' ? $line['ly_do'] : null,
            ]);
        }

        $pdo->commit();
        $result['ma_pkk'] = $maPKK;
        return $result;
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('US21 createStockCheck: ' . $ex->getMessage());
        $result['error'] = 'Lỗi hệ thống khi lập phiếu kiểm kê. Vui lòng thử lại.';
        return $result;
    }
}

/**
 * Chốt kiểm kê (US21) – CHỈ CV01 (trang admin kiểm vai trò trước khi gọi).
 * 'Đang kiểm' → 'Đã hoàn tất' + SoLuongTon = TonThucTe từng biến thể.
 * Transaction + FOR UPDATE khóa dòng phiếu và từng biến thể (thứ tự MaBienThe).
 *
 * @return array ['error' => '' | '...', 'ma_pkk' => '']
 */
function confirmStockCheck(PDO $pdo, string $maPKK): array
{
    $result = ['error' => '', 'ma_pkk' => ''];
    $maPKK  = trim($maPKK);

    if ($maPKK === '') {
        $result['error'] = 'Mã phiếu kiểm kê không hợp lệ.';
        return $result;
    }

    $pdo->beginTransaction();
    try {
        // Khóa dòng phiếu kiểm kê.
        $stmt = $pdo->prepare(
            'SELECT MaPKK, TrangThai FROM PHIEUKIEMKE WHERE MaPKK = ? FOR UPDATE'
        );
        $stmt->execute([$maPKK]);
        $receipt = $stmt->fetch();
        if ($receipt === false) {
            $pdo->rollBack();
            $result['error'] = 'Phiếu kiểm kê không tồn tại.';
            return $result;
        }
        if ($receipt['TrangThai'] === CHECK_STATUS_DONE) {
            $pdo->rollBack();
            $result['error'] = 'Phiếu kiểm kê ' . $maPKK . ' đã được chốt trước đó.';
            return $result;
        }
        if ($receipt['TrangThai'] !== CHECK_STATUS_IN_PROGRESS) {
            $pdo->rollBack();
            $result['error'] = 'Chỉ chốt được phiếu ở trạng thái "'
                . CHECK_STATUS_IN_PROGRESS . '".';
            return $result;
        }

        // Đọc dòng kiểm kê.
        $stmt = $pdo->prepare(
            'SELECT MaBienThe, TonThucTe FROM CHITIETPHIEUKIEMKE WHERE MaPKK = ? ORDER BY MaBienThe'
        );
        $stmt->execute([$maPKK]);
        $detail = $stmt->fetchAll();
        if ($detail === []) {
            $pdo->rollBack();
            $result['error'] = 'Phiếu kiểm kê không có dòng hàng nào.';
            return $result;
        }

        // Khóa FOR UPDATE từng biến thể (thứ tự MaBienThe cố định).
        $maBienTheList = array_values(array_unique(array_column($detail, 'MaBienThe')));
        sort($maBienTheList);
        $ph = implode(',', array_fill(0, count($maBienTheList), '?'));
        $stmt = $pdo->prepare(
            "SELECT MaBienThe FROM BIENTHE_SANPHAM WHERE MaBienThe IN ({$ph}) FOR UPDATE"
        );
        $stmt->execute($maBienTheList);
        $stmt->fetchAll();

        // Cập nhật trạng thái phiếu.
        $stmt = $pdo->prepare('UPDATE PHIEUKIEMKE SET TrangThai = ? WHERE MaPKK = ?');
        $stmt->execute([CHECK_STATUS_DONE, $maPKK]);

        // SoLuongTon = TonThucTe.
        $stmt = $pdo->prepare(
            'UPDATE BIENTHE_SANPHAM
             SET SoLuongTon = ?
             WHERE MaBienThe = ?'
        );
        foreach ($detail as $row) {
            $stmt->execute([(int)$row['TonThucTe'], $row['MaBienThe']]);
        }

        $pdo->commit();
        $result['ma_pkk'] = $maPKK;
        return $result;
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('US21 confirmStockCheck: ' . $ex->getMessage());
        $result['error'] = 'Lỗi hệ thống khi chốt kiểm kê. Vui lòng thử lại.';
        return $result;
    }
}

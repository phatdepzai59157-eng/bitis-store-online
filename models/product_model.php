<?php
/**
 * models/product_model.php
 * Truy vấn chuẩn hóa Danh mục – Màu sắc – Kích cỡ (US11), Sản phẩm & SKU
 * (US05, US12, US13) và tìm nhanh tại quầy POS (US14).
 *
 * Quy tắc (AGENTS §4.2):
 * - Chỉ chứa hàm PDO, nhận $pdo làm tham số đầu tiên.
 * - Không chứa mã HTML, không đọc $_POST/$_GET.
 * - Toàn bộ giá trị truyền bằng PDO Prepared Statement.
 * - Quy ước trả về: hàm ghi dữ liệu trả "" nếu thành công,
 *   hoặc chuỗi thông báo lỗi tiếng Việt nếu thất bại.
 *   Hàm sinh mã tự động trả mảng ['error' => '' | '...', 'ma_*' => '...' | null].
 */

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/cart_model.php'; // getPromoUsedCount(), isFlashSalePromoCode() – Chặng A 2B

/** Trạng thái hợp lệ của DANHMUC (theo database.sql: DEFAULT 'Đang hiển thị'). */
const CATEGORY_STATUS_VISIBLE = 'Đang hiển thị';
const CATEGORY_STATUS_HIDDEN  = 'Tạm ẩn';

/* ============================================================
 * 1. DANHMUC – Danh mục sản phẩm
 * ============================================================ */

/**
 * Lấy danh sách danh mục kèm số sản phẩm đang thuộc danh mục đó.
 * @param string|null $trangThai Lọc theo trạng thái (bỏ trống = lấy tất cả).
 */
function getCategories(PDO $pdo, ?string $trangThai = null): array
{
    $sql = 'SELECT dm.MaDM,
                   dm.TenDM,
                   dm.MoTa,
                   dm.TrangThai,
                   COUNT(sp.MaSP) AS SoLuongSP
            FROM DANHMUC dm
            LEFT JOIN SANPHAM sp ON sp.MaDM = dm.MaDM';
    $params = [];

    if ($trangThai !== null && $trangThai !== '') {
        $sql .= ' WHERE dm.TrangThai = :trang_thai';
        $params[':trang_thai'] = $trangThai;
    }

    $sql .= ' GROUP BY dm.MaDM, dm.TenDM, dm.MoTa, dm.TrangThai
              ORDER BY dm.MaDM';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * Lấy 1 danh mục theo mã. Không thấy → null.
 */
function getCategoryById(PDO $pdo, string $maDM): ?array
{
    $stmt = $pdo->prepare('SELECT MaDM, TenDM, MoTa, TrangThai FROM DANHMUC WHERE MaDM = :ma_dm LIMIT 1');
    $stmt->execute([':ma_dm' => $maDM]);
    $row = $stmt->fetch();

    return $row === false ? null : $row;
}

/**
 * Kiểm tra tên danh mục đã tồn tại chưa (loại trừ 1 mã khi sửa).
 */
function isCategoryNameExists(PDO $pdo, string $tenDM, ?string $excludeMaDM = null): bool
{
    $sql = 'SELECT 1 FROM DANHMUC WHERE TenDM = :ten_dm';
    $params = [':ten_dm' => $tenDM];

    if ($excludeMaDM !== null && $excludeMaDM !== '') {
        $sql .= ' AND MaDM <> :ma_dm';
        $params[':ma_dm'] = $excludeMaDM;
    }
    $sql .= ' LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn() !== false;
}

/**
 * Thêm danh mục mới. MaDM sinh tự động (DM06, DM07, ...).
 * @return array{error: string, ma_dm: string|null}
 */
function addCategory(PDO $pdo, string $tenDM, ?string $moTa): array
{
    $tenDM = trim($tenDM);
    $moTa  = ($moTa === null || trim($moTa) === '') ? null : trim($moTa);

    $err = validateRequired($tenDM, 'Tên danh mục');
    if ($err !== '') {
        return ['error' => $err, 'ma_dm' => null];
    }
    if (mb_strlen($tenDM) > 100) {
        return ['error' => 'Tên danh mục tối đa 100 ký tự.', 'ma_dm' => null];
    }
    if ($moTa !== null && mb_strlen($moTa) > 255) {
        return ['error' => 'Mô tả danh mục tối đa 255 ký tự.', 'ma_dm' => null];
    }
    if (isCategoryNameExists($pdo, $tenDM)) {
        return ['error' => 'Tên danh mục đã tồn tại. Vui lòng chọn tên khác.', 'ma_dm' => null];
    }

    $maDM = generateCode($pdo, 'DANHMUC', 'MaDM', 'DM', 2);

    $stmt = $pdo->prepare(
        'INSERT INTO DANHMUC (MaDM, TenDM, MoTa, TrangThai)
         VALUES (:ma_dm, :ten_dm, :mo_ta, :trang_thai)'
    );
    $stmt->execute([
        ':ma_dm'      => $maDM,
        ':ten_dm'     => $tenDM,
        ':mo_ta'      => $moTa,
        ':trang_thai' => CATEGORY_STATUS_VISIBLE,
    ]);

    return ['error' => '', 'ma_dm' => $maDM];
}

/**
 * Sửa tên / mô tả danh mục (không đổi trạng thái).
 * @return string "" nếu thành công, ngược lại là lỗi tiếng Việt.
 */
function updateCategory(PDO $pdo, string $maDM, string $tenDM, ?string $moTa): string
{
    if (getCategoryById($pdo, $maDM) === null) {
        return 'Không tìm thấy danh mục cần cập nhật.';
    }

    $tenDM = trim($tenDM);
    $moTa  = ($moTa === null || trim($moTa) === '') ? null : trim($moTa);

    $err = validateRequired($tenDM, 'Tên danh mục');
    if ($err !== '') {
        return $err;
    }
    if (mb_strlen($tenDM) > 100) {
        return 'Tên danh mục tối đa 100 ký tự.';
    }
    if ($moTa !== null && mb_strlen($moTa) > 255) {
        return 'Mô tả danh mục tối đa 255 ký tự.';
    }
    if (isCategoryNameExists($pdo, $tenDM, $maDM)) {
        return 'Tên danh mục đã tồn tại. Vui lòng chọn tên khác.';
    }

    $stmt = $pdo->prepare('UPDATE DANHMUC SET TenDM = :ten_dm, MoTa = :mo_ta WHERE MaDM = :ma_dm');
    $stmt->execute([
        ':ten_dm' => $tenDM,
        ':mo_ta'  => $moTa,
        ':ma_dm'  => $maDM,
    ]);

    return '';
}

/**
 * Đổi trạng thái hiển thị danh mục: 'Đang hiển thị' ↔ 'Tạm ẩn'.
 * @return string "" nếu thành công, ngược lại là lỗi tiếng Việt.
 */
function setCategoryStatus(PDO $pdo, string $maDM, string $trangThai): string
{
    if (!in_array($trangThai, [CATEGORY_STATUS_VISIBLE, CATEGORY_STATUS_HIDDEN], true)) {
        return 'Trạng thái không hợp lệ. Chỉ chấp nhận "' . CATEGORY_STATUS_VISIBLE
            . '" hoặc "' . CATEGORY_STATUS_HIDDEN . '".';
    }
    if (getCategoryById($pdo, $maDM) === null) {
        return 'Không tìm thấy danh mục.';
    }

    $stmt = $pdo->prepare('UPDATE DANHMUC SET TrangThai = :trang_thai WHERE MaDM = :ma_dm');
    $stmt->execute([':trang_thai' => $trangThai, ':ma_dm' => $maDM]);

    return '';
}

/**
 * Xóa cứng danh mục. Bị chặn nếu đang có sản phẩm thuộc danh mục (FK SANPHAM.DanHMuc = RESTRICT).
 * @return string "" nếu thành công, ngược lại là lỗi tiếng Việt.
 */
function deleteCategory(PDO $pdo, string $maDM): string
{
    if (getCategoryById($pdo, $maDM) === null) {
        return 'Không tìm thấy danh mục cần xóa.';
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM SANPHAM WHERE MaDM = :ma_dm');
    $stmt->execute([':ma_dm' => $maDM]);
    $soLuong = (int)$stmt->fetchColumn();

    if ($soLuong > 0) {
        return "Không thể xóa danh mục này vì đang có {$soLuong} sản phẩm thuộc danh mục. "
            . 'Vui lòng chuyển hoặc xóa sản phẩm trước.';
    }

    $stmt = $pdo->prepare('DELETE FROM DANHMUC WHERE MaDM = :ma_dm');
    $stmt->execute([':ma_dm' => $maDM]);

    return '';
}

/* ============================================================
 * 2. MAUSAC – Màu sắc chuẩn hóa
 * ============================================================ */

/**
 * Lấy danh sách màu sắc kèm số biến thể sản phẩm đang dùng màu đó.
 */
function getColors(PDO $pdo): array
{
    $sql = 'SELECT ms.MaMau,
                   ms.TenMau,
                   COUNT(bt.MaBienThe) AS SoLuongBienThe
            FROM MAUSAC ms
            LEFT JOIN BIENTHE_SANPHAM bt ON bt.MaMau = ms.MaMau
            GROUP BY ms.MaMau, ms.TenMau
            ORDER BY ms.MaMau';

    $stmt = $pdo->prepare($sql);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * Lấy 1 màu sắc theo mã. Không thấy → null.
 */
function getColorById(PDO $pdo, string $maMau): ?array
{
    $stmt = $pdo->prepare('SELECT MaMau, TenMau FROM MAUSAC WHERE MaMau = :ma_mau LIMIT 1');
    $stmt->execute([':ma_mau' => $maMau]);
    $row = $stmt->fetch();

    return $row === false ? null : $row;
}

/**
 * Kiểm tra tên màu đã tồn tại chưa (loại trừ 1 mã khi sửa).
 */
function isColorNameExists(PDO $pdo, string $tenMau, ?string $excludeMaMau = null): bool
{
    $sql = 'SELECT 1 FROM MAUSAC WHERE TenMau = :ten_mau';
    $params = [':ten_mau' => $tenMau];

    if ($excludeMaMau !== null && $excludeMaMau !== '') {
        $sql .= ' AND MaMau <> :ma_mau';
        $params[':ma_mau'] = $excludeMaMau;
    }
    $sql .= ' LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn() !== false;
}

/**
 * Thêm màu sắc mới. MaMau sinh tự động (M05, M06, ...).
 * @return array{error: string, ma_mau: string|null}
 */
function addColor(PDO $pdo, string $tenMau): array
{
    $tenMau = trim($tenMau);

    $err = validateRequired($tenMau, 'Tên màu sắc');
    if ($err !== '') {
        return ['error' => $err, 'ma_mau' => null];
    }
    if (mb_strlen($tenMau) > 50) {
        return ['error' => 'Tên màu sắc tối đa 50 ký tự.', 'ma_mau' => null];
    }
    if (isColorNameExists($pdo, $tenMau)) {
        return ['error' => 'Tên màu sắc đã tồn tại. Vui lòng chọn tên khác.', 'ma_mau' => null];
    }

    $maMau = generateCode($pdo, 'MAUSAC', 'MaMau', 'M', 2);

    $stmt = $pdo->prepare('INSERT INTO MAUSAC (MaMau, TenMau) VALUES (:ma_mau, :ten_mau)');
    $stmt->execute([':ma_mau' => $maMau, ':ten_mau' => $tenMau]);

    return ['error' => '', 'ma_mau' => $maMau];
}

/**
 * Sửa tên màu sắc (MaMau giữ nguyên vì là mã tự sinh, không suy ra từ tên).
 * @return string "" nếu thành công, ngược lại là lỗi tiếng Việt.
 */
function updateColor(PDO $pdo, string $maMau, string $tenMau): string
{
    if (getColorById($pdo, $maMau) === null) {
        return 'Không tìm thấy màu sắc cần cập nhật.';
    }

    $tenMau = trim($tenMau);

    $err = validateRequired($tenMau, 'Tên màu sắc');
    if ($err !== '') {
        return $err;
    }
    if (mb_strlen($tenMau) > 50) {
        return 'Tên màu sắc tối đa 50 ký tự.';
    }
    if (isColorNameExists($pdo, $tenMau, $maMau)) {
        return 'Tên màu sắc đã tồn tại. Vui lòng chọn tên khác.';
    }

    $stmt = $pdo->prepare('UPDATE MAUSAC SET TenMau = :ten_mau WHERE MaMau = :ma_mau');
    $stmt->execute([':ten_mau' => $tenMau, ':ma_mau' => $maMau]);

    return '';
}

/**
 * Xóa cứng màu sắc. Bị chặn nếu đang có biến thể sản phẩm dùng màu này
 * (FK BIENTHE_SANPHAM.MaMau = RESTRICT theo database.sql).
 * @return string "" nếu thành công, ngược lại là lỗi tiếng Việt.
 */
function deleteColor(PDO $pdo, string $maMau): string
{
    if (getColorById($pdo, $maMau) === null) {
        return 'Không tìm thấy màu sắc cần xóa.';
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM BIENTHE_SANPHAM WHERE MaMau = :ma_mau');
    $stmt->execute([':ma_mau' => $maMau]);
    $soLuong = (int)$stmt->fetchColumn();

    if ($soLuong > 0) {
        return "Không thể xóa màu sắc này vì đang có {$soLuong} biến thể sản phẩm sử dụng. "
            . 'Vui lòng dùng chức năng ẩn/hiện hoặc xóa biến thể trước.';
    }

    $stmt = $pdo->prepare('DELETE FROM MAUSAC WHERE MaMau = :ma_mau');
    $stmt->execute([':ma_mau' => $maMau]);

    return '';
}

/* ============================================================
 * 3. KICHTHUOC – Kích cỡ (Size) chuẩn hóa
 * ============================================================ */

/**
 * Lấy danh sách kích cỡ kèm số biến thể sản phẩm đang dùng size đó.
 * Sắp xếp theo giá trị số của size (34, 37, 38, 39.5, 40...).
 */
function getSizes(PDO $pdo): array
{
    $sql = 'SELECT kt.MaKT,
                   kt.TenKT,
                   COUNT(bt.MaBienThe) AS SoLuongBienThe
            FROM KICHTHUOC kt
            LEFT JOIN BIENTHE_SANPHAM bt ON bt.MaKT = kt.MaKT
            GROUP BY kt.MaKT, kt.TenKT
            ORDER BY CAST(kt.TenKT AS DECIMAL(10,2)), kt.MaKT';

    $stmt = $pdo->prepare($sql);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * Lấy 1 kích cỡ theo mã. Không thấy → null.
 */
function getSizeById(PDO $pdo, string $maKT): ?array
{
    $stmt = $pdo->prepare('SELECT MaKT, TenKT FROM KICHTHUOC WHERE MaKT = :ma_kt LIMIT 1');
    $stmt->execute([':ma_kt' => $maKT]);
    $row = $stmt->fetch();

    return $row === false ? null : $row;
}

/**
 * Kiểm tra tên (giá trị) size đã tồn tại chưa (loại trừ 1 mã khi sửa).
 */
function isSizeNameExists(PDO $pdo, string $tenKT, ?string $excludeMaKT = null): bool
{
    $sql = 'SELECT 1 FROM KICHTHUOC WHERE TenKT = :ten_kt';
    $params = [':ten_kt' => $tenKT];

    if ($excludeMaKT !== null && $excludeMaKT !== '') {
        $sql .= ' AND MaKT <> :ma_kt';
        $params[':ma_kt'] = $excludeMaKT;
    }
    $sql .= ' LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn() !== false;
}

/**
 * Thêm kích cỡ mới.
 * MaKT suy từ TenKT theo đúng dữ liệu mẫu: '34' → 'S34', '39.5' → 'S39.5'
 * (vì TenKT UNIQUE nên MaKT sinh ra cũng không bị trùng).
 * @return array{error: string, ma_kt: string|null}
 */
function addSize(PDO $pdo, string $tenKT): array
{
    $tenKT = trim($tenKT);

    $err = validateRequired($tenKT, 'Kích cỡ (size)');
    if ($err !== '') {
        return ['error' => $err, 'ma_kt' => null];
    }
    if (mb_strlen($tenKT) > 9) {
        return ['error' => 'Kích cỡ tối đa 9 ký tự (VD: 34, 39.5).', 'ma_kt' => null];
    }
    if (isSizeNameExists($pdo, $tenKT)) {
        return ['error' => 'Kích cỡ này đã tồn tại. Vui lòng chọn size khác.', 'ma_kt' => null];
    }

    $maKT = 'S' . $tenKT;

    $stmt = $pdo->prepare('INSERT INTO KICHTHUOC (MaKT, TenKT) VALUES (:ma_kt, :ten_kt)');
    $stmt->execute([':ma_kt' => $maKT, ':ten_kt' => $tenKT]);

    return ['error' => '', 'ma_kt' => $maKT];
}

/**
 * Sửa kích cỡ: cập nhật cả TenKT lẫn MaKT (MaKT suy từ TenKT).
 * FK BIENTHE_SANPHAM.MaKT có ON UPDATE CASCADE nên các biến thể tự đồng bộ theo.
 * @return string "" nếu thành công, ngược lại là lỗi tiếng Việt.
 */
function updateSize(PDO $pdo, string $maKT, string $tenKT): string
{
    if (getSizeById($pdo, $maKT) === null) {
        return 'Không tìm thấy kích cỡ cần cập nhật.';
    }

    $tenKT = trim($tenKT);

    $err = validateRequired($tenKT, 'Kích cỡ (size)');
    if ($err !== '') {
        return $err;
    }
    if (mb_strlen($tenKT) > 9) {
        return 'Kích cỡ tối đa 9 ký tự (VD: 34, 39.5).';
    }
    if (isSizeNameExists($pdo, $tenKT, $maKT)) {
        return 'Kích cỡ này đã tồn tại. Vui lòng chọn size khác.';
    }

    $stmt = $pdo->prepare('UPDATE KICHTHUOC SET MaKT = :ma_kt_moi, TenKT = :ten_kt WHERE MaKT = :ma_kt_cu');
    $stmt->execute([
        ':ma_kt_moi' => 'S' . $tenKT,
        ':ten_kt'    => $tenKT,
        ':ma_kt_cu'  => $maKT,
    ]);

    return '';
}

/**
 * Xóa cứng kích cỡ. Bị chặn nếu đang có biến thể sản phẩm dùng size này
 * (FK BIENTHE_SANPHAM.MaKT = RESTRICT theo database.sql).
 * @return string "" nếu thành công, ngược lại là lỗi tiếng Việt.
 */
function deleteSize(PDO $pdo, string $maKT): string
{
    if (getSizeById($pdo, $maKT) === null) {
        return 'Không tìm thấy kích cỡ cần xóa.';
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM BIENTHE_SANPHAM WHERE MaKT = :ma_kt');
    $stmt->execute([':ma_kt' => $maKT]);
    $soLuong = (int)$stmt->fetchColumn();

    if ($soLuong > 0) {
        return "Không thể xóa kích cỡ này vì đang có {$soLuong} biến thể sản phẩm sử dụng. "
            . 'Vui lòng dùng biến thể hoặc xóa sản phẩm trước.';
    }

    $stmt = $pdo->prepare('DELETE FROM KICHTHUOC WHERE MaKT = :ma_kt');
    $stmt->execute([':ma_kt' => $maKT]);

    return '';
}

/* ============================================================
 * 4. SANPHAM – Sản phẩm gốc (US12)
 * ============================================================ */

/** Trạng thái sản phẩm (SANPHAM.TrangThai, DEFAULT 'Đang bán'). */
const PRODUCT_STATUS_SELLING = 'Đang bán';
const PRODUCT_STATUS_HIDDEN  = 'Tạm ẩn';

/**
 * Danh sách sản phẩm kèm thông tin tổng hợp: tên danh mục, ảnh đại diện,
 * tổng tồn kho và số biến thể.
 *
 * @param string $keyword Tìm theo TenSP hoặc MaSKU (LIKE '%từ khóa%').
 * @param string $maDM   Lọc theo danh mục (bỏ trống = tất cả).
 * @return array Each row: MaSP, MaDM, TenDM, TenSP, ThuongHieu, GiaBan, MoTa,
 *                TrangThai, AnhDaiDien, TongTon, SoLuongBienThe.
 */
function getProductsWithSummary(PDO $pdo, string $keyword = '', string $maDM = ''): array
{
    // Ảnh đại diện lấy bằng subquery (LIMIT 1) để không nhân đôi biến thể khi JOIN.
    // Tổng tồn / số biến thể lấy từ subquery tách riêng, tránh nhân bản dòng.
    $sql = 'SELECT sp.MaSP,
                   sp.MaDM,
                   dm.TenDM,
                   sp.TenSP,
                   sp.ThuongHieu,
                   sp.GiaBan,
                   sp.MoTa,
                   sp.TrangThai,
                   (SELECT ha.DuongDanAnh
                      FROM HINHANH_SANPHAM ha
                     WHERE ha.MaSP = sp.MaSP
                       AND ha.LaAnhDaiDien = 1
                     ORDER BY ha.MaHinhAnh
                     LIMIT 1) AS AnhDaiDien,
                   COALESCE(t.TongTon, 0) AS TongTon,
                   COALESCE(t.SoLuongBienThe, 0) AS SoLuongBienThe
            FROM SANPHAM sp
            JOIN DANHMUC dm ON dm.MaDM = sp.MaDM
            LEFT JOIN (
                SELECT MaSP, SUM(SoLuongTon) AS TongTon, COUNT(*) AS SoLuongBienThe
                FROM BIENTHE_SANPHAM
                GROUP BY MaSP
            ) t ON t.MaSP = sp.MaSP';

    $conditions = [];
    $params     = [];

    $keyword = trim($keyword);
    if ($keyword !== '') {
        $conditions[] = '(sp.TenSP LIKE :kw1
                           OR EXISTS (SELECT 1 FROM BIENTHE_SANPHAM btk
                                       WHERE btk.MaSP = sp.MaSP AND btk.MaSKU LIKE :kw2))';
        $params[':kw1'] = '%' . $keyword . '%';
        $params[':kw2'] = '%' . $keyword . '%';
    }

    $maDM = trim($maDM);
    if ($maDM !== '') {
        $conditions[] = 'sp.MaDM = :ma_dm';
        $params[':ma_dm'] = $maDM;
    }

    if ($conditions !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY sp.MaSP';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * Lấy 1 sản phẩm gốc kèm tên danh mục. Không thấy → null.
 */
function getProductById(PDO $pdo, string $maSP): ?array
{
    $sql = 'SELECT sp.MaSP,
                   sp.MaDM,
                   dm.TenDM,
                   sp.TenSP,
                   sp.ThuongHieu,
                   sp.GiaBan,
                   sp.MoTa,
                   sp.TrangThai
            FROM SANPHAM sp
            JOIN DANHMUC dm ON dm.MaDM = sp.MaDM
            WHERE sp.MaSP = :ma_sp
            LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':ma_sp' => $maSP]);
    $row = $stmt->fetch();

    return $row === false ? null : $row;
}

/**
 * Danh sách biến thể (SKU) của 1 sản phẩm kèm tên màu và size.
 * Sắp xếp theo màu rồi theo giá trị số của size.
 */
function getVariantsByProduct(PDO $pdo, string $maSP): array
{
    $sql = 'SELECT bt.MaBienThe,
                   bt.MaSP,
                   bt.MaMau,
                   ms.TenMau,
                   bt.MaKT,
                   kt.TenKT,
                   bt.MaSKU,
                   bt.SoLuongTon
            FROM BIENTHE_SANPHAM bt
            JOIN MAUSAC ms ON ms.MaMau = bt.MaMau
            JOIN KICHTHUOC kt ON kt.MaKT = bt.MaKT
            WHERE bt.MaSP = :ma_sp
            ORDER BY ms.MaMau, CAST(kt.TenKT AS DECIMAL(10,2)), bt.MaSKU';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':ma_sp' => $maSP]);

    return $stmt->fetchAll();
}

/**
 * Danh sách hình ảnh của 1 sản phẩm (kèm tên màu nếu gắn màu).
 * Ảnh đại diện (LaAnhDaiDien = 1) nổi lên đầu.
 */
function getImagesByProduct(PDO $pdo, string $maSP): array
{
    $sql = 'SELECT ha.MaHinhAnh,
                   ha.MaSP,
                   ha.MaMau,
                   ms.TenMau,
                   ha.DuongDanAnh,
                   ha.LaAnhDaiDien
            FROM HINHANH_SANPHAM ha
            LEFT JOIN MAUSAC ms ON ms.MaMau = ha.MaMau
            WHERE ha.MaSP = :ma_sp
            ORDER BY ha.LaAnhDaiDien DESC, ha.MaHinhAnh';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':ma_sp' => $maSP]);

    return $stmt->fetchAll();
}

/**
 * Thêm mới hoặc cập nhật SANPHAM.
 *
 * @param array $data Khóa bắt buộc: ma_dm, ten_sp, gia_ban.
 *                    Khóa tùy chọn: ma_sp ('' hoặc thiếu = thêm mới),
 *                    thuong_hieu (mặc định "Biti's"), mo_ta, trang_thai
 *                    (mặc định PRODUCT_STATUS_SELLING).
 * @return array{error: string, ma_sp: string|null}
 */
function saveProduct(PDO $pdo, array $data): array
{
    $maSP        = trim((string)($data['ma_sp'] ?? ''));
    $maDM        = trim((string)($data['ma_dm'] ?? ''));
    $tenSP       = trim((string)($data['ten_sp'] ?? ''));
    $thuongHieu  = trim((string)($data['thuong_hieu'] ?? ''));
    $giaBan      = $data['gia_ban'] ?? '';
    $moTa        = trim((string)($data['mo_ta'] ?? ''));
    $trangThai   = trim((string)($data['trang_thai'] ?? ''));

    // Chuẩn hóa giá trị mặc định khớp DEFAULT của cột trong database.sql.
    if ($thuongHieu === '') {
        $thuongHieu = "Biti's";
    }
    if ($moTa === '') {
        $moTa = null;
    }
    if ($trangThai === '') {
        $trangThai = PRODUCT_STATUS_SELLING;
    }

    $isCreate = ($maSP === '');

    // 1. Danh mục (FK SANPHAM.MaDM).
    if ($maDM === '') {
        return ['error' => 'Vui lòng chọn danh mục sản phẩm.', 'ma_sp' => null];
    }
    if (getCategoryById($pdo, $maDM) === null) {
        return ['error' => 'Danh mục không tồn tại. Vui lòng chọn danh mục hợp lệ.', 'ma_sp' => null];
    }

    // 2. Tên sản phẩm.
    $err = validateRequired($tenSP, 'Tên sản phẩm');
    if ($err !== '') {
        return ['error' => $err, 'ma_sp' => null];
    }
    if (mb_strlen($tenSP) > 150) {
        return ['error' => 'Tên sản phẩm tối đa 150 ký tự.', 'ma_sp' => null];
    }
    if (mb_strlen($thuongHieu) > 100) {
        return ['error' => 'Thương hiệu tối đa 100 ký tự.', 'ma_sp' => null];
    }

    // 3. Giá bán – bắt buộc và phải >= 0 (khớp CHECK CHK_SANPHAM_GiaBan).
    $err = validateAmount($giaBan, 'Giá bán');
    if ($err !== '') {
        return ['error' => $err, 'ma_sp' => null];
    }
    // Cột DECIMAL(18,0) – làm tròn về số nguyên đồng.
    $giaBan = (string)(int)round((float)$giaBan);

    // 4. Trạng thái.
    if (!in_array($trangThai, [PRODUCT_STATUS_SELLING, PRODUCT_STATUS_HIDDEN], true)) {
        return ['error' => 'Trạng thái sản phẩm không hợp lệ. Chỉ chấp nhận "'
            . PRODUCT_STATUS_SELLING . '" hoặc "' . PRODUCT_STATUS_HIDDEN . '".', 'ma_sp' => null];
    }

    // 5. Cập nhật: kiểm tra sản phẩm đã tồn tại.
    if (!$isCreate && getProductById($pdo, $maSP) === null) {
        return ['error' => 'Không tìm thấy sản phẩm cần cập nhật.', 'ma_sp' => null];
    }

    if ($isCreate) {
        $maSP = generateCode($pdo, 'SANPHAM', 'MaSP', 'SP', 3);

        $stmt = $pdo->prepare(
            'INSERT INTO SANPHAM (MaSP, MaDM, TenSP, ThuongHieu, GiaBan, MoTa, TrangThai)
             VALUES (:ma_sp, :ma_dm, :ten_sp, :thuong_hieu, :gia_ban, :mo_ta, :trang_thai)'
        );
        $stmt->execute([
            ':ma_sp'        => $maSP,
            ':ma_dm'        => $maDM,
            ':ten_sp'       => $tenSP,
            ':thuong_hieu'  => $thuongHieu,
            ':gia_ban'      => $giaBan,
            ':mo_ta'        => $moTa,
            ':trang_thai'   => $trangThai,
        ]);
    } else {
        $stmt = $pdo->prepare(
            'UPDATE SANPHAM
                SET MaDM = :ma_dm,
                    TenSP = :ten_sp,
                    ThuongHieu = :thuong_hieu,
                    GiaBan = :gia_ban,
                    MoTa = :mo_ta,
                    TrangThai = :trang_thai
              WHERE MaSP = :ma_sp'
        );
        $stmt->execute([
            ':ma_dm'        => $maDM,
            ':ten_sp'       => $tenSP,
            ':thuong_hieu'  => $thuongHieu,
            ':gia_ban'      => $giaBan,
            ':mo_ta'        => $moTa,
            ':trang_thai'   => $trangThai,
            ':ma_sp'        => $maSP,
        ]);
    }

    return ['error' => '', 'ma_sp' => $maSP];
}

/* ============================================================
 * 5. BIENTHE_SANPHAM – Biến thể SKU (US12)
 * ============================================================ */

/**
 * Thêm biến thể (màu + size + SKU) cho 1 sản phẩm.
 * Chặn trùng MaSKU (UNIQUE) và trùng cặp (MaSP, MaMau, MaKT) (UNIQUE).
 *
 * @param mixed $soLuongTon Số nguyên >= 0 (chuỗi từ POST hoặc int).
 * @return array{error: string, ma_bien_the: string|null}
 */
function addVariant(PDO $pdo, string $maSP, string $maMau, string $maKT, string $maSKU, $soLuongTon): array
{
    $maSKU = trim($maSKU);

    if (getProductById($pdo, $maSP) === null) {
        return ['error' => 'Sản phẩm không tồn tại.', 'ma_bien_the' => null];
    }
    if (getColorById($pdo, $maMau) === null) {
        return ['error' => 'Màu sắc không tồn tại. Vui lòng chọn màu hợp lệ.', 'ma_bien_the' => null];
    }
    if (getSizeById($pdo, $maKT) === null) {
        return ['error' => 'Kích cỡ không tồn tại. Vui lòng chọn size hợp lệ.', 'ma_bien_the' => null];
    }

    $err = validateRequired($maSKU, 'Mã SKU');
    if ($err !== '') {
        return ['error' => $err, 'ma_bien_the' => null];
    }
    if (mb_strlen($maSKU) > 50) {
        return ['error' => 'Mã SKU tối đa 50 ký tự.', 'ma_bien_the' => null];
    }

    // Số lượng tồn: số nguyên >= 0 (CHECK CHK_BIENTHE_SoLuongTon).
    $soLuongTon = trim((string)$soLuongTon);
    if ($soLuongTon === '') {
        return ['error' => 'Vui lòng nhập Số lượng tồn.', 'ma_bien_the' => null];
    }
    $soLuongTonInt = filter_var($soLuongTon, FILTER_VALIDATE_INT);
    if ($soLuongTonInt === false || $soLuongTonInt < 0) {
        return ['error' => 'Số lượng tồn phải là số nguyên lớn hơn hoặc bằng 0.', 'ma_bien_the' => null];
    }

    // Trùng MaSKU.
    $stmt = $pdo->prepare('SELECT 1 FROM BIENTHE_SANPHAM WHERE MaSKU = :ma_sku LIMIT 1');
    $stmt->execute([':ma_sku' => $maSKU]);
    if ($stmt->fetchColumn() !== false) {
        return ['error' => 'Mã SKU ' . $maSKU . ' đã tồn tại. Vui lòng dùng mã khác.', 'ma_bien_the' => null];
    }

    // Trùng cặp (MaSP, MaMau, MaKT).
    $stmt = $pdo->prepare(
        'SELECT 1 FROM BIENTHE_SANPHAM WHERE MaSP = :ma_sp AND MaMau = :ma_mau AND MaKT = :ma_kt LIMIT 1'
    );
    $stmt->execute([':ma_sp' => $maSP, ':ma_mau' => $maMau, ':ma_kt' => $maKT]);
    if ($stmt->fetchColumn() !== false) {
        return ['error' => 'Sản phẩm đã có biến thể với màu và size này. Vui lòng chọn tổ hợp khác.',
            'ma_bien_the' => null];
    }

    $maBienThe = generateCode($pdo, 'BIENTHE_SANPHAM', 'MaBienThe', 'BT', 3);

    $stmt = $pdo->prepare(
        'INSERT INTO BIENTHE_SANPHAM (MaBienThe, MaSP, MaMau, MaKT, MaSKU, SoLuongTon)
         VALUES (:ma_bien_the, :ma_sp, :ma_mau, :ma_kt, :ma_sku, :so_luong)'
    );
    $stmt->execute([
        ':ma_bien_the' => $maBienThe,
        ':ma_sp'       => $maSP,
        ':ma_mau'      => $maMau,
        ':ma_kt'       => $maKT,
        ':ma_sku'      => $maSKU,
        ':so_luong'    => $soLuongTonInt,
    ]);

    return ['error' => '', 'ma_bien_the' => $maBienThe];
}

/* ============================================================
 * 6. HINHANH_SANPHAM – Hình ảnh theo màu (US12)
 * ============================================================ */

/**
 * Thêm hình ảnh cho sản phẩm. Nếu LaAnhDaiDien = 1 thì các ảnh cũ của
 * cùng MaSP sẽ được reset về 0 (chỉ 1 ảnh đại diện cho 1 sản phẩm).
 *
 * @param string|null $maMau Màu gắn với ảnh (NULL = ảnh chung cho mọi màu).
 * @param int         $laAnhDaiDien 1 = ảnh đại diện, 0 = ảnh thường.
 * @return array{error: string, ma_hinh_anh: string|null}
 */
function addProductImage(PDO $pdo, string $maSP, ?string $maMau, string $duongDanAnh, int $laAnhDaiDien): array
{
    $maMau = ($maMau === null || trim($maMau) === '') ? null : trim($maMau);
    $duongDanAnh = trim($duongDanAnh);
    $isCover = ($laAnhDaiDien === 1);

    if (getProductById($pdo, $maSP) === null) {
        return ['error' => 'Sản phẩm không tồn tại.', 'ma_hinh_anh' => null];
    }
    if ($maMau !== null && getColorById($pdo, $maMau) === null) {
        return ['error' => 'Màu sắc không tồn tại. Vui lòng chọn màu hợp lệ.', 'ma_hinh_anh' => null];
    }

    $err = validateRequired($duongDanAnh, 'Đường dẫn ảnh');
    if ($err !== '') {
        return ['error' => $err, 'ma_hinh_anh' => null];
    }
    if (mb_strlen($duongDanAnh) > 500) {
        return ['error' => 'Đường dẫn ảnh tối đa 500 ký tự.', 'ma_hinh_anh' => null];
    }

    // 2 câu lệnh cùng bảng (reset ảnh cũ + thêm ảnh mới) → bọc Transaction.
    // Nếu nơi gọi đã có Transaction thì không mở lồng (PDO không hỗ trợ lồng).
    $ownTransaction = !$pdo->inTransaction();

    try {
        if ($ownTransaction) {
            $pdo->beginTransaction();
        }

        if ($isCover) {
            $stmt = $pdo->prepare(
                'UPDATE HINHANH_SANPHAM SET LaAnhDaiDien = 0 WHERE MaSP = :ma_sp'
            );
            $stmt->execute([':ma_sp' => $maSP]);
        }

        $maHinhAnh = generateCode($pdo, 'HINHANH_SANPHAM', 'MaHinhAnh', 'HA', 3);

        $stmt = $pdo->prepare(
            'INSERT INTO HINHANH_SANPHAM (MaHinhAnh, MaSP, MaMau, DuongDanAnh, LaAnhDaiDien)
             VALUES (:ma_hinh_anh, :ma_sp, :ma_mau, :duong_dan_anh, :la_anh_dai_dien)'
        );
        $stmt->execute([
            ':ma_hinh_anh'      => $maHinhAnh,
            ':ma_sp'            => $maSP,
            ':ma_mau'           => $maMau,
            ':duong_dan_anh'    => $duongDanAnh,
            ':la_anh_dai_dien'  => $isCover ? 1 : 0,
        ]);

        if ($ownTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return ['error' => '', 'ma_hinh_anh' => $maHinhAnh];
}

/* ============================================================
 * 7. TRUY VẤN TRA CỨU NHANH (US13 – read-only)
 * ============================================================ */

/**
 * Tra cứu nhanh biến thể theo tên giày, mã SKU, màu và size.
 * Chỉ đọc – dùng cho nhân viên bán hàng tra giá bán và tồn kho (US13).
 *
 * @param string $keyword Tìm theo TenSP hoặc MaSKU (LIKE '%từ khóa%').
 * @param string $maMau   Lọc theo màu (bỏ trống = tất cả).
 * @param string $maKT    Lọc theo size (bỏ trống = tất cả).
 * @return array Each row: MaBienThe, MaSP, MaSKU, SoLuongTon, MaMau, TenMau,
 *                MaKT, TenKT, TenSP, GiaBan, TrangThaiSP, TenDM.
 */
function searchVariantsQuick(PDO $pdo, string $keyword = '', string $maMau = '', string $maKT = ''): array
{
    $sql = 'SELECT bt.MaBienThe,
                   bt.MaSP,
                   bt.MaSKU,
                   bt.SoLuongTon,
                   bt.MaMau,
                   ms.TenMau,
                   bt.MaKT,
                   kt.TenKT,
                   sp.TenSP,
                   sp.GiaBan,
                   sp.TrangThai AS TrangThaiSP,
                   dm.TenDM
            FROM BIENTHE_SANPHAM bt
            JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
            JOIN DANHMUC dm ON dm.MaDM = sp.MaDM
            JOIN MAUSAC ms ON ms.MaMau = bt.MaMau
            JOIN KICHTHUOC kt ON kt.MaKT = bt.MaKT';

    $conditions = [];
    $params     = [];

    $keyword = trim($keyword);
    if ($keyword !== '') {
        $conditions[] = '(sp.TenSP LIKE :kw1 OR bt.MaSKU LIKE :kw2)';
        $params[':kw1'] = '%' . $keyword . '%';
        $params[':kw2'] = '%' . $keyword . '%';
    }

    $maMau = trim($maMau);
    if ($maMau !== '') {
        $conditions[] = 'bt.MaMau = :ma_mau';
        $params[':ma_mau'] = $maMau;
    }

    $maKT = trim($maKT);
    if ($maKT !== '') {
        $conditions[] = 'bt.MaKT = :ma_kt';
        $params[':ma_kt'] = $maKT;
    }

    if ($conditions !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY sp.TenSP, ms.MaMau, CAST(kt.TenKT AS DECIMAL(10,2)), bt.MaSKU';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/* ============================================================
 * 8. STOREFRONT – Trang chủ tìm kiếm & lọc sản phẩm (US04)
 * ============================================================ */

/**
 * Danh sách sản phẩm hiển thị trên trang chủ Storefront.
 *
 * Chỉ lấy sản phẩm đang bán (SANPHAM.TrangThai = 'Đang bán')
 * và thuộc danh mục đang hiển thị (DANHMUC.TrangThai = 'Đang hiển thị').
 *
 * Các bộ lọc trong $filters ghép đồng thời (AND), giá trị rỗng = bỏ lọc:
 *   - keyword   : tìm theo TenSP (LIKE '%...%').
 *   - ma_dm     : lọc theo danh mục.
 *   - min_price : GiaBan >= giá trị (số >= 0).
 *   - max_price : GiaBan <= giá trị (số >= 0).
 *   - ma_mau    : sản phẩm có ít nhất 1 biến thể màu này.
 *   - ma_kt     : sản phẩm có ít nhất 1 biến thể size này.
 *   - gt        : nhóm Nam / Nữ / Trẻ em (xem storefrontGroupCondition()).
 *   - brand     : thương hiệu, vd 'hunter' → ThuongHieu LIKE '%hunter%'.
 *   - uu_dai    : nhóm nhãn nổi bật (Chặng A 2B):
 *                 'flash_sale' → MoTa LIKE '[Flash Sale%'
 *                 'hang_moi'   → MoTa LIKE '[Hàng Mới Về]%'
 *                 'thanh_ly'   → MoTa LIKE '[Thanh Lý%' HOẶC sản phẩm KHÔNG phải
 *                                Flash Sale có biến thể SoLuongTon từ 1..CLEARANCE_MAX_STOCK.
 *
 * Kèm theo: ảnh đại diện (HINHANH_SANPHAM.LaAnhDaiDien = 1), GiaBan
 * (SANPHAM.GiaBan – ĐÃ bao gồm VAT 8%) và TongTonKho:
 *   - không lọc màu/size  → tổng SoLuongTon của MỌI biến thể sản phẩm;
 *   - có lọc màu/size     → tổng SoLuongTon của các biến thể KHỚP lọc
 *                           (để "tồn kho khả dụng" đúng với bộ lọc đang chọn).
 *
 * @param array $filters Mảng khóa => giá trị (xem danh sách ở trên).
 * @return array Each row: MaSP, MaDM, TenDM, TenSP, ThuongHieu, GiaBan, MoTa,
 *                TrangThai, AnhDaiDien, TongTonKho, TonLeSize.
 */
function getStorefrontProducts(PDO $pdo, array $filters = []): array
{
    $keyword = trim((string)($filters['keyword']   ?? ''));
    $maDM    = trim((string)($filters['ma_dm']     ?? ''));
    $minPrice = $filters['min_price']              ?? '';
    $maxPrice = $filters['max_price']              ?? '';
    $maMau   = trim((string)($filters['ma_mau']    ?? ''));
    $maKT    = trim((string)($filters['ma_kt']     ?? ''));
    $gt      = trim((string)($filters['gt']        ?? ''));
    $brand   = trim((string)($filters['brand']     ?? ''));
    $uuDai   = trim((string)($filters['uu_dai']    ?? ''));

    $conditions = [
        'sp.TrangThai = :trang_thai_sp',
        'dm.TrangThai = :trang_thai_dm',
    ];
    $params = [
        ':trang_thai_sp' => PRODUCT_STATUS_SELLING,
        ':trang_thai_dm' => CATEGORY_STATUS_VISIBLE,
        ':ton_le_max'    => CLEARANCE_MAX_STOCK,
    ];

    // 1. Từ khóa theo tên sản phẩm.
    if ($keyword !== '') {
        $conditions[] = 'sp.TenSP LIKE :keyword';
        $params[':keyword'] = '%' . $keyword . '%';
    }

    // 2. Danh mục.
    if ($maDM !== '') {
        $conditions[] = 'sp.MaDM = :ma_dm';
        $params[':ma_dm'] = $maDM;
    }

    // 3. Khoảng giá (chỉ áp dụng khi là số >= 0 – giá trị lạ bị bỏ qua).
    if (is_numeric($minPrice) && (float)$minPrice >= 0) {
        $conditions[] = 'sp.GiaBan >= :min_price';
        $params[':min_price'] = (string)(float)$minPrice;
    }
    if (is_numeric($maxPrice) && (float)$maxPrice >= 0) {
        $conditions[] = 'sp.GiaBan <= :max_price';
        $params[':max_price'] = (string)(float)$maxPrice;
    }

    // 4. Màu sắc / Kích cỡ – sản phẩm phải có ít nhất 1 biến thể khớp.
    //    Dùng tên tham số riêng (ex_*) vì cùng tên sẽ xuất hiện 2 lần trong
    //    1 câu lệnh (EXISTS và subquery TongTonKho) – PDO không cho phép lặp.
    $variantSql = '';
    if ($maMau !== '') {
        $variantSql .= ' AND bx.MaMau = :ex_mau';
        $params[':ex_mau'] = $maMau;
    }
    if ($maKT !== '') {
        $variantSql .= ' AND bx.MaKT = :ex_kt';
        $params[':ex_kt'] = $maKT;
    }
    if ($variantSql !== '') {
        $conditions[] = 'EXISTS (SELECT 1 FROM BIENTHE_SANPHAM bx'
            . ' WHERE bx.MaSP = sp.MaSP' . $variantSql . ')';
    }

    // 6. Nhóm Nam / Nữ / Trẻ em (Chặng 9 – mega-menu) – điều kiện dùng chung.
    [$groupSql, $groupParams] = storefrontGroupCondition($gt);
    if ($groupSql !== '') {
        $conditions[] = $groupSql;
        $params += $groupParams;
    }

    // 7. Thương hiệu (Chặng 9): brand=hunter → ThuongHieu LIKE '%hunter%'.
    if ($brand !== '') {
        $conditions[] = 'sp.ThuongHieu LIKE :brand';
        $params[':brand'] = '%' . $brand . '%';
    }

    // 8. Nhóm nhãn nổi bật Storefront (Chặng A 2B).
    if ($uuDai === 'flash_sale') {
        $conditions[] = "sp.MoTa LIKE '[Flash Sale%'";
    } elseif ($uuDai === 'hang_moi') {
        $conditions[] = "sp.MoTa LIKE '[Hàng Mới Về]%'";
    } elseif ($uuDai === 'thanh_ly') {
        // Góc Thanh Lý / Lẻ Size: có tiền tố [Thanh Lý HOẶC sản phẩm thường
        // (KHÔNG phải Flash Sale) có ít nhất 1 biến thể tồn từ 1..CLEARANCE_MAX_STOCK.
        $conditions[] = "(sp.MoTa LIKE '[Thanh Lý%'"
            . " OR (COALESCE(sp.MoTa, '') NOT LIKE '[Flash Sale%'"
            . ' AND EXISTS (SELECT 1 FROM BIENTHE_SANPHAM btl'
            . ' WHERE btl.MaSP = sp.MaSP'
            . ' AND btl.SoLuongTon BETWEEN 1 AND :uu_dai_clearance_max)))';
        $params[':uu_dai_clearance_max'] = CLEARANCE_MAX_STOCK;
    }

    // 5. Tổng tồn kho khả dụng (khớp bộ lọc màu/size nếu có).
    $stockSql = 'COALESCE((SELECT SUM(bx2.SoLuongTon) FROM BIENTHE_SANPHAM bx2'
        . ' WHERE bx2.MaSP = sp.MaSP';
    if ($maMau !== '') {
        $stockSql .= ' AND bx2.MaMau = :stock_mau';
        $params[':stock_mau'] = $maMau;
    }
    if ($maKT !== '') {
        $stockSql .= ' AND bx2.MaKT = :stock_kt';
        $params[':stock_kt'] = $maKT;
    }
    $stockSql .= '), 0) AS TongTonKho';

    // Tổng số đôi thuộc các size "lẻ" (tồn 1..CLEARANCE_MAX_STOCK) của sản phẩm.
    $clearanceStockSql = 'COALESCE((SELECT SUM(btl.SoLuongTon)
                                      FROM BIENTHE_SANPHAM btl
                                     WHERE btl.MaSP = sp.MaSP
                                       AND btl.SoLuongTon BETWEEN 1 AND :ton_le_max), 0) AS TonLeSize';

    $sql = 'SELECT sp.MaSP,
                   sp.MaDM,
                   dm.TenDM,
                   sp.TenSP,
                   sp.ThuongHieu,
                   sp.GiaBan,
                   sp.MoTa,
                   sp.TrangThai,
                   (SELECT ha.DuongDanAnh
                      FROM HINHANH_SANPHAM ha
                     WHERE ha.MaSP = sp.MaSP
                       AND ha.LaAnhDaiDien = 1
                     ORDER BY ha.MaHinhAnh
                     LIMIT 1) AS AnhDaiDien,
                   ' . $stockSql . ',
                   ' . $clearanceStockSql . '
            FROM SANPHAM sp
            JOIN DANHMUC dm ON dm.MaDM = sp.MaDM
            WHERE ' . implode(' AND ', $conditions) . '
            ORDER BY sp.MaSP';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * Danh sách mã Flash Sale đang còn hiệu lực (Chặng A 2B).
 *
 * Sắp xếp theo NgayKetThuc tăng dần → phần tử đầu tiên là mã Flash Sale
 * "gần nhất" dùng cho đồng hồ đếm ngược ở trang chủ. Mỗi mã kèm hạn mức
 * FLASH_SALE_DEFAULT_QUOTA và số lượt đã dùng (HOADON, bỏ đơn Đã hủy).
 *
 * @return array<int, array{MaKM: string, MaCode: string, TenChuongTrinh: string,
 *               LoaiGiam: string, GiaTriGiam: int, NgayBatDau: string,
 *               NgayKetThuc: string, used_count: int, quota: int, remaining: int,
 *               end_ts: int, ended_by_time: bool, ended_by_quota: bool, ended: bool}>
 */
function getFlashSaleCampaigns(PDO $pdo): array
{
    $today = date('Y-m-d');
    $sql = 'SELECT MaKM,
                   MaCode,
                   TenChuongTrinh,
                   LoaiGiam,
                   GiaTriGiam,
                   NgayBatDau,
                   NgayKetThuc
            FROM KHUYENMAI
            WHERE TrangThai = :trang_thai
              AND NgayBatDau <= :hom_nay_bd
              AND NgayKetThuc >= :hom_nay_kt
            ORDER BY NgayKetThuc ASC, MaKM ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':trang_thai'  => PROMO_STATUS_ACTIVE,
        ':hom_nay_bd'  => $today,
        ':hom_nay_kt'  => $today,
    ]);

    $campaigns = [];
    $now       = time();

    foreach ($stmt->fetchAll() as $row) {
        if (!isFlashSalePromoCode((string)$row['MaCode'])) {
            continue;
        }

        $endTs       = strtotime((string)$row['NgayKetThuc'] . ' 23:59:59');
        $endTs       = $endTs === false ? 0 : $endTs;
        $usedCount   = getPromoUsedCount($pdo, (string)$row['MaKM']);
        $endedByTime = ($endTs === 0 || $now > $endTs);
        $endedByQuota = ($usedCount >= FLASH_SALE_DEFAULT_QUOTA);

        $campaigns[] = [
            'MaKM'            => (string)$row['MaKM'],
            'MaCode'          => (string)$row['MaCode'],
            'TenChuongTrinh'  => (string)$row['TenChuongTrinh'],
            'LoaiGiam'        => (string)$row['LoaiGiam'],
            'GiaTriGiam'      => (int)$row['GiaTriGiam'],
            'NgayBatDau'      => (string)$row['NgayBatDau'],
            'NgayKetThuc'     => (string)$row['NgayKetThuc'],
            'used_count'      => $usedCount,
            'quota'           => FLASH_SALE_DEFAULT_QUOTA,
            'remaining'       => max(0, FLASH_SALE_DEFAULT_QUOTA - $usedCount),
            'end_ts'          => $endTs,
            'ended_by_time'   => $endedByTime,
            'ended_by_quota'  => $endedByQuota,
            'ended'           => ($endedByTime || $endedByQuota),
        ];
    }

    return $campaigns;
}

/* ============================================================
 * 8b. LỌC THEO NHÓM Nam / Nữ / Trẻ em (Chặng 9 – mega-menu)
 * ============================================================ */

/**
 * Điều kiện lọc theo nhóm giới tính – dùng CHUNG cho getStorefrontProducts()
 * và các hàm lọc danh mục / màu sắc / kích cỡ theo nhóm.
 *
 *   - nam    : TenSP LIKE '%Nam%'     (không lẫn đồ trẻ em).
 *   - nu     : TenSP LIKE '%Nữ%'.
 *   - tre_em : MaDM = 'DM04' HOẶC ThuongHieu = 'Biti''s Kids' HOẶC TenSP LIKE '%Bé%'.
 *
 * @param string $gt 'nam' | 'nu' | 'tre_em' | '' (rỗng = không lọc nhóm).
 * @return array{0: string, 1: array} [điều kiện SQL (rỗng = bỏ lọc), tham số].
 */
function storefrontGroupCondition(string $gt): array
{
    switch ($gt) {
        case 'nam':
            return ['sp.TenSP LIKE :gt_nam', [':gt_nam' => '%Nam%']];

        case 'nu':
            return ['sp.TenSP LIKE :gt_nu', [':gt_nu' => '%Nữ%']];

        case 'tre_em':
            return [
                "(sp.MaDM = 'DM04' OR sp.ThuongHieu = :gt_kids OR sp.TenSP LIKE :gt_be)",
                [':gt_kids' => 'Biti\'s Kids', ':gt_be' => '%Bé%'],
            ];

        default:
            return ['', []];
    }
}

/**
 * Danh mục ĐANG CÓ sản phẩm bán trong nhóm Nam / Nữ / Trẻ em (Chặng 9) –
 * dùng cho mega-menu trong header_client.php và bộ lọc sidebar.
 *
 * $gt rỗng → trả về toàn bộ danh mục đang hiển thị (như getCategories()).
 *
 * @return array Each row: MaDM, TenDM, MoTa, TrangThai, SoLuongSP
 *               (SoLuongSP chỉ đếm sản phẩm đang bán trong nhóm).
 */
function getCategoriesByGroup(PDO $pdo, string $gt): array
{
    [$groupSql, $groupParams] = storefrontGroupCondition($gt);
    if ($groupSql === '') {
        return getCategories($pdo, CATEGORY_STATUS_VISIBLE);
    }

    $sql = 'SELECT dm.MaDM,
                   dm.TenDM,
                   dm.MoTa,
                   dm.TrangThai,
                   COUNT(sp.MaSP) AS SoLuongSP
            FROM DANHMUC dm
            JOIN SANPHAM sp ON sp.MaDM = dm.MaDM
            WHERE dm.TrangThai = :trang_thai_dm
              AND sp.TrangThai = :trang_thai_sp
              AND ' . $groupSql . '
            GROUP BY dm.MaDM, dm.TenDM, dm.MoTa, dm.TrangThai
            ORDER BY dm.MaDM';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':trang_thai_dm' => CATEGORY_STATUS_VISIBLE,
        ':trang_thai_sp' => PRODUCT_STATUS_SELLING,
    ] + $groupParams);

    return $stmt->fetchAll();
}

/**
 * Màu sắc CÓ biến thể của sản phẩm đang bán trong nhóm Nam / Nữ / Trẻ em
 * (Chặng 9) – vào mục "Nữ" sẽ không thấy màu chỉ có ở giày nam / trẻ em.
 *
 * $gt rỗng → trả về toàn bộ màu (như getColors()).
 *
 * @return array Each row: MaMau, TenMau, SoLuongBienThe (trong nhóm).
 */
function getColorsByGroup(PDO $pdo, string $gt): array
{
    [$groupSql, $groupParams] = storefrontGroupCondition($gt);
    if ($groupSql === '') {
        return getColors($pdo);
    }

    $sql = 'SELECT ms.MaMau,
                   ms.TenMau,
                   COUNT(bt.MaBienThe) AS SoLuongBienThe
            FROM MAUSAC ms
            JOIN BIENTHE_SANPHAM bt ON bt.MaMau = ms.MaMau
            JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
            JOIN DANHMUC dm ON dm.MaDM = sp.MaDM
            WHERE dm.TrangThai = :trang_thai_dm
              AND sp.TrangThai = :trang_thai_sp
              AND ' . $groupSql . '
            GROUP BY ms.MaMau, ms.TenMau
            ORDER BY ms.MaMau';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':trang_thai_dm' => CATEGORY_STATUS_VISIBLE,
        ':trang_thai_sp' => PRODUCT_STATUS_SELLING,
    ] + $groupParams);

    return $stmt->fetchAll();
}

/**
 * Kích cỡ CÓ biến thể của sản phẩm đang bán trong nhóm Nam / Nữ / Trẻ em
 * (Chặng 9) – vào mục "Nam" sẽ không thấy size trẻ em 30–34.
 *
 * $gt rỗng → trả về toàn bộ size (như getSizes()).
 *
 * @return array Each row: MaKT, TenKT, SoLuongBienThe (trong nhóm).
 */
function getSizesByGroup(PDO $pdo, string $gt): array
{
    [$groupSql, $groupParams] = storefrontGroupCondition($gt);
    if ($groupSql === '') {
        return getSizes($pdo);
    }

    $sql = 'SELECT kt.MaKT,
                   kt.TenKT,
                   COUNT(bt.MaBienThe) AS SoLuongBienThe
            FROM KICHTHUOC kt
            JOIN BIENTHE_SANPHAM bt ON bt.MaKT = kt.MaKT
            JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
            JOIN DANHMUC dm ON dm.MaDM = sp.MaDM
            WHERE dm.TrangThai = :trang_thai_dm
              AND sp.TrangThai = :trang_thai_sp
              AND ' . $groupSql . '
            GROUP BY kt.MaKT, kt.TenKT
            ORDER BY CAST(kt.TenKT AS DECIMAL(10,2)), kt.MaKT';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':trang_thai_dm' => CATEGORY_STATUS_VISIBLE,
        ':trang_thai_sp' => PRODUCT_STATUS_SELLING,
    ] + $groupParams);

    return $stmt->fetchAll();
}

/* ============================================================
 * 9. CHI TIẾT SẢN PHẨM – Biến thể theo Màu/Size (US05)
 * ============================================================ */

/**
 * Tìm biến thể của 1 sản phẩm theo đúng cặp Màu sắc + Kích cỡ.
 * Dùng cho trang chi tiết sản phẩm và endpoint api/check_variant.php.
 *
 * @return array{MaBienThe: string, MaSKU: string, SoLuongTon: int}|false
 *         false nếu không tồn tại biến thể cho cặp Màu–Size này
 *         (hoặc tham số bắt buộc bị bỏ trống).
 */
function getVariantByAttributes(PDO $pdo, string $maSP, string $maMau, string $maKT)
{
    $maSP  = trim($maSP);
    $maMau = trim($maMau);
    $maKT  = trim($maKT);

    if ($maSP === '' || $maMau === '' || $maKT === '') {
        return false;
    }

    $sql = 'SELECT bt.MaBienThe,
                   bt.MaSKU,
                   bt.SoLuongTon
            FROM BIENTHE_SANPHAM bt
            WHERE bt.MaSP = :ma_sp
              AND bt.MaMau = :ma_mau
              AND bt.MaKT = :ma_kt
            LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':ma_sp'  => $maSP,
        ':ma_mau' => $maMau,
        ':ma_kt'  => $maKT,
    ]);

    $row = $stmt->fetch();

    return $row === false ? false : $row;
}

/**
 * Danh sách Màu sắc CÓ biến thể của riêng 1 sản phẩm
 * (khác getColors() – hàm đó lấy toàn bộ màu trong hệ thống).
 *
 * @return array Each row: MaMau, TenMau – sắp xếp theo MaMau.
 */
function getColorsByProduct(PDO $pdo, string $maSP): array
{
    $maSP = trim($maSP);
    if ($maSP === '') {
        return [];
    }

    $sql = 'SELECT DISTINCT ms.MaMau, ms.TenMau
            FROM BIENTHE_SANPHAM bt
            JOIN MAUSAC ms ON ms.MaMau = bt.MaMau
            WHERE bt.MaSP = :ma_sp
            ORDER BY ms.MaMau';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':ma_sp' => $maSP]);

    return $stmt->fetchAll();
}

/**
 * Danh sách Kích cỡ CÓ biến thể của riêng 1 sản phẩm,
 * sắp xếp tăng dần theo giá trị số của size (34 → 40).
 *
 * @return array Each row: MaKT, TenKT.
 */
function getSizesByProduct(PDO $pdo, string $maSP): array
{
    $maSP = trim($maSP);
    if ($maSP === '') {
        return [];
    }

    $sql = 'SELECT DISTINCT kt.MaKT, kt.TenKT
            FROM BIENTHE_SANPHAM bt
            JOIN KICHTHUOC kt ON kt.MaKT = bt.MaKT
            WHERE bt.MaSP = :ma_sp
            ORDER BY CAST(kt.TenKT AS DECIMAL(10,2)), kt.MaKT';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':ma_sp' => $maSP]);

    return $stmt->fetchAll();
}

/* ============================================================
 * 10. TÌM NHANH TẠI QUẦY POS (US14)
 * ============================================================ */

/**
 * Tìm nhanh biến thể SKU tại quầy POS (US14) – dùng cho api/pos_search.php.
 *
 * Truy vấn theo MaSKU hoặc TenSP (LIKE '%từ khóa%'), CHỈ trả về biến thể
 * còn tồn kho (SoLuongTon > 0) để nhân viên không chọn phải hàng hết.
 * Khớp đúng MaSKU được đẩy lên đầu, giới hạn 20 kết quả.
 *
 * @return array Each row: MaBienThe, MaSKU, TenSP, TenMau, TenKT,
 *               GiaBan (int, ĐÃ gồm VAT 8%), SoLuongTon (int).
 */
function searchSkuForPos(PDO $pdo, string $keyword): array
{
    $keyword = trim($keyword);
    if ($keyword === '') {
        return [];
    }

    // Tách tham số LIKE và EQUAL (PDO_ATTR_EMULATE_PREPARES = false nên
    // không dùng lại cùng 1 tên tham số trong 1 câu).
    $sql = 'SELECT bt.MaBienThe,
                   bt.MaSKU,
                   sp.TenSP,
                   ms.TenMau,
                   kt.TenKT,
                   sp.GiaBan,
                   bt.SoLuongTon
            FROM BIENTHE_SANPHAM bt
            JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
            JOIN MAUSAC ms ON ms.MaMau = bt.MaMau
            JOIN KICHTHUOC kt ON kt.MaKT = bt.MaKT
            WHERE bt.SoLuongTon > 0
              AND (bt.MaSKU LIKE :kw_like1 OR sp.TenSP LIKE :kw_like2)
            ORDER BY (bt.MaSKU = :kw_exact) DESC, sp.TenSP, bt.MaSKU
            LIMIT 20';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':kw_like1' => '%' . $keyword . '%',
        ':kw_like2' => '%' . $keyword . '%',
        ':kw_exact' => $keyword,
    ]);

    $rows = $stmt->fetchAll();

    // DECIMAL(18,0) trả về chuỗi từ PDO – đưa về int cho JSON phía client.
    foreach ($rows as &$row) {
        $row['GiaBan']     = (int)$row['GiaBan'];
        $row['SoLuongTon'] = (int)$row['SoLuongTon'];
    }
    unset($row);

    return $rows;
}

<?php
/**
 * admin/products.php (US12 & US13)
 *
 * US12 – Danh sách sản phẩm gốc: ảnh đại diện, danh mục, giá niêm yết,
 *        tổng tồn kho và số biến thể; tìm theo tên giày / mã SKU, lọc danh mục.
 * US13 – Tra cứu nhanh giá bán và tồn kho theo tên giày, mã SKU, màu, size.
 *
 * Phân quyền giao diện:
 *   CV01 (Quản lý) : thấy nút "Thêm sản phẩm mới" và "Sửa / Quản lý SKU".
 *   CV02, CV03     : chỉ xem (Read-only) – không thấy nút thao tác nào.
 *   Trang vẫn chặn truy cập theo requireRole (CV01/CV02/CV03 mới vào được).
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/product_model.php';

// US12/US13: Quản lý (CV01), Thu ngân (CV02), Nhân viên bán hàng (CV03).
requireRole([ROLE_ADMIN, ROLE_CASHIER, ROLE_SALES]);

// Chỉ Quản lý cửa hàng được thao tác thêm/sửa.
$isCv01 = (($_SESSION['ma_cv'] ?? '') === ROLE_ADMIN);

$allowedTabs = ['sanpham', 'traucuu'];
$tab = (string)($_GET['tab'] ?? 'sanpham');
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'sanpham';
}

// Tham số tìm kiếm / lọc (GET).
$kw  = trim((string)($_GET['kw'] ?? ''));
$dm  = trim((string)($_GET['dm'] ?? ''));
$mau = trim((string)($_GET['mau'] ?? ''));
$kt  = trim((string)($_GET['kt'] ?? ''));

// Nạp dữ liệu theo tab đang mở.
$categories = [];
$colors     = [];
$sizes      = [];
$products   = [];
$variants   = [];

if ($tab === 'sanpham') {
    $products   = getProductsWithSummary($pdo, $kw, $dm);
    $categories = getCategories($pdo);
} else {
    $variants = searchVariantsQuick($pdo, $kw, $mau, $kt);
    $colors   = getColors($pdo);
    $sizes    = getSizes($pdo);
}

$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

/**
 * Đánh dấu tồn kho theo ngưỡng LOW_STOCK_THRESHOLD (hằng số trong config/constants.php).
 * Trả về [text, class] để gắn badge.
 */
if (!function_exists('stockBadge')) {
    function stockBadge(int $soLuongTon, int $soBienThe): array
    {
        if ($soBienThe === 0) {
            return ['Chưa có biến thể', 'badge-status--muted'];
        }
        if ($soLuongTon <= 0) {
            return ['Hết hàng', 'badge-status--danger'];
        }
        if ($soLuongTon <= LOW_STOCK_THRESHOLD) {
            return ['Còn ' . $soLuongTon, 'badge-status--warning'];
        }

        return ['Còn ' . $soLuongTon, 'badge-status--success'];
    }
}

/**
 * Đường dẫn URL tới ảnh trong thư mục assets/images/ (chỉ nhận ảnh nội bộ).
 * Chỉ nhận đuôi ảnh hợp lệ (.jpg / .jpeg / .png / .webp).
 * Trả về chuỗi rỗng nếu đường dẫn trỏ ra ngoài thư mục ảnh.
 */
if (!function_exists('productImageUrl')) {
    function productImageUrl(?string $duongDan): string
    {
        if ($duongDan === null || $duongDan === '') {
            return '';
        }
        if (strpos($duongDan, 'assets/images/') !== 0 || strpos($duongDan, '..') !== false) {
            return '';
        }

        $ext = strtolower((string)pathinfo($duongDan, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return '';
        }

        return BASE_URL . '/' . $duongDan;
    }
}

$tabSanPhamUrl = BASE_URL . '/admin/products.php?'
    . http_build_query(array_filter(['tab' => 'sanpham', 'kw' => $kw], static fn ($v) => $v !== ''));
$tabTraCuuUrl  = BASE_URL . '/admin/products.php?'
    . http_build_query(array_filter(['tab' => 'traucuu', 'kw' => $kw], static fn ($v) => $v !== ''));

$pageTitle = 'Sản phẩm & Kho hàng';
require_once __DIR__ . '/../includes/header_admin.php';
?>

<h1 class="admin-page-title"><i class="bi bi-box-seam me-2"></i>Sản phẩm &amp; Kho hàng</h1>

<?php if ($flashSuccess !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle-fill me-1"></i><?= e($flashSuccess) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<?php if ($flashError !== ''): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-1"></i><?= e($flashError) ?>
    </div>
<?php endif; ?>

<!-- 2 tab: Danh sách sản phẩm (US12) | Tra cứu nhanh (US13) -->
<ul class="nav nav-tabs mb-4" role="tablist">
    <li class="nav-item" role="presentation">
        <a class="nav-link<?= $tab === 'sanpham' ? ' active' : '' ?>" href="<?= e($tabSanPhamUrl) ?>">
            <i class="bi bi-box-seam me-1"></i>Danh sách sản phẩm
        </a>
    </li>
    <li class="nav-item" role="presentation">
        <a class="nav-link<?= $tab === 'traucuu' ? ' active' : '' ?>" href="<?= e($tabTraCuuUrl) ?>">
            <i class="bi bi-search me-1"></i>Tra cứu nhanh
        </a>
    </li>
</ul>

<?php /* ================= TAB 1: DANH SÁCH SẢN PHẨM (US12) ================= */ ?>
<?php if ($tab === 'sanpham'): ?>

    <!-- Thanh tìm kiếm & lọc nhanh -->
    <form method="get" action="<?= e(BASE_URL) ?>/admin/products.php" class="mb-4">
        <input type="hidden" name="tab" value="sanpham">
        <div class="row g-3 align-items-end">
            <div class="col-md-5">
                <label class="form-label" for="kw">Tìm theo tên giày hoặc mã sản phẩm</label>
                <input class="form-control" type="text" id="kw" name="kw" value="<?= e($kw) ?>"
                       placeholder="VD: Hunter, DSM075033DEN39">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="dm">Danh mục</label>
                <select class="form-select" id="dm" name="dm">
                    <option value="">-- Tất cả danh mục --</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= e($cat['MaDM']) ?>"<?= $dm === $cat['MaDM'] ? ' selected' : '' ?>>
                            <?= e($cat['TenDM']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-bitis"><i class="bi bi-search me-1"></i>Tìm kiếm</button>
                <a class="btn btn-outline-secondary" href="<?= e($tabSanPhamUrl) ?>">Đặt lại</a>
                <?php if ($isCv01): ?>
                    <a class="btn btn-success" href="<?= e(BASE_URL) ?>/admin/product_form.php">
                        <i class="bi bi-plus-lg me-1"></i>Thêm sản phẩm mới
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </form>

    <p class="text-muted small mb-3">
        Giá niêm yết <strong>đã bao gồm thuế GTGT 8%</strong>. Tổng tồn kho = tổng <code>SoLuongTon</code>
        của tất cả biến thể sản phẩm.
    </p>

    <div class="admin-table table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Mã SP</th>
                    <th style="width: 74px;">Ảnh</th>
                    <th>Tên sản phẩm</th>
                    <th>Danh mục</th>
                    <th>Giá niêm yết (VAT)</th>
                    <th class="text-center">Tồn kho</th>
                    <th class="text-center">Biến thể</th>
                    <th>Trạng thái</th>
                    <?php if ($isCv01): ?>
                        <th style="min-width: 190px;">Thao tác</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if ($products === []): ?>
                    <tr>
                        <td colspan="<?= $isCv01 ? 9 : 8 ?>" class="text-center text-muted py-4">
                            <?= $kw !== '' || $dm !== ''
                                ? 'Không tìm thấy sản phẩm nào khớp điều kiện tìm kiếm.'
                                : 'Chưa có sản phẩm nào.' ?>
                        </td>
                    </tr>
                <?php endif; ?>

                <?php foreach ($products as $p): ?>
                    <?php
                    $soBienThe = (int)$p['SoLuongBienThe'];
                    $tongTon   = (int)$p['TongTon'];
                    [$stockText, $stockClass] = stockBadge($tongTon, $soBienThe);
                    $anhUrl = productImageUrl($p['AnhDaiDien'] ?? null);
                    $isSelling = $p['TrangThai'] === PRODUCT_STATUS_SELLING;
                    ?>
                    <tr>
                        <td><span class="fw-semibold"><?= e($p['MaSP']) ?></span></td>
                        <td>
                            <?php if ($anhUrl !== ''): ?>
                                <img src="<?= e($anhUrl) ?>" alt="<?= e($p['TenSP']) ?>"
                                     class="rounded border product-thumb">
                            <?php else: ?>
                                <span class="d-inline-flex align-items-center justify-content-center rounded border bg-light text-muted"
                                      style="width: 56px; height: 56px;">
                                    <i class="bi bi-image"></i>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="fw-semibold"><?= e($p['TenSP']) ?></div>
                            <div class="text-muted small"><?= e($p['ThuongHieu']) ?></div>
                        </td>
                        <td><?= e($p['TenDM']) ?></td>
                        <td class="fw-semibold text-nowrap"><?= e(formatVND($p['GiaBan'])) ?></td>
                        <td class="text-center">
                            <span class="badge-status <?= e($stockClass) ?>"><?= e($stockText) ?></span>
                        </td>
                        <td class="text-center"><?= $soBienThe ?></td>
                        <td>
                            <span class="badge-status <?= $isSelling ? 'badge-status--success' : 'badge-status--muted' ?>">
                                <?= e($p['TrangThai']) ?>
                            </span>
                        </td>
                        <?php if ($isCv01): ?>
                            <td>
                                <a class="btn btn-sm btn-outline-primary"
                                   href="<?= e(BASE_URL) ?>/admin/product_form.php?ma_sp=<?= rawurlencode($p['MaSP']) ?>">
                                    <i class="bi bi-pencil-square"></i> Sửa / Quản lý biến thể
                                </a>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php /* ================= TAB 2: TRA CỨU NHANH (US13) ================= */ ?>
<?php else: ?>

    <!-- Thanh tra cứu: tên giày, mã SKU, màu sắc, kích cỡ -->
    <form method="get" action="<?= e(BASE_URL) ?>/admin/products.php" class="mb-4">
        <input type="hidden" name="tab" value="traucuu">
        <div class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label" for="kw">Tên giày hoặc mã sản phẩm</label>
                <input class="form-control" type="text" id="kw" name="kw" value="<?= e($kw) ?>"
                       placeholder="VD: Hunter, BEW006600TRG38">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="mau">Màu sắc</label>
                <select class="form-select" id="mau" name="mau">
                    <option value="">-- Tất cả màu --</option>
                    <?php foreach ($colors as $color): ?>
                        <option value="<?= e($color['MaMau']) ?>"<?= $mau === $color['MaMau'] ? ' selected' : '' ?>>
                            <?= e($color['TenMau']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="kt">Kích cỡ</label>
                <select class="form-select" id="kt" name="kt">
                    <option value="">-- Tất cả size --</option>
                    <?php foreach ($sizes as $size): ?>
                        <option value="<?= e($size['MaKT']) ?>"<?= $kt === $size['MaKT'] ? ' selected' : '' ?>>
                            <?= e($size['TenKT']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-bitis"><i class="bi bi-search me-1"></i>Tra cứu</button>
                <a class="btn btn-outline-secondary" href="<?= e($tabTraCuuUrl) ?>">Đặt lại</a>
            </div>
        </div>
    </form>

    <div class="d-flex flex-wrap gap-2 mb-3">
        <span class="badge-status badge-status--primary">Giá đã bao gồm thuế GTGT 8%</span>
        <span class="badge-status badge-status--success">Còn &gt; <?= (int)LOW_STOCK_THRESHOLD ?> đôi</span>
        <span class="badge-status badge-status--warning">Còn ≤ <?= (int)LOW_STOCK_THRESHOLD ?> đôi (sắp hết)</span>
        <span class="badge-status badge-status--danger">Hết hàng</span>
    </div>

    <div class="admin-table table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Mã sản phẩm</th>
                    <th>Tên sản phẩm</th>
                    <th>Danh mục</th>
                    <th>Màu</th>
                    <th class="text-center">Size</th>
                    <th>Giá niêm yết (VAT)</th>
                    <th class="text-center">Tồn kho</th>
                    <th>Trạng thái SP</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($variants === []): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">
                            <?= $kw !== '' || $mau !== '' || $kt !== ''
                                ? 'Không tìm thấy biến thể nào khớp điều kiện tra cứu.'
                                : 'Chưa có biến thể nào.' ?>
                        </td>
                    </tr>
                <?php endif; ?>

                <?php foreach ($variants as $v): ?>
                    <?php
                    $soLuong = (int)$v['SoLuongTon'];
                    if ($soLuong <= 0) {
                        $stockText = 'Hết hàng';
                        $stockClass = 'badge-status--danger';
                    } elseif ($soLuong <= LOW_STOCK_THRESHOLD) {
                        $stockText = 'Còn ' . $soLuong;
                        $stockClass = 'badge-status--warning';
                    } else {
                        $stockText = 'Còn ' . $soLuong;
                        $stockClass = 'badge-status--success';
                    }
                    $isSelling = $v['TrangThaiSP'] === PRODUCT_STATUS_SELLING;
                    ?>
                    <tr>
                        <td><span class="fw-semibold"><?= e($v['MaSKU']) ?></span></td>
                        <td>
                            <div class="fw-semibold"><?= e($v['TenSP']) ?></div>
                            <div class="text-muted small">Mã SP: <?= e($v['MaSP']) ?></div>
                        </td>
                        <td><?= e($v['TenDM']) ?></td>
                        <td><?= e($v['TenMau']) ?></td>
                        <td class="text-center"><?= e($v['TenKT']) ?></td>
                        <td class="fw-semibold text-nowrap"><?= e(formatVND($v['GiaBan'])) ?></td>
                        <td class="text-center">
                            <span class="badge-status <?= e($stockClass) ?>"><?= e($stockText) ?></span>
                        </td>
                        <td>
                            <span class="badge-status <?= $isSelling ? 'badge-status--success' : 'badge-status--muted' ?>">
                                <?= e($v['TrangThaiSP']) ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <p class="text-muted small mt-3">
        <i class="bi bi-info-circle me-1"></i>Chức năng tra cứu chỉ mang tính xem (Read-only).
        Tồn kho thay đổi qua Bán hàng POS, Xác nhận đơn Online, Nhập kho và Kiểm kê.
    </p>

<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer_admin.php'; ?>

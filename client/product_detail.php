<?php
/**
 * client/product_detail.php (US05 – Sprint 2)
 * Trang chi tiết sản phẩm: xem ảnh theo màu, chọn Màu sắc + Kích cỡ để nhận
 * mã SKU và tồn kho thực tế (gọi api/check_variant.php qua product_variant.js).
 *
 * Giá bán hiển thị ĐÃ bao gồm thuế GTGT 8%.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../models/product_model.php';

/* ------------------------------------------------------------
 * 1. Nhận mã sản phẩm (?id=SP001 – lấy từ link trên trang US04)
 * ------------------------------------------------------------ */
$maSP = trim((string)($_GET['id'] ?? ''));
if ($maSP === '') {
    header('Location: ' . BASE_URL . '/client/index.php');
    exit;
}

$prod = getProductById($pdo, $maSP);

// Không thấy sản phẩm → 404 (vẫn render khung để có link quay lại).
if ($prod === null) {
    http_response_code(404);
}

$pageTitle = $prod !== null
    ? $prod['TenSP'] . ' – Biti\'s Store Huế 2'
    : 'Không tìm thấy sản phẩm';

/* ------------------------------------------------------------
 * 2. Nạp dữ liệu cho trang
 * ------------------------------------------------------------ */
$images   = $prod !== null ? getImagesByProduct($pdo, $maSP) : [];
$colors   = $prod !== null ? getColorsByProduct($pdo, $maSP) : [];
$sizes    = $prod !== null ? getSizesByProduct($pdo, $maSP) : [];
$variants = $prod !== null ? getVariantsByProduct($pdo, $maSP) : [];

// Danh sách URL ảnh thật (bỏ qua đường dẫn trỏ ra file không tồn tại).
$imageRows = [];
foreach ($images as $img) {
    $url = getProductImageUrl($img['DuongDanAnh'] ?? null);
    if ($url === '') {
        continue;
    }
    $imageRows[] = [
        'url'      => $url,
        'maMau'    => $img['MaMau'],
        'tenMau'   => $img['TenMau'],
        'isCover'  => (int)$img['LaAnhDaiDien'] === 1,
    ];
}

$coverUrl = '';
foreach ($imageRows as $row) {
    if ($row['isCover']) {
        $coverUrl = $row['url'];
        break;
    }
}
if ($coverUrl === '' && $imageRows !== []) {
    $coverUrl = $imageRows[0]['url'];
}

// Các cặp Màu–Size hợp lệ để JS bật/tắt nút lựa chọn.
$comboList = [];
foreach ($variants as $v) {
    $comboList[] = $v['MaMau'] . ':' . $v['MaKT'];
}
$comboStr = implode(',', $comboList);

// Tổng tồn kho của toàn bộ biến thể.
$totalStock = 0;
foreach ($variants as $v) {
    $totalStock += (int)$v['SoLuongTon'];
}

// Trạng thái bán: sản phẩm Tạm ẩn hoặc chưa có biến thể → chặn thêm giỏ hàng.
$isSelling   = $prod !== null && $prod['TrangThai'] === PRODUCT_STATUS_SELLING;
$hasVariant  = ($colors !== [] && $sizes !== []);
$buyBlocked  = ($prod === null || !$isSelling || !$hasVariant);

require_once __DIR__ . '/../includes/header_client.php';
?>

<?php if ($prod === null): ?>
    <!-- ========== SẢN PHẨM KHÔNG TỒN TẠI ========== -->
    <section class="card border my-5">
        <div class="card-body text-center py-5">
            <i class="bi bi-emoji-frown fs-1 text-muted d-block mb-3"></i>
            <h1 class="h4 fw-bold">Không tìm thấy sản phẩm</h1>
            <p class="text-muted mb-4">
                Sản phẩm với mã <code><?= e($maSP) ?></code> không tồn tại hoặc đã bị xóa.
            </p>
            <a class="btn btn-bitis" href="<?= e(BASE_URL) ?>/client/index.php">
                <i class="bi bi-arrow-left me-1"></i>Về trang chủ
            </a>
        </div>
    </section>

<?php else: ?>

    <!-- ========== BREADCRUMB ========== -->
    <nav aria-label="breadcrumb" class="mt-4 mb-3">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item">
                <a href="<?= e(BASE_URL) ?>/client/index.php">Trang chủ</a>
            </li>
            <li class="breadcrumb-item">
                <a href="<?= e(BASE_URL) ?>/client/index.php?dm=<?= rawurlencode($prod['MaDM']) ?>">
                    <?= e($prod['TenDM']) ?>
                </a>
            </li>
            <li class="breadcrumb-item active" aria-current="page"><?= e($prod['TenSP']) ?></li>
        </ol>
    </nav>

    <!-- ========== KHỐI TƯƠNG TÁC MÀU / SIZE / TỒN KHO ========== -->
    <div id="product-variant"
         data-ma-sp="<?= e($prod['MaSP']) ?>"
         data-url-check="<?= e(BASE_URL) ?>/api/check_variant.php"
         data-combos="<?= e($comboStr) ?>"
         data-buy-blocked="<?= $buyBlocked ? '1' : '0' ?>">

        <div class="row g-4 mb-5">
            <!-- ---------- CỘT TRÁI: ẢNH ---------- -->
            <div class="col-lg-6">
                <?php if ($coverUrl !== ''): ?>
                    <img id="anh_chinh"
                         class="rounded border w-100 bg-light"
                         style="aspect-ratio: 4 / 3; object-fit: cover;"
                         src="<?= e($coverUrl) ?>"
                         data-cover-src="<?= e($coverUrl) ?>"
                         alt="<?= e($prod['TenSP']) ?>">
                <?php else: ?>
                    <!-- Chưa có file ảnh thật → ô placeholder (không tạo request 404). -->
                    <div id="anh_chinh"
                         class="rounded border bg-light text-muted d-flex align-items-center justify-content-center w-100"
                         style="aspect-ratio: 4 / 3;">
                        <div class="text-center">
                            <i class="bi bi-image fs-1 d-block"></i>
                            <small>Chưa có ảnh sản phẩm</small>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($imageRows !== []): ?>
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <?php foreach ($imageRows as $row): ?>
                            <button type="button"
                                    class="js-thumb btn p-0 border rounded position-relative"
                                    data-ma-mau="<?= $row['maMau'] !== null ? e($row['maMau']) : '' ?>"
                                    data-src="<?= e($row['url']) ?>"
                                    title="<?= $row['maMau'] !== null ? 'Ảnh màu ' . e($row['tenMau']) : 'Ảnh sản phẩm' ?>">
                                <img src="<?= e($row['url']) ?>"
                                     alt="<?= $row['maMau'] !== null ? e($row['tenMau']) : e($prod['TenSP']) ?>"
                                     style="width: 72px; height: 72px; object-fit: cover; display: block;">
                                <?php if ($row['isCover']): ?>
                                    <span class="position-absolute top-0 start-0 badge text-bg-primary small">Ảnh chính</span>
                                <?php endif; ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- ---------- CỘT PHẢI: THÔNG TIN + LỰA CHỌN ---------- -->
            <div class="col-lg-6">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <span class="text-muted fw-semibold"><?= e($prod['ThuongHieu']) ?></span>
                    <span class="badge text-bg-light border"><?= e($prod['TenDM']) ?></span>
                    <span class="badge <?= $isSelling ? 'text-bg-success' : 'text-bg-secondary' ?>">
                        <?= e($prod['TrangThai']) ?>
                    </span>
                </div>

                <h1 class="h3 fw-bold mb-2"><?= e($prod['TenSP']) ?></h1>

                <div class="d-flex flex-wrap align-items-baseline gap-3 mb-1">
                    <span class="fs-3 fw-bold text-primary"><?= e(formatVND($prod['GiaBan'])) ?></span>
                    <span class="text-muted small">Giá đã bao gồm thuế GTGT 8%</span>
                </div>

                <?php if ($prod['MoTa'] !== null && $prod['MoTa'] !== ''): ?>
                    <p class="text-muted mb-3"><?= nl2br(e($prod['MoTa'])) ?></p>
                <?php endif; ?>

                <div class="d-flex flex-wrap gap-3 small text-muted mb-3">
                    <span><i class="bi bi-upc me-1"></i>Mã SP: <strong><?= e($prod['MaSP']) ?></strong></span>
                    <span><i class="bi bi-box-seam me-1"></i>Tổng tồn: <strong><?= $totalStock ?></strong> đôi</span>
                    <span><i class="bi bi-arrow-repeat me-1"></i>Đổi trả trong <?= (int)RETURN_DAYS_LIMIT ?> ngày</span>
                </div>

                <hr>

                <?php if (!$hasVariant): ?>
                    <div class="alert alert-warning" role="alert">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        Sản phẩm chưa có biến thể Màu sắc / Kích cỡ nên chưa thể mua.
                    </div>
                <?php endif; ?>

                <!-- ---------- CHỌN MÀU SẮC ---------- -->
                <div class="mb-3">
                    <div class="option-label">Màu sắc</div>
                    <?php if ($colors === []): ?>
                        <span class="text-muted">Chưa có màu nào.</span>
                    <?php else: ?>
                        <?php foreach ($colors as $color): ?>
                            <button type="button"
                                    class="btn-pill-option js-color"
                                    data-ma-mau="<?= e($color['MaMau']) ?>"
                                    aria-pressed="false">
                                <?= e($color['TenMau']) ?>
                            </button>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- ---------- CHỌN KÍCH CỠ ---------- -->
                <div class="mb-3">
                    <div class="option-label">Kích cỡ (Size)</div>
                    <?php if ($sizes === []): ?>
                        <span class="text-muted">Chưa có size nào.</span>
                    <?php else: ?>
                        <?php foreach ($sizes as $size): ?>
                            <button type="button"
                                    class="btn-pill-option js-size"
                                    data-ma-kt="<?= e($size['MaKT']) ?>"
                                    aria-pressed="false">
                                <?= e($size['TenKT']) ?>
                            </button>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- ---------- MÃ SKU + TỒN KHO TỨC THÌ ---------- -->
                <div class="border rounded p-3 mb-3 bg-light">
                    <div class="row g-2 align-items-center">
                        <div class="col-auto">
                            <span class="option-label mb-0">Mã SKU:</span>
                        </div>
                        <div class="col">
                            <code id="sku_hien_thi" class="fs-6">—</code>
                        </div>
                        <div class="col-auto">
                            <span class="option-label mb-0">Tồn kho:</span>
                        </div>
                        <div class="col-auto">
                            <span id="ton_kho_hien_thi" class="text-muted">Chọn Màu sắc và Kích cỡ</span>
                        </div>
                    </div>
                </div>

                <?php if (!$isSelling): ?>
                    <div class="alert alert-secondary py-2" role="alert">
                        <i class="bi bi-eye-slash me-1"></i>
                        Sản phẩm đang <strong><?= e($prod['TrangThai']) ?></strong> – chưa thể thêm vào giỏ hàng.
                        (Bạn vẫn có thể xem ảnh, chọn Màu/Size để kiểm tra mã SKU và tồn kho.)
                    </div>
                <?php endif; ?>

                <!-- ---------- THÊM VÀO GIỎ HÀNG (US06: AJAX qua api/cart_action.php) ---------- -->
                <form method="post" action="<?= e(BASE_URL) ?>/client/cart.php"
                      id="form_them_gio_hang" class="mb-3">
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="ma_sp" value="<?= e($prod['MaSP']) ?>">
                    <input type="hidden" name="ma_mau" id="ma_mau_chon" value="">
                    <input type="hidden" name="ma_kt" id="ma_kt_chon" value="">
                    <input type="hidden" name="ma_bien_the" id="ma_bien_the" value="">

                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <label class="visually-hidden" for="so_luong">Số lượng</label>
                        <input type="number" class="form-control w-auto" id="so_luong" name="so_luong"
                               value="1" min="1" step="1" inputmode="numeric"
                               style="width: 92px;" aria-label="Số lượng">

                        <button type="submit" class="btn btn-cta btn-lg"
                                id="btn_them_gio_hang"<?= $buyBlocked ? ' disabled' : '' ?>>
                            <i class="bi bi-bag-plus me-1"></i>Thêm vào giỏ hàng
                        </button>
                    </div>
                    <!-- Thông báo thêm giỏ hàng do cart.js hiển thị -->
                    <div id="cart_feedback" class="mt-2" aria-live="polite"></div>
                    <div class="form-text mt-2">
                        Chọn <strong>Màu sắc</strong> và <strong>Kích cỡ</strong> để hiển thị mã SKU,
                        tồn kho thực tế và bật nút mua hàng.
                    </div>
                </form>
            </div>
        </div>
    </div><!-- /#product-variant -->

<?php endif; ?>

<script src="<?= e(BASE_URL) ?>/assets/js/product_variant.js" defer></script>
<script src="<?= e(BASE_URL) ?>/assets/js/cart.js" defer></script>

<?php require_once __DIR__ . '/../includes/footer_client.php'; ?>

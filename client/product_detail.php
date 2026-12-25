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

// Bóc nhãn kỹ thuật [...] khỏi MoTa (Chặng A 2B) – chỉ hiển thị mô tả sạch.
$badgeMeta       = parseProductBadgeMeta($prod !== null ? ($prod['MoTa'] ?? null) : null);
$badgeType       = (string)$badgeMeta['type'];
$discountPct     = (int)$badgeMeta['discount_pct'];
$cleanDescription = trim((string)$badgeMeta['clean_description']);
$isSaleBadge     = in_array($badgeType, ['flash_sale', 'clearance'], true);
$displayOriginal = 0;
if ($prod !== null && $isSaleBadge) {
    $giaHienTai = (int)round((float)$prod['GiaBan']);
    if ($badgeMeta['original_price'] !== null && (int)$badgeMeta['original_price'] > $giaHienTai) {
        $displayOriginal = (int)$badgeMeta['original_price'];
    } elseif ($discountPct > 0 && $discountPct < 100 && $giaHienTai > 0) {
        $displayOriginal = (int)round($giaHienTai * 100 / (100 - $discountPct));
    }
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

/* ------------------------------------------------------------
 * 2b. Dữ liệu cho Chặng 2 (bộ sưu tập ảnh theo màu, size hết hàng,
 *     tồn kho tại CHTT Huế 2, bảng quy đổi kích cỡ)
 * ------------------------------------------------------------ */
// CHTT Huế 2 = Cửa hàng Tiếp Thị Biti's Huế 2 (cửa hàng duy nhất của dự án).
$storeShortName = 'CHTT Huế 2';

// Số đôi còn theo TỪNG kích cỡ (cộng mọi màu) → size hết hàng bị làm mờ/gạch chéo.
$stockBySize = [];
foreach ($variants as $v) {
    $maKT          = (string)$v['MaKT'];
    $stockBySize[$maKT] = ($stockBySize[$maKT] ?? 0) + (int)$v['SoLuongTon'];
}

// Số đôi còn theo TỪNG màu (cộng mọi size) → màu hết sạch tồn bị khóa chọn.
$stockByColor = [];
foreach ($variants as $v) {
    $maMau = (string)$v['MaMau'];
    $stockByColor[$maMau] = ($stockByColor[$maMau] ?? 0) + (int)$v['SoLuongTon'];
}

// Có biến thể màu/size hay chưa (dùng cho thông báo & khóa mua hàng).
$hasVariant = ($colors !== [] && $sizes !== []);
// Hết sạch tồn (mọi biến thể SoLuongTon = 0) → "Hết hàng – Tạm ngừng đặt".
$isOutOfStock = ($hasVariant && $totalStock <= 0);

// Tổ hợp Màu–Size CÓ biến thể nhưng SoLuongTon = 0 → JS làm mờ nút tương ứng.
$emptyComboList = [];
foreach ($variants as $v) {
    if ((int)$v['SoLuongTon'] <= 0) {
        $emptyComboList[] = $v['MaMau'] . ':' . $v['MaKT'];
    }
}
$emptyComboStr = implode(',', $emptyComboList);

// Bộ sưu tập ảnh theo màu: gom thumbnail theo MaMau (ảnh chưa gắn màu → nhóm riêng).
$imagesByColor = [];
$commonImages  = [];
foreach ($imageRows as $row) {
    if ($row['maMau'] === null) {
        $commonImages[] = $row;
        continue;
    }
    if (!isset($imagesByColor[$row['maMau']])) {
        $imagesByColor[$row['maMau']] = [
            'tenMau' => (string)$row['tenMau'],
            'rows'   => [],
        ];
    }
    $imagesByColor[$row['maMau']]['rows'][] = $row;
}

// Dòng báo tồn kho NỀN HỒNG NHẠT rõ ràng (Chặng 9): "Tồn kho còn: X" –
// số đôi tổng mọi biến thể tại CHTT Huế 2.
$storeStockText = $totalStock > 0
    ? 'Tồn kho còn: ' . $totalStock . ' đôi tại ' . $storeShortName
    : ($isOutOfStock
        ? 'Tồn kho còn: 0 đôi – Hết hàng – Tạm ngừng đặt tại ' . $storeShortName
        : 'Tồn kho còn: 0 đôi – Hết hàng tại ' . $storeShortName);
$storeStockClass = $totalStock > 0 ? 'stock-highlight' : 'stock-highlight is-out';

// Bảng quy đổi kích cỡ giày Biti's (Size EU – Size US – độ dài bàn chân cm).
$sizeGuide = [
    ['eu' => '34', 'us' => '3.5', 'cm' => '21.5'],
    ['eu' => '35', 'us' => '4',   'cm' => '22.0'],
    ['eu' => '36', 'us' => '5',   'cm' => '22.5'],
    ['eu' => '37', 'us' => '5.5', 'cm' => '23.0'],
    ['eu' => '38', 'us' => '6.5', 'cm' => '24.0'],
    ['eu' => '39', 'us' => '7',   'cm' => '24.5'],
    ['eu' => '40', 'us' => '7.5', 'cm' => '25.0'],
    ['eu' => '41', 'us' => '8.5', 'cm' => '25.5'],
    ['eu' => '42', 'us' => '9',   'cm' => '26.5'],
    ['eu' => '43', 'us' => '10',  'cm' => '27.0'],
    ['eu' => '44', 'us' => '10.5','cm' => '27.5'],
    ['eu' => '45', 'us' => '11.5','cm' => '28.5'],
];
$availableSizes = array_column($sizes, 'TenKT');

// Danh sách nhóm ảnh để render "Bộ sưu tập ảnh theo màu" trong 1 vòng lặp.
$imageGroups = [];
foreach ($imagesByColor as $maMauColor => $group) {
    $imageGroups[] = [
        'label' => $group['tenMau'],
        'maMau' => $maMauColor,
        'rows'  => $group['rows'],
    ];
}
if ($commonImages !== []) {
    $imageGroups[] = [
        'label' => 'Ảnh chung',
        'maMau' => null,
        'rows'  => $commonImages,
    ];
}

// Trạng thái bán: sản phẩm Tạm ẩn, chưa có biến thể hoặc hết sạch tồn → chặn thêm giỏ hàng.
$isSelling   = $prod !== null && $prod['TrangThai'] === PRODUCT_STATUS_SELLING;
$buyBlocked  = ($prod === null || !$isSelling || !$hasVariant || $isOutOfStock);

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
         data-empty="<?= e($emptyComboStr) ?>"
         data-out-of-stock="<?= $isOutOfStock ? '1' : '0' ?>"
         data-buy-blocked="<?= $buyBlocked ? '1' : '0' ?>">

        <div class="row g-4 mb-5">
            <!-- ---------- CỘT TRÁI: ẢNH ---------- -->
            <div class="col-lg-6">
                <?php if ($coverUrl !== ''): ?>
                    <img id="anh_chinh"
                         class="rounded border w-100"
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
                    <!-- Bộ sưu tập ảnh theo màu (Chặng 2) -->
                    <div class="mt-3">
                        <div class="option-label">Bộ sưu tập ảnh theo màu</div>

                        <?php foreach ($imageGroups as $group): ?>
                            <div class="mb-2">
                                <div class="d-flex align-items-center gap-2 mb-1 small fw-semibold">
                                    <?php if ($group['maMau'] !== null): ?>
                                        <span class="color-dot"
                                              style="background-color:<?= e(colorHexByName($group['label'])) ?>"></span>
                                        <span><?= e($group['label']) ?></span>
                                        <span class="text-muted fw-normal">(<?= count($group['rows']) ?> ảnh)</span>
                                    <?php else: ?>
                                        <i class="bi bi-images text-muted"></i>
                                        <span class="text-muted"><?= e($group['label']) ?></span>
                                    <?php endif; ?>
                                </div>

                                <div class="d-flex flex-wrap gap-2">
                                    <?php foreach ($group['rows'] as $row): ?>
                                        <button type="button"
                                                class="js-thumb btn p-0 border rounded position-relative"
                                                data-ma-mau="<?= $row['maMau'] !== null ? e($row['maMau']) : '' ?>"
                                                data-src="<?= e($row['url']) ?>"
                                                title="<?= $row['maMau'] !== null ? 'Ảnh màu ' . e($row['tenMau']) : 'Ảnh sản phẩm' ?>">
                                            <img src="<?= e($row['url']) ?>"
                                                 alt="<?= $row['maMau'] !== null ? e($row['tenMau']) : e($prod['TenSP']) ?>">
                                            <?php if ($row['isCover']): ?>
                                                <span class="position-absolute top-0 start-0 badge text-bg-primary small">Ảnh chính</span>
                                            <?php endif; ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- ---------- CỘT PHẢI: THÔNG TIN + LỰA CHỌN ---------- -->
            <div class="col-lg-6">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <span class="text-muted fw-semibold"><?= e($prod['ThuongHieu']) ?></span>
                    <span class="badge text-bg-light border"><?= e($prod['TenDM']) ?></span>
                    <?php if ($badgeType === 'new_arrival'): ?>
                        <span class="badge text-bg-success"><i class="bi bi-stars me-1"></i>Mới</span>
                    <?php elseif ($badgeType === 'flash_sale'): ?>
                        <span class="badge text-bg-danger"><i class="bi bi-lightning-charge-fill me-1"></i>Flash Sale</span>
                    <?php elseif ($badgeType === 'clearance'): ?>
                        <span class="badge text-bg-warning text-dark"><i class="bi bi-tags-fill me-1"></i>Thanh lý</span>
                    <?php endif; ?>
                    <span class="badge <?= $isSelling ? 'text-bg-success' : 'text-bg-secondary' ?>">
                        <?= e($prod['TrangThai']) ?>
                    </span>
                </div>

                <h1 class="h3 fw-bold mb-2"><?= e($prod['TenSP']) ?></h1>

                <div class="d-flex flex-wrap align-items-baseline gap-2 gap-md-3 mb-1">
                    <span class="fs-3 fw-bold text-primary"><?= e(formatVND($prod['GiaBan'])) ?></span>
                    <?php if ($isSaleBadge && $displayOriginal > (int)$prod['GiaBan']): ?>
                        <span class="text-muted text-decoration-line-through">
                            <?= e(formatVND($displayOriginal)) ?>
                        </span>
                    <?php endif; ?>
                    <?php if ($isSaleBadge && $discountPct > 0): ?>
                        <span class="badge rounded-pill text-bg-danger">-<?= $discountPct ?>%</span>
                    <?php endif; ?>
                    <span class="text-muted small">Giá đã bao gồm thuế GTGT 8%</span>
                </div>

                <!-- Dòng báo tồn kho nền hồng nhạt – "Tồn kho còn: X" (Chặng 9) -->
                <div class="mb-3">
                    <span class="<?= e($storeStockClass) ?>">
                        <i class="bi bi-box-seam"></i><?= e($storeStockText) ?>
                    </span>
                </div>

                <?php if ($isOutOfStock): ?>
                    <!-- Đồng bộ trạng thái hết hàng toàn sản phẩm (Chặng A 3) -->
                    <div class="alert alert-danger py-2 mb-3" role="alert" id="thong-bao-het-hang">
                        <i class="bi bi-slash-circle me-1"></i>
                        <strong>Hết hàng – Tạm ngừng đặt</strong>
                        <div class="small">
                            Tất cả biến thể của sản phẩm đang tạm hết tồn tại <?= e($storeShortName) ?>.
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($cleanDescription !== ''): ?>
                    <p class="text-muted mb-3"><?= nl2br(e($cleanDescription)) ?></p>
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
                            <?php
                            $tonMau    = (int)($stockByColor[$color['MaMau']] ?? 0);
                            $isOutMau  = ($tonMau <= 0);
                            ?>
                            <button type="button"
                                    class="btn-pill-option js-color<?= $isOutMau ? ' text-decoration-line-through' : '' ?>"
                                    data-ma-mau="<?= e($color['MaMau']) ?>"
                                    data-out="<?= $isOutMau ? '1' : '0' ?>"
                                    <?= $isOutMau ? 'disabled aria-disabled="true"' : '' ?>
                                    title="<?= $isOutMau
                                        ? 'Màu ' . e($color['TenMau']) . ' đã hết hàng'
                                        : 'Màu ' . e($color['TenMau']) ?>"
                                    aria-pressed="false">
                                <?= e($color['TenMau']) ?>
                            </button>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- ---------- CHỌN KÍCH CỠ ---------- -->
                <div class="mb-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="option-label mb-0">Kích cỡ (Size)</div>
                        <button type="button" class="btn btn-outline-primary btn-sm"
                                data-bs-toggle="modal" data-bs-target="#modalBangQuyDoiSize">
                            <i class="bi bi-ruler me-1"></i>Bảng quy đổi kích cỡ giày Biti's
                        </button>
                    </div>

                    <div class="mt-2">
                        <?php if ($sizes === []): ?>
                            <span class="text-muted">Chưa có size nào.</span>
                        <?php else: ?>
                            <?php foreach ($sizes as $size): ?>
                                <?php
                                $tonSize   = (int)($stockBySize[$size['MaKT']] ?? 0);
                                $isOutSize = ($tonSize <= 0);
                                ?>
                                <button type="button"
                                        class="btn-size-option js-size<?= $isOutSize ? ' text-decoration-line-through' : '' ?>"
                                        data-ma-kt="<?= e($size['MaKT']) ?>"
                                        data-out="<?= $isOutSize ? '1' : '0' ?>"
                                        <?= $isOutSize ? 'disabled aria-disabled="true"' : '' ?>
                                        title="<?= $isOutSize
                                            ? 'Size ' . e($size['TenKT']) . ' đã hết hàng'
                                            : 'Size ' . e($size['TenKT']) . ' – còn ' . $tonSize . ' đôi' ?>"
                                        aria-pressed="false">
                                    <?= e($size['TenKT']) ?>
                                </button>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="size-out-note mt-1">
                        <i class="bi bi-info-circle me-1"></i>
                        Size bị <strong>gạch chéo / làm mờ</strong> = đã hết hàng
                        tại <?= e($storeShortName) ?>.
                    </div>
                </div>

                <!-- ---------- MÃ SKU + TỒN KHO TỨC THÌ ---------- -->
                <div class="border rounded p-3 mb-3 bg-light">
                    <div class="row g-2 align-items-center">
                        <div class="col-auto">
                            <span class="option-label mb-0">Mã sản phẩm:</span>
                        </div>
                        <div class="col">
                            <code id="sku_hien_thi" class="fs-6">—</code>
                        </div>
                        <div class="col-auto">
                            <span class="option-label mb-0">Tồn kho tại <?= e($storeShortName) ?>:</span>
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
                        (Bạn vẫn có thể xem ảnh, chọn Màu/Size để kiểm tra mã sản phẩm và tồn kho.)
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
                        Chọn <strong>Màu sắc</strong> và <strong>Kích cỡ</strong> để hiển thị mã sản phẩm,
                        tồn kho thực tế và bật nút mua hàng.
                    </div>
                </form>
            </div>
        </div>
    </div><!-- /#product-variant -->

    <!-- ========== MODAL: BẢNG QUY ĐỔI KÍCH CỠ GIÀY BITI'S (Chặng 2) ========== -->
    <div class="modal fade" id="modalBangQuyDoiSize" tabindex="-1"
         aria-labelledby="modalBangQuyDoiSizeLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title h5 fw-bold" id="modalBangQuyDoiSizeLabel">
                        <i class="bi bi-ruler me-1"></i>Bảng quy đổi kích cỡ giày Biti's
                    </h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"
                            aria-label="Đóng"></button>
                </div>

                <div class="modal-body">
                    <p class="text-muted small mb-3">
                        <i class="bi bi-lightbulb me-1"></i>
                        Cách chọn size: đặt gót chân vào tường, đo khoảng cách từ tường
                        đến đầu ngón chân dài nhất, rồi đối chiếu cột
                        <strong>Độ dài bàn chân (cm)</strong> bên dưới.
                        Nên chọn size lớn hơn 0.5 cm nếu bàn chân rộng hoặc mang vớ dày.
                    </p>

                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle mb-0 size-guide-table">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col">Size (EU)</th>
                                    <th scope="col">Size (US)</th>
                                    <th scope="col">Độ dài bàn chân (cm)</th>
                                    <th scope="col">Sản phẩm này</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($sizeGuide as $guide): ?>
                                    <?php $hasThisSize = in_array($guide['eu'], $availableSizes, true); ?>
                                    <tr class="<?= $hasThisSize ? 'table-success' : '' ?>">
                                        <td class="fw-bold"><?= e($guide['eu']) ?></td>
                                        <td><?= e($guide['us']) ?></td>
                                        <td><?= e($guide['cm']) ?></td>
                                        <td>
                                            <?php if ($hasThisSize): ?>
                                                <span class="badge text-bg-success">Đang bán</span>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="form-text mt-2">
                        Bảng quy đổi mang tính tham khảo – mỗi dòng giày Biti's có thể
                        chênh lệch ±0.5 cm.
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-bitis" data-bs-dismiss="modal">
                        <i class="bi bi-check-lg me-1"></i>Đã hiểu
                    </button>
                </div>
            </div>
        </div>
    </div>

<?php endif; ?>

<script src="<?= e(BASE_URL) ?>/assets/js/product_variant.js" defer></script>
<script src="<?= e(BASE_URL) ?>/assets/js/cart.js" defer></script>
<script>
/**
 * Đồng bộ trạng thái hết hàng trên trang chi tiết (Chặng A 3):
 *  - Đổi nhãn "Hết hàng" của product_variant.js thành
 *    "Hết hàng – Tạm ngừng đặt".
 *  - Khóa chắc các nút màu đã hết sạch tồn (data-out="1") kể cả khi
 *    refreshOptionStates() của product_variant.js bật lại.
 */
(function () {
    'use strict';

    var root = document.getElementById('product-variant');
    if (!root) { return; }

    var OUT_LABEL  = 'Hết hàng – Tạm ngừng đặt';
    var outOfStock = root.getAttribute('data-out-of-stock') === '1';
    var tonKhoEl   = document.getElementById('ton_kho_hien_thi');
    var btnThemGio = document.getElementById('btn_them_gio_hang');

    function syncOutOfStockLabel() {
        if (!tonKhoEl) { return; }
        var text = (tonKhoEl.textContent || '').replace(/\s+/g, ' ').trim();

        if (text === 'Hết hàng'
            || (outOfStock && text === 'Chọn Màu sắc và Kích cỡ')
        ) {
            tonKhoEl.textContent = OUT_LABEL;
            tonKhoEl.className = 'text-danger fw-bold';
        }
    }

    if (tonKhoEl) {
        if (typeof MutationObserver !== 'undefined') {
            new MutationObserver(syncOutOfStockLabel).observe(tonKhoEl, {
                childList: true,
                characterData: true,
                subtree: true
            });
        }
        window.setTimeout(syncOutOfStockLabel, 0);
    }

    var outColorButtons = Array.prototype.slice.call(
        root.querySelectorAll('.js-color[data-out="1"]')
    );

    function lockOutColorButtons() {
        outColorButtons.forEach(function (btn) {
            if (!btn.disabled) { btn.disabled = true; }
            if (btn.getAttribute('aria-disabled') !== 'true') {
                btn.setAttribute('aria-disabled', 'true');
            }
            if (!btn.classList.contains('text-decoration-line-through')) {
                btn.classList.add('text-decoration-line-through');
            }
        });
        if (outOfStock && btnThemGio && !btnThemGio.disabled) {
            btnThemGio.disabled = true;
        }
    }

    // Chặn click màu hết hàng trước listener của product_variant.js.
    root.addEventListener('click', function (event) {
        var target = event.target;
        var btn = (target && target.closest)
            ? target.closest('.js-color[data-out="1"]')
            : null;
        if (btn) {
            event.preventDefault();
            event.stopPropagation();
            lockOutColorButtons();
        }
    }, true);

    // Sau mỗi lần chọn lại (refreshOptionStates), khóa lại màu hết tồn.
    root.addEventListener('click', function () {
        window.setTimeout(lockOutColorButtons, 0);
    });

    if (typeof MutationObserver !== 'undefined') {
        outColorButtons.forEach(function (btn) {
            new MutationObserver(lockOutColorButtons).observe(btn, {
                attributes: true,
                attributeFilter: ['disabled']
            });
        });
    }

    lockOutColorButtons();
    window.setTimeout(lockOutColorButtons, 0);
})();
</script>

<?php require_once __DIR__ . '/../includes/footer_client.php'; ?>

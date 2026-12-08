<?php
/**
 * client/index.php (US04 – Sprint 2)
 * Trang chủ Storefront: tìm kiếm theo tên và lọc sản phẩm theo 4 tiêu chí
 * (Danh mục, Khoảng giá, Màu sắc, Kích cỡ) – phương thức GET.
 *
 * Chỉ hiển thị sản phẩm đang bán thuộc danh mục đang hiển thị
 * (getStorefrontProducts trong models/product_model.php).
 * Giá niêm yết ĐÃ bao gồm thuế GTGT 8% – không cộng thêm VAT.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../models/product_model.php';

/* ------------------------------------------------------------
 * 1. Đọc & làm sạch tham số lọc (GET)
 * ------------------------------------------------------------ */
// Từ khóa: tối đa 100 ký tự.
$kw = trim((string)($_GET['kw'] ?? ''));
if (mb_strlen($kw) > 100) {
    $kw = mb_substr($kw, 0, 100);
}

// Danh sách chọn cho bộ lọc – chỉ danh mục đang hiển thị mới thấy trên client.
$categories = getCategories($pdo, CATEGORY_STATUS_VISIBLE);
$colors     = getColors($pdo);
$sizes      = getSizes($pdo);

// Danh mục: chỉ nhận mã có thật trong danh sách đang hiển thị (kèm ?dm=... của navbar).
$dm = (string)($_GET['dm'] ?? '');
if (!in_array($dm, array_column($categories, 'MaDM'), true)) {
    $dm = '';
}

// Khoảng giá: chỉ chấp nhận số >= 0, giá trị lạ bị bỏ qua.
$minPrice = trim((string)($_GET['min_price'] ?? ''));
if ($minPrice !== '' && (!is_numeric($minPrice) || (float)$minPrice < 0)) {
    $minPrice = '';
}
$maxPrice = trim((string)($_GET['max_price'] ?? ''));
if ($maxPrice !== '' && (!is_numeric($maxPrice) || (float)$maxPrice < 0)) {
    $maxPrice = '';
}

// Màu sắc / Kích cỡ: chỉ nhận mã có thật.
$maMau = (string)($_GET['ma_mau'] ?? '');
if (!in_array($maMau, array_column($colors, 'MaMau'), true)) {
    $maMau = '';
}
$maKT = (string)($_GET['ma_kt'] ?? '');
if (!in_array($maKT, array_column($sizes, 'MaKT'), true)) {
    $maKT = '';
}

$filters = [
    'keyword'   => $kw,
    'ma_dm'     => $dm,
    'min_price' => $minPrice,
    'max_price' => $maxPrice,
    'ma_mau'    => $maMau,
    'ma_kt'     => $maKT,
];

$hasFilter = ($kw !== '' || $dm !== '' || $minPrice !== '' || $maxPrice !== ''
    || $maMau !== '' || $maKT !== '');

// Cảnh báo khoảng giá đảo ngược (không chặn – chỉ báo để người dùng sửa).
$priceWarning = ($minPrice !== '' && $maxPrice !== '' && (float)$minPrice > (float)$maxPrice);

$products = getStorefrontProducts($pdo, $filters);

/* ------------------------------------------------------------
 * 2. Đoạn HTML dùng lại
 * ------------------------------------------------------------ */
/**
 * Ô ảnh sản phẩm: nếu file ảnh tồn tại → hiển thị <img>, nếu không →
 * ô placeholder (nhờ getProductImageUrl() trả "" nên không bao giờ 404).
 */
function storefrontProductImage(array $product): string
{
    $url = getProductImageUrl($product['AnhDaiDien'] ?? null);
    $alt = e($product['TenSP']);

    if ($url !== '') {
        return '<img class="product-img" src="' . $url . '" alt="' . $alt . '" loading="lazy">';
    }

    return '<div class="product-img d-flex align-items-center justify-content-center">'
        . '<i class="bi bi-image fs-1 text-muted" aria-hidden="true"></i>'
        . '<span class="visually-hidden">Chưa có ảnh: ' . $alt . '</span>'
        . '</div>';
}

/**
 * Dòng tồn kho: 0 → Hết hàng, <= LOW_STOCK_THRESHOLD → sắp hết, còn lại → còn hàng.
 */
function storefrontStockText($tongTonKho): array
{
    $ton = (int)$tongTonKho;
    if ($ton <= 0) {
        return ['Hết hàng', 'stock-out'];
    }
    if ($ton <= LOW_STOCK_THRESHOLD) {
        return ['Còn ' . $ton . ' đôi – sắp hết', 'text-warning fw-semibold'];
    }

    return ['Còn ' . $ton . ' đôi', 'stock-available'];
}

$pageTitle = 'Trang chủ – Biti\'s Store Huế 2';
require_once __DIR__ . '/../includes/header_client.php';
?>

<?php if (!$hasFilter): ?>
    <!-- Banner Hero (chỉ hiện khi chưa lọc) -->
    <section class="hero-banner">
        <div class="row align-items-center">
            <div class="col-lg-8">
                <h1>Giày dép Biti's chính hãng – Giá đã gồm VAT 8%</h1>
                <p class="mb-0">
                    Tìm kiếm theo tên giày và lọc theo Danh mục, Khoảng giá, Màu sắc, Kích cỡ
                    để chọn nhanh đôi phù hợp. Tồn kho hiển thị là số đôi thực tế còn tại cửa hàng.
                </p>
            </div>
        </div>
    </section>
<?php endif; ?>

<!-- ========== THANH TÌM KIẾM & LỌC (GET) ========== -->
<section class="card border mb-4 mt-4">
    <div class="card-body">
        <h2 class="h5 fw-bold mb-3">
            <i class="bi bi-funnel me-2"></i>Tìm kiếm &amp; Lọc sản phẩm
        </h2>

        <form method="get" action="<?= e(BASE_URL) ?>/client/index.php">
            <div class="row g-3 align-items-end">
                <div class="col-md-4 col-lg-3">
                    <label class="form-label" for="kw">Từ khóa</label>
                    <input class="form-control" type="search" id="kw" name="kw"
                           value="<?= e($kw) ?>" maxlength="100"
                           placeholder="Tên giày, VD: Hunter">
                </div>

                <div class="col-md-4 col-lg-2">
                    <label class="form-label" for="dm">Danh mục</label>
                    <select class="form-select" id="dm" name="dm">
                        <option value="">-- Tất cả --</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= e($cat['MaDM']) ?>"<?= $dm === $cat['MaDM'] ? ' selected' : '' ?>>
                                <?= e($cat['TenDM']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-6 col-md-2 col-lg-2">
                    <label class="form-label" for="min_price">Giá từ (₫)</label>
                    <input class="form-control" type="number" id="min_price" name="min_price"
                           min="0" step="1000" value="<?= e($minPrice) ?>" placeholder="0">
                </div>

                <div class="col-6 col-md-2 col-lg-2">
                    <label class="form-label" for="max_price">Giá đến (₫)</label>
                    <input class="form-control" type="number" id="max_price" name="max_price"
                           min="0" step="1000" value="<?= e($maxPrice) ?>" placeholder="1.000.000">
                </div>

                <div class="col-md-3 col-lg-1">
                    <label class="form-label" for="ma_mau">Màu sắc</label>
                    <select class="form-select" id="ma_mau" name="ma_mau">
                        <option value="">-- Tất cả --</option>
                        <?php foreach ($colors as $color): ?>
                            <option value="<?= e($color['MaMau']) ?>"<?= $maMau === $color['MaMau'] ? ' selected' : '' ?>>
                                <?= e($color['TenMau']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3 col-lg-1">
                    <label class="form-label" for="ma_kt">Kích cỡ</label>
                    <select class="form-select" id="ma_kt" name="ma_kt">
                        <option value="">-- Tất cả --</option>
                        <?php foreach ($sizes as $size): ?>
                            <option value="<?= e($size['MaKT']) ?>"<?= $maKT === $size['MaKT'] ? ' selected' : '' ?>>
                                <?= e($size['TenKT']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6 col-lg-1 d-flex gap-2">
                    <button type="submit" class="btn btn-bitis flex-fill">
                        <i class="bi bi-search"></i><span class="d-none d-lg-inline"> Lọc</span>
                    </button>
                    <a class="btn btn-outline-secondary flex-fill" href="<?= e(BASE_URL) ?>/client/index.php"
                       title="Xóa toàn bộ bộ lọc">
                        <i class="bi bi-x-lg"></i><span class="d-none d-lg-inline"> Xóa lọc</span>
                    </a>
                </div>
            </div>

            <div class="form-text mt-2">
                Giá bán hiển thị <strong>đã bao gồm thuế GTGT 8%</strong>. Các bộ lọc được áp dụng đồng thời.
            </div>
        </form>

        <?php if ($priceWarning): ?>
            <div class="alert alert-warning mt-3 mb-0 py-2" role="alert">
                <i class="bi bi-exclamation-triangle me-1"></i>
                Khoảng giá đảo ngược (giá từ lớn hơn giá đến) – vui lòng nhập lại.
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- ========== KẾT QUẢ ========== -->
<section class="mb-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="section-title mb-0">
            <?= $hasFilter ? 'Kết quả tìm kiếm' : 'Sản phẩm nổi bật' ?>
        </h2>
        <span class="text-muted">
            Tìm thấy <strong><?= count($products) ?></strong> sản phẩm
            <?= $hasFilter ? '(đang áp dụng bộ lọc)' : '' ?>
        </span>
    </div>

    <?php if ($products === []): ?>
        <div class="card border">
            <div class="card-body text-center py-5">
                <i class="bi bi-search fs-1 text-muted d-block mb-2"></i>
                <p class="mb-1 fw-semibold">Không tìm thấy sản phẩm nào phù hợp.</p>
                <p class="text-muted mb-3">Hãy thử đổi từ khóa hoặc nới lỏng điều kiện lọc.</p>
                <a class="btn btn-bitis" href="<?= e(BASE_URL) ?>/client/index.php">Xóa bộ lọc</a>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <?php foreach ($products as $product): ?>
                <?php
                [$stockText, $stockClass] = storefrontStockText($product['TongTonKho']);
                $detailUrl = BASE_URL . '/client/product_detail.php?id=' . rawurlencode($product['MaSP']);
                ?>
                <div class="col-6 col-md-4 col-lg-3">
                    <div class="card product-card">
                        <a href="<?= e($detailUrl) ?>" aria-label="Xem chi tiết <?= e($product['TenSP']) ?>">
                            <?= storefrontProductImage($product) ?>
                        </a>
                        <div class="card-body d-flex flex-column">
                            <div class="product-meta mb-1"><?= e($product['TenDM']) ?></div>
                            <a class="product-name text-decoration-none text-reset"
                               href="<?= e($detailUrl) ?>"><?= e($product['TenSP']) ?></a>

                            <div class="product-price mt-2"><?= e(formatVND($product['GiaBan'])) ?></div>
                            <div class="product-meta mb-2">Đã bao gồm thuế GTGT 8%</div>

                            <div class="mb-3">
                                <span class="<?= e($stockClass) ?>">
                                    <i class="bi bi-box-seam me-1"></i><?= e($stockText) ?>
                                </span>
                            </div>

                            <a class="btn btn-bitis mt-auto w-100" href="<?= e($detailUrl) ?>">
                                <i class="bi bi-eye me-1"></i>Xem chi tiết
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer_client.php'; ?>

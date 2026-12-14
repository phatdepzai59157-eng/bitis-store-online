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

// Tham số GET (đúng tên trên URL) của bộ lọc hiện tại – dùng để giữ nguyên
// các nhóm lọc khác khi người dùng bấm chọn 1 nhóm trong sidebar.
$filterParams = [
    'kw'        => $filters['keyword'],
    'dm'        => $filters['ma_dm'],
    'min_price' => $filters['min_price'],
    'max_price' => $filters['max_price'],
    'ma_mau'    => $filters['ma_mau'],
    'ma_kt'     => $filters['ma_kt'],
];

// Màu sắc của TỪNG sản phẩm – hiển thị chấm tròn màu trên thẻ (Chặng 2).
$productColors = [];
foreach ($products as $product) {
    $productColors[$product['MaSP']] = getColorsByProduct($pdo, (string)$product['MaSP']);
}

/* ------------------------------------------------------------
 * 2. Đoạn HTML dùng lại
 * ------------------------------------------------------------ */
/**
 * Ghép URL client/index.php từ bộ lọc hiện tại + các giá trị ghi đè.
 * Giá trị rỗng trong $override sẽ XÓA nhóm lọc đó (bấm lại = bỏ chọn).
 *
 * @param array $current Mảng tham số GET hiện tại (filterParams).
 * @param array $override Các tham số muốn đổi, vd ['dm' => 'DM01'].
 */
function storefrontFilterUrl(array $current, array $override = []): string
{
    $merged  = array_merge($current, $override);
    $query   = array_filter($merged, static function ($value) {
        return (string)$value !== '';
    });
    $baseUrl = BASE_URL . '/client/index.php';

    return $query === [] ? $baseUrl : $baseUrl . '?' . http_build_query($query);
}

/**
 * HTML các chấm tròn màu của 1 sản phẩm (tối đa 4 chấm + "…+n").
 * Trả về '' nếu sản phẩm chưa có biến thể màu nào.
 */
function storefrontColorDots(array $colors): string
{
    if ($colors === []) {
        return '';
    }

    $html  = '<div class="card-color-dots">';
    $shown = array_slice($colors, 0, 4);

    foreach ($shown as $color) {
        $hex = colorHexByName((string)$color['TenMau']);
        $html .= '<span class="color-dot" style="background-color:' . e($hex) . '"'
            . ' title="' . e($color['TenMau']) . '"'
            . ' aria-label="Màu ' . e($color['TenMau']) . '"></span>';
    }

    if (count($colors) > 4) {
        $html .= '<span class="color-dot-more">+' . (count($colors) - 4) . '</span>';
    }

    return $html . '</div>';
}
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

<!-- ========== THANH TÌM KIẾM THEO TỪ KHÓA (GET) ========== -->
<section class="card border mb-4 mt-4">
    <div class="card-body py-3">
        <form method="get" action="<?= e(BASE_URL) ?>/client/index.php"
              class="row g-2 align-items-end">
            <?php // Giữ nguyên 4 nhóm lọc trong sidebar khi tìm kiếm theo từ khóa. ?>
            <?php foreach ($filterParams as $paramKey => $paramValue): ?>
                <?php if ($paramKey !== 'kw' && (string)$paramValue !== ''): ?>
                    <input type="hidden" name="<?= e($paramKey) ?>" value="<?= e((string)$paramValue) ?>">
                <?php endif; ?>
            <?php endforeach; ?>

            <div class="col-sm">
                <label class="form-label fw-semibold mb-1" for="kw">
                    <i class="bi bi-search me-1"></i>Tìm kiếm theo tên giày
                </label>
                <input class="form-control" type="search" id="kw" name="kw"
                       value="<?= e($kw) ?>" maxlength="100"
                       placeholder="Tên giày, VD: Hunter, Biti's">
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-bitis">
                    <i class="bi bi-search me-1"></i>Tìm
                </button>
                <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/client/index.php"
                   title="Xóa toàn bộ bộ lọc">
                    <i class="bi bi-x-lg"></i>
                </a>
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

<!-- ========== SIDEBAR BỘ LỌC (TRÁI) + LƯỚI SẢN PHẨM (PHẢI) ========== -->
<section class="mb-5">
    <div class="row g-4 align-items-start">

        <!-- ---------------- SIDEBAR BỘ LỌC ---------------- -->
        <div class="col-lg-3">
            <aside class="store-sidebar" aria-label="Bộ lọc sản phẩm">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h2 class="h6 fw-bold mb-0">
                        <i class="bi bi-funnel me-1"></i>Bộ lọc
                    </h2>
                    <a href="<?= e(BASE_URL) ?>/client/index.php"
                       class="small text-decoration-none" title="Xóa toàn bộ bộ lọc">
                        Đặt lại
                    </a>
                </div>

                <!-- 1. Danh mục -->
                <div class="filter-group">
                    <div class="filter-title">Danh mục</div>
                    <ul class="filter-list">
                        <li>
                            <a class="filter-link<?= $dm === '' ? ' is-active' : '' ?>"
                               href="<?= e(storefrontFilterUrl($filterParams, ['dm' => ''])) ?>">
                                <span><i class="bi bi-list-ul me-1"></i>Tất cả danh mục</span>
                            </a>
                        </li>
                        <?php foreach ($categories as $cat): ?>
                            <?php $isActiveCat = ($dm === $cat['MaDM']); ?>
                            <li>
                                <a class="filter-link<?= $isActiveCat ? ' is-active' : '' ?>"
                                   href="<?= e(storefrontFilterUrl($filterParams, ['dm' => $isActiveCat ? '' : $cat['MaDM']])) ?>">
                                    <span><?= e($cat['TenDM']) ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <!-- 2. Khoảng giá -->
                <div class="filter-group">
                    <div class="filter-title">Khoảng giá</div>
                    <form method="get" action="<?= e(BASE_URL) ?>/client/index.php">
                        <?php // Giữ từ khóa + 3 nhóm lọc còn lại. ?>
                        <?php foreach ($filterParams as $paramKey => $paramValue): ?>
                            <?php if (!in_array($paramKey, ['min_price', 'max_price'], true)
                                && (string)$paramValue !== ''): ?>
                                <input type="hidden" name="<?= e($paramKey) ?>" value="<?= e((string)$paramValue) ?>">
                            <?php endif; ?>
                        <?php endforeach; ?>

                        <div class="filter-price-row">
                            <label class="visually-hidden" for="min_price">Giá từ (₫)</label>
                            <input class="form-control" type="number" id="min_price" name="min_price"
                                   min="0" step="1000" value="<?= e($minPrice) ?>" placeholder="Từ 0">
                            <span class="text-muted">–</span>
                            <label class="visually-hidden" for="max_price">Giá đến (₫)</label>
                            <input class="form-control" type="number" id="max_price" name="max_price"
                                   min="0" step="1000" value="<?= e($maxPrice) ?>" placeholder="Đến">
                        </div>
                        <button type="submit" class="btn btn-bitis w-100 mt-2">
                            <i class="bi bi-cash-coin me-1"></i>Áp dụng giá
                        </button>
                    </form>
                    <div class="form-text mt-1">Giá hiển thị đã gồm thuế GTGT 8%.</div>
                </div>

                <!-- 3. Màu sắc -->
                <div class="filter-group">
                    <div class="filter-title">Màu sắc</div>
                    <ul class="filter-list">
                        <li>
                            <a class="filter-link<?= $maMau === '' ? ' is-active' : '' ?>"
                               href="<?= e(storefrontFilterUrl($filterParams, ['ma_mau' => ''])) ?>">
                                <span>Tất cả màu</span>
                            </a>
                        </li>
                        <?php foreach ($colors as $color): ?>
                            <?php $isActiveColor = ($maMau === $color['MaMau']); ?>
                            <li>
                                <a class="filter-link<?= $isActiveColor ? ' is-active' : '' ?>"
                                   href="<?= e(storefrontFilterUrl($filterParams, ['ma_mau' => $isActiveColor ? '' : $color['MaMau']])) ?>">
                                    <span class="d-inline-flex align-items-center gap-2">
                                        <span class="color-dot"
                                              style="background-color:<?= e(colorHexByName((string)$color['TenMau'])) ?>"></span>
                                        <?= e($color['TenMau']) ?>
                                    </span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <!-- 4. Kích cỡ -->
                <div class="filter-group">
                    <div class="filter-title">Kích cỡ</div>
                    <ul class="filter-list">
                        <li>
                            <a class="filter-link<?= $maKT === '' ? ' is-active' : '' ?>"
                               href="<?= e(storefrontFilterUrl($filterParams, ['ma_kt' => ''])) ?>">
                                <span>Tất cả size</span>
                            </a>
                        </li>
                        <?php foreach ($sizes as $size): ?>
                            <?php $isActiveSize = ($maKT === $size['MaKT']); ?>
                            <li>
                                <a class="filter-link<?= $isActiveSize ? ' is-active' : '' ?>"
                                   href="<?= e(storefrontFilterUrl($filterParams, ['ma_kt' => $isActiveSize ? '' : $size['MaKT']])) ?>">
                                    <span>Size <?= e($size['TenKT']) ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <?php if ($hasFilter): ?>
                    <div class="filter-group">
                        <a class="btn btn-outline-secondary w-100" href="<?= e(BASE_URL) ?>/client/index.php">
                            <i class="bi bi-x-circle me-1"></i>Xóa toàn bộ bộ lọc
                        </a>
                    </div>
                <?php endif; ?>
            </aside>
        </div>

        <!-- ---------------- LƯỚI SẢN PHẨM ---------------- -->
        <div class="col-lg-9">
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
                <?php
                // Lưới 3 cột (lg) → 4 cột (xl) theo yêu cầu Chặng 2.
                $gridCols = 'col-6 col-md-4 col-lg-4 col-xl-3';
                ?>
                <div class="row g-4 store-grid">
                    <?php foreach ($products as $product): ?>
                        <?php
                        [$stockText, $stockClass] = storefrontStockText($product['TongTonKho']);
                        $detailUrl  = BASE_URL . '/client/product_detail.php?id=' . rawurlencode($product['MaSP']);
                        $colorsCard = $productColors[$product['MaSP']] ?? [];
                        ?>
                        <div class="<?= e($gridCols) ?>">
                            <div class="card product-card h-100">
                                <a href="<?= e($detailUrl) ?>" aria-label="Xem chi tiết <?= e($product['TenSP']) ?>">
                                    <?= storefrontProductImage($product) ?>
                                </a>
                                <div class="card-body d-flex flex-column">
                                    <div class="product-meta mb-1"><?= e($product['TenDM']) ?></div>
                                    <a class="product-name text-decoration-none text-reset"
                                       href="<?= e($detailUrl) ?>"><?= e($product['TenSP']) ?></a>

                                    <div class="product-price mt-2"><?= e(formatVND($product['GiaBan'])) ?></div>
                                    <div class="product-meta mb-2">Đã bao gồm thuế GTGT 8%</div>

                                    <!-- Chấm tròn màu sắc (Chặng 2) -->
                                    <div class="mb-2">
                                        <?= storefrontColorDots($colorsCard) ?>
                                    </div>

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
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer_client.php'; ?>

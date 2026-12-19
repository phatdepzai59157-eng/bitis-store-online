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
require_once __DIR__ . '/../config/constants.php';   // BASE_URL, LOW_STOCK_THRESHOLD (Chặng 9)
require_once __DIR__ . '/../models/product_model.php';

/* ------------------------------------------------------------
 * 1. Đọc & làm sạch tham số lọc (GET)
 * ------------------------------------------------------------ */
// Từ khóa: tối đa 100 ký tự.
$kw = trim((string)($_GET['kw'] ?? ''));
if (mb_strlen($kw) > 100) {
    $kw = mb_substr($kw, 0, 100);
}

// Nhóm Nam / Nữ / Trẻ em + thương hiệu Hunter (Chặng 9 – mega-menu).
// Chỉ nhận giá trị hợp lệ; giá trị lạ bị bỏ qua như các nhóm lọc khác.
$gt = (string)($_GET['gt'] ?? '');
if (!in_array($gt, ['nam', 'nu', 'tre_em'], true)) {
    $gt = '';
}
$brand = (string)($_GET['brand'] ?? '');
if ($brand !== 'hunter') {
    $brand = '';
}

// Danh sách chọn cho bộ lọc – CHỈ gồm dữ liệu thật sự tồn tại trong nhóm gt
// (vd: vào "Nam" không thấy size trẻ em 30–34 hay danh mục Trẻ em).
$categories = getCategoriesByGroup($pdo, $gt);
$colors     = getColorsByGroup($pdo, $gt);
$sizes      = getSizesByGroup($pdo, $gt);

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
    'gt'        => $gt,
    'brand'     => $brand,
];

$hasFilter = ($kw !== '' || $dm !== '' || $minPrice !== '' || $maxPrice !== ''
    || $maMau !== '' || $maKT !== '');

// Cảnh báo khoảng giá đảo ngược (không chặn – chỉ báo để người dùng sửa).
$priceWarning = ($minPrice !== '' && $maxPrice !== '' && (float)$minPrice > (float)$maxPrice);

// Số điều kiện lọc đang áp dụng – hiển thị trên nút "Xem bộ lọc (N)" (Chặng 6).
$filterCount = ($kw !== '' ? 1 : 0)
    + ($dm !== '' ? 1 : 0)
    + (($minPrice !== '' || $maxPrice !== '') ? 1 : 0)
    + ($maMau !== '' ? 1 : 0)
    + ($maKT !== '' ? 1 : 0);

// Chưa lọc → ẩn cột bộ lọc, lưới trải rộng 4 cột; đã lọc → hiện (lưới 3 cột).
$filterOpen = $filterCount > 0;

// Tên danh mục đang chọn cho breadcrumb + tiêu đề lớn.
$activeCategoryName = 'Tất cả sản phẩm';
foreach ($categories as $cat) {
    if ($dm === (string)$cat['MaDM']) {
        $activeCategoryName = (string)$cat['TenDM'];
        break;
    }
}

$products = getStorefrontProducts($pdo, $filters);

// Tham số GET (đúng tên trên URL) của bộ lọc hiện tại – dùng để giữ nguyên
// các nhóm lọc khác (kèm gt/brand) khi người dùng bấm chọn 1 nhóm trong sidebar.
$filterParams = [
    'kw'        => $filters['keyword'],
    'dm'        => $filters['ma_dm'],
    'min_price' => $filters['min_price'],
    'max_price' => $filters['max_price'],
    'ma_mau'    => $filters['ma_mau'],
    'ma_kt'     => $filters['ma_kt'],
    'gt'        => $filters['gt'],
    'brand'     => $filters['brand'],
];

// URL "đặt lại lọc" – VẪN GIỮ nhóm gt/brand: đang xem mục Nam/Nữ/Trẻ em
// hoặc Hunter mà bấm "Đặt lại / Xóa bộ lọc" thì không bị nhảy ra toàn bộ sản phẩm.
$resetUrl = storefrontFilterUrl(['gt' => $gt, 'brand' => $brand]);

// Nhóm Nam / Nữ / Trẻ em cho breadcrumb + tiêu đề lớn (Chặng 9).
$groupLabels = ['nam' => 'Nam', 'nu' => 'Nữ', 'tre_em' => 'Trẻ em'];
$groupLabel  = $groupLabels[$gt] ?? '';
$brandLabel  = $brand === 'hunter' ? 'Hunter' : '';

// Tiêu đề lớn theo ngữ cảnh (VD: "Giày Chạy Bộ Nữ", "Nữ", "Hunter").
$storeHeading = $brandLabel !== '' ? $brandLabel
    : ($groupLabel !== '' ? $groupLabel : 'Tất cả sản phẩm');
if ($dm !== '') {
    $storeHeading = $activeCategoryName
        . ($groupLabel !== '' ? ' ' . $groupLabel : '')
        . ($brandLabel !== '' ? ' ' . $brandLabel : '');
}

// Trạng thái mở sẵn của từng nhóm Accordion bộ lọc: nhóm nào đang có tiêu chí
// được chọn thì tự mở để khách biết mình đang lọc gì; nhóm còn lại thu gọn.
$openCat   = ($dm !== '');
$openPrice = ($minPrice !== '' || $maxPrice !== '');
$openColor = ($maMau !== '');
$openSize  = ($maKT !== '');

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

<!-- ========== BREADCRUMB + TIÊU ĐỀ LỚN THEO NHÓM / DANH MỤC (Chặng 9) ========== -->
<section class="store-head mb-3">
    <nav aria-label="Breadcrumb">
        <ol class="breadcrumb store-breadcrumb mb-1">
            <li class="breadcrumb-item">
                <a href="<?= e(BASE_URL) ?>/client/index.php">Trang chủ</a>
            </li>
            <?php if ($groupLabel !== ''): ?>
                <li class="breadcrumb-item">
                    <a href="<?= e(BASE_URL) ?>/client/index.php?gt=<?= rawurlencode($gt) ?>">
                        <?= e($groupLabel) ?>
                    </a>
                </li>
            <?php endif; ?>
            <?php if ($brandLabel !== ''): ?>
                <li class="breadcrumb-item">
                    <a href="<?= e(BASE_URL) ?>/client/index.php?brand=<?= rawurlencode($brand) ?>">
                        <?= e($brandLabel) ?>
                    </a>
                </li>
            <?php endif; ?>
            <li class="breadcrumb-item active" aria-current="page">
                <?= e($dm !== '' ? $activeCategoryName : $storeHeading) ?>
            </li>
        </ol>
    </nav>
    <h1 class="store-title"><?= e($storeHeading) ?></h1>
</section>

<!-- ========== THANH CÔNG CỤ: BỘ LỌC (ẨN/HIỆN) + TỔNG SỐ SẢN PHẨM ========== -->
<section class="store-toolbar mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
    <button type="button" class="btn btn-bitis rounded-pill fw-semibold" id="filterToggleBtn"
            aria-expanded="<?= $filterOpen ? 'true' : 'false' ?>" aria-controls="storeFilterCol">
        <i class="bi bi-funnel me-1"></i>Xem bộ lọc (<span id="filterCountBadge"><?= $filterCount ?></span>)
    </button>
    <div class="d-flex align-items-center gap-3">
        <span class="text-muted">
            Hiển thị <strong><?= count($products) ?></strong> sản phẩm
        </span>
        <?php if ($filterCount > 0): ?>
            <a class="btn btn-outline-secondary btn-sm rounded-pill" href="<?= e($resetUrl) ?>">
                <i class="bi bi-x-lg me-1"></i>Xóa bộ lọc
            </a>
        <?php endif; ?>
    </div>
</section>

<!-- ========== SIDEBAR BỘ LỌC (TRÁI) + LƯỚI SẢN PHẨM (PHẢI) ========== -->
<section class="mb-5">
    <div class="row g-4 align-items-start" id="storeLayout"
         data-filter-open="<?= $filterOpen ? '1' : '0' ?>">

        <!-- ---------------- SIDEBAR BỘ LỌC (ẩn khi chưa bật "Xem bộ lọc") ---------------- -->
        <div class="col-12 col-lg-3 store-filter-col" id="storeFilterCol">
            <aside class="store-sidebar" aria-label="Bộ lọc sản phẩm">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h2 class="h6 fw-bold mb-0">
                        <i class="bi bi-funnel me-1"></i>Bộ lọc
                    </h2>
                    <a href="<?= e($resetUrl) ?>"
                       class="small text-decoration-none" title="Xóa toàn bộ bộ lọc (giữ nhóm Nam/Nữ/Trẻ em)">
                        Đặt lại
                    </a>
                </div>

                <!-- 1. Danh mục sản phẩm (Accordion – Chặng 9) -->
                <div class="filter-group<?= $openCat ? ' is-open' : '' ?>">
                    <button type="button" class="filter-toggle"
                            aria-expanded="<?= $openCat ? 'true' : 'false' ?>">
                        <span class="filter-title">Danh mục sản phẩm</span>
                        <i class="bi bi-chevron-down filter-chevron" aria-hidden="true"></i>
                    </button>
                    <div class="filter-body">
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
                </div>

                <!-- 2. Khoảng giá (Accordion – Chặng 9) -->
                <div class="filter-group<?= $openPrice ? ' is-open' : '' ?>">
                    <button type="button" class="filter-toggle"
                            aria-expanded="<?= $openPrice ? 'true' : 'false' ?>">
                        <span class="filter-title">Khoảng giá</span>
                        <i class="bi bi-chevron-down filter-chevron" aria-hidden="true"></i>
                    </button>
                    <div class="filter-body">
                        <form method="get" action="<?= e(BASE_URL) ?>/client/index.php">
                            <?php // Giữ từ khóa + các nhóm lọc còn lại (kèm gt/brand). ?>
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
                        <?php if ($priceWarning): ?>
                            <div class="form-text text-warning mt-1">
                                <i class="bi bi-exclamation-triangle me-1"></i>
                                Khoảng giá đảo ngược – vui lòng nhập lại.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- 3. Màu sắc (Accordion – Chặng 9) -->
                <div class="filter-group<?= $openColor ? ' is-open' : '' ?>">
                    <button type="button" class="filter-toggle"
                            aria-expanded="<?= $openColor ? 'true' : 'false' ?>">
                        <span class="filter-title">Màu sắc</span>
                        <i class="bi bi-chevron-down filter-chevron" aria-hidden="true"></i>
                    </button>
                    <div class="filter-body">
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
                </div>

                <!-- 4. Kích cỡ (Accordion – Chặng 9) -->
                <div class="filter-group<?= $openSize ? ' is-open' : '' ?>">
                    <button type="button" class="filter-toggle"
                            aria-expanded="<?= $openSize ? 'true' : 'false' ?>">
                        <span class="filter-title">Kích cỡ</span>
                        <i class="bi bi-chevron-down filter-chevron" aria-hidden="true"></i>
                    </button>
                    <div class="filter-body">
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
                </div>

                <?php if ($hasFilter): ?>
                    <div class="filter-group">
                        <a class="btn btn-outline-secondary w-100" href="<?= e($resetUrl) ?>">
                            <i class="bi bi-x-circle me-1"></i>Xóa toàn bộ bộ lọc
                        </a>
                    </div>
                <?php endif; ?>
            </aside>
        </div>

        <!-- ---------------- LƯỚI SẢN PHẨM ---------------- -->
        <div class="col-12 col-lg-9 store-products-col">
            <?php if ($products === []): ?>
                <div class="card border">
                    <div class="card-body text-center py-5">
                        <i class="bi bi-search fs-1 text-muted d-block mb-2"></i>
                        <p class="mb-1 fw-semibold">Không tìm thấy sản phẩm nào phù hợp.</p>
                        <p class="text-muted mb-3">Hãy thử đổi từ khóa hoặc nới lỏng điều kiện lọc.</p>
                        <a class="btn btn-bitis" href="<?= e($resetUrl) ?>">Xóa bộ lọc</a>
                    </div>
                </div>
            <?php else: ?>
                <?php
                // Lưới 4 cột (lg+) khi ẩn bộ lọc – CSS #storeLayout[data-filter-open]
                // tự đổi sang 3 cột khi bật bộ lọc (Chặng 6).
                $gridCols = 'col-6 col-md-4 col-lg-3 store-item-col';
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
                                    <!-- Chấm tròn màu sắc -->
                                    <?= storefrontColorDots($colorsCard) ?>

                                    <div class="product-meta mt-2 mb-1"><?= e($product['TenDM']) ?></div>
                                    <a class="product-name text-decoration-none text-reset"
                                       href="<?= e($detailUrl) ?>"><?= e($product['TenSP']) ?></a>

                                    <div class="product-price mt-2"><?= e(formatVND($product['GiaBan'])) ?></div>

                                    <div class="mb-3 mt-2">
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

<script>
    // Bật/tắt cột bộ lọc – JS thuần, không phụ thuộc thư viện (Chặng 6):
    // mở → cột bộ lọc hiện, lưới 3 cột; đóng → cột ẩn, lưới 4 cột toàn chiều ngang.
    (function () {
        var layout = document.getElementById('storeLayout');
        var btn = document.getElementById('filterToggleBtn');
        if (!layout || !btn) {
            return;
        }
        btn.addEventListener('click', function () {
            var open = layout.getAttribute('data-filter-open') === '1';
            layout.setAttribute('data-filter-open', open ? '0' : '1');
            btn.setAttribute('aria-expanded', open ? 'false' : 'true');
        });
    })();

    // Accordion từng nhóm bộ lọc (Chặng 9): bấm tiêu đề hoặc mũi tên để
    // thu gọn / mở lại; mũi tên ⌄ xoay 180° thành ⌃ khi mở.
    (function () {
        document.querySelectorAll('.store-sidebar .filter-toggle').forEach(function (toggle) {
            toggle.addEventListener('click', function () {
                var group = toggle.closest('.filter-group');
                if (!group) {
                    return;
                }
                var open = group.classList.toggle('is-open');
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        });
    })();
</script>

<?php require_once __DIR__ . '/../includes/footer_client.php'; ?>

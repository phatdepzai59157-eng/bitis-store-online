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
// Nhãn nổi bật (Chặng A 2B): flash_sale | hang_moi | thanh_ly.
$uuDai = (string)($_GET['uu_dai'] ?? '');
if (!in_array($uuDai, ['flash_sale', 'hang_moi', 'thanh_ly'], true)) {
    $uuDai = '';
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
    'uu_dai'    => $uuDai,
];

$hasFilter = ($kw !== '' || $dm !== '' || $minPrice !== '' || $maxPrice !== ''
    || $maMau !== '' || $maKT !== '' || $uuDai !== '');

// Cảnh báo khoảng giá đảo ngược (không chặn – chỉ báo để người dùng sửa).
$priceWarning = ($minPrice !== '' && $maxPrice !== '' && (float)$minPrice > (float)$maxPrice);

// Số điều kiện lọc đang áp dụng – hiển thị trên nút "Xem bộ lọc (N)" (Chặng 6).
$filterCount = ($kw !== '' ? 1 : 0)
    + ($dm !== '' ? 1 : 0)
    + (($minPrice !== '' || $maxPrice !== '') ? 1 : 0)
    + ($maMau !== '' ? 1 : 0)
    + ($maKT !== '' ? 1 : 0)
    + ($uuDai !== '' ? 1 : 0);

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
    'uu_dai'    => $filters['uu_dai'],
];

// URL "đặt lại lọc" – VẪN GIỮ nhóm gt/brand: đang xem mục Nam/Nữ/Trẻ em
// hoặc Hunter mà bấm "Đặt lại / Xóa bộ lọc" thì không bị nhảy ra toàn bộ sản phẩm.
$resetUrl = storefrontFilterUrl(['gt' => $gt, 'brand' => $brand]);

// Nhóm Nam / Nữ / Trẻ em cho breadcrumb + tiêu đề lớn (Chặng 9).
$groupLabels = ['nam' => 'Nam', 'nu' => 'Nữ', 'tre_em' => 'Trẻ em'];
$groupLabel  = $groupLabels[$gt] ?? '';
$brandLabel  = $brand === 'hunter' ? 'Hunter' : '';

// Nhãn lọc nhanh (Chặng A 2B).
$uuDaiLabels = [
    'flash_sale' => 'Flash Sale',
    'hang_moi'   => 'Hàng Mới Về',
    'thanh_ly'   => 'Góc Thanh Lý / Lẻ Size',
];
$uuDaiLabel = $uuDaiLabels[$uuDai] ?? '';

// Tiêu đề lớn theo ngữ cảnh (VD: "Giày Chạy Bộ Nữ", "Nữ", "Hunter").
$storeHeading = $brandLabel !== '' ? $brandLabel
    : ($groupLabel !== '' ? $groupLabel : 'Tất cả sản phẩm');
if ($dm !== '') {
    $storeHeading = $activeCategoryName
        . ($groupLabel !== '' ? ' ' . $groupLabel : '')
        . ($brandLabel !== '' ? ' ' . $brandLabel : '');
}
if ($dm === '' && $uuDaiLabel !== '') {
    $storeHeading = $uuDaiLabel
        . ($groupLabel !== '' ? ' ' . $groupLabel : '')
        . ($brandLabel !== '' ? ' ' . $brandLabel : '');
}

// Chỉ ở chế độ xem mặc định (chưa lọc bất kỳ tiêu chí nào) mới hiển thị
// 3 khu vực nổi bật trước lưới "Tất cả sản phẩm" (Chặng A 2B).
$isShowcaseMode = ($kw === '' && $dm === '' && $minPrice === '' && $maxPrice === ''
    && $maMau === '' && $maKT === '' && $gt === '' && $brand === '' && $uuDai === '');

$flashCampaigns   = [];
$flashNearest     = null;
$flashByPct       = [];
$showcaseProducts = [
    'flash_sale'  => [],
    'new_arrival' => [],
    'clearance'   => [],
];

if ($isShowcaseMode) {
    $flashCampaigns = getFlashSaleCampaigns($pdo);
    $flashNearest   = $flashCampaigns[0] ?? null;

    // Ánh xạ % giảm → mã Flash Sale đang chạy (ưu tiên mã kết thúc gần nhất).
    foreach ($flashCampaigns as $campaign) {
        $pctKey = (int)$campaign['GiaTriGiam'];
        if ($campaign['LoaiGiam'] === 'PhanTram' && $pctKey > 0 && !isset($flashByPct[$pctKey])) {
            $flashByPct[$pctKey] = $campaign;
        }
    }

    $showcaseProducts = [
        'flash_sale'  => getStorefrontProducts($pdo, ['uu_dai' => 'flash_sale']),
        'new_arrival' => getStorefrontProducts($pdo, ['uu_dai' => 'hang_moi']),
        'clearance'   => getStorefrontProducts($pdo, ['uu_dai' => 'thanh_ly']),
    ];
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
    // SP hết hàng (tổng tồn <= 0): làm mờ ảnh nhưng vẫn giữ link xem chi tiết.
    $isOut = ((int)($product['TongTonKho'] ?? 0) <= 0);
    $style = $isOut ? ' style="opacity: 0.6;"' : '';

    if ($url !== '') {
        return '<img class="product-img" src="' . $url . '" alt="' . $alt . '" loading="lazy"' . $style . '>';
    }

    return '<div class="product-img d-flex align-items-center justify-content-center"' . $style . '>'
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

/**
 * Giá gốc gạch ngang cho sản phẩm Flash Sale / Thanh Lý.
 * Ưu tiên giá gốc bóc từ MoTa; nếu thiếu thì suy ra từ % giảm.
 */
function storefrontOriginalPrice(array $product, array $meta): int
{
    $giaBan = (int)round((float)($product['GiaBan'] ?? 0));
    if ($meta['original_price'] !== null && (int)$meta['original_price'] > $giaBan) {
        return (int)$meta['original_price'];
    }
    $pct = (int)($meta['discount_pct'] ?? 0);
    if ($pct > 0 && $pct < 100 && $giaBan > 0) {
        return (int)round($giaBan * 100 / (100 - $pct));
    }

    return 0;
}

/** Chuỗi đếm ngược dạng "X ngày HH:MM:SS" hoặc "Đã kết thúc". */
function storefrontFormatCountdown(int $seconds): string
{
    if ($seconds <= 0) {
        return 'Đã kết thúc';
    }
    $days  = intdiv($seconds, 86400);
    $hours = intdiv($seconds % 86400, 3600);
    $mins  = intdiv($seconds % 3600, 60);
    $secs  = $seconds % 60;
    $clock = sprintf('%02d:%02d:%02d', $hours, $mins, $secs);

    return $days > 0 ? $days . ' ngày ' . $clock : $clock;
}

/**
 * Một thẻ sản phẩm gọn trong 3 khu vực nổi bật trang chủ (Chặng A 2B).
 * Luôn dùng clean_description – không bao giờ lộ tiền tố [...] kỹ thuật.
 *
 * @param array $product       Dòng từ getStorefrontProducts().
 * @param string $section      flash_sale | new_arrival | clearance.
 * @param array $quotaCampaign Mã Flash Sale tương ứng để vẽ thanh tiến độ suất.
 */
function storefrontShowcaseCard(array $product, string $section, array $quotaCampaign = []): string
{
    $meta      = parseProductBadgeMeta(isset($product['MoTa']) ? (string)$product['MoTa'] : null);
    $maSP      = (string)($product['MaSP'] ?? '');
    $tenSP     = (string)($product['TenSP'] ?? '');
    $giaBan    = (int)round((float)($product['GiaBan'] ?? 0));
    $tongTon   = (int)($product['TongTonKho'] ?? 0);
    $tonLe     = (int)($product['TonLeSize'] ?? 0);
    $detailUrl = BASE_URL . '/client/product_detail.php?id=' . rawurlencode($maSP);
    $origPrice = storefrontOriginalPrice($product, $meta);
    $pct       = (int)($meta['discount_pct'] ?? 0);

    // Mô tả sạch, rút gọn 2 dòng.
    $desc = trim((string)($meta['clean_description'] ?? ''));
    if ($desc !== '') {
        $desc = preg_replace('/\s+/u', ' ', $desc) ?? $desc;
        if (mb_strlen($desc) > 86) {
            $desc = mb_substr($desc, 0, 86) . '…';
        }
    }

    $badges = [];
    if ($section === 'flash_sale') {
        $badges[] = '<span class="badge rounded-pill text-bg-danger"><i class="bi bi-lightning-charge-fill me-1"></i>Flash Sale</span>';
        if ($pct > 0) {
            $badges[] = '<span class="badge rounded-pill text-bg-warning text-dark">-' . $pct . '%</span>';
        }
    } elseif ($section === 'new_arrival') {
        $badges[] = '<span class="badge rounded-pill text-bg-success"><i class="bi bi-stars me-1"></i>Mới</span>';
    } elseif ($meta['type'] === 'clearance') {
        $badges[] = '<span class="badge rounded-pill text-bg-warning text-dark">Thanh lý</span>';
        if ($pct > 0) {
            $badges[] = '<span class="badge rounded-pill text-bg-danger">-' . $pct . '%</span>';
        }
    } else {
        $badges[] = '<span class="badge rounded-pill text-bg-warning text-dark"><i class="bi bi-scissors me-1"></i>Lẻ size</span>';
    }
    // Đồng bộ trạng thái hết hàng: badge đỏ rõ ràng, thẻ vẫn bấm xem chi tiết.
    if ($tongTon <= 0) {
        $badges[] = '<span class="badge rounded-pill text-bg-danger"><i class="bi bi-x-circle-fill me-1" aria-hidden="true"></i>Hết hàng</span>';
    }

    $html  = '<div class="store-showcase-item"><div class="card product-card h-100">';
    $html .= '<a href="' . e($detailUrl) . '" aria-label="Xem chi tiết ' . e($tenSP) . '">';
    $html .= storefrontProductImage($product);
    $html .= '</a>';
    $html .= '<div class="card-body d-flex flex-column p-3">';
    $html .= '<div class="d-flex flex-wrap gap-1 mb-1">' . implode('', $badges) . '</div>';
    $html .= '<div class="product-meta mb-1">' . e($product['TenDM'] ?? '') . '</div>';
    $html .= '<a class="product-name text-decoration-none text-reset" href="' . e($detailUrl) . '">'
        . e($tenSP) . '</a>';
    $html .= '<div class="mt-2"><span class="fw-bold text-primary">' . e(formatVND($giaBan)) . '</span>';
    if ($origPrice > $giaBan && ($section === 'flash_sale' || $meta['type'] === 'clearance')) {
        $html .= ' <span class="small text-muted text-decoration-line-through">'
            . e(formatVND($origPrice)) . '</span>';
    }
    $html .= '</div>';

    if ($desc !== '') {
        $html .= '<div class="small text-muted mt-1 store-showcase-desc">' . e($desc) . '</div>';
    }

    if ($section === 'flash_sale') {
        $hasQuota   = isset($quotaCampaign['quota']);
        $quota      = max(1, $hasQuota ? (int)$quotaCampaign['quota'] : FLASH_SALE_DEFAULT_QUOTA);
        // Không còn mã Flash Sale đang hiệu lực → 0 suất (đồng bộ nhãn "Đã kết thúc").
        $remaining  = $hasQuota ? max(0, min($quota, (int)$quotaCampaign['remaining'])) : 0;
        $barPct     = (int)round($remaining / $quota * 100);
        $quotaLabel = $remaining > 0
            ? 'Còn ' . $remaining . '/' . $quota . ' suất'
            : 'Hết suất ưu đãi';
        $html .= '<div class="mt-2">';
        $html .= '<div class="d-flex justify-content-between small text-muted">'
            . '<span>' . e($quotaLabel) . '</span>'
            . '<span>Tồn ' . $tongTon . ' đôi</span></div>';
        $html .= '<div class="progress mt-1" style="height: 6px;" role="progressbar"'
            . ' aria-label="Suất Flash Sale còn lại"'
            . ' aria-valuenow="' . $remaining . '" aria-valuemin="0" aria-valuemax="' . $quota . '">'
            . '<div class="progress-bar bg-danger" style="width: ' . $barPct . '%;"></div></div>';
        $html .= '</div>';
    } else {
        $html .= '<div class="small mt-2">';
        if ($tongTon <= 0) {
            $html .= '<span class="stock-out"><i class="bi bi-box-seam me-1"></i>Hết hàng</span>';
        } else {
            $html .= '<span class="stock-available"><i class="bi bi-box-seam me-1"></i>Còn '
                . $tongTon . ' đôi</span>';
        }
        $html .= '</div>';

        if ($section === 'clearance') {
            $clearNote = $meta['type'] === 'clearance'
                ? 'Hàng thanh lý'
                : 'Lẻ size tồn 1–' . CLEARANCE_MAX_STOCK;
            if ($tonLe > 0) {
                $clearNote .= ' · ' . $tonLe . ' đôi lẻ';
            }
            $html .= '<div class="small text-warning-emphasis fw-semibold mt-1">'
                . e($clearNote) . '</div>';
        }
    }

    $html .= '<a class="btn btn-bitis btn-sm mt-3 w-100" href="' . e($detailUrl) . '">'
        . '<i class="bi bi-eye me-1"></i>Xem chi tiết</a>';
    $html .= '</div></div></div>';

    return $html;
}

$pageTitle = 'Trang chủ – Biti\'s Store Huế 2';
require_once __DIR__ . '/../includes/header_client.php';
?>

<?php if ($isShowcaseMode): ?>
    <?php
    // 3 khu vực nổi bật ở chế độ xem mặc định (Chặng A 2B).
    $flashEnded    = ($flashNearest === null || !empty($flashNearest['ended']));
    $flashEndTs    = $flashNearest !== null ? (int)$flashNearest['end_ts'] : 0;
    $flashQuotaOut = ($flashNearest !== null && !empty($flashNearest['ended_by_quota']));
    $serverNowTs   = time();
    $flashProducts = $showcaseProducts['flash_sale'];
    $newProducts   = $showcaseProducts['new_arrival'];
    $clearProducts = $showcaseProducts['clearance'];
    ?>

    <!-- ========== KHU 1: FLASH SALE ========== -->
    <section class="card border-0 shadow-sm mb-4 overflow-hidden"
             id="khu-flash-sale"
             data-flash-end-ts="<?= $flashEndTs ?>"
             data-server-now-ts="<?= $serverNowTs ?>"
             data-flash-quota-exhausted="<?= $flashQuotaOut ? '1' : '0' ?>">
        <div class="card-header bg-danger-subtle border-danger-subtle d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h2 class="h5 fw-bold mb-0 text-danger-emphasis">
                    <i class="bi bi-lightning-charge-fill me-1"></i>Flash Sale
                </h2>
                <span class="js-flash-status small text-muted">
                    <?php if ($flashEnded): ?>
                        <span class="fw-bold text-danger">Đã kết thúc</span>
                    <?php else: ?>
                        Kết thúc mã <strong><?= e($flashNearest['MaCode']) ?></strong> sau
                        <strong class="js-flash-time text-danger"><?= e(storefrontFormatCountdown($flashEndTs - $serverNowTs)) ?></strong>
                    <?php endif; ?>
                </span>
            </div>
            <a class="small fw-semibold link-danger text-decoration-none"
               href="<?= e(BASE_URL) ?>/client/index.php?uu_dai=flash_sale">
                Xem tất cả Flash Sale <i class="bi bi-arrow-right-short"></i>
            </a>
        </div>
        <div class="card-body bg-danger-subtle bg-opacity-10 p-3">
            <?php if ($flashProducts === []): ?>
                <p class="text-muted small mb-0">Chưa có sản phẩm Flash Sale đang bán.</p>
            <?php else: ?>
                <div class="d-flex flex-nowrap gap-3 overflow-auto pb-2 store-showcase-row">
                    <?php foreach ($flashProducts as $product): ?>
                        <?php
                        $pMeta = parseProductBadgeMeta(isset($product['MoTa']) ? (string)$product['MoTa'] : null);
                        $pPct  = (int)$pMeta['discount_pct'];
                        $pCamp = $flashByPct[$pPct] ?? ($flashNearest ?? []);
                        echo storefrontShowcaseCard($product, 'flash_sale', $pCamp);
                        ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- ========== KHU 2: HÀNG MỚI VỀ ========== -->
    <section class="card border-0 shadow-sm mb-4 overflow-hidden" id="khu-hang-moi">
        <div class="card-header bg-primary-subtle border-primary-subtle d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h2 class="h5 fw-bold mb-0 text-primary-emphasis">
                    <i class="bi bi-stars me-1"></i>Hàng Mới Về
                </h2>
                <span class="badge rounded-pill text-bg-success">Mới</span>
                <span class="small text-muted">Bộ sưu tập mới lên kệ</span>
            </div>
            <a class="small fw-semibold text-decoration-none"
               href="<?= e(BASE_URL) ?>/client/index.php?uu_dai=hang_moi">
                Xem tất cả Hàng mới <i class="bi bi-arrow-right-short"></i>
            </a>
        </div>
        <div class="card-body bg-primary-subtle bg-opacity-10 p-3">
            <?php if ($newProducts === []): ?>
                <p class="text-muted small mb-0">Chưa có sản phẩm Hàng Mới Về đang bán.</p>
            <?php else: ?>
                <div class="d-flex flex-nowrap gap-3 overflow-auto pb-2 store-showcase-row">
                    <?php foreach ($newProducts as $product): ?>
                        <?= storefrontShowcaseCard($product, 'new_arrival') ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- ========== KHU 3: GÓC THANH LÝ / LẺ SIZE ========== -->
    <section class="card border-0 shadow-sm mb-4 overflow-hidden" id="khu-thanh-ly">
        <div class="card-header bg-warning-subtle border-warning-subtle d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h2 class="h5 fw-bold mb-0 text-warning-emphasis">
                    <i class="bi bi-tags-fill me-1"></i>Góc Thanh Lý / Lẻ Size
                </h2>
                <span class="small text-muted">
                    Hàng thanh lý &amp; lẻ size tồn 1–<?= (int)CLEARANCE_MAX_STOCK ?> đôi
                </span>
            </div>
            <a class="small fw-semibold link-warning text-decoration-none"
               href="<?= e(BASE_URL) ?>/client/index.php?uu_dai=thanh_ly">
                Xem tất cả Thanh lý <i class="bi bi-arrow-right-short"></i>
            </a>
        </div>
        <div class="card-body bg-warning-subtle bg-opacity-10 p-3">
            <?php if ($clearProducts === []): ?>
                <p class="text-muted small mb-0">Chưa có sản phẩm thanh lý / lẻ size.</p>
            <?php else: ?>
                <div class="d-flex flex-nowrap gap-3 overflow-auto pb-2 store-showcase-row">
                    <?php foreach ($clearProducts as $product): ?>
                        <?= storefrontShowcaseCard($product, 'clearance') ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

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
                        $metaCard   = parseProductBadgeMeta(isset($product['MoTa']) ? (string)$product['MoTa'] : null);
                        $pctCard    = (int)$metaCard['discount_pct'];
                        $origCard   = storefrontOriginalPrice($product, $metaCard);
                        $isSaleCard = in_array($metaCard['type'], ['flash_sale', 'clearance'], true);
                        $isOutCard  = ((int)($product['TongTonKho'] ?? 0) <= 0);
                        ?>
                        <div class="<?= e($gridCols) ?>">
                            <div class="card product-card h-100">
                                <a href="<?= e($detailUrl) ?>" aria-label="Xem chi tiết <?= e($product['TenSP']) ?>">
                                    <?= storefrontProductImage($product) ?>
                                </a>
                                <div class="card-body d-flex flex-column">
                                    <!-- Chấm tròn màu sắc -->
                                    <?= storefrontColorDots($colorsCard) ?>

                                    <div class="d-flex flex-wrap gap-1 mt-2">
                                        <?php if ($isOutCard): ?>
                                            <span class="badge rounded-pill text-bg-danger"><i class="bi bi-x-circle-fill me-1" aria-hidden="true"></i>Hết hàng</span>
                                        <?php endif; ?>
                                        <?php if ($metaCard['type'] === 'flash_sale'): ?>
                                            <span class="badge rounded-pill text-bg-danger"><i class="bi bi-lightning-charge-fill me-1"></i>Flash Sale</span>
                                            <?php if ($pctCard > 0): ?>
                                                <span class="badge rounded-pill text-bg-warning text-dark">-<?= $pctCard ?>%</span>
                                            <?php endif; ?>
                                        <?php elseif ($metaCard['type'] === 'clearance'): ?>
                                            <span class="badge rounded-pill text-bg-warning text-dark">Thanh lý</span>
                                            <?php if ($pctCard > 0): ?>
                                                <span class="badge rounded-pill text-bg-danger">-<?= $pctCard ?>%</span>
                                            <?php endif; ?>
                                        <?php elseif ($metaCard['type'] === 'new_arrival'): ?>
                                            <span class="badge rounded-pill text-bg-success"><i class="bi bi-stars me-1"></i>Mới</span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="product-meta mt-1 mb-1"><?= e($product['TenDM']) ?></div>
                                    <a class="product-name text-decoration-none text-reset"
                                       href="<?= e($detailUrl) ?>"><?= e($product['TenSP']) ?></a>

                                    <div class="product-price mt-2"><?= e(formatVND($product['GiaBan'])) ?></div>
                                    <?php if ($isSaleCard && $origCard > (int)$product['GiaBan']): ?>
                                        <div class="small text-muted text-decoration-line-through">
                                            <?= e(formatVND($origCard)) ?>
                                        </div>
                                    <?php endif; ?>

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

    // Đếm ngược Flash Sale tới 23:59:59 ngày kết thúc mã gần nhất (Chặng A 2B).
    // Dùng chênh lệch giờ server – trình duyệt để tránh lệch múi giờ.
    (function () {
        var flashBox = document.getElementById('khu-flash-sale');
        if (!flashBox) {
            return;
        }
        var endTs = parseInt(flashBox.getAttribute('data-flash-end-ts') || '0', 10);
        var serverNow = parseInt(flashBox.getAttribute('data-server-now-ts') || '0', 10);
        var quotaOut = flashBox.getAttribute('data-flash-quota-exhausted') === '1';
        var statusEl = flashBox.querySelector('.js-flash-status');
        var timeEl = flashBox.querySelector('.js-flash-time');
        if (!statusEl || !timeEl) {
            return;
        }

        var offsetMs = (serverNow * 1000) - Date.now();
        var timer = null;

        function pad2(n) {
            return n < 10 ? '0' + n : String(n);
        }

        function formatRemain(sec) {
            var days = Math.floor(sec / 86400);
            var hours = Math.floor((sec % 86400) / 3600);
            var mins = Math.floor((sec % 3600) / 60);
            var secs = sec % 60;
            var clock = pad2(hours) + ':' + pad2(mins) + ':' + pad2(secs);
            return days > 0 ? days + ' ngày ' + clock : clock;
        }

        function showEnded() {
            statusEl.textContent = 'Đã kết thúc';
            statusEl.classList.add('fw-bold', 'text-danger');
            if (timer !== null) {
                clearInterval(timer);
                timer = null;
            }
        }

        function tick() {
            if (quotaOut || endTs <= 0) {
                showEnded();
                return;
            }
            var remain = endTs - Math.floor((Date.now() + offsetMs) / 1000);
            if (remain <= 0) {
                showEnded();
                return;
            }
            timeEl.textContent = formatRemain(remain);
        }

        tick();
        if (!quotaOut && endTs > 0 && statusEl.textContent.trim() !== 'Đã kết thúc') {
            timer = setInterval(tick, 1000);
        }
    })();
</script>

<?php require_once __DIR__ . '/../includes/footer_client.php'; ?>

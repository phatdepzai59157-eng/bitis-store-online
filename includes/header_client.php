<?php
/**
 * includes/header_client.php
 * Khung đầu trang (Head + Navbar) cho khu vực khách hàng – Storefront.
 * Các trang trong client/ đặt biến $pageTitle (tùy chọn) rồi require file này.
 */

require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../models/cart_model.php';   // getCartTotalItems() – US06
require_once __DIR__ . '/../models/product_model.php'; // getCategoriesByGroup() – mega-menu (Chặng 9)

$pageTitle   = $pageTitle ?? 'Biti\'s Store Huế 2';
$currentFile = basename($_SERVER['SCRIPT_NAME']);
$isLoggedIn  = !empty($_SESSION['ma_tk']);
$isCustomer  = ($_SESSION['loai_nguoi_dung'] ?? '') === 'KHACHHANG';
$hoTen       = $_SESSION['ho_ten'] ?? '';

// Badge giỏ hàng: khách hàng đã đăng nhập thì đọc TRỰC TIẾP từ GIOHANG
// (nguồn chuẩn) thay vì tin vào session; khách vãng lai không có giỏ.
$cartCount = 0;
if ($isCustomer && !empty($_SESSION['ma_kh'])) {
    try {
        $cartCount = getCartTotalItems($pdo, (string)$_SESSION['ma_kh']);
        $_SESSION['cart_count'] = $cartCount;
    } catch (PDOException $e) {
        // Không để mất trang chỉ vì badge giỏ hàng – dùng lại giá trị session cũ.
        $cartCount = (int)($_SESSION['cart_count'] ?? 0);
        error_log('header_client cart badge: ' . $e->getMessage());
    }
} else {
    unset($_SESSION['cart_count']);
}

// Nhóm / thương hiệu đang xem (Chặng 9) – dùng để tô đậm menu.
$currentGt    = in_array((string)($_GET['gt'] ?? ''), ['nam', 'nu', 'tre_em'], true)
    ? (string)$_GET['gt']
    : '';
$currentBrand = ((string)($_GET['brand'] ?? '')) === 'hunter' ? 'hunter' : '';

// Nhóm nhãn nổi bật Storefront (Chặng A 2B) – Flash Sale / Hàng mới / Thanh lý.
$currentUuDai = (string)($_GET['uu_dai'] ?? '');
if (!in_array($currentUuDai, ['flash_sale', 'hang_moi', 'thanh_ly'], true)) {
    $currentUuDai = '';
}

// Trạng thái menu đang active.
$activeHome   = ($currentFile === 'index.php' && empty($_GET['dm'])
    && $currentGt === '' && $currentBrand === '' && $currentUuDai === '');
$activeFlash  = ($currentFile === 'index.php' && $currentUuDai === 'flash_sale');
$activeNew    = ($currentFile === 'index.php' && $currentUuDai === 'hang_moi');
$activeClear  = ($currentFile === 'index.php' && $currentUuDai === 'thanh_ly');
$activeOrders = ($currentFile === 'orders.php');

// Mega-menu Nam / Nữ / Trẻ em (Chặng 9): mỗi nhóm gồm cột "Tất cả sản phẩm"
// + cột "Giày - Dép" với các danh mục THỰC CÓ sản phẩm đang bán trong nhóm đó.
$megaGroups = [
    'nam'    => ['label' => 'Nam',    'items' => getCategoriesByGroup($pdo, 'nam')],
    'nu'     => ['label' => 'Nữ',     'items' => getCategoriesByGroup($pdo, 'nu')],
    'tre_em' => ['label' => 'Trẻ em', 'items' => getCategoriesByGroup($pdo, 'tre_em')],
];

// Nút "Về quản trị" cho nhân viên/quản lý đang xem trang khách hàng –
// trang mặc định theo chức vụ (Chặng 6).
$adminHomeUrl = '';
if (!empty($_SESSION['ma_nv'])) {
    $adminHomeUrl = match ((string)($_SESSION['ma_cv'] ?? '')) {
        ROLE_CASHIER   => BASE_URL . '/admin/pos.php',      // CV02 – Thu ngân
        ROLE_SALES     => BASE_URL . '/admin/orders.php',   // CV03 – Nhân viên bán hàng
        ROLE_WAREHOUSE => BASE_URL . '/admin/imports.php',  // CV04 – Nhân viên kho
        default        => BASE_URL . '/admin/dashboard.php' // CV01 – Quản lý
    };
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(BASE_URL) ?>/assets/css/style.css" rel="stylesheet">
    <style>
        /* Liên kết lọc nhanh trên Navbar + dải sản phẩm nổi bật (Chặng A 2B) */
        .nav-quick-link {
            font-size: 0.86rem;
            padding: 0.4rem 0.55rem !important;
            white-space: nowrap;
        }
        .nav-quick-flash { color: #b42318 !important; }
        .nav-quick-new { color: #0f5132 !important; }
        .nav-quick-clear { color: #8a5300 !important; }
        .nav-quick-link:hover,
        .nav-quick-link.active { background-color: #f4f7fb; }
        .store-showcase-row {
            scroll-snap-type: x proximity;
            -webkit-overflow-scrolling: touch;
        }
        .store-showcase-item {
            width: 232px;
            flex: 0 0 auto;
            scroll-snap-align: start;
        }
        .store-showcase-desc {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            min-height: 2.5em;
        }
        @media (max-width: 575.98px) {
            .store-showcase-item { width: 82vw; }
        }
    </style>
</head>
<body data-base-url="<?= e(BASE_URL) ?>"
      data-cart-api="<?= e(BASE_URL) ?>/api/cart_action.php"
      data-promo-api="<?= e(BASE_URL) ?>/api/apply_promo.php">

<!-- Navbar Storefront -->
<nav class="navbar navbar-expand-lg client-navbar sticky-top">
    <div class="container">
        <a class="navbar-brand" href="<?= e(BASE_URL) ?>/client/index.php">
            <span class="brand-badge">BITI'S</span>
            <span class="brand-store">CỬA HÀNG HUẾ 2</span>
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#clientNavbar"
                aria-controls="clientNavbar" aria-expanded="false" aria-label="Chuyển đổi điều hướng">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="clientNavbar">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link nav-link-client<?= $activeHome ? ' active' : '' ?>"
                       href="<?= e(BASE_URL) ?>/client/index.php">Trang chủ</a>
                </li>

                <?php // Mega-menu nhóm Nam / Nữ / Trẻ em – hover (desktop) / bấm (mobile). ?>
                <?php foreach ($megaGroups as $gtKey => $megaGroup): ?>
                    <?php $isCurrentGt = ($currentGt === $gtKey); ?>
                    <li class="nav-item dropdown nav-mega">
                        <a class="nav-link nav-link-client dropdown-toggle<?= $isCurrentGt ? ' active' : '' ?>"
                           href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <?= e($megaGroup['label']) ?>
                        </a>
                        <div class="dropdown-menu mega-menu">
                            <div class="mega-inner">
                                <!-- Cột 1: toàn bộ sản phẩm của nhóm -->
                                <div class="mega-col">
                                    <a class="mega-all"
                                       href="<?= e(BASE_URL) ?>/client/index.php?gt=<?= rawurlencode($gtKey) ?>">
                                        <i class="bi bi-grid-3x3-gap me-1"></i>Tất cả sản phẩm <?= e($megaGroup['label']) ?>
                                    </a>
                                </div>
                                <!-- Cột 2: các danh mục thực có sản phẩm trong nhóm -->
                                <div class="mega-col">
                                    <div class="mega-heading">Giày - Dép</div>
                                    <?php if ($megaGroup['items'] === []): ?>
                                        <span class="mega-empty">Chưa có sản phẩm</span>
                                    <?php else: ?>
                                        <?php foreach ($megaGroup['items'] as $megaCat): ?>
                                            <a class="mega-link"
                                               href="<?= e(BASE_URL) ?>/client/index.php?gt=<?= rawurlencode($gtKey) ?>&amp;dm=<?= rawurlencode((string)$megaCat['MaDM']) ?>">
                                                <?= e($megaCat['TenDM']) ?>
                                            </a>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>

                <li class="nav-item">
                    <a class="nav-link nav-link-client<?= $currentBrand === 'hunter' ? ' active' : '' ?>"
                       href="<?= e(BASE_URL) ?>/client/index.php?brand=hunter">Hunter</a>
                </li>

                <!-- Lọc nhanh nhãn nổi bật (Chặng A 2B) -->
                <li class="nav-item">
                    <a class="nav-link nav-link-client nav-quick-link nav-quick-flash<?= $activeFlash ? ' active' : '' ?>"
                       href="<?= e(BASE_URL) ?>/client/index.php?uu_dai=flash_sale">
                        <i class="bi bi-lightning-charge-fill me-1"></i>Flash Sale
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-client nav-quick-link nav-quick-new<?= $activeNew ? ' active' : '' ?>"
                       href="<?= e(BASE_URL) ?>/client/index.php?uu_dai=hang_moi">
                        <i class="bi bi-stars me-1"></i>Hàng mới
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-client nav-quick-link nav-quick-clear<?= $activeClear ? ' active' : '' ?>"
                       href="<?= e(BASE_URL) ?>/client/index.php?uu_dai=thanh_ly">
                        <i class="bi bi-tags-fill me-1"></i>Thanh lý
                    </a>
                </li>

                <?php if ($isCustomer): ?>
                    <li class="nav-item">
                        <a class="nav-link nav-link-client<?= $activeOrders ? ' active' : '' ?>"
                           href="<?= e(BASE_URL) ?>/client/orders.php">Đơn hàng của tôi</a>
                    </li>
                <?php endif; ?>
            </ul>

            <div class="d-flex align-items-center gap-2">
                <!-- Ô tìm kiếm nhỏ gọn – dùng đúng tham số GET kw của client/index.php -->
                <form class="nav-search d-flex align-items-center" role="search" method="get"
                      action="<?= e(BASE_URL) ?>/client/index.php">
                    <label class="visually-hidden" for="nav_kw">Tìm kiếm sản phẩm</label>
                    <input class="form-control form-control-sm" type="search" id="nav_kw" name="kw"
                           maxlength="100" value="<?= e(trim((string)($_GET['kw'] ?? ''))) ?>"
                           placeholder="Tìm giày...">
                    <button class="btn nav-search-btn" type="submit" aria-label="Tìm kiếm">
                        <i class="bi bi-search"></i>
                    </button>
                </form>

                <?php if ($adminHomeUrl !== ''): ?>
                    <!-- Nhân viên/quản lý: quay nhanh về khu vực quản trị -->
                    <a class="btn btn-admin-back btn-sm" href="<?= e($adminHomeUrl) ?>">
                        <i class="bi bi-arrow-left me-1"></i>Về quản trị
                    </a>
                <?php endif; ?>

                <!-- Giỏ hàng kèm badge số lượng (US06: cart.js cập nhật trực tiếp) -->
                <a class="cart-link" id="cart_link" href="<?= e(BASE_URL) ?>/client/cart.php" title="Giỏ hàng">
                    <i class="bi bi-bag fs-5"></i>
                    <?php if ($cartCount > 0): ?>
                        <span class="cart-badge" id="cart_badge"><?= $cartCount ?></span>
                    <?php endif; ?>
                </a>

                <?php if (!$isLoggedIn): ?>
                    <!-- Khách vãng lai -->
                    <a class="btn btn-login-outline btn-sm px-3"
                       href="<?= e(BASE_URL) ?>/auth/login.php">Đăng nhập</a>
                    <a class="btn btn-bitis btn-sm px-3"
                       href="<?= e(BASE_URL) ?>/auth/register.php">Đăng ký</a>
                <?php else: ?>
                    <!-- Đã đăng nhập: Xin chào + dropdown -->
                    <div class="dropdown">
                        <a class="d-flex align-items-center gap-2 user-greeting dropdown-toggle"
                           href="#" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-person-circle fs-5"></i>
                            <span>Xin chào, <?= e($hoTen) ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <?php if ($isCustomer): ?>
                                <li>
                                    <a class="dropdown-item" href="<?= e(BASE_URL) ?>/client/profile.php">
                                        <i class="bi bi-person me-2"></i>Hồ sơ
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="<?= e(BASE_URL) ?>/client/orders.php">
                                        <i class="bi bi-receipt me-2"></i>Đơn hàng
                                    </a>
                                </li>
                                <li><hr class="dropdown-divider"></li>
                            <?php endif; ?>
                            <?php if ($adminHomeUrl !== ''): ?>
                                <li>
                                    <a class="dropdown-item" href="<?= e($adminHomeUrl) ?>">
                                        <i class="bi bi-speedometer2 me-2"></i>Về trang quản trị
                                    </a>
                                </li>
                                <li><hr class="dropdown-divider"></li>
                            <?php endif; ?>
                            <li>
                                <a class="dropdown-item text-danger" href="<?= e(BASE_URL) ?>/auth/logout.php">
                                    <i class="bi bi-box-arrow-right me-2"></i>Đăng xuất
                                </a>
                            </li>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<script>
    // Mega-menu Nam / Nữ / Trẻ em (Chặng 9): trên desktop menu mở bằng hover (CSS),
    // trên mobile mở bằng Bootstrap dropdown (bấm). Nếu người bấm nút khi đang hover
    // rồi bỏ chuột đi, Bootstrap giữ .show → tự đóng để không bị 2 menu mở cùng lúc.
    (function () {
        var isDesktop = window.matchMedia('(min-width: 992px)');
        document.querySelectorAll('.nav-mega').forEach(function (item) {
            item.addEventListener('mouseleave', function () {
                if (!isDesktop.matches || typeof bootstrap === 'undefined') {
                    return;
                }
                var toggle = item.querySelector('[data-bs-toggle="dropdown"]');
                var menu = item.querySelector('.dropdown-menu');
                if (toggle && menu && menu.classList.contains('show')) {
                    bootstrap.Dropdown.getOrCreateInstance(toggle).hide();
                }
            });
        });
    })();
</script>

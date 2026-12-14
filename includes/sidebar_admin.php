<?php
/**
 * includes/sidebar_admin.php
 * Thanh điều hướng khu vực quản trị – CHỈ hiển thị mục menu đúng quyền $_SESSION['ma_cv'].
 * Được header_admin.php yêu cầu bằng require (file view thuần HTML, không khai báo hàm/class,
 * nên an toàn khi render lại nhiều lần trong cùng process test).
 *
 * Quyền menu khớp README.md:
 *   CV01 – Quản lý: toàn bộ menu.
 *   CV02 – Thu ngân: POS, Đơn Online, Đổi trả, Sản phẩm (xem), Khách hàng.
 *   CV03 – Nhân viên bán hàng: Sản phẩm (tra cứu), Đơn Online.
 *   CV04 – Nhân viên kho: Nhập kho, Kiểm kê.
 */

require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/helpers.php';

$currentFile = basename($_SERVER['SCRIPT_NAME']);
$maCv        = $_SESSION['ma_cv'] ?? '';
$hoTen       = $_SESSION['ho_ten'] ?? '';
$maNv        = $_SESSION['ma_nv'] ?? '';

// Cấu trúc menu: mỗi nhóm có nhãn hiển thị; nhóm 1 mục → link trực tiếp với nhãn nhóm;
// nhóm nhiều mục → nhãn nhóm là tiêu đề section, các trang là mục con.
$menuGroups = [
    [
        'label' => 'Tổng quan hệ thống',
        'display' => 'link',
        'items' => [
            ['label' => 'Tổng quan hệ thống', 'file' => 'dashboard.php', 'icon' => 'bi-speedometer2', 'roles' => [ROLE_ADMIN]],
        ],
    ],
    [
        'label' => 'Sản phẩm & Kho hàng',
        'display' => 'link',
        'items' => [
            ['label' => 'Sản phẩm & Kho hàng', 'file' => 'products.php', 'icon' => 'bi-box-seam', 'roles' => [ROLE_ADMIN, ROLE_CASHIER, ROLE_SALES]],
        ],
    ],
    [
        'label' => 'Danh mục / Màu / Size',
        'display' => 'link',
        'items' => [
            ['label' => 'Danh mục / Màu / Size', 'file' => 'categories.php', 'icon' => 'bi-tags', 'roles' => [ROLE_ADMIN]],
        ],
    ],
    [
        'label' => 'Bán hàng tại quầy POS',
        'display' => 'link',
        'items' => [
            ['label' => 'Bán hàng tại quầy POS', 'file' => 'pos.php', 'icon' => 'bi-cash-register', 'roles' => [ROLE_ADMIN, ROLE_CASHIER]],
        ],
    ],
    [
        'label' => 'Đơn Online & Đổi trả',
        'display' => 'section',
        'items' => [
            ['label' => 'Đơn Online', 'file' => 'orders.php', 'icon' => 'bi-cart-check', 'roles' => [ROLE_ADMIN, ROLE_CASHIER, ROLE_SALES]],
            ['label' => 'Đổi trả', 'file' => 'returns.php', 'icon' => 'bi-arrow-repeat', 'roles' => [ROLE_ADMIN, ROLE_CASHIER]],
        ],
    ],
    [
        'label' => 'Nhập kho & Kiểm kê',
        'display' => 'section',
        'items' => [
            ['label' => 'Nhập kho', 'file' => 'imports.php', 'icon' => 'bi-box-arrow-in-down', 'roles' => [ROLE_ADMIN, ROLE_WAREHOUSE]],
            ['label' => 'Kiểm kê', 'file' => 'inventory_checks.php', 'icon' => 'bi-clipboard-check', 'roles' => [ROLE_ADMIN, ROLE_WAREHOUSE]],
            ['label' => 'Nhà cung cấp', 'file' => 'suppliers.php', 'icon' => 'bi-truck', 'roles' => [ROLE_ADMIN]],
        ],
    ],
    [
        'label' => 'Nhân sự & Khuyến mãi',
        'display' => 'section',
        'items' => [
            ['label' => 'Nhân sự', 'file' => 'staff.php', 'icon' => 'bi-people', 'roles' => [ROLE_ADMIN]],
            ['label' => 'Khuyến mãi', 'file' => 'promotions.php', 'icon' => 'bi-badge-percent', 'roles' => [ROLE_ADMIN]],
            ['label' => 'Khách hàng', 'file' => 'customers.php', 'icon' => 'bi-person-vcard', 'roles' => [ROLE_ADMIN, ROLE_CASHIER]],
        ],
    ],
];
?>

<!-- Sidebar Admin -->
<aside class="admin-sidebar">
    <!-- Logo -->
    <div class="admin-brand">
        <span class="brand-badge">BITI'S</span>
        <span class="brand-admin-text">ADMIN</span>
    </div>

    <!-- Menu động theo chức vụ -->
    <nav class="admin-menu">
        <?php foreach ($menuGroups as $group): ?>
            <?php
            $visibleItems = array_values(array_filter(
                $group['items'],
                static fn (array $item): bool => in_array($maCv, $item['roles'], true)
            ));
            if ($visibleItems === []) {
                continue;
            }
            ?>
            <?php if ($group['display'] === 'link'): ?>
                <?php $item = $visibleItems[0]; ?>
                <a class="admin-menu-link<?= $currentFile === $item['file'] ? ' active' : '' ?>"
                   href="<?= e(BASE_URL) ?>/admin/<?= e($item['file']) ?>">
                    <i class="bi <?= e($item['icon']) ?> menu-icon"></i>
                    <span><?= e($group['label']) ?></span>
                </a>
            <?php else: ?>
                <div class="admin-menu-section"><?= e($group['label']) ?></div>
                <?php foreach ($visibleItems as $item): ?>
                    <a class="admin-menu-link<?= $currentFile === $item['file'] ? ' active' : '' ?>"
                       href="<?= e(BASE_URL) ?>/admin/<?= e($item['file']) ?>">
                        <i class="bi <?= e($item['icon']) ?> menu-icon"></i>
                        <span><?= e($item['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>

    <!-- Chân sidebar: Xem cửa hàng (US26), Đăng xuất, Thẻ nhân viên -->
    <div class="admin-sidebar-footer">
        <a class="admin-storefront-btn" href="<?= e(BASE_URL) ?>/client/index.php" target="_blank" rel="noopener">
            <i class="bi bi-shop"></i> Xem cửa hàng (Storefront)
        </a>
        <a class="admin-logout-link" href="<?= e(BASE_URL) ?>/auth/logout.php">
            <i class="bi bi-box-arrow-right"></i> Đăng xuất
        </a>
        <div class="staff-card">
            <div class="staff-name"><?= e($hoTen) ?></div>
            <div class="staff-meta">Mã NV: <?= e($maNv) ?></div>
            <div class="staff-meta"><?= e(positionName($maCv)) ?></div>
        </div>
    </div>
</aside>

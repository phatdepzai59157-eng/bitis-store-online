<?php
/**
 * includes/header_client.php
 * Khung đầu trang (Head + Navbar) cho khu vực khách hàng – Storefront.
 * Các trang trong client/ đặt biến $pageTitle (tùy chọn) rồi require file này.
 */

require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/helpers.php';

$pageTitle   = $pageTitle ?? 'Biti\'s Store Huế 2';
$currentFile = basename($_SERVER['SCRIPT_NAME']);
$isLoggedIn  = !empty($_SESSION['ma_tk']);
$isCustomer  = ($_SESSION['loai_nguoi_dung'] ?? '') === 'KHACHHANG';
$hoTen       = $_SESSION['ho_ten'] ?? '';
$cartCount   = (int)($_SESSION['cart_count'] ?? 0);

// Trạng thái menu đang active.
$activeHome   = ($currentFile === 'index.php' && empty($_GET['dm']));
$activeOrders = ($currentFile === 'orders.php');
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
</head>
<body>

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
                <li class="nav-item">
                    <a class="nav-link nav-link-client"
                       href="<?= e(BASE_URL) ?>/client/index.php?dm=DM01">Giày Thể Thao Hunter</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-client"
                       href="<?= e(BASE_URL) ?>/client/index.php?dm=DM02">Giày Sandal</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-client"
                       href="<?= e(BASE_URL) ?>/client/index.php?dm=DM05">Dép EVA</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link nav-link-client<?= $activeOrders ? ' active' : '' ?>"
                       href="<?= e(BASE_URL) ?>/client/orders.php">Đơn hàng của tôi</a>
                </li>
            </ul>

            <div class="d-flex align-items-center gap-2">
                <!-- Giỏ hàng kèm badge số lượng -->
                <a class="cart-link" href="<?= e(BASE_URL) ?>/client/cart.php" title="Giỏ hàng">
                    <i class="bi bi-bag fs-5"></i>
                    <?php if ($cartCount > 0): ?>
                        <span class="cart-badge"><?= $cartCount ?></span>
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

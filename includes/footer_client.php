<?php
/**
 * includes/footer_client.php
 * Khung chân trang cho khu vực khách hàng – Storefront.
 * Lu luôn chạy sau header_client.php.
 */

require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/helpers.php';
?>

<!-- Footer: Cửa hàng Tiếp Thị Biti's Huế 2 -->
<footer class="client-footer">
    <div class="container">
        <div class="row g-4">
            <div class="col-md-6">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="brand-badge">BITI'S</span>
                    <span class="footer-store-name">Cửa hàng Tiếp Thị Biti's Huế 2</span>
                </div>
                <p class="mb-1">232 Hùng Vương, TP. Huế</p>
                <p class="mb-0">Bán giày dép &amp; đặt hàng trực tuyến – Hệ thống quản lý Biti's Store &amp; Online.</p>
            </div>
            <div class="col-md-6 text-md-end">
                <p class="mb-1">
                    <a class="footer-link" href="<?= e(BASE_URL) ?>/client/index.php">Trang chủ</a>
                </p>
                <p class="mb-1">
                    <a class="footer-link" href="<?= e(BASE_URL) ?>/client/cart.php">Giỏ hàng</a>
                </p>
                <p class="mb-0">
                    <a class="footer-link" href="<?= e(BASE_URL) ?>/auth/login.php">Đăng nhập</a>
                </p>
            </div>
        </div>
        <div class="footer-copy text-center">
            © 2026 Biti's Store Huế 2 – Cửa hàng Tiếp Thị Biti's.
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

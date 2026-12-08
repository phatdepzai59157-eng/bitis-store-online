<?php
/**
 * client/cart.php (US06 – Sprint 2)
 * Giỏ hàng trực tuyến: xem giỏ, tăng/giảm số lượng, xóa biến thể
 * (chặn vượt BIENTHE_SANPHAM.SoLuongTon theo models/cart_model.php).
 *
 * Giá bán hiển thị ĐÃ bao gồm thuế GTGT 8%.
 * Giao diện tăng/giảm/xóa chạy bằng assets/js/cart.js → api/cart_action.php;
 * nếu trình duyệt tắt JS, form POST fallback bên dưới vẫn thêm được sản phẩm.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../models/cart_model.php';
// Dùng hằng PRODUCT_STATUS_SELLING để cảnh báo sản phẩm không còn đang bán.
require_once __DIR__ . '/../models/product_model.php';

// Bắt buộc phải đăng nhập bằng tài khoản khách hàng (US06).
requireCustomer();

$maKH = (string)$_SESSION['ma_kh'];

/* ------------------------------------------------------------
 * 1. Nhận POST không-JS (fallback từ client/product_detail.php)
 *    → thêm vào giỏ rồi PRG (Post/Redirect/Get) về chính trang này.
 * ------------------------------------------------------------ */
if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'add') {
        $maBienThe = trim((string)($_POST['ma_bien_the'] ?? ''));
        $soLuong   = (int)($_POST['so_luong'] ?? 1);

        $result = addToCart($pdo, $maKH, $maBienThe, $soLuong);

        if ($result['error'] !== '') {
            $_SESSION['flash_error'] = $result['error'];
        } else {
            $_SESSION['flash_success'] = 'Đã thêm sản phẩm vào giỏ hàng.';
        }
    }

    header('Location: ' . BASE_URL . '/client/cart.php');
    exit;
}

/* ------------------------------------------------------------
 * 2. Nạp dữ liệu giỏ hàng
 * ------------------------------------------------------------ */
$cartItems   = getCartByCustomer($pdo, $maKH);
$totalItems  = getCartTotalItems($pdo, $maKH);
$totalAmount = getCartTotalAmount($pdo, $maKH);

$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

/* ------------------------------------------------------------
 * US07 – Mã khuyến mãi đã áp dụng (lưu ở $_SESSION['ma_khuyen_mai'])
 * Tính lại với TỔNG TIỀN MỚI của giỏ. Nếu mã hết hạn / không còn hợp lệ
 * thì tự gỡ khỏi giỏ để số tiền giảm không bao giờ bị sai.
 * ------------------------------------------------------------ */
$appliedPromo   = $_SESSION['ma_khuyen_mai'] ?? null;
$promoDiscount  = 0;
$promoFinal     = $totalAmount;
$promoLoaiText  = '';

if ($appliedPromo !== null) {
    if ($totalAmount <= 0) {
        // Giỏ trống → không giữ mã khuyến mãi.
        unset($_SESSION['ma_khuyen_mai']);
        $appliedPromo = null;
    } else {
        $promoCode     = (string)($appliedPromo['MaCode'] ?? '');
        $promoRecheck  = validatePromoCode($pdo, $promoCode, $totalAmount);

        if ($promoRecheck['valid'] === true) {
            $promoDiscount = (int)$promoRecheck['discount_amount'];
            $promoFinal    = (int)$promoRecheck['final_total'];

            $_SESSION['ma_khuyen_mai'] = array_merge($appliedPromo, [
                'subtotal'        => $totalAmount,
                'discount_amount' => $promoDiscount,
                'final_total'     => $promoFinal,
            ]);
            $appliedPromo = $_SESSION['ma_khuyen_mai'];
        } else {
            // Mã không còn hiệu lực → gỡ khỏi giỏ và báo cho khách biết.
            unset($_SESSION['ma_khuyen_mai']);
            $appliedPromo  = null;
            $promoDiscount = 0;
            $promoFinal    = $totalAmount;
            $flashError    = trim($flashError . ' Mã khuyến mãi "' . $promoCode
                . '" đã được gỡ khỏi đơn hàng. ' . $promoRecheck['message']);
        }
    }
}

if ($appliedPromo !== null) {
    $promoLoaiText = ($appliedPromo['LoaiGiam'] ?? '') === 'PhanTram'
        ? 'Giảm ' . (int)($appliedPromo['GiaTriGiam'] ?? 0) . '%'
        : 'Giảm ' . formatVND((int)($appliedPromo['GiaTriGiam'] ?? 0));
}

$pageTitle = 'Giỏ hàng – Biti\'s Store Huế 2';

require_once __DIR__ . '/../includes/header_client.php';
?>

<section class="py-4">

    <!-- ========== ĐẦU TRANG ========== -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h3 fw-bold mb-0">
            <i class="bi bi-bag me-2"></i>Giỏ hàng
            <span class="fs-6 text-muted fw-normal">(<?= $totalItems ?> sản phẩm)</span>
        </h1>
        <a class="btn btn-outline-primary btn-sm" href="<?= e(BASE_URL) ?>/client/index.php">
            <i class="bi bi-arrow-left me-1"></i>Tiếp tục mua sắm
        </a>
    </div>

    <!-- Thông báo AJAX (cart.js) -->
    <div id="cart_alert" aria-live="polite"></div>

    <!-- Thông báo fallback (không-JS) -->
    <?php if ($flashSuccess !== ''): ?>
        <div class="alert alert-success py-2" role="alert">
            <i class="bi bi-check-circle me-1"></i><?= e($flashSuccess) ?>
        </div>
    <?php endif; ?>
    <?php if ($flashError !== ''): ?>
        <div class="alert alert-danger py-2" role="alert">
            <i class="bi bi-exclamation-triangle me-1"></i><?= e($flashError) ?>
        </div>
    <?php endif; ?>

    <?php if ($cartItems === []): ?>
        <!-- ========== GIỎ TRỐNG ========== -->
        <div class="card border text-center">
            <div class="card-body py-5">
                <i class="bi bi-bag-x fs-1 text-muted d-block mb-3"></i>
                <h2 class="h5 fw-bold">Giỏ hàng đang trống</h2>
                <p class="text-muted mb-4">Hãy chọn cho mình một đôi giày ưng ý nhé!</p>
                <a class="btn btn-bitis" href="<?= e(BASE_URL) ?>/client/index.php">
                    <i class="bi bi-shop me-1"></i>Mua sắm ngay
                </a>
            </div>
        </div>

    <?php else: ?>
        <!-- ========== BẢNG GIỎ HÀNG ========== -->
        <div id="cart-page">
            <div class="table-responsive">
                <table class="table align-middle mb-0" id="cart_table">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">Sản phẩm</th>
                            <th scope="col" class="text-end">Đơn giá</th>
                            <th scope="col">Số lượng</th>
                            <th scope="col" class="text-end">Thành tiền</th>
                            <th scope="col" class="text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody id="cart_items">
                        <?php foreach ($cartItems as $item): ?>
                            <?php
                            $gia       = (int)$item['GiaBan'];
                            $soLuong   = (int)$item['SoLuong'];
                            $ton       = (int)$item['SoLuongTon'];
                            $anhUrl    = getProductImageUrl($item['DuongDanAnh'] ?? null);
                            $urlDetail = BASE_URL . '/client/product_detail.php?id=' . rawurlencode($item['MaSP']);
                            $inputMax  = $ton > 0 ? $ton : 1;
                            ?>
                            <tr data-ma-bien-the="<?= e($item['MaBienThe']) ?>"
                                data-gia="<?= $gia ?>"
                                data-ton="<?= $ton ?>">
                                <!-- Ảnh + thông tin -->
                                <td>
                                    <div class="d-flex gap-3 align-items-center">
                                        <a href="<?= e($urlDetail) ?>" class="flex-shrink-0" aria-label="Xem chi tiết <?= e($item['TenSP']) ?>">
                                            <?php if ($anhUrl !== ''): ?>
                                                <img src="<?= e($anhUrl) ?>" alt="<?= e($item['TenSP']) ?>"
                                                     class="rounded border"
                                                     style="width: 72px; height: 72px; object-fit: cover;">
                                            <?php else: ?>
                                                <span class="rounded border bg-light text-muted d-inline-flex align-items-center justify-content-center"
                                                      style="width: 72px; height: 72px;" aria-hidden="true">
                                                    <i class="bi bi-image"></i>
                                                </span>
                                            <?php endif; ?>
                                        </a>
                                        <div>
                                            <a href="<?= e($urlDetail) ?>" class="fw-semibold text-decoration-none">
                                                <?= e($item['TenSP']) ?>
                                            </a>
                                            <div class="small text-muted"><?= e($item['TenDM']) ?></div>
                                            <div class="small">
                                                Màu: <strong><?= e($item['TenMau']) ?></strong>
                                                &middot; Size: <strong><?= e($item['TenKT']) ?></strong>
                                                &middot; SKU: <code><?= e($item['MaSKU']) ?></code>
                                            </div>
                                            <div class="small text-muted">Tồn kho: <?= $ton ?> đôi</div>

                                            <?php if ($item['TrangThaiSP'] !== PRODUCT_STATUS_SELLING): ?>
                                                <span class="badge text-bg-warning mt-1">
                                                    Sản phẩm đang <?= e($item['TrangThaiSP']) ?>
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($soLuong > $ton): ?>
                                                <div class="small text-danger mt-1">
                                                    Số lượng trong giỏ vượt tồn kho – vui lòng giảm xuống còn <?= $ton ?>.
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>

                                <!-- Đơn giá -->
                                <td class="text-end text-nowrap" data-cell="gia">
                                    <?= e(formatVND($gia)) ?>
                                </td>

                                <!-- Tăng / giảm số lượng -->
                                <td>
                                    <div class="input-group input-group-sm" style="width: 136px;">
                                        <button type="button" class="btn btn-outline-secondary"
                                                data-cart-action="dec" aria-label="Giảm số lượng">−</button>
                                        <input type="number" class="form-control text-center px-1"
                                               data-qty-input
                                               data-server-qty="<?= $soLuong ?>"
                                               value="<?= $soLuong ?>"
                                               min="1" max="<?= $inputMax ?>"
                                               inputmode="numeric" aria-label="Số lượng">
                                        <button type="button" class="btn btn-outline-secondary"
                                                data-cart-action="inc" aria-label="Tăng số lượng">+</button>
                                    </div>
                                </td>

                                <!-- Thành tiền -->
                                <td class="text-end fw-semibold text-nowrap" data-cell="thanh_tien">
                                    <?= e(formatVND($item['ThanhTien'])) ?>
                                </td>

                                <!-- Xóa -->
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-outline-danger"
                                            data-cart-action="remove">
                                        <i class="bi bi-trash"></i>
                                        <span class="d-none d-sm-inline ms-1">Xóa</span>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-light">
                            <td colspan="2" class="text-end fw-semibold">
                                Tổng tạm tính
                                (<span id="cart_tong_so_luong"><?= $totalItems ?></span> sản phẩm)
                            </td>
                            <td colspan="3" class="text-end">
                                <span id="cart_tong_tien" class="fs-5 fw-bold text-primary">
                                    <?= e(formatVND($totalAmount)) ?>
                                </span>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- ========== KHUYẾN MÃI (US07) ========== -->
            <div class="card border mt-3" id="promo_block">
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <i class="bi bi-ticket-perforated text-primary fs-5"></i>
                        <span class="fw-semibold">Mã khuyến mãi</span>
                        <span class="text-muted small">– áp dụng khi thanh toán</span>
                    </div>

                    <form id="promo_form" class="row g-2 align-items-center" autocomplete="off">
                        <div class="col-sm-7 col-md-5">
                            <label class="visually-hidden" for="ma_khuyen_mai">Mã khuyến mãi</label>
                            <input type="text" class="form-control text-uppercase" id="ma_khuyen_mai"
                                   name="ma_code" placeholder="VD: BITIS10"
                                   maxlength="50" autocapitalize="characters" autocomplete="off">
                        </div>
                        <div class="col-auto">
                            <button type="submit" class="btn btn-bitis" id="btn_ap_dung_ma">
                                <i class="bi bi-check2-circle me-1"></i>Áp dụng mã
                            </button>
                        </div>
                    </form>

                    <!-- Thông báo lỗi / thành công do cart.js hiển thị -->
                    <div id="promo_feedback" class="mt-2" aria-live="polite"></div>

                    <!-- Kết quả áp dụng (hiện khi mã hợp lệ) -->
                    <div id="promo_result" class="mt-2 border-top pt-2<?= $appliedPromo !== null ? '' : ' d-none' ?>"
                         <?php if ($appliedPromo !== null): ?>
                             data-code="<?= e($appliedPromo['MaCode'] ?? '') ?>"
                         <?php endif; ?>>
                        <div class="d-flex flex-wrap justify-content-between gap-1 small">
                            <span class="text-muted">
                                Mã <strong id="promo_ma_ap_dung"><?= e($appliedPromo['MaCode'] ?? '') ?></strong>
                                – <span id="promo_ten"><?= e($appliedPromo['TenChuongTrinh'] ?? '') ?></span>
                                (<span id="promo_loai"><?= e($promoLoaiText) ?></span>)
                            </span>
                            <span id="promo_giam" class="text-success fw-bold">
                                -<?= e(formatVND($promoDiscount)) ?>
                            </span>
                        </div>
                        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mt-1">
                            <span class="fw-semibold">Tổng tiền thanh toán</span>
                            <span id="promo_tong" class="fs-5 fw-bold text-primary">
                                <?= e(formatVND($promoFinal)) ?>
                            </span>
                        </div>
                        <div class="form-text">
                            Giá đã bao gồm thuế GTGT 8%. Tổng tạm tính
                            <?= e(formatVND($totalAmount)) ?> − khuyến mãi
                            <?= e(formatVND($promoDiscount)) ?>.
                        </div>
                    </div>
                </div>
            </div>

            <!-- ========== THAO TÁC CUỐI ========== -->
            <div class="d-flex flex-wrap justify-content-between gap-2 mt-3">
                <button type="button" class="btn btn-outline-danger" data-cart-action="clear">
                    <i class="bi bi-trash me-1"></i>Xóa hết giỏ hàng
                </button>
                <a class="btn btn-cta btn-lg" href="<?= e(BASE_URL) ?>/client/checkout.php">
                    Tiến hành đặt hàng<i class="bi bi-arrow-right ms-1"></i>
                </a>
            </div>

            <p class="form-text mt-2">
                Giá đã bao gồm thuế GTGT 8%. Phí giao hàng (nếu có) sẽ được tính ở bước thanh toán.
            </p>
        </div><!-- /#cart-page -->

    <?php endif; ?>
</section>

<script src="<?= e(BASE_URL) ?>/assets/js/cart.js" defer></script>

<?php require_once __DIR__ . '/../includes/footer_client.php'; ?>

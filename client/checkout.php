<?php
/**
 * client/checkout.php (US08 – Sprint 2)
 * Xác nhận đặt hàng trực tuyến (COD / Chuyển khoản):
 *   - Tóm tắt giỏ hàng + ô mã khuyến mãi (api/apply_promo.php qua assets/js/cart.js).
 *   - Form người nhận (tên, SĐT – tự điền KHACHHANG, khách sửa được khi đặt hộ)
 *     + địa chỉ giao hàng (tự điền KHACHHANG.DiaChi) + phương thức thanh toán.
 *   - Gọi createOnlineOrder() (models/order_model.php) tạo HOADON +
 *     CHITIETHOADON + THANHTOAN rồi xóa giỏ – CHƯA trừ tồn kho (US16 mới trừ).
 *   - Đặt hàng thành công → PRG sang client/orders.php?placed=1&id=... (US09).
 *
 * Giá hiển thị ĐÃ bao gồm thuế GTGT 8%.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../models/cart_model.php';
require_once __DIR__ . '/../models/order_model.php';
require_once __DIR__ . '/../models/user_model.php';

// Bắt buộc phải đăng nhập bằng tài khoản khách hàng (US08).
requireCustomer();

$maKH = (string)$_SESSION['ma_kh'];

/* ------------------------------------------------------------
 * 1. Xác nhận đặt hàng (POST) → PRG
 * ------------------------------------------------------------ */
if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $diaChiGiaoHang = trim((string)($_POST['dia_chi_giao_hang'] ?? ''));
    $tenNguoiNhan   = trim((string)($_POST['ten_nguoi_nhan'] ?? ''));
    $sdtNguoiNhan   = trim((string)($_POST['sdt_nguoi_nhan'] ?? ''));
    $phuongThucTT   = trim((string)($_POST['phuong_thuc_thanh_toan'] ?? ''));
    // Mã khuyến mãi khách đã bấm "Áp dụng mã" ở US07 (lưu trong session).
    $maCode         = (string)($_SESSION['ma_khuyen_mai']['MaCode'] ?? '');

    // Validate 3 trường bắt buộc của người nhận (tên, SĐT, địa chỉ).
    $err = validateRequired($tenNguoiNhan, 'tên người nhận')
        ?: validateRequired($sdtNguoiNhan, 'số điện thoại người nhận')
        ?: validateRequired($diaChiGiaoHang, 'địa chỉ giao hàng');
    if ($err === '' && !preg_match('/^[0-9]{9,11}$/', $sdtNguoiNhan)) {
        $err = 'Số điện thoại người nhận không hợp lệ (9–11 chữ số).';
    }

    if ($err !== '') {
        $_SESSION['flash_error'] = $err;
        header('Location: ' . BASE_URL . '/client/checkout.php');
        exit;
    }

    $result = createOnlineOrder(
        $pdo,
        $maKH,
        $diaChiGiaoHang,
        $phuongThucTT,
        $maCode,
        $tenNguoiNhan,
        $sdtNguoiNhan
    );

    if ($result['error'] !== '') {
        // Lỗi nghiệp vụ → quay lại trang, giữ nguyên giỏ hàng.
        $_SESSION['flash_error'] = $result['error'];
        header('Location: ' . BASE_URL . '/client/checkout.php');
        exit;
    }

    // Thành công → dọn mã khuyến mãi & báo US09 hiển thị.
    unset($_SESSION['ma_khuyen_mai']);
    $_SESSION['flash_success'] = 'Đặt hàng thành công! Mã đơn ' . $result['ma_hd']
        . ' đang ở trạng thái chờ xác nhận.';

    header('Location: ' . BASE_URL . '/client/orders.php?placed=1&id=' . rawurlencode($result['ma_hd']));
    exit;
}

/* ------------------------------------------------------------
 * 2. Nạp dữ liệu trang
 * ------------------------------------------------------------ */
$customer    = getCustomerById($pdo, $maKH);
$cartItems   = getCartByCustomer($pdo, $maKH);
$totalItems  = getCartTotalItems($pdo, $maKH);
$totalAmount = getCartTotalAmount($pdo, $maKH);

$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

/* ------------------------------------------------------------
 * US07 – mã khuyến mãi đang áp dụng (tính lại với tổng tiền mới,
 * giống hệt logic trong client/cart.php để 2 trang luôn khớp).
 * ------------------------------------------------------------ */
$appliedPromo  = $_SESSION['ma_khuyen_mai'] ?? null;
$promoDiscount = 0;
$promoFinal    = $totalAmount;
$promoLoaiText = '';

if ($appliedPromo !== null) {
    if ($totalAmount <= 0) {
        unset($_SESSION['ma_khuyen_mai']);
        $appliedPromo = null;
    } else {
        $promoCode    = (string)($appliedPromo['MaCode'] ?? '');
        $promoRecheck = validatePromoCode($pdo, $promoCode, $totalAmount, $cartItems);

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

$defaultAddress = (string)($customer['DiaChi'] ?? '');
$pageTitle      = 'Xác nhận đặt hàng – Biti\'s Store Huế 2';

require_once __DIR__ . '/../includes/header_client.php';
?>

<section class="py-4">

    <!-- ========== ĐẦU TRANG ========== -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h3 fw-bold mb-0">
            <i class="bi bi-credit-card me-2"></i>Xác nhận đặt hàng
        </h1>
        <a class="btn btn-outline-primary btn-sm" href="<?= e(BASE_URL) ?>/client/cart.php">
            <i class="bi bi-arrow-left me-1"></i>Quay lại giỏ hàng
        </a>
    </div>

    <!-- Thông báo lỗi đặt hàng (PRG) -->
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
                <p class="text-muted mb-4">Hãy thêm sản phẩm trước khi tiến hành đặt hàng.</p>
                <a class="btn btn-bitis" href="<?= e(BASE_URL) ?>/client/index.php">
                    <i class="bi bi-shop me-1"></i>Mua sắm ngay
                </a>
            </div>
        </div>

    <?php else: ?>
        <div class="row g-3">

            <!-- ========== CỘT TRÁI: TÓM TẮT ĐƠN HÀNG ========== -->
            <div class="col-lg-7">
                <div class="card border">
                    <div class="card-header bg-white fw-semibold">
                        <i class="bi bi-bag-check me-1"></i>Sản phẩm trong giỏ
                        <span class="text-muted fw-normal">(<?= $totalItems ?> sản phẩm)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0" id="cart_table">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col">Sản phẩm</th>
                                    <th scope="col" class="text-end">Đơn giá</th>
                                    <th scope="col" class="text-center">Số lượng</th>
                                    <th scope="col" class="text-end">Thành tiền</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($cartItems as $item): ?>
                                    <?php
                                    $gia     = (int)$item['GiaBan'];
                                    $soLuong = (int)$item['SoLuong'];
                                    $anhUrl  = getProductImageUrl($item['DuongDanAnh'] ?? null);
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <a href="<?= e(BASE_URL) ?>/client/product_detail.php?id=<?= e($item['MaSP']) ?>">
                                                    <?php if ($anhUrl !== ''): ?>
                                                        <img src="<?= e($anhUrl) ?>" alt="<?= e($item['TenSP']) ?>"
                                                             class="rounded border" width="48" height="48"
                                                             style="object-fit: cover;">
                                                    <?php else: ?>
                                                        <span class="rounded border d-inline-flex align-items-center justify-content-center text-muted"
                                                              style="width:48px;height:48px;">
                                                            <i class="bi bi-image"></i>
                                                        </span>
                                                    <?php endif; ?>
                                                </a>
                                                <div>
                                                    <a class="text-decoration-none text-dark fw-semibold d-block"
                                                       href="<?= e(BASE_URL) ?>/client/product_detail.php?id=<?= e($item['MaSP']) ?>">
                                                        <?= e($item['TenSP']) ?>
                                                    </a>
                                                    <small class="text-muted">
                                                        <?= e($item['TenMau'] ?? '') ?> · Size <?= e($item['TenKT'] ?? '') ?>
                                                        · <?= e($item['MaSKU'] ?? '') ?>
                                                    </small>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-end text-nowrap"><?= e(formatVND($gia)) ?></td>
                                        <td class="text-center"><?= $soLuong ?></td>
                                        <td class="text-end fw-semibold text-nowrap">
                                            <?= e(formatVND($gia * $soLuong)) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr class="table-light">
                                    <td colspan="3" class="text-end fw-semibold">Tổng tạm tính</td>
                                    <td class="text-end">
                                        <span id="cart_tong_tien" class="fw-bold text-primary">
                                            <?= e(formatVND($totalAmount)) ?>
                                        </span>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <!-- ========== KHUYẾN MÃI (US07 – dùng lại cart.js) ========== -->
                <div class="card border mt-3" id="promo_block">
                    <div class="card-body">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <i class="bi bi-ticket-perforated text-primary fs-5"></i>
                            <span class="fw-semibold">Mã khuyến mãi</span>
                            <span class="text-muted small">– kiểm tra &amp; áp dụng trước khi xác nhận</span>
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

                        <div id="promo_feedback" class="mt-2" aria-live="polite"></div>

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
                                Giá đã bao gồm thuế GTGT 8%.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ========== CỘT PHẢI: THÔNG TIN GIAO HÀNG ========== -->
            <div class="col-lg-5">
                <div class="card border">
                    <div class="card-header bg-white fw-semibold">
                        <i class="bi bi-truck me-1"></i>Thông tin giao hàng
                    </div>
                    <div class="card-body">
                        <form id="form_dat_hang" method="post" autocomplete="off" novalidate>
                            <div class="row g-3 mb-3">
                                <div class="col-sm-7">
                                    <label for="ten_nguoi_nhan" class="form-label">
                                        Tên người nhận <span class="text-danger">*</span>
                                    </label>
                                    <input type="text" class="form-control" id="ten_nguoi_nhan"
                                           name="ten_nguoi_nhan" maxlength="100" required
                                           value="<?= e((string)($customer['HoTen'] ?? '')) ?>"
                                           placeholder="Nhập tên người nhận (mặc định là tên bạn)">
                                </div>
                                <div class="col-sm-5">
                                    <label for="sdt_nguoi_nhan" class="form-label">
                                        Số điện thoại <span class="text-danger">*</span>
                                    </label>
                                    <input type="text" class="form-control" id="sdt_nguoi_nhan"
                                           name="sdt_nguoi_nhan" inputmode="numeric" maxlength="11" required
                                           value="<?= e((string)($customer['SoDienThoai'] ?? '')) ?>"
                                           placeholder="9–11 chữ số">
                                </div>
                                <div class="col-12">
                                    <div class="form-text mt-0">
                                        Điền sẵn theo tài khoản của bạn – sửa nếu mua hộ hoặc tặng người khác.
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="dia_chi_giao_hang" class="form-label">
                                    Địa chỉ giao hàng <span class="text-danger">*</span>
                                </label>
                                <textarea class="form-control" id="dia_chi_giao_hang" name="dia_chi_giao_hang"
                                          rows="2" maxlength="255" required
                                          placeholder="Số nhà, đường, phường/xã, thành phố"><?= e($defaultAddress) ?></textarea>
                                <div class="form-text">Mặc định lấy từ thông tin tài khoản của bạn (sửa ở mục Cá nhân).</div>
                            </div>

                            <div class="mb-3">
                                <div class="form-label">Phương thức thanh toán <span class="text-danger">*</span></div>
                                <div class="form-check border rounded p-2 mb-2">
                                    <input class="form-check-input" type="radio" name="phuong_thuc_thanh_toan"
                                           id="pttt_cod" value="COD" checked>
                                    <label class="form-check-label w-100" for="pttt_cod">
                                        <span class="fw-semibold"><i class="bi bi-cash-coin me-1"></i>COD – Thanh toán khi nhận hàng</span>
                                        <div class="small text-muted">Trả tiền mặt cho nhân viên giao hàng khi nhận được giày.</div>
                                    </label>
                                </div>
                                <div class="form-check border rounded p-2">
                                    <input class="form-check-input" type="radio" name="phuong_thuc_thanh_toan"
                                           id="pttt_ck" value="Chuyển khoản">
                                    <label class="form-check-label w-100" for="pttt_ck">
                                        <span class="fw-semibold"><i class="bi bi-bank me-1"></i>Chuyển khoản</span>
                                        <div class="small text-muted">Chuyển trước số tiền bên dưới; đơn hàng được xử lý sau khi xác nhận tiền.</div>
                                    </label>
                                </div>
                            </div>

                            <!-- ========== TỔNG KẾT ========== -->
                            <div class="border rounded p-3 mb-3 bg-light">
                                <div class="d-flex justify-content-between small">
                                    <span class="text-muted">Tổng tạm tính</span>
                                    <span><?= e(formatVND($totalAmount)) ?></span>
                                </div>
                                <div class="d-flex justify-content-between small">
                                    <span class="text-muted">Khuyến mãi</span>
                                    <span class="text-success">-<?= e(formatVND($promoDiscount)) ?></span>
                                </div>
                                <hr class="my-2">
                                <div class="d-flex justify-content-between align-items-baseline">
                                    <span class="fw-semibold">Tổng thanh toán</span>
                                    <span class="fs-5 fw-bold text-primary"
                                          id="don_hang_tong_tien"
                                          data-final-total
                                          data-subtotal="<?= $totalAmount ?>"><?= e(formatVND($promoFinal)) ?></span>
                                </div>
                                <div class="form-text mb-0">
                                    Giá đã bao gồm thuế GTGT 8%.
                                </div>
                            </div>

                            <button type="submit" class="btn btn-cta btn-lg w-100">
                                <i class="bi bi-bag-check me-1"></i>Xác Nhận Đặt Hàng
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========== MODAL QUÉT MÃ QR CHUYỂN KHOẢN (Chặng 7) ========== -->
        <div class="modal fade" id="qrTransferModal" tabindex="-1"
             aria-labelledby="qrTransferModalLabel" aria-hidden="true"
             data-qr-base="https://img.vietqr.io/image/<?= e(VIETQR_BANK_ID) ?>-<?= e(VIETQR_ACCOUNT_NO) ?>-<?= e(VIETQR_TEMPLATE) ?>.png"
             data-qr-account-name="<?= e(VIETQR_ACCOUNT_NAME) ?>">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title fw-semibold" id="qrTransferModalLabel">
                            <i class="bi bi-qr-code me-2"></i>Quét mã QR chuyển khoản
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>
                    <div class="modal-body">
                        <div class="text-center mb-3">
                            <img id="vietqr_img"
                                 src="<?= e(getVietQrUrl($promoFinal, 'BITIS ' . (string)($customer['SoDienThoai'] ?? ''))) ?>"
                                 alt="Mã VietQR chuyển khoản"
                                 class="img-fluid border rounded bg-white"
                                 style="max-width: 240px;">
                        </div>
                        <ul class="list-unstyled mb-3">
                            <li class="d-flex justify-content-between py-1 border-bottom">
                                <span class="text-muted">Số tài khoản</span>
                                <span class="fw-semibold"><?= e(VIETQR_ACCOUNT_NO) ?></span>
                            </li>
                            <li class="d-flex justify-content-between py-1 border-bottom">
                                <span class="text-muted">Chủ tài khoản</span>
                                <span class="fw-semibold"><?= e(VIETQR_ACCOUNT_NAME) ?></span>
                            </li>
                            <li class="d-flex justify-content-between py-1 border-bottom">
                                <span class="text-muted">Số tiền</span>
                                <span class="fw-bold text-primary" id="qr_amount"><?= e(formatVND($promoFinal)) ?></span>
                            </li>
                            <li class="d-flex justify-content-between py-1 border-bottom">
                                <span class="text-muted">Nội dung CK</span>
                                <span class="fw-bold" id="qr_add_info">BITIS <?= e((string)($customer['SoDienThoai'] ?? '')) ?></span>
                            </li>
                        </ul>
                        <div class="alert alert-info py-2 mb-0 small">
                            <i class="bi bi-info-circle me-1"></i>
                            Quét mã bằng ứng dụng ngân hàng, sau đó bấm Xác nhận đặt hàng.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                            <i class="bi bi-arrow-left me-1"></i>Quay lại
                        </button>
                        <button type="button" class="btn btn-cta" id="btn_confirm_qr">
                            <i class="bi bi-bag-check me-1"></i>Xác nhận đặt hàng
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <script>
            // Luồng Chuyển khoản: kiểm tra 3 ô người nhận → mở Modal VietQR →
            // bấm "Xác nhận đặt hàng" trong Modal mới submit form (tạo đơn
            // Chờ xác nhận / Chưa thanh toán). COD submit thẳng như cũ (Chặng 7).
            document.addEventListener('DOMContentLoaded', function () {
                var form = document.getElementById('form_dat_hang');
                var modalEl = document.getElementById('qrTransferModal');
                if (!form || !modalEl || typeof bootstrap === 'undefined') {
                    return;
                }
                var modal = new bootstrap.Modal(modalEl);

                form.addEventListener('submit', function (e) {
                    var pt = form.querySelector('input[name="phuong_thuc_thanh_toan"]:checked');
                    if (!pt || pt.value !== 'Chuyển khoản') {
                        return; // COD → submit bình thường, không đụng tới.
                    }
                    e.preventDefault();

                    // 1) Kiểm tra hợp lệ 3 ô thông tin người nhận (khớp server).
                    if (!form.checkValidity()) {
                        form.reportValidity();
                        return;
                    }
                    var sdtInput = document.getElementById('sdt_nguoi_nhan');
                    if (sdtInput && !/^[0-9]{9,11}$/.test(sdtInput.value.trim())) {
                        sdtInput.setCustomValidity('Số điện thoại người nhận không hợp lệ (9–11 chữ số).');
                        sdtInput.reportValidity();
                        sdtInput.setCustomValidity('');
                        return;
                    }

                    // 2) Cập nhật QR theo số tiền thực tế sau khuyến mãi + SĐT hiện tại.
                    var sdt = (sdtInput ? sdtInput.value : '').trim();
                    var tongEl = document.getElementById('don_hang_tong_tien');
                    var amount = parseInt((tongEl ? tongEl.textContent : '').replace(/[^0-9]/g, ''), 10) || 0;
                    var img = document.getElementById('vietqr_img');
                    if (img) {
                        img.src = modalEl.getAttribute('data-qr-base')
                            + '?amount=' + amount
                            + '&addInfo=' + encodeURIComponent('BITIS ' + sdt)
                            + '&accountName=' + encodeURIComponent(modalEl.getAttribute('data-qr-account-name') || '');
                    }
                    var amountEl = document.getElementById('qr_amount');
                    if (amountEl) {
                        amountEl.textContent = amount.toLocaleString('vi-VN') + ' ₫';
                    }
                    var infoEl = document.getElementById('qr_add_info');
                    if (infoEl) {
                        infoEl.textContent = 'BITIS ' + sdt;
                    }

                    modal.show();
                });

                // "Xác nhận đặt hàng" trong Modal → đóng Modal rồi submit native
                // (form.submit() KHÔNG fire event 'submit' nên không mở lại Modal).
                document.getElementById('btn_confirm_qr').addEventListener('click', function () {
                    modal.hide();
                    form.submit();
                });
            });
        </script>
    <?php endif; ?>
</section>

<script src="<?= e(BASE_URL) ?>/assets/js/cart.js" defer></script>

<?php require_once __DIR__ . '/../includes/footer_client.php'; ?>

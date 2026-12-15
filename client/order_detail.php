<?php
/**
 * client/order_detail.php (US09 – Sprint 2)
 * Chi tiết 1 đơn hàng của khách hàng:
 *   - getOrderDetailForCustomer() chỉ trả đơn THUỘC $_SESSION['ma_kh']
 *     (khách khác mở mã đơn này sẽ nhận 404).
 *   - Thanh tiến trình 4 bước + badge "Đã hủy".
 *   - Bảng dòng chi tiết (tên giày, màu, size, SKU, đơn giá, chiết khấu),
 *     tổng tiền, khuyến mãi và trạng thái THANHTOAN.
 *   - Nút "Hủy đơn hàng" (POST + confirm) CHỈ khi TrangThai = 'Chờ xác nhận'.
 *   - (Chặng 4) Đơn 'Chuyển khoản' CHƯA thanh toán → khung hướng dẫn
 *     chuyển khoản với nội dung bắt buộc "BITIS [MaHD]" và ghi chú
 *     đối soát giao dịch trước khi xác nhận thanh toán.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/order_model.php';
require_once __DIR__ . '/../includes/order_steps.php';

// Bắt buộc phải đăng nhập bằng tài khoản khách hàng (US09).
requireCustomer();

$maKH = (string)$_SESSION['ma_kh'];
$maHD = trim((string)($_GET['id'] ?? ''));

/* ------------------------------------------------------------
 * 1. Hủy đơn (POST) → PRG về chính trang chi tiết
 * ------------------------------------------------------------ */
if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'cancel') {
        $maHDPost = trim((string)($_POST['ma_hd'] ?? ''));
        $result   = cancelPendingOrderByCustomer($pdo, $maHDPost, $maKH);

        if ($result['error'] !== '') {
            $_SESSION['flash_error'] = $result['error'];
        } else {
            $_SESSION['flash_success'] = 'Đơn hàng ' . $result['ma_hd'] . ' đã được hủy.';
        }

        header('Location: ' . BASE_URL . '/client/order_detail.php?id='
            . rawurlencode($maHDPost));
        exit;
    }

    header('Location: ' . BASE_URL . '/client/orders.php');
    exit;
}

/* ------------------------------------------------------------
 * 2. Nạp chi tiết đơn (chỉ đơn của chính mình)
 * ------------------------------------------------------------ */
$detail = ($maHD === '') ? null : getOrderDetailForCustomer($pdo, $maHD, $maKH);

$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$pageTitle = ($detail !== null ? 'Đơn #' . $maHD . ' – ' : 'Không tìm thấy đơn – ')
    . 'Biti\'s Store Huế 2';

// ĐẶT TRẠNG THÁI 404 TRƯỚC khi render header: header_client.php xuất > 4096 byte
// (đạt giới hạn output_buffering) nên headers đã gửi –设置 sau sẽ không còn hiệu lực.
if ($detail === null) {
    http_response_code(404);
}

require_once __DIR__ . '/../includes/header_client.php';

/* ------------------------------------------------------------
 * 3. Không tìm thấy / không thuộc mình → 404
 * ------------------------------------------------------------ */
if ($detail === null):
    ?>
    <section class="py-4">
        <div class="card border text-center">
            <div class="card-body py-5">
                <i class="bi bi-exclamation-octagon fs-1 text-muted d-block mb-3"></i>
                <h1 class="h5 fw-bold">Không tìm thấy đơn hàng</h1>
                <p class="text-muted mb-4">
                    Đơn hàng không tồn tại hoặc không thuộc tài khoản của bạn.
                </p>
                <a class="btn btn-bitis" href="<?= e(BASE_URL) ?>/client/orders.php">
                    <i class="bi bi-box-seam me-1"></i>Xem đơn hàng của tôi
                </a>
            </div>
        </div>
    </section>
    <?php
    require_once __DIR__ . '/../includes/footer_client.php';
    exit;
endif;

/* ------------------------------------------------------------
 * 4. Dữ liệu hiển thị
 * ------------------------------------------------------------ */
$order    = $detail['ho_don'];
$payment  = $detail['thanhtoan'];
$promo    = $detail['khuyen_mai'];
$lines    = $detail['chi_tiet'];
$trangThai = (string)$order['TrangThai'];
$laChoDuyet = ($trangThai === ORDER_STATUS_PENDING);

// Chặng 4: đơn Chuyển khoản CHƯA thanh toán → hiển thị khung hướng dẫn
// chuyển khoản với nội dung bắt buộc "BITIS [MaHD]".
// Chặng 7: bỏ qua đơn đã hủy; bổ sung mã VietQR cạnh thông tin tài khoản.
$canChuyenKhoan = $payment !== null
    && ($payment['PhuongThucTT'] ?? '') === 'Chuyển khoản'
    && ($payment['TrangThai'] ?? '') === PAYMENT_STATUS_UNPAID
    && $trangThai !== ORDER_STATUS_CANCELLED;

$tongTienHang = 0;
$chietKhauTong = 0;
foreach ($lines as $line) {
    $tongTienHang += (int)$line['SoLuong'] * (int)$line['DonGia'];
    $chietKhauTong += (int)$line['ChietKhau'];
}
?>

<section class="py-4">

    <!-- ========== ĐẦU TRANG ========== -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h3 fw-bold mb-0">
            <i class="bi bi-receipt me-2"></i>Đơn hàng #<?= e($maHD) ?>
        </h1>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-primary btn-sm" href="<?= e(BASE_URL) ?>/client/orders.php">
                <i class="bi bi-arrow-left me-1"></i>Danh sách đơn hàng
            </a>
        </div>
    </div>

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

    <div class="row g-3">

        <!-- ========== CỘT TRÁI: THÔNG TIN + SẢN PHẨM ========== -->
        <div class="col-lg-8">

            <!-- Tiến trình 4 bước -->
            <div class="card border">
                <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span class="fw-semibold"><i class="bi bi-signpost-split me-1"></i>Tiến trình đơn hàng</span>
                    <?php renderOrderStatusBadge($trangThai, true); ?>
                </div>
                <div class="card-body">
                    <?= renderOrderSteps($trangThai) ?>

                    <?php if ($laChoDuyet): ?>
                        <div class="alert alert-info py-2 mb-0 mt-3 small">
                            <i class="bi bi-info-circle me-1"></i>
                            Đơn hàng đang chờ cửa hàng xác nhận. Bạn có thể hủy tại đây
                            hoặc sau khi xác nhận hãy liên hệ cửa hàng để thay đổi.
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ========== HƯỚNG DẪN CHUYỂN KHOẢN (Chặng 4) ========== -->
            <?php if ($canChuyenKhoan): ?>
                <div class="card border border-warning mt-3">
                    <div class="card-header bg-warning-subtle fw-semibold">
                        <i class="bi bi-bank me-1"></i>Hướng dẫn chuyển khoản
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-sm-5">
                                <div class="small text-muted mb-1">Số tiền cần chuyển</div>
                                <div class="fs-5 fw-bold text-primary">
                                    <?= e(formatVND((int)$order['TongTien'])) ?>
                                </div>
                            </div>
                            <div class="col-sm-7">
                                <div class="small text-muted mb-1">
                                    Nội dung chuyển khoản <span class="text-danger fw-semibold">(BẮT BUỘC)</span>
                                </div>
                                <div class="border rounded bg-light px-3 py-2 fw-bold text-center"
                                     style="letter-spacing: 1px; font-size: 1.05rem;">
                                    BITIS <?= e($maHD) ?>
                                </div>
                            </div>

                            <!-- Mã VietQR cạnh thông tin tài khoản (Chặng 7) -->
                            <div class="col-sm-5 text-center">
                                <img src="<?= e(getVietQrUrl((int)$order['TongTien'], 'BITIS ' . $maHD)) ?>"
                                     alt="Mã VietQR chuyển khoản <?= e($maHD) ?>"
                                     class="img-fluid border rounded bg-white"
                                     style="max-width: 240px;">
                            </div>
                            <div class="col-sm-7">
                                <div class="small text-muted mb-1">Tài khoản nhận tiền</div>
                                <div class="fw-semibold"><?= e(VIETQR_ACCOUNT_NAME) ?></div>
                                <div class="border rounded bg-light px-3 py-2 fw-bold text-center mt-1"
                                     style="letter-spacing: 1px; font-size: 1.05rem;">
                                    <?= e(VIETQR_ACCOUNT_NO) ?>
                                </div>
                                <div class="small text-muted mt-1">
                                    Ngân hàng <?= e(VIETQR_BANK_ID) ?> – quét mã hoặc chuyển đúng nội dung bên trên.
                                </div>
                            </div>
                        </div>
                        <div class="alert alert-warning py-2 mb-0 mt-3 small">
                            <i class="bi bi-exclamation-triangle me-1"></i>
                            Đơn hàng sẽ được xác nhận thanh toán sau khi cửa hàng đối soát giao dịch.
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Chi tiết sản phẩm -->
            <div class="card border mt-3">
                <div class="card-header bg-white fw-semibold">
                    <i class="bi bi-bag-check me-1"></i>Sản phẩm đã đặt
                    <span class="text-muted fw-normal">(<?= count($lines) ?> dòng)</span>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th scope="col">Sản phẩm</th>
                                <th scope="col" class="text-end">Đơn giá</th>
                                <th scope="col" class="text-center">SL</th>
                                <th scope="col" class="text-end">Thành tiền</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($lines as $line): ?>
                                <?php
                                $anhUrl = getProductImageUrl($line['DuongDanAnh'] ?? null);
                                $urlDetail = BASE_URL . '/client/product_detail.php?id='
                                    . rawurlencode((string)$line['MaSP']);
                                ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <a href="<?= e($urlDetail) ?>">
                                                <?php if ($anhUrl !== ''): ?>
                                                    <img src="<?= e($anhUrl) ?>" alt="<?= e($line['TenSP']) ?>"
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
                                                   href="<?= e($urlDetail) ?>">
                                                    <?= e($line['TenSP']) ?>
                                                </a>
                                                <small class="text-muted">
                                                    <?= e($line['TenMau'] ?? '') ?> · Size <?= e($line['TenKT'] ?? '') ?>
                                                    · <?= e($line['MaSKU'] ?? '') ?>
                                                </small>
                                                <?php if ((int)$line['ChietKhau'] > 0): ?>
                                                    <div class="small text-success">
                                                        <i class="bi bi-tag me-1"></i>Chiết khấu
                                                        <?= e(formatVND((int)$line['ChietKhau'])) ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-end text-nowrap"><?= e(formatVND((int)$line['DonGia'])) ?></td>
                                    <td class="text-center"><?= (int)$line['SoLuong'] ?></td>
                                    <td class="text-end fw-semibold text-nowrap">
                                        <?= e(formatVND((int)$line['ThanhTien'])) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ========== CỘT PHẢI: THÔNG TIN + THANH TOÁN ========== -->
        <div class="col-lg-4">

            <!-- Thông tin đơn -->
            <div class="card border">
                <div class="card-header bg-white fw-semibold">
                    <i class="bi bi-info-circle me-1"></i>Thông tin đơn hàng
                </div>
                <div class="card-body small">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Ngày đặt</span>
                        <span><?= e(date('d/m/Y H:i', strtotime((string)$order['NgayLap']))) ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Loại đơn</span>
                        <span><?= e($order['LoaiHoaDon']) ?></span>
                    </div>
                    <?php $rcv = parseReceiverAddress((string)($order['DiaChiGiaoHang'] ?? '')); ?>
                    <?php if ($rcv['ten'] !== ''): ?>
                        <div class="d-flex justify-content-between mb-2 align-items-start">
                            <span class="text-muted">Người nhận</span>
                            <span class="text-end" style="max-width: 60%;">
                                <?= e($rcv['ten']) ?><br>
                                <small class="text-muted"><i class="bi bi-telephone me-1"></i><?= e($rcv['sdt']) ?></small>
                            </span>
                        </div>
                    <?php endif; ?>
                    <div class="d-flex justify-content-between mb-2 align-items-start">
                        <span class="text-muted">Địa chỉ giao hàng</span>
                        <span class="text-end" style="max-width: 60%;">
                            <?= e($rcv['dia_chi'] !== '' ? $rcv['dia_chi'] : '—') ?>
                        </span>
                    </div>
                    <?php if (($order['MaKM'] ?? '') !== '' && $promo !== null): ?>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted">Khuyến mãi</span>
                            <span>
                                <?= e($promo['MaCode']) ?> – <?= e($promo['TenChuongTrinh']) ?>
                            </span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Thanh toán -->
            <div class="card border mt-3">
                <div class="card-header bg-white fw-semibold">
                    <i class="bi bi-credit-card me-1"></i>Thanh toán
                </div>
                <div class="card-body small">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Tổng tiền hàng</span>
                        <span><?= e(formatVND($tongTienHang)) ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Khuyến mãi</span>
                        <span class="text-success">-<?= e(formatVND($chietKhauTong)) ?></span>
                    </div>
                    <hr class="my-2">
                    <div class="d-flex justify-content-between align-items-baseline mb-2">
                        <span class="fw-semibold">Tổng thanh toán</span>
                        <span class="fs-5 fw-bold text-primary">
                            <?= e(formatVND((int)$order['TongTien'])) ?>
                        </span>
                    </div>
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Phương thức</span>
                        <span><?= e((string)($payment['PhuongThucTT'] ?? '—')) ?></span>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">Trạng thái</span>
                        <span class="<?= ($payment['TrangThai'] ?? '') === PAYMENT_STATUS_UNPAID ? 'text-warning-emphasis fw-semibold' : 'text-success fw-semibold' ?>">
                            <?= e((string)($payment['TrangThai'] ?? '—')) ?>
                        </span>
                    </div>
                    <div class="form-text mb-0">Giá đã bao gồm thuế GTGT 8%.</div>
                </div>
            </div>

            <!-- Thao tác -->
            <?php if ($laChoDuyet): ?>
                <div class="card border mt-3">
                    <div class="card-body">
                        <form method="post" action="<?= e(BASE_URL) ?>/client/order_detail.php"
                              onsubmit="return confirm('Bạn chắc chắn muốn hủy đơn hàng <?= e($maHD) ?>? Hành động này không thể hoàn tác.');">
                            <input type="hidden" name="action" value="cancel">
                            <input type="hidden" name="ma_hd" value="<?= e($maHD) ?>">
                            <button type="submit" class="btn btn-outline-danger w-100">
                                <i class="bi bi-x-circle me-1"></i>Hủy đơn hàng
                            </button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer_client.php'; ?>

<?php
/**
 * client/orders.php (US09 – Sprint 2)
 * Lịch sử đơn hàng của khách hàng:
 *   - Danh sách HOADON của $_SESSION['ma_kh'] (mới nhất lên đầu) + trạng thái THANHTOAN.
 *   - Thanh tiến trình 4 bước (includes/order_steps.php) và badge "Đã hủy".
 *   - Nút "Hủy đơn hàng" (POST + hộp thoại xác nhận) CHỈ khi TrangThai = 'Chờ xác nhận'
 *     → cancelPendingOrderByCustomer() trong models/order_model.php (không đổi tồn kho).
 *   - Nhận redirect ?placed=1&id=... từ client/checkout.php (US08).
 *   - Chặng 3: thanh tab 6 trạng thái (gạch chân, badge đếm) + ô tìm kiếm
 *     theo MaHD ngay dưới tab – lọc qua getOrdersByCustomer($maKH, $tab, $kw).
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/order_model.php';
require_once __DIR__ . '/../includes/order_steps.php';   // renderOrderSteps() + renderOrderStatusBadge()

// Bắt buộc phải đăng nhập bằng tài khoản khách hàng (US09).
requireCustomer();

$maKH = (string)$_SESSION['ma_kh'];

/* ------------------------------------------------------------
 * 1. Hủy đơn (POST) → PRG
 * ------------------------------------------------------------ */
if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'cancel') {
        $maHD   = trim((string)($_POST['ma_hd'] ?? ''));
        $result = cancelPendingOrderByCustomer($pdo, $maHD, $maKH);

        if ($result['error'] !== '') {
            $_SESSION['flash_error'] = $result['error'];
        } else {
            $_SESSION['flash_success'] = 'Đơn hàng ' . $result['ma_hd'] . ' đã được hủy.';
        }
    }

    header('Location: ' . BASE_URL . '/client/orders.php');
    exit;
}

/* ------------------------------------------------------------
 * 2. Nạp danh sách đơn (lọc theo tab trạng thái + tìm mã đơn)
 * ------------------------------------------------------------ */
$allowedTabs = [
    ORDER_STATUS_PENDING,
    ORDER_STATUS_CONFIRMED,
    ORDER_STATUS_SHIPPING,
    ORDER_STATUS_COMPLETED,
    ORDER_STATUS_CANCELLED,
];

$tab = (string)($_GET['tab'] ?? '');
if (!in_array($tab, $allowedTabs, true)) {
    $tab = '';   // Tab "Tất cả".
}

$kw = trim((string)($_GET['kw'] ?? ''));
if (mb_strlen($kw) > 20) {
    $kw = mb_substr($kw, 0, 20);
}

$statusCounts = countOrdersByCustomerByStatus($pdo, $maKH);
$orders       = getOrdersByCustomer($pdo, $maKH, $tab, $kw);

$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

// Thông báo đặt hàng thành công từ client/checkout.php (US08).
$placed    = (($_GET['placed'] ?? '') === '1');
$placedId  = (string)($_GET['id'] ?? '');
$placedOk  = $placed && preg_match('/^[A-Za-z0-9]{1,20}$/', $placedId) === 1;

$pageTitle = 'Đơn hàng của tôi – Biti\'s Store Huế 2';

require_once __DIR__ . '/../includes/header_client.php';
?>

<section class="py-4">

    <!-- ========== ĐẦU TRANG ========== -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h3 fw-bold mb-0">
            <i class="bi bi-box-seam me-2"></i>Đơn hàng của tôi
            <span class="fs-6 text-muted fw-normal">(<?= count($orders) ?> đơn)</span>
        </h1>
        <a class="btn btn-outline-primary btn-sm" href="<?= e(BASE_URL) ?>/client/index.php">
            <i class="bi bi-arrow-left me-1"></i>Tiếp tục mua sắm
        </a>
    </div>

    <!-- Thông báo đặt hàng thành công (US08 redirect) -->
    <?php if ($placedOk): ?>
        <div class="alert alert-success py-2" role="alert">
            <i class="bi bi-check-circle me-1"></i>
            Đặt hàng thành công! Đơn <strong><?= e($placedId) ?></strong> đang ở trạng thái
            <strong>Chờ xác nhận</strong>. Cảm ơn bạn đã mua sắm tại Biti's Store Huế 2.
        </div>
    <?php endif; ?>

    <!-- Thông báo hủy đơn / lỗi -->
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

    <!-- ========== THANH TRẠNG THÁI (phong cách Shopee) ========== -->
    <ul class="order-status-tabs">
        <?php
        $tabDefs = [
            ''                     => 'Tất cả',
            ORDER_STATUS_PENDING   => 'Chờ xác nhận',
            ORDER_STATUS_CONFIRMED => 'Đã xác nhận',
            ORDER_STATUS_SHIPPING  => 'Đang giao',
            ORDER_STATUS_COMPLETED => 'Hoàn thành',
            ORDER_STATUS_CANCELLED => 'Đã hủy',
        ];
        $tabTotal = array_sum($statusCounts);
        foreach ($tabDefs as $tabVal => $tabLabel):
            $countTab = $tabVal === '' ? $tabTotal : (int)($statusCounts[$tabVal] ?? 0);
            $isActive = ($tab === $tabVal);
            $tabUrl   = BASE_URL . '/client/orders.php?' . http_build_query([
                'tab' => $tabVal,
                'kw'  => $kw,
            ]);
            ?>
            <li>
                <a class="order-status-tab<?= $isActive ? ' active' : '' ?>"
                   href="<?= e($tabUrl) ?>">
                    <?= e($tabLabel) ?>
                    <span class="order-status-tab-count"><?= $countTab ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <!-- ========== TÌM KIẾM THEO MÃ ĐƠN ========== -->
    <form method="get" action="<?= e(BASE_URL) ?>/client/orders.php" class="mb-4">
        <input type="hidden" name="tab" value="<?= e($tab) ?>">
        <div class="input-group" style="max-width: 420px;">
            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
            <input type="text" class="form-control" name="kw" maxlength="20"
                   value="<?= e($kw) ?>" placeholder="Tìm theo mã đơn (VD: DH001)...">
            <button class="btn btn-bitis" type="submit">Tìm</button>
            <?php if ($kw !== ''): ?>
                <a class="btn btn-outline-secondary"
                   href="<?= e(BASE_URL) ?>/client/orders.php?tab=<?= rawurlencode($tab) ?>"
                   title="Xóa từ khóa">
                    <i class="bi bi-x-lg"></i>
                </a>
            <?php endif; ?>
        </div>
    </form>

    <?php if ($orders === [] && $kw !== ''): ?>
        <!-- ========== TÌM KẾT QUẢ RỖNG ========== -->
        <div class="card border text-center">
            <div class="card-body py-5">
                <i class="bi bi-search fs-1 text-muted d-block mb-3"></i>
                <h2 class="h5 fw-bold">Không tìm thấy đơn hàng nào</h2>
                <p class="text-muted mb-4">
                    Không có đơn nào khớp "<strong><?= e($kw) ?></strong>"
                    <?php if ($tab !== ''): ?> trong trạng thái "<strong><?= e($tab) ?></strong>"<?php endif; ?>.
                </p>
                <a class="btn btn-outline-primary" href="<?= e(BASE_URL) ?>/client/orders.php">
                    <i class="bi bi-arrow-counterclockwise me-1"></i>Xem tất cả đơn hàng
                </a>
            </div>
        </div>

    <?php elseif ($orders === [] && $tab !== ''): ?>
        <!-- ========== TAB KHÔNG CÓ ĐƠN ========== -->
        <div class="card border text-center">
            <div class="card-body py-5">
                <i class="bi bi-inbox fs-1 text-muted d-block mb-3"></i>
                <h2 class="h5 fw-bold">Không có đơn nào ở trạng thái "<strong><?= e($tab) ?></strong>"</h2>
                <p class="text-muted mb-4">Chọn tab khác để xem các đơn hàng của bạn.</p>
                <a class="btn btn-outline-primary" href="<?= e(BASE_URL) ?>/client/orders.php">
                    <i class="bi bi-arrow-counterclockwise me-1"></i>Xem tất cả đơn hàng
                </a>
            </div>
        </div>

    <?php elseif ($orders === []): ?>
        <!-- ========== CHƯA CÓ ĐƠN ========== -->
        <div class="card border text-center">
            <div class="card-body py-5">
                <i class="bi bi-box-seam fs-1 text-muted d-block mb-3"></i>
                <h2 class="h5 fw-bold">Bạn chưa có đơn hàng nào</h2>
                <p class="text-muted mb-4">Hãy chọn cho mình một đôi giày ưng ý nhé!</p>
                <a class="btn btn-bitis" href="<?= e(BASE_URL) ?>/client/index.php">
                    <i class="bi bi-shop me-1"></i>Mua sắm ngay
                </a>
            </div>
        </div>

    <?php else: ?>
        <!-- ========== DANH SÁCH ĐƠN ========== -->
        <div class="d-flex flex-column gap-3">
            <?php foreach ($orders as $order): ?>
                <?php
                $maHD      = (string)$order['MaHD'];
                $trangThai = (string)$order['TrangThai'];
                $laChoDuyet = ($trangThai === ORDER_STATUS_PENDING);
                $soSanPham = (int)$order['SoLuongSanPham'];
                $urlDetail  = BASE_URL . '/client/order_detail.php?id=' . rawurlencode($maHD);
                ?>
                <div class="card border">
                    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <span class="fw-bold">Đơn hàng #<?= e($maHD) ?></span>
                            <span class="text-muted small ms-2">
                                <i class="bi bi-calendar3 me-1"></i><?= e(date('d/m/Y H:i', strtotime((string)$order['NgayLap']))) ?>
                            </span>
                            <?php if (($order['MaCode'] ?? '') !== ''): ?>
                                <span class="badge bg-secondary ms-1">
                                    <i class="bi bi-ticket-perforated me-1"></i><?= e($order['MaCode']) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <?php renderOrderStatusBadge($trangThai); ?>
                    </div>

                    <div class="card-body">
                        <!-- Tiến trình 4 bước (bản rút gọn) -->
                        <?= renderOrderSteps($trangThai, true) ?>

                        <div class="d-flex flex-wrap justify-content-between gap-2 mt-3 small">
                            <span class="text-muted">
                                <?= $soSanPham ?> sản phẩm
                                <?php if ((int)$order['SoDongSanPham'] > 0): ?>
                                    (<?= (int)$order['SoDongSanPham'] ?> dòng)
                                <?php endif; ?>
                                <?php if (($order['PhuongThucTT'] ?? '') !== ''): ?>
                                    · Thanh toán: <strong><?= e($order['PhuongThucTT']) ?></strong>
                                    (<?= e($order['TrangThaiThanhToan'] ?? '—') ?>)
                                <?php endif; ?>
                            </span>
                            <span class="fw-bold text-primary fs-5">
                                <?= e(formatVND((int)$order['TongTien'])) ?>
                            </span>
                        </div>
                    </div>

                    <div class="card-footer bg-white d-flex flex-wrap justify-content-between gap-2">
                        <a class="btn btn-outline-primary btn-sm" href="<?= e($urlDetail) ?>">
                            <i class="bi bi-eye me-1"></i>Xem chi tiết
                        </a>

                        <?php if ($laChoDuyet): ?>
                            <!-- Chỉ đơn "Chờ xác nhận" mới có nút hủy (US09) -->
                            <form method="post" action="<?= e(BASE_URL) ?>/client/orders.php"
                                  class="m-0"
                                  onsubmit="return confirm('Bạn chắc chắn muốn hủy đơn hàng <?= e($maHD) ?>? Hành động này không thể hoàn tác.');">
                                <input type="hidden" name="action" value="cancel">
                                <input type="hidden" name="ma_hd" value="<?= e($maHD) ?>">
                                <button type="submit" class="btn btn-outline-danger btn-sm">
                                    <i class="bi bi-x-circle me-1"></i>Hủy đơn hàng
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer_client.php'; ?>

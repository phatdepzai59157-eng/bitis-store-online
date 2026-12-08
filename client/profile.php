<?php
/**
 * client/profile.php (US10 – Sprint 2)
 * Cập nhật hồ sơ cá nhân khách hàng:
 *   - Form HoTen, SoDienThoai, Email, DiaChi mặc định (bảng KHACHHANG).
 *   - updateCustomerProfile() trong models/user_model.php:
 *     validate + chặn trùng SoDienThoai với khách hàng khác (MaKH <> :ma_kh).
 *   - Cập nhật xong → đồng bộ $_SESSION['ho_ten'] rồi PRG + thông báo thành công.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/user_model.php';

// Bắt buộc phải đăng nhập bằng tài khoản khách hàng (US10).
requireCustomer();

$maKH = (string)$_SESSION['ma_kh'];

$customer = getCustomerById($pdo, $maKH);
if ($customer === null) {
    // Session còn mã nhưng khách hàng đã không còn trong CSDL → chặn ngay.
    show403Page('Không tìm thấy thông tin khách hàng. Vui lòng đăng nhập lại.');
}

/* ------------------------------------------------------------
 * 1. Cập nhật hồ sơ (POST) → PRG
 * ------------------------------------------------------------ */
$old = [
    'ho_ten'        => (string)$customer['HoTen'],
    'so_dien_thoai' => (string)$customer['SoDienThoai'],
    'email'         => (string)($customer['Email'] ?? ''),
    'dia_chi'       => (string)($customer['DiaChi'] ?? ''),
];

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'update') {
        $hoTen       = trim((string)($_POST['ho_ten'] ?? ''));
        $soDienThoai = trim((string)($_POST['so_dien_thoai'] ?? ''));
        $email       = trim((string)($_POST['email'] ?? ''));
        $diaChi      = trim((string)($_POST['dia_chi'] ?? ''));

        // Giữ giá trị khách đã nhập khi có lỗi (không phải nhập lại).
        $old = [
            'ho_ten'        => $hoTen,
            'so_dien_thoai' => $soDienThoai,
            'email'         => $email,
            'dia_chi'       => $diaChi,
        ];

        $result = updateCustomerProfile($pdo, $maKH, $hoTen, $soDienThoai, $email, $diaChi);

        if ($result['error'] !== '') {
            $_SESSION['flash_error'] = $result['error'];
        } else {
            // Đồng bộ tên hiển thị trên navbar (US10).
            $_SESSION['ho_ten'] = $result['ho_ten'];
            $_SESSION['flash_success'] = 'Cập nhật hồ sơ cá nhân thành công.';
        }
    }

    header('Location: ' . BASE_URL . '/client/profile.php');
    exit;
}

/* ------------------------------------------------------------
 * 2. Hiển thị
 * ------------------------------------------------------------ */
$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$tenDangNhap = (string)($_SESSION['ten_dang_nhap'] ?? '');
$pageTitle   = 'Hồ sơ cá nhân – Biti\'s Store Huế 2';

require_once __DIR__ . '/../includes/header_client.php';

// Chữ cái đầu cho vòng tròn đại diện.
$initial = mb_strtoupper(mb_substr($old['ho_ten'], 0, 1));
?>

<section class="py-4">

    <!-- ========== ĐẦU TRANG ========== -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h3 fw-bold mb-0">
            <i class="bi bi-person-circle me-2"></i>Hồ sơ cá nhân
        </h1>
        <a class="btn btn-outline-primary btn-sm" href="<?= e(BASE_URL) ?>/client/orders.php">
            <i class="bi bi-box-seam me-1"></i>Đơn hàng của tôi
        </a>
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

        <!-- ========== CỘT TRÁI: THÔNG TÀI KHOẢN ========== -->
        <div class="col-lg-4">
            <div class="card border text-center">
                <div class="card-body">
                    <div class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center fs-2 fw-bold mb-3"
                         style="width:80px;height:80px;">
                        <?= e($initial) ?>
                    </div>
                    <h2 class="h5 fw-bold mb-1"><?= e($old['ho_ten']) ?></h2>
                    <div class="text-muted small mb-3">
                        <i class="bi bi-person-badge me-1"></i><?= e($tenDangNhap) ?>
                    </div>
                    <ul class="list-unstyled small text-start mb-0">
                        <li class="d-flex justify-content-between border-top py-2">
                            <span class="text-muted">Mã khách hàng</span>
                            <span class="fw-semibold"><?= e($maKH) ?></span>
                        </li>
                        <li class="d-flex justify-content-between border-top py-2">
                            <span class="text-muted">Số điện thoại</span>
                            <span class="fw-semibold"><?= e($old['so_dien_thoai']) ?></span>
                        </li>
                        <li class="d-flex justify-content-between border-top py-2">
                            <span class="text-muted">Email</span>
                            <span class="fw-semibold text-end">
                                <?= $old['email'] !== '' ? e($old['email']) : '<span class="text-muted">Chưa cập nhật</span>' ?>
                            </span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- ========== CỘT PHẢI: FORM CẬP NHẬT ========== -->
        <div class="col-lg-8">
            <div class="card border">
                <div class="card-header bg-white fw-semibold">
                    <i class="bi bi-pencil-square me-1"></i>Cập nhật thông tin
                </div>
                <div class="card-body">
                    <form method="post" action="<?= e(BASE_URL) ?>/client/profile.php" autocomplete="off">
                        <input type="hidden" name="action" value="update">

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="ho_ten" class="form-label">
                                    Họ tên <span class="text-danger">*</span>
                                </label>
                                <input type="text" class="form-control" id="ho_ten" name="ho_ten"
                                       value="<?= e($old['ho_ten']) ?>" maxlength="100" required>
                            </div>

                            <div class="col-md-6">
                                <label for="so_dien_thoai" class="form-label">
                                    Số điện thoại <span class="text-danger">*</span>
                                </label>
                                <input type="text" class="form-control" id="so_dien_thoai" name="so_dien_thoai"
                                       value="<?= e($old['so_dien_thoai']) ?>" maxlength="15" required
                                       inputmode="numeric">
                                <div class="form-text">Dùng để nhận đơn &amp; liên hệ giao hàng.</div>
                            </div>

                            <div class="col-12">
                                <label for="email" class="form-label">Email</label>
                                <input type="email" class="form-control" id="email" name="email"
                                       value="<?= e($old['email']) ?>" maxlength="100"
                                       placeholder="ten@gmail.com">
                            </div>

                            <div class="col-12">
                                <label for="dia_chi" class="form-label">Địa chỉ giao hàng mặc định</label>
                                <textarea class="form-control" id="dia_chi" name="dia_chi" rows="2"
                                          maxlength="255"
                                          placeholder="Số nhà, đường, phường/xã, thành phố"><?= e($old['dia_chi']) ?></textarea>
                                <div class="form-text">
                                    Được tự điền sẵn ở bước đặt hàng (<?= e(BASE_URL) ?>/client/checkout.php).
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <button type="submit" class="btn btn-bitis">
                                <i class="bi bi-check2-circle me-1"></i>Lưu thay đổi
                            </button>
                            <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/client/index.php">
                                <i class="bi bi-arrow-left me-1"></i>Về trang chủ
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer_client.php'; ?>

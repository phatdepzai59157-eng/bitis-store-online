<?php
/**
 * auth/register.php (US01 – Lượt B)
 * Đăng ký tài khoản Khách hàng: tạo đồng thời KHACHHANG + TAIKHOAN.
 * Sau khi đăng ký thành công → chuyển sang auth/login.php?registered=1.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/user_model.php';

// Đã đăng nhập rồi thì không cần đăng ký nữa.
if (isLoggedIn()) {
    header('Location: ' . BASE_URL . '/client/index.php');
    exit;
}

$errors = [];
$old = [
    'ho_ten'       => '',
    'so_dien_thoai'=> '',
    'email'        => '',
    'dia_chi'      => '',
    'ten_dang_nhap'=> '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hoTen       = trim((string)($_POST['ho_ten'] ?? ''));
    $soDienThoai = trim((string)($_POST['so_dien_thoai'] ?? ''));
    $email       = trim((string)($_POST['email'] ?? ''));
    $diaChi      = trim((string)($_POST['dia_chi'] ?? ''));
    $tenDangNhap = trim((string)($_POST['ten_dang_nhap'] ?? ''));
    $matKhau     = (string)($_POST['mat_khau'] ?? '');
    $nhapLai     = (string)($_POST['nhap_lai_mat_khau'] ?? '');

    // Giữ giá trị đã nhập để không phải nhập lại khi có lỗi.
    $old = [
        'ho_ten'        => $hoTen,
        'so_dien_thoai' => $soDienThoai,
        'email'         => $email,
        'dia_chi'       => $diaChi,
        'ten_dang_nhap' => $tenDangNhap,
    ];

    // 1. Validate đầu vào (hàm validate trả lỗi tiếng Việt hoặc "").
    $errMsg = validateRequired($hoTen, 'Họ tên');
    if ($errMsg !== '') { $errors[] = $errMsg; }

    $errMsg = validatePhone($soDienThoai, 'Số điện thoại');
    if ($errMsg !== '') { $errors[] = $errMsg; }

    $errMsg = validateEmail($email); // Email tùy chọn theo database.sql
    if ($errMsg !== '') { $errors[] = $errMsg; }

    $errMsg = validateRequired($diaChi, 'Địa chỉ');
    if ($errMsg !== '') { $errors[] = $errMsg; }

    $errMsg = validateRequired($tenDangNhap, 'Tên đăng nhập');
    if ($errMsg !== '') { $errors[] = $errMsg; }

    $errMsg = validateMinLength($tenDangNhap, 4, 'Tên đăng nhập');
    if ($errMsg !== '') { $errors[] = $errMsg; }

    $errMsg = validateRequired($matKhau, 'Mật khẩu');
    if ($errMsg !== '') { $errors[] = $errMsg; }

    $errMsg = validateMinLength($matKhau, 6, 'Mật khẩu');
    if ($errMsg !== '') { $errors[] = $errMsg; }

    if ($matKhau !== $nhapLai) {
        $errors[] = 'Mật khẩu nhập lại không khớp.';
    }

    // 2. Kiểm tra trùng lặp (chỉ chạy khi dữ liệu đã hợp lệ).
    if ($errors === [] && isPhoneExists($pdo, $soDienThoai)) {
        $errors[] = 'Số điện thoại đã được sử dụng. Vui lòng dùng số khác.';
    }
    if ($errors === [] && isUsernameExists($pdo, $tenDangNhap)) {
        $errors[] = 'Tên đăng nhập đã tồn tại. Vui lòng chọn tên khác.';
    }

    // 3. Đăng ký (bọc Transaction trong model).
    if ($errors === []) {
        try {
            $passwordHash = password_hash($matKhau, PASSWORD_BCRYPT);
            registerCustomerAccount($pdo, $hoTen, $soDienThoai, $email, $diaChi, $tenDangNhap, $passwordHash);

            header('Location: ' . BASE_URL . '/auth/login.php?registered=1');
            exit;
        } catch (PDOException $e) {
            error_log('Lỗi đăng ký tài khoản: ' . $e->getMessage());
            $errors[] = 'Đăng ký thất bại do lỗi dữ liệu. Vui lòng thử lại.';
        }
    }
}

$pageTitle = 'Đăng ký tài khoản';
require_once __DIR__ . '/../includes/header_client.php';
?>

<div class="auth-page">
    <div class="auth-card auth-card--wide">
        <div class="auth-brand">
            <span class="brand-badge">BITI'S</span>
        </div>
        <h1 class="auth-title">Đăng ký tài khoản</h1>
        <p class="auth-subtitle">Tạo tài khoản Khách hàng để đặt hàng trực tuyến</p>

        <?php if ($errors !== []): ?>
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $errMsg): ?>
                        <li><?= e($errMsg) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(BASE_URL) ?>/auth/register.php" novalidate>
            <div class="mb-3">
                <label class="form-label" for="ho_ten">Họ tên <span class="text-danger">*</span></label>
                <input class="form-control" type="text" id="ho_ten" name="ho_ten"
                       value="<?= e($old['ho_ten']) ?>" placeholder="VD: Nguyễn Văn An" required>
            </div>

            <div class="mb-3">
                <label class="form-label" for="so_dien_thoai">Số điện thoại <span class="text-danger">*</span></label>
                <input class="form-control" type="tel" id="so_dien_thoai" name="so_dien_thoai"
                       value="<?= e($old['so_dien_thoai']) ?>" placeholder="VD: 0905123456" required>
            </div>

            <div class="mb-3">
                <label class="form-label" for="email">Email (không bắt buộc)</label>
                <input class="form-control" type="email" id="email" name="email"
                       value="<?= e($old['email']) ?>" placeholder="VD: ten@gmail.com">
            </div>

            <div class="mb-3">
                <label class="form-label" for="dia_chi">Địa chỉ <span class="text-danger">*</span></label>
                <input class="form-control" type="text" id="dia_chi" name="dia_chi"
                       value="<?= e($old['dia_chi']) ?>" placeholder="VD: 24 Trần Hưng Đạo, TP. Huế" required>
            </div>

            <div class="mb-3">
                <label class="form-label" for="ten_dang_nhap">Tên đăng nhập <span class="text-danger">*</span></label>
                <input class="form-control" type="text" id="ten_dang_nhap" name="ten_dang_nhap"
                       value="<?= e($old['ten_dang_nhap']) ?>" autocomplete="username" required>
            </div>

            <div class="mb-3">
                <label class="form-label" for="mat_khau">Mật khẩu <span class="text-danger">*</span></label>
                <input class="form-control" type="password" id="mat_khau" name="mat_khau"
                       autocomplete="new-password" required>
            </div>

            <div class="mb-3">
                <label class="form-label" for="nhap_lai_mat_khau">Nhập lại mật khẩu <span class="text-danger">*</span></label>
                <input class="form-control" type="password" id="nhap_lai_mat_khau" name="nhap_lai_mat_khau"
                       autocomplete="new-password" required>
            </div>

            <button type="submit" class="btn btn-bitis w-100">Đăng ký</button>
        </form>

        <div class="auth-divider">
            Đã có tài khoản?
            <a class="auth-link" href="<?= e(BASE_URL) ?>/auth/login.php">Đăng nhập ngay</a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer_client.php'; ?>

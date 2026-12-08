<?php
/**
 * auth/login.php (US02 – Lượt B)
 * Đăng nhập 1 cổng duy nhất cho Khách hàng và Nhân viên.
 * Điều hướng theo tài khoản:
 *   KHACHHANG → client/index.php
 *   CV01 → admin/dashboard.php | CV02 → admin/pos.php
 *   CV03 → admin/orders.php    | CV04 → admin/imports.php
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/user_model.php';

/**
 * URL điều hướng sau đăng nhập (dùng cho cả nhánh "đã đăng nhập" và "đăng nhập thành công").
 */
function loginTargetUrl(string $maKH, string $maCV): string
{
    if ($maKH !== '') {
        return BASE_URL . '/client/index.php';
    }

    $map = [
        ROLE_ADMIN     => '/admin/dashboard.php',
        ROLE_CASHIER   => '/admin/pos.php',
        ROLE_SALES     => '/admin/orders.php',
        ROLE_WAREHOUSE => '/admin/imports.php',
    ];

    return BASE_URL . ($map[$maCV] ?? '/admin/dashboard.php');
}

// Đã đăng nhập rồi → chuyển ngay theo loại tài khoản / chức vụ.
if (isLoggedIn()) {
    header('Location: ' . loginTargetUrl($_SESSION['ma_kh'] ?? '', $_SESSION['ma_cv'] ?? ''));
    exit;
}

$error = '';
$registered = isset($_GET['registered']);
$tenDangNhap = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tenDangNhap = trim((string)($_POST['ten_dang_nhap'] ?? ''));
    $matKhau = (string)($_POST['mat_khau'] ?? '');

    if ($tenDangNhap === '' || $matKhau === '') {
        $error = 'Vui lòng nhập tên đăng nhập và mật khẩu.';
    } else {
        $acc = findAccountByUsername($pdo, $tenDangNhap);

        if ($acc === null) {
            $error = 'Tên đăng nhập không tồn tại. Vui lòng kiểm tra lại.';
        } elseif ($acc['TrangThai'] === 'Bị khóa') {
            // Chặn ngay lập tức tài khoản bị khóa (AGENTS §5).
            $error = 'Tài khoản đã bị khóa. Vui lòng liên hệ quản lý cửa hàng.';
        } elseif (!password_verify($matKhau, $acc['MatKhauHash'])) {
            $error = 'Mật khẩu không đúng. Vui lòng thử lại.';
        } else {
            // Đăng nhập thành công → nạp đúng 7 biến session theo AGENTS §5.
            session_regenerate_id(true);

            $_SESSION['ma_tk'] = $acc['MaTK'];
            $_SESSION['ten_dang_nhap'] = $acc['TenDangNhap'];

            if (($acc['MaKH'] ?? '') !== '') {
                $_SESSION['loai_nguoi_dung'] = 'KHACHHANG';
                $_SESSION['ma_kh'] = $acc['MaKH'];
                $_SESSION['ho_ten'] = $acc['HoTenKH'];
                unset($_SESSION['ma_nv'], $_SESSION['ma_cv']);
            } else {
                $_SESSION['loai_nguoi_dung'] = 'NHANVIEN';
                $_SESSION['ma_nv'] = $acc['MaNV'];
                $_SESSION['ma_cv'] = (string)($acc['MaCV'] ?? '');
                $_SESSION['ho_ten'] = $acc['HoTenNV'];
                unset($_SESSION['ma_kh']);
            }

            header('Location: ' . loginTargetUrl($_SESSION['ma_kh'] ?? '', $_SESSION['ma_cv'] ?? ''));
            exit;
        }
    }
}

$pageTitle = 'Đăng nhập';
require_once __DIR__ . '/../includes/header_client.php';
?>

<div class="auth-page">
    <div class="auth-card">
        <div class="auth-brand">
            <span class="brand-badge">BITI'S</span>
        </div>
        <h1 class="auth-title">Đăng nhập</h1>
        <p class="auth-subtitle">1 cổng duy nhất – Khách hàng &amp; Nhân viên cửa hàng</p>

        <?php if ($registered): ?>
            <div class="alert alert-success" role="alert">
                Đăng ký thành công! Vui lòng đăng nhập bằng tài khoản vừa tạo.
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(BASE_URL) ?>/auth/login.php" novalidate>
            <div class="mb-3">
                <label class="form-label" for="ten_dang_nhap">Tên đăng nhập</label>
                <input class="form-control" type="text" id="ten_dang_nhap" name="ten_dang_nhap"
                       value="<?= e($tenDangNhap) ?>" autocomplete="username" required>
            </div>

            <div class="mb-3">
                <label class="form-label" for="mat_khau">Mật khẩu</label>
                <input class="form-control" type="password" id="mat_khau" name="mat_khau"
                       autocomplete="current-password" required>
            </div>

            <button type="submit" class="btn btn-bitis w-100">Đăng nhập</button>
        </form>

        <div class="auth-divider">
            Chưa có tài khoản?
            <a class="auth-link" href="<?= e(BASE_URL) ?>/auth/register.php">Đăng ký ngay</a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer_client.php'; ?>

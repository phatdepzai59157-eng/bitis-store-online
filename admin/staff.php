<?php
/**
 * admin/staff.php (US22 – Sprint 4)
 * Nhân viên, Lương cơ bản & Khóa tài khoản.
 *
 * Phân quyền: chỉ CV01 (Quản lý) – khớp sidebar "Nhân sự".
 *
 * Xử lý POST form TRỰC TIẾP (không tạo api/ riêng), Post/Redirect/Get:
 *   action=salary_update  → updatePositionSalary()  (CHUCVU.LuongCoBan >= 0)
 *   action=staff_add      → createStaffAccount()    (Transaction: NHANVIEN + TAIKHOAN hash Bcrypt,
 *                                                    chặn trùng TenDangNhap)
 *   action=staff_edit     → updateStaffInfo()
 *   action=account_toggle → setAccountStatus()      ('Hoạt động' <-> 'Bị khóa',
 *                                                    chặn tự khóa tài khoản đang đăng nhập)
 *
 * GET: ?edit=NVxxx → form sửa nhân viên.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/user_model.php';

// US22: chỉ Quản lý cửa hàng (CV01).
requireRole([ROLE_ADMIN]);

$editId = trim((string)($_GET['edit'] ?? ''));
$error  = '';
$old    = [];   // Giá trị đã nhập khi có lỗi (giữ form không bị trắng)

/* ============================================================
 * XỬ LÝ POST
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action   = (string)($_POST['action'] ?? '');
    $keepEdit = null;
    $success  = '';

    try {
        switch ($action) {
            case 'salary_update':
                $maCV  = trim((string)($_POST['ma_cv'] ?? ''));
                $luong = (string)($_POST['luong_co_ban'] ?? '');

                $error = updatePositionSalary($pdo, $maCV, $luong);
                if ($error === '') {
                    $success = 'Đã cập nhật lương cơ bản cho chức vụ ' . $maCV . '.';
                }
                break;

            case 'staff_add':
                $fields = [
                    'ho_ten'        => trim((string)($_POST['ho_ten'] ?? '')),
                    'so_dien_thoai' => trim((string)($_POST['so_dien_thoai'] ?? '')),
                    'email'         => trim((string)($_POST['email'] ?? '')),
                    'ngay_sinh'     => trim((string)($_POST['ngay_sinh'] ?? '')),
                    'dia_chi'       => trim((string)($_POST['dia_chi'] ?? '')),
                    'ma_cv'         => trim((string)($_POST['ma_cv'] ?? '')),
                    'ngay_vao_lam'  => trim((string)($_POST['ngay_vao_lam'] ?? '')),
                    'ten_dang_nhap' => trim((string)($_POST['ten_dang_nhap'] ?? '')),
                ];
                $matKhau = (string)($_POST['mat_khau'] ?? '');
                $old     = $fields;

                $result = createStaffAccount(
                    $pdo,
                    $fields['ho_ten'],
                    $fields['so_dien_thoai'],
                    $fields['email'],
                    $fields['ngay_sinh'],
                    $fields['dia_chi'],
                    $fields['ma_cv'],
                    $fields['ngay_vao_lam'],
                    $fields['ten_dang_nhap'],
                    $matKhau
                );
                $error = $result['error'];
                if ($error === '') {
                    $keepEdit = '';
                    $old      = [];
                    $success  = 'Đã tạo nhân viên ' . $result['ma_nv']
                        . ' và tài khoản "' . $fields['ten_dang_nhap'] . '".';
                }
                break;

            case 'staff_edit':
                $maNV = trim((string)($_POST['ma_nv'] ?? ''));
                $fields = [
                    'ho_ten'        => trim((string)($_POST['ho_ten'] ?? '')),
                    'so_dien_thoai' => trim((string)($_POST['so_dien_thoai'] ?? '')),
                    'email'         => trim((string)($_POST['email'] ?? '')),
                    'ma_cv'         => trim((string)($_POST['ma_cv'] ?? '')),
                ];
                $old      = $fields;
                $keepEdit = $maNV;

                $error = updateStaffInfo(
                    $pdo,
                    $maNV,
                    $fields['ho_ten'],
                    $fields['so_dien_thoai'],
                    $fields['email'],
                    $fields['ma_cv']
                );
                if ($error === '') {
                    $keepEdit = '';
                    $old      = [];
                    $success  = 'Đã cập nhật thông tin nhân viên ' . $maNV . '.';
                }
                break;

            case 'account_toggle':
                $maTK      = trim((string)($_POST['ma_tk'] ?? ''));
                $trangThai = (string)($_POST['trang_thai'] ?? '');
                $currentTk = (string)($_SESSION['ma_tk'] ?? '');

                $error = setAccountStatus($pdo, $maTK, $trangThai, $currentTk);
                if ($error === '') {
                    $success = $trangThai === ACCOUNT_STATUS_LOCKED
                        ? 'Đã khóa tài khoản ' . $maTK . ' – người dùng không thể đăng nhập.'
                        : 'Đã mở khóa tài khoản ' . $maTK . '.';
                }
                break;

            default:
                $error = 'Thao tác không hợp lệ.';
        }
    } catch (PDOException $ex) {
        error_log('US22 admin/staff.php: ' . $ex->getMessage());
        $error = 'Thao tác thất bại do lỗi dữ liệu. Vui lòng thử lại.';
    }

    // Thành công → Post/Redirect/Get.
    if ($error === '') {
        $_SESSION['flash_success'] = $success !== '' ? $success : 'Thao tác thành công.';
        header('Location: ' . BASE_URL . '/admin/staff.php');
        exit;
    }

    // Có lỗi → giữ giá trị đã nhập.
    if ($keepEdit !== null) {
        $editId = $keepEdit;
    }
}

/* ============================================================
 * ĐỌC DỮ LIỆU CHO GIAO DIỆN
 * ============================================================ */
$flashSuccess = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);

$positions = getPositions($pdo);
$staffList = getStaffList($pdo);
$positionMap = [];
foreach ($positions as $cv) {
    $positionMap[$cv['MaCV']] = $cv;
}

// Bản ghi đang chỉnh sửa (nếu có).
$editRow = null;
if ($editId !== '') {
    foreach ($staffList as $nv) {
        if ($nv['MaNV'] === $editId) {
            $editRow = $nv;
            break;
        }
    }
    if ($editRow === null) {
        if ($error === '') {
            $error = 'Không tìm thấy nhân viên (mã ' . $editId . ').';
        }
        $editId = '';
    }
}

// Ánh xạ tên field trên form → tên cột DB (chế độ sửa lấy giá trị từ $editRow).
$fieldColumnMap = [
    'ho_ten'        => 'HoTen',
    'so_dien_thoai' => 'SoDienThoai',
    'email'         => 'Email',
    'ma_cv'         => 'MaCV',
    'ngay_sinh'     => 'NgaySinh',
    'dia_chi'       => 'DiaChi',
    'ngay_vao_lam'  => 'NgayVaoLam',
    'ten_dang_nhap' => 'TenDangNhap',
];
$val = static function (string $key, $default = '') use ($old, $editRow, $fieldColumnMap) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    $column = $fieldColumnMap[$key] ?? $key;
    if ($editRow !== null && $editRow[$column] !== null && $editRow[$column] !== '') {
        return $editRow[$column];
    }
    return $default;
};

$formAction = BASE_URL . '/admin/staff.php'
    . ($editId !== '' ? '?edit=' . rawurlencode($editId) : '');

$pageTitle = 'Nhân sự – Lương & Tài khoản';
require_once __DIR__ . '/../includes/header_admin.php';
?>

<h1 class="admin-page-title"><i class="bi bi-people me-2"></i>Nhân sự – Lương &amp; Tài khoản</h1>

<?php if ($flashSuccess !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle-fill me-1"></i><?= e($flashSuccess) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-1"></i><?= e($error) ?>
    </div>
<?php endif; ?>

<!-- ================= 1. LƯƠNG CƠ BẢN THEO CHỨC VỤ ================= -->
<div class="card border mb-4">
    <div class="card-header bg-white">
        <span class="fw-semibold"><i class="bi bi-cash-coin me-1"></i>Lương cơ bản theo chức vụ</span>
        <small class="text-muted">– Áp dụng tập trung theo MaCV cho toàn bộ nhân viên của chức vụ đó.</small>
    </div>
    <div class="admin-table table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Mã CV</th>
                    <th>Tên chức vụ</th>
                    <th>Mô tả</th>
                    <th style="min-width: 180px;">Lương cơ bản (₫)</th>
                    <th style="min-width: 120px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($positions as $cv): ?>
                    <tr>
                        <td><span class="fw-semibold"><?= e($cv['MaCV']) ?></span></td>
                        <td><?= e($cv['TenCV']) ?></td>
                        <td><small class="text-muted"><?= e($cv['MoTa']) ?></small></td>
                        <td>
                            <form method="post" action="<?= e(BASE_URL) ?>/admin/staff.php"
                                  class="d-flex gap-2">
                                <input type="hidden" name="action" value="salary_update">
                                <input type="hidden" name="ma_cv" value="<?= e($cv['MaCV']) ?>">
                                <input class="form-control form-control-sm" type="number"
                                       name="luong_co_ban" min="0" step="100000"
                                       value="<?= (int)$cv['LuongCoBan'] ?>" required>
                                <button type="submit" class="btn btn-sm btn-bitis">
                                    <i class="bi bi-save"></i>
                                </button>
                            </form>
                        </td>
                        <td>
                            <span class="badge-status badge-status--success"><?= e($cv['TrangThai']) ?></span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ================= 2. THÊM / SỬA NHÂN VIÊN ================= -->
<div class="card border mb-4">
    <div class="card-header bg-white">
        <span class="fw-semibold">
            <i class="bi <?= $editId !== '' ? 'bi-pencil-square' : 'bi-person-plus' ?> me-1"></i>
            <?= $editId !== '' ? 'Chỉnh sửa nhân viên: ' . e($editId) : 'Thêm nhân viên mới' ?>
        </span>
        <?php if ($editId === ''): ?>
            <small class="text-muted">– Tự động tạo tài khoản đăng nhập (mật khẩu hash Bcrypt).</small>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e($formAction) ?>">
            <input type="hidden" name="action" value="<?= $editId !== '' ? 'staff_edit' : 'staff_add' ?>">
            <?php if ($editId !== ''): ?>
                <input type="hidden" name="ma_nv" value="<?= e($editId) ?>">
            <?php endif; ?>

            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label" for="ho_ten">Họ tên <span class="text-danger">*</span></label>
                    <input class="form-control" type="text" id="ho_ten" name="ho_ten" maxlength="100"
                           value="<?= e($val('ho_ten')) ?>" placeholder="VD: Trần Văn Quản" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="so_dien_thoai">Số điện thoại <span class="text-danger">*</span></label>
                    <input class="form-control" type="text" id="so_dien_thoai" name="so_dien_thoai" maxlength="15"
                           value="<?= e($val('so_dien_thoai')) ?>" placeholder="0905123456" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="email">Email</label>
                    <input class="form-control" type="email" id="email" name="email" maxlength="100"
                           value="<?= e($val('email')) ?>" placeholder="ten@bitishue.vn">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="ma_cv">Chức vụ <span class="text-danger">*</span></label>
                    <select class="form-select" id="ma_cv" name="ma_cv" required>
                        <option value="">— Chọn —</option>
                        <?php foreach ($positions as $cv): ?>
                            <option value="<?= e($cv['MaCV']) ?>"
                                <?= $val('ma_cv') === $cv['MaCV'] ? 'selected' : '' ?>>
                                <?= e($cv['MaCV']) ?> – <?= e($cv['TenCV']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="ngay_vao_lam">Ngày vào làm <span class="text-danger">*</span></label>
                    <input class="form-control" type="date" id="ngay_vao_lam" name="ngay_vao_lam"
                           value="<?= e($val('ngay_vao_lam', date('Y-m-d'))) ?>" required>
                </div>

                <div class="col-md-2">
                    <label class="form-label" for="ngay_sinh">Ngày sinh</label>
                    <input class="form-control" type="date" id="ngay_sinh" name="ngay_sinh"
                           value="<?= e($val('ngay_sinh')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="dia_chi">Địa chỉ</label>
                    <input class="form-control" type="text" id="dia_chi" name="dia_chi" maxlength="255"
                           value="<?= e($val('dia_chi')) ?>" placeholder="Số nhà, đường, quận...">
                </div>

                <?php if ($editId === ''): ?>
                    <div class="col-md-3">
                        <label class="form-label" for="ten_dang_nhap">Tên đăng nhập <span class="text-danger">*</span></label>
                        <input class="form-control" type="text" id="ten_dang_nhap" name="ten_dang_nhap"
                               maxlength="50" value="<?= e($val('ten_dang_nhap')) ?>"
                               placeholder="VD: nhanvien_tu" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="mat_khau">Mật khẩu <span class="text-danger">*</span></label>
                        <input class="form-control" type="password" id="mat_khau" name="mat_khau"
                               minlength="6" placeholder="Tối thiểu 6 ký tự" required>
                    </div>
                <?php endif; ?>
            </div>

            <div class="d-flex gap-2 mt-3">
                <button type="submit" class="btn btn-bitis">
                    <i class="bi bi-save me-1"></i><?= $editId !== '' ? 'Lưu thay đổi' : 'Tạo nhân viên' ?>
                </button>
                <?php if ($editId !== ''): ?>
                    <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/admin/staff.php">Hủy</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- ================= 3. DANH SÁCH NHÂN VIÊN & TÀI KHOẢN ================= -->
<div class="admin-table table-responsive">
    <table class="table align-middle mb-0">
        <thead>
            <tr>
                <th>Mã NV</th>
                <th>Họ tên</th>
                <th>Chức vụ</th>
                <th>SĐT</th>
                <th>Ngày vào làm</th>
                <th>Tài khoản</th>
                <th>Trạng thái TK</th>
                <th style="min-width: 200px;">Thao tác</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($staffList as $nv): ?>
                <?php
                $hasAccount  = $nv['MaTK'] !== null;
                $isLockedTk  = $hasAccount && $nv['TrangThaiTK'] === ACCOUNT_STATUS_LOCKED;
                $isSelf      = $hasAccount && $nv['MaTK'] === (string)($_SESSION['ma_tk'] ?? '');
                ?>
                <tr>
                    <td><span class="fw-semibold"><?= e($nv['MaNV']) ?></span></td>
                    <td>
                        <?= e($nv['HoTen']) ?><br>
                        <small class="text-muted"><?= e($nv['Email'] ?? '—') ?></small>
                    </td>
                    <td><?= e($nv['TenCV']) ?></td>
                    <td><?= e($nv['SoDienThoai']) ?></td>
                    <td><?= e(date('d/m/Y', strtotime((string)$nv['NgayVaoLam']))) ?></td>
                    <td>
                        <?php if ($hasAccount): ?>
                            <span class="fw-semibold"><?= e($nv['TenDangNhap']) ?></span><br>
                            <small class="text-muted"><?= e($nv['MaTK']) ?></small>
                        <?php else: ?>
                            <span class="text-muted">Chưa có tài khoản</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($hasAccount): ?>
                            <span class="badge-status <?= $isLockedTk ? 'badge-status--muted' : 'badge-status--success' ?>">
                                <?= e($nv['TrangThaiTK']) ?>
                            </span>
                            <?php if ($isSelf): ?>
                                <br><small class="text-muted">(bạn đang đăng nhập)</small>
                            <?php endif; ?>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="d-flex flex-wrap gap-2">
                            <a class="btn btn-sm btn-outline-primary"
                               href="<?= e(BASE_URL) ?>/admin/staff.php?edit=<?= rawurlencode($nv['MaNV']) ?>">
                                <i class="bi bi-pencil"></i> Sửa
                            </a>
                            <?php if ($hasAccount && !$isSelf): ?>
                                <form method="post" action="<?= e(BASE_URL) ?>/admin/staff.php"
                                      onsubmit="return confirm('<?= $isLockedTk
                                          ? 'Mở khóa tài khoản ' . e($nv['TenDangNhap']) . '?'
                                          : 'Khóa tài khoản ' . e($nv['TenDangNhap']) . '? Người dùng sẽ không thể đăng nhập.' ?>');">
                                    <input type="hidden" name="action" value="account_toggle">
                                    <input type="hidden" name="ma_tk" value="<?= e($nv['MaTK']) ?>">
                                    <input type="hidden" name="trang_thai"
                                           value="<?= e($isLockedTk ? ACCOUNT_STATUS_ACTIVE : ACCOUNT_STATUS_LOCKED) ?>">
                                    <button type="submit"
                                            class="btn btn-sm <?= $isLockedTk ? 'btn-outline-success' : 'btn-outline-danger' ?>">
                                        <i class="bi <?= $isLockedTk ? 'bi-unlock' : 'bi-lock' ?>"></i>
                                        <?= $isLockedTk ? 'Mở khóa' : 'Khóa' ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="form-text mt-2">
    Tài khoản ở trạng thái <strong>Bị khóa</strong> sẽ bị chặn đăng nhập ngay lập tức.
    Không thể khóa tài khoản của chính mình đang đăng nhập.
</div>

<?php require_once __DIR__ . '/../includes/footer_admin.php'; ?>

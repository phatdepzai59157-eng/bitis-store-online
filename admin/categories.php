<?php
/**
 * admin/categories.php (US11)
 * Quản lý chuẩn hóa: Danh mục | Màu sắc | Kích cỡ – 3 tab Bootstrap 5.
 * Chỉ CV01 (Quản lý cửa hàng) truy cập.
 *
 * Thao tác thêm / sửa / ẩn-hiện / xóa đều bằng POST form trực tiếp,
 * áp dụng Post/Redirect/Get: thành công → flash message + redirect,
 * thất bại → render lại form kèm lỗi tiếng Việt và giữ giá trị đã nhập.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/product_model.php';

// US11: chỉ Quản lý cửa hàng (CV01) được chuẩn hóa danh mục / màu / size.
requireRole([ROLE_ADMIN]);

$allowedTabs = ['danhmuc', 'mausac', 'kichthuoc'];
$tab = (string)($_GET['tab'] ?? 'danhmuc');
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'danhmuc';
}
$editId = trim((string)($_GET['edit'] ?? ''));

$error = '';
$old   = [];   // Giá trị đã nhập khi có lỗi (giữ form không bị trắng)

/* ------------------------------------------------------------
 * Xử lý POST
 * ------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action  = (string)($_POST['action'] ?? '');
    $postTab = (string)($_POST['tab'] ?? 'danhmuc');
    if (!in_array($postTab, $allowedTabs, true)) {
        $postTab = 'danhmuc';
    }

    $keepEdit = null;   // null = giữ nguyên $editId hiện tại
    $success  = '';

    try {
        switch ($action) {
            /* ---------- DANHMUC ---------- */
            case 'dm_add':
                $tenDM = trim((string)($_POST['ten_dm'] ?? ''));
                $moTa  = trim((string)($_POST['mo_ta'] ?? ''));
                $old   = ['ten_dm' => $tenDM, 'mo_ta' => $moTa];

                $result = addCategory($pdo, $tenDM, $moTa);
                $error  = $result['error'];
                if ($error === '') {
                    $keepEdit = '';
                    $success  = 'Thêm danh mục mới thành công (mã ' . $result['ma_dm'] . ').';
                }
                break;

            case 'dm_edit':
                $maDM  = trim((string)($_POST['ma_dm'] ?? ''));
                $tenDM = trim((string)($_POST['ten_dm'] ?? ''));
                $moTa  = trim((string)($_POST['mo_ta'] ?? ''));
                $old   = ['ten_dm' => $tenDM, 'mo_ta' => $moTa];
                $keepEdit = $maDM;

                $error = updateCategory($pdo, $maDM, $tenDM, $moTa);
                if ($error === '') {
                    $keepEdit = '';
                    $success  = 'Cập nhật danh mục thành công.';
                }
                break;

            case 'dm_status':
                $maDM      = trim((string)($_POST['ma_dm'] ?? ''));
                $trangThai = (string)($_POST['trang_thai'] ?? '');

                $error = setCategoryStatus($pdo, $maDM, $trangThai);
                if ($error === '') {
                    $success = $trangThai === CATEGORY_STATUS_HIDDEN
                        ? 'Đã tạm ẩn danh mục khỏi trang cửa hàng.'
                        : 'Đã hiển thị lại danh mục trên trang cửa hàng.';
                }
                break;

            case 'dm_delete':
                $maDM  = trim((string)($_POST['ma_dm'] ?? ''));
                $error = deleteCategory($pdo, $maDM);
                if ($error === '') {
                    $keepEdit = '';
                    $success  = 'Đã xóa danh mục.';
                }
                break;

            /* ---------- MAUSAC ---------- */
            case 'ms_add':
                $tenMau = trim((string)($_POST['ten_mau'] ?? ''));
                $old    = ['ten_mau' => $tenMau];

                $result = addColor($pdo, $tenMau);
                $error  = $result['error'];
                if ($error === '') {
                    $keepEdit = '';
                    $success  = 'Thêm màu sắc thành công (mã ' . $result['ma_mau'] . ').';
                }
                break;

            case 'ms_edit':
                $maMau   = trim((string)($_POST['ma_mau'] ?? ''));
                $tenMau  = trim((string)($_POST['ten_mau'] ?? ''));
                $old     = ['ten_mau' => $tenMau];
                $keepEdit = $maMau;

                $error = updateColor($pdo, $maMau, $tenMau);
                if ($error === '') {
                    $keepEdit = '';
                    $success  = 'Cập nhật màu sắc thành công.';
                }
                break;

            case 'ms_delete':
                $maMau = trim((string)($_POST['ma_mau'] ?? ''));
                $error = deleteColor($pdo, $maMau);
                if ($error === '') {
                    $keepEdit = '';
                    $success  = 'Đã xóa màu sắc.';
                }
                break;

            /* ---------- KICHTHUOC ---------- */
            case 'kt_add':
                $tenKT = trim((string)($_POST['ten_kt'] ?? ''));
                $old   = ['ten_kt' => $tenKT];

                $result = addSize($pdo, $tenKT);
                $error  = $result['error'];
                if ($error === '') {
                    $keepEdit = '';
                    $success  = 'Thêm kích cỡ thành công (mã ' . $result['ma_kt'] . ').';
                }
                break;

            case 'kt_edit':
                $maKT    = trim((string)($_POST['ma_kt'] ?? ''));
                $tenKT   = trim((string)($_POST['ten_kt'] ?? ''));
                $old     = ['ten_kt' => $tenKT];
                $keepEdit = $maKT;

                $error = updateSize($pdo, $maKT, $tenKT);
                if ($error === '') {
                    $keepEdit = '';
                    $success  = 'Cập nhật kích cỡ thành công.';
                }
                break;

            case 'kt_delete':
                $maKT  = trim((string)($_POST['ma_kt'] ?? ''));
                $error = deleteSize($pdo, $maKT);
                if ($error === '') {
                    $keepEdit = '';
                    $success  = 'Đã xóa kích cỡ.';
                }
                break;

            default:
                $error = 'Thao tác không hợp lệ.';
        }
    } catch (PDOException $ex) {
        // Lỗi SQL (khóa UNIQUE, khóa ngoại...) – ghi log, trả thông báo chung.
        error_log('US11 admin/categories.php: ' . $ex->getMessage());
        $error = 'Thao tác thất bại do lỗi dữ liệu. Vui lòng thử lại.';
    }

    // Thành công → Post/Redirect/Get (tránh gửi lại form khi refresh).
    if ($error === '') {
        $_SESSION['flash_success'] = $success !== '' ? $success : 'Thao tác thành công.';
        header('Location: ' . BASE_URL . '/admin/categories.php?tab=' . $postTab);
        exit;
    }

    // Có lỗi → giữ nguyên tab, chế độ sửa và giá trị đã nhập.
    $tab = $postTab;
    if ($keepEdit !== null) {
        $editId = $keepEdit;
    }
}

/* ------------------------------------------------------------
 * Nạp dữ liệu cho giao diện
 * ------------------------------------------------------------ */
$flashSuccess = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);

$categories = getCategories($pdo);
$colors     = getColors($pdo);
$sizes      = getSizes($pdo);

// Bản ghi đang chỉnh sửa (nếu có) – không thấy thì bỏ qua chế độ sửa.
$editRow = null;
if ($editId !== '') {
    if ($tab === 'danhmuc') {
        $editRow = getCategoryById($pdo, $editId);
    } elseif ($tab === 'mausac') {
        $editRow = getColorById($pdo, $editId);
    } else {
        $editRow = getSizeById($pdo, $editId);
    }

    if ($editRow === null) {
        if ($error === '') {
            $error = 'Không tìm thấy bản ghi cần chỉnh sửa (mã ' . $editId . ').';
        }
        $editId = '';
    }
}

// Giá trị hiển thị trong form: giá trị đã nhập (khi lỗi) > dữ liệu trong CSDL.
$valTenDM = $old['ten_dm'] ?? ($editRow['TenDM'] ?? '');
$valMoTa  = $old['mo_ta']  ?? ($editRow['MoTa']  ?? '');
$valTenMau = $old['ten_mau'] ?? ($editRow['TenMau'] ?? '');
$valTenKT  = $old['ten_kt']  ?? ($editRow['TenKT']  ?? '');

$formAction = BASE_URL . '/admin/categories.php?tab=' . $tab
    . ($editId !== '' ? '&edit=' . rawurlencode($editId) : '');
$tabAction  = BASE_URL . '/admin/categories.php?tab=' . $tab;

$pageTitle = 'Danh mục / Màu sắc / Kích cỡ';
require_once __DIR__ . '/../includes/header_admin.php';
?>

<h1 class="admin-page-title"><i class="bi bi-tags me-2"></i>Danh mục / Màu sắc / Kích cỡ</h1>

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

<!-- 3 tab: Danh mục | Màu sắc | Kích cỡ -->
<ul class="nav nav-tabs mb-4" role="tablist">
    <li class="nav-item" role="presentation">
        <a class="nav-link<?= $tab === 'danhmuc' ? ' active' : '' ?>"
           href="<?= e(BASE_URL) ?>/admin/categories.php?tab=danhmuc">
            Danh mục <span class="badge text-bg-secondary ms-1"><?= count($categories) ?></span>
        </a>
    </li>
    <li class="nav-item" role="presentation">
        <a class="nav-link<?= $tab === 'mausac' ? ' active' : '' ?>"
           href="<?= e(BASE_URL) ?>/admin/categories.php?tab=mausac">
            Màu sắc <span class="badge text-bg-secondary ms-1"><?= count($colors) ?></span>
        </a>
    </li>
    <li class="nav-item" role="presentation">
        <a class="nav-link<?= $tab === 'kichthuoc' ? ' active' : '' ?>"
           href="<?= e(BASE_URL) ?>/admin/categories.php?tab=kichthuoc">
            Kích cỡ <span class="badge text-bg-secondary ms-1"><?= count($sizes) ?></span>
        </a>
    </li>
</ul>

<?php /* ================= TAB 1: DANH MỤC ================= */ ?>
<?php if ($tab === 'danhmuc'): ?>

    <div class="card border mb-4">
        <div class="card-header bg-white">
            <span class="fw-semibold">
                <i class="bi <?= $editId !== '' ? 'bi-pencil-square' : 'bi-plus-square' ?> me-1"></i>
                <?= $editId !== '' ? 'Chỉnh sửa danh mục: ' . e($editId) : 'Thêm danh mục mới' ?>
            </span>
        </div>
        <div class="card-body">
            <form method="post" action="<?= e($formAction) ?>">
                <input type="hidden" name="action" value="<?= $editId !== '' ? 'dm_edit' : 'dm_add' ?>">
                <input type="hidden" name="tab" value="danhmuc">
                <?php if ($editId !== ''): ?>
                    <input type="hidden" name="ma_dm" value="<?= e($editId) ?>">
                <?php endif; ?>

                <div class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label" for="ten_dm">Tên danh mục <span class="text-danger">*</span></label>
                        <input class="form-control" type="text" id="ten_dm" name="ten_dm" maxlength="100"
                               value="<?= e($valTenDM) ?>" placeholder="VD: Giày Thể Thao Biti's Hunter" required>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="mo_ta">Mô tả</label>
                        <input class="form-control" type="text" id="mo_ta" name="mo_ta" maxlength="255"
                               value="<?= e($valMoTa) ?>" placeholder="Mô tả ngắn gọn (không bắt buộc)">
                    </div>
                    <div class="col-md-2 d-flex gap-2 flex-wrap">
                        <button type="submit" class="btn btn-bitis"><i class="bi bi-save me-1"></i>Lưu</button>
                        <?php if ($editId !== ''): ?>
                            <a class="btn btn-outline-secondary"
                               href="<?= e(BASE_URL) ?>/admin/categories.php?tab=danhmuc">Hủy</a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="admin-table table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Mã danh mục</th>
                    <th>Tên danh mục</th>
                    <th>Mô tả</th>
                    <th>Trạng thái</th>
                    <th class="text-center">Số sản phẩm</th>
                    <th style="min-width: 260px;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($categories === []): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">Chưa có danh mục nào.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($categories as $cat): ?>
                    <?php
                    $isVisible = $cat['TrangThai'] === CATEGORY_STATUS_VISIBLE;
                    $confirmMsg = 'Bạn có chắc muốn xóa danh mục "' . $cat['TenDM'] . '" (mã '
                        . $cat['MaDM'] . ') không? Hành động này không thể hoàn tác.';
                    ?>
                    <tr>
                        <td><span class="fw-semibold"><?= e($cat['MaDM']) ?></span></td>
                        <td><?= e($cat['TenDM']) ?></td>
                        <td class="text-muted">
                            <?= ($cat['MoTa'] !== null && $cat['MoTa'] !== '') ? e($cat['MoTa']) : '—' ?>
                        </td>
                        <td>
                            <span class="badge-status <?= $isVisible ? 'badge-status--success' : 'badge-status--muted' ?>">
                                <?= e($cat['TrangThai']) ?>
                            </span>
                        </td>
                        <td class="text-center"><?= (int)$cat['SoLuongSP'] ?></td>
                        <td>
                            <div class="d-flex flex-wrap gap-2">
                                <a class="btn btn-sm btn-outline-primary"
                                   href="<?= e($tabAction) ?>&edit=<?= rawurlencode($cat['MaDM']) ?>">
                                    <i class="bi bi-pencil"></i> Sửa
                                </a>

                                <form method="post" action="<?= e($tabAction) ?>">
                                    <input type="hidden" name="action" value="dm_status">
                                    <input type="hidden" name="tab" value="danhmuc">
                                    <input type="hidden" name="ma_dm" value="<?= e($cat['MaDM']) ?>">
                                    <input type="hidden" name="trang_thai"
                                           value="<?= e($isVisible ? CATEGORY_STATUS_HIDDEN : CATEGORY_STATUS_VISIBLE) ?>">
                                    <button type="submit"
                                            class="btn btn-sm <?= $isVisible ? 'btn-outline-secondary' : 'btn-outline-success' ?>">
                                        <i class="bi <?= $isVisible ? 'bi-eye-slash' : 'bi-eye' ?>"></i>
                                        <?= $isVisible ? 'Tạm ẩn' : 'Hiển thị' ?>
                                    </button>
                                </form>

                                <form method="post" action="<?= e($tabAction) ?>"
                                      onsubmit="return confirm(<?= e(json_encode($confirmMsg, JSON_UNESCAPED_UNICODE)) ?>);">
                                    <input type="hidden" name="action" value="dm_delete">
                                    <input type="hidden" name="tab" value="danhmuc">
                                    <input type="hidden" name="ma_dm" value="<?= e($cat['MaDM']) ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="bi bi-trash"></i> Xóa
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php /* ================= TAB 2: MÀU SẮC ================= */ ?>
<?php elseif ($tab === 'mausac'): ?>

    <div class="card border mb-4">
        <div class="card-header bg-white">
            <span class="fw-semibold">
                <i class="bi <?= $editId !== '' ? 'bi-pencil-square' : 'bi-plus-square' ?> me-1"></i>
                <?= $editId !== '' ? 'Chỉnh sửa màu sắc: ' . e($editId) : 'Thêm màu sắc mới' ?>
            </span>
        </div>
        <div class="card-body">
            <form method="post" action="<?= e($formAction) ?>">
                <input type="hidden" name="action" value="<?= $editId !== '' ? 'ms_edit' : 'ms_add' ?>">
                <input type="hidden" name="tab" value="mausac">
                <?php if ($editId !== ''): ?>
                    <input type="hidden" name="ma_mau" value="<?= e($editId) ?>">
                <?php endif; ?>

                <div class="row g-3 align-items-end">
                    <div class="col-md-6">
                        <label class="form-label" for="ten_mau">Tên màu sắc <span class="text-danger">*</span></label>
                        <input class="form-control" type="text" id="ten_mau" name="ten_mau" maxlength="50"
                               value="<?= e($valTenMau) ?>" placeholder="VD: Đen, Trắng, Xanh Navy" required>
                    </div>
                    <div class="col-md-6 d-flex gap-2 flex-wrap">
                        <button type="submit" class="btn btn-bitis"><i class="bi bi-save me-1"></i>Lưu</button>
                        <?php if ($editId !== ''): ?>
                            <a class="btn btn-outline-secondary"
                               href="<?= e(BASE_URL) ?>/admin/categories.php?tab=mausac">Hủy</a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="admin-table table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Mã màu</th>
                    <th>Tên màu sắc</th>
                    <th class="text-center">Số biến thể sử dụng</th>
                    <th style="min-width: 200px;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($colors === []): ?>
                    <tr>
                        <td colspan="4" class="text-center text-muted py-4">Chưa có màu sắc nào.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($colors as $color): ?>
                    <?php
                    $confirmMsg = 'Bạn có chắc muốn xóa màu "' . $color['TenMau'] . '" (mã '
                        . $color['MaMau'] . ') không? Hành động này không thể hoàn tác.';
                    ?>
                    <tr>
                        <td><span class="fw-semibold"><?= e($color['MaMau']) ?></span></td>
                        <td><?= e($color['TenMau']) ?></td>
                        <td class="text-center"><?= (int)$color['SoLuongBienThe'] ?></td>
                        <td>
                            <div class="d-flex flex-wrap gap-2">
                                <a class="btn btn-sm btn-outline-primary"
                                   href="<?= e($tabAction) ?>&edit=<?= rawurlencode($color['MaMau']) ?>">
                                    <i class="bi bi-pencil"></i> Sửa
                                </a>

                                <form method="post" action="<?= e($tabAction) ?>"
                                      onsubmit="return confirm(<?= e(json_encode($confirmMsg, JSON_UNESCAPED_UNICODE)) ?>);">
                                    <input type="hidden" name="action" value="ms_delete">
                                    <input type="hidden" name="tab" value="mausac">
                                    <input type="hidden" name="ma_mau" value="<?= e($color['MaMau']) ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="bi bi-trash"></i> Xóa
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php /* ================= TAB 3: KÍCH CỠ ================= */ ?>
<?php else: ?>

    <div class="card border mb-4">
        <div class="card-header bg-white">
            <span class="fw-semibold">
                <i class="bi <?= $editId !== '' ? 'bi-pencil-square' : 'bi-plus-square' ?> me-1"></i>
                <?= $editId !== '' ? 'Chỉnh sửa kích cỡ: ' . e($editId) : 'Thêm kích cỡ mới' ?>
            </span>
        </div>
        <div class="card-body">
            <form method="post" action="<?= e($formAction) ?>">
                <input type="hidden" name="action" value="<?= $editId !== '' ? 'kt_edit' : 'kt_add' ?>">
                <input type="hidden" name="tab" value="kichthuoc">
                <?php if ($editId !== ''): ?>
                    <input type="hidden" name="ma_kt" value="<?= e($editId) ?>">
                <?php endif; ?>

                <div class="row g-3 align-items-end">
                    <div class="col-md-6">
                        <label class="form-label" for="ten_kt">Kích cỡ (size) <span class="text-danger">*</span></label>
                        <input class="form-control" type="text" id="ten_kt" name="ten_kt" maxlength="9"
                               value="<?= e($valTenKT) ?>" placeholder="VD: 34, 38, 39.5" required>
                        <div class="form-text">Nhập đúng số size; mã tự sinh theo mẫu (34 → S34).</div>
                    </div>
                    <div class="col-md-6 d-flex gap-2 flex-wrap">
                        <button type="submit" class="btn btn-bitis"><i class="bi bi-save me-1"></i>Lưu</button>
                        <?php if ($editId !== ''): ?>
                            <a class="btn btn-outline-secondary"
                               href="<?= e(BASE_URL) ?>/admin/categories.php?tab=kichthuoc">Hủy</a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="admin-table table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Mã size</th>
                    <th>Kích cỡ</th>
                    <th class="text-center">Số biến thể sử dụng</th>
                    <th style="min-width: 200px;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($sizes === []): ?>
                    <tr>
                        <td colspan="4" class="text-center text-muted py-4">Chưa có kích cỡ nào.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($sizes as $size): ?>
                    <?php
                    $confirmMsg = 'Bạn có chắc muốn xóa size "' . $size['TenKT'] . '" (mã '
                        . $size['MaKT'] . ') không? Hành động này không thể hoàn tác.';
                    ?>
                    <tr>
                        <td><span class="fw-semibold"><?= e($size['MaKT']) ?></span></td>
                        <td><?= e($size['TenKT']) ?></td>
                        <td class="text-center"><?= (int)$size['SoLuongBienThe'] ?></td>
                        <td>
                            <div class="d-flex flex-wrap gap-2">
                                <a class="btn btn-sm btn-outline-primary"
                                   href="<?= e($tabAction) ?>&edit=<?= rawurlencode($size['MaKT']) ?>">
                                    <i class="bi bi-pencil"></i> Sửa
                                </a>

                                <form method="post" action="<?= e($tabAction) ?>"
                                      onsubmit="return confirm(<?= e(json_encode($confirmMsg, JSON_UNESCAPED_UNICODE)) ?>);">
                                    <input type="hidden" name="action" value="kt_delete">
                                    <input type="hidden" name="tab" value="kichthuoc">
                                    <input type="hidden" name="ma_kt" value="<?= e($size['MaKT']) ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="bi bi-trash"></i> Xóa
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer_admin.php'; ?>

<?php
/**
 * admin/suppliers.php (US19 – Sprint 4)
 * Quản lý Nhà cung cấp (CRUD NHACUNGCAP).
 *
 * Phân quyền: chỉ CV01 (Quản lý) – khớp sidebar "Nhà cung cấp".
 *
 * Xử lý POST form TRỰC TIẾP (thêm / sửa / đổi trạng thái) trong
 * models/inventory_model.php, áp dụng Post/Redirect/Get:
 * thành công → flash xanh, thất bại → render lại kèm lỗi tiếng Việt.
 * Trạng thái: 'Đang hợp tác' | 'Ngưng' – NCC 'Ngưng' KHÔNG hiện ở form nhập kho (US20).
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/inventory_model.php';

// US19: chỉ Quản lý cửa hàng (CV01) quản lý nhà cung cấp.
requireRole([ROLE_ADMIN]);

$editId = trim((string)($_GET['edit'] ?? ''));
$error  = '';
$old    = [];   // Giá trị đã nhập khi có lỗi (giữ form không bị trắng)

/* ------------------------------------------------------------
 * Xử lý POST
 * ------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action   = (string)($_POST['action'] ?? '');
    $keepEdit = null;
    $success  = '';

    try {
        switch ($action) {
            case 'ncc_add':
                $ten   = trim((string)($_POST['ten_ncc'] ?? ''));
                $sdt   = trim((string)($_POST['so_dien_thoai'] ?? ''));
                $email = trim((string)($_POST['email'] ?? ''));
                $diaChi = trim((string)($_POST['dia_chi'] ?? ''));
                $old   = ['ten_ncc' => $ten, 'so_dien_thoai' => $sdt, 'email' => $email, 'dia_chi' => $diaChi];

                $result = addSupplier($pdo, $ten, $sdt, $email, $diaChi);
                $error  = $result['error'];
                if ($error === '') {
                    $keepEdit = '';
                    $success  = 'Thêm nhà cung cấp mới thành công (mã ' . $result['ma_ncc'] . ').';
                }
                break;

            case 'ncc_edit':
                $maNCC  = trim((string)($_POST['ma_ncc'] ?? ''));
                $ten    = trim((string)($_POST['ten_ncc'] ?? ''));
                $sdt    = trim((string)($_POST['so_dien_thoai'] ?? ''));
                $email  = trim((string)($_POST['email'] ?? ''));
                $diaChi = trim((string)($_POST['dia_chi'] ?? ''));
                $old    = ['ten_ncc' => $ten, 'so_dien_thoai' => $sdt, 'email' => $email, 'dia_chi' => $diaChi];
                $keepEdit = $maNCC;

                $error = updateSupplier($pdo, $maNCC, $ten, $sdt, $email, $diaChi);
                if ($error === '') {
                    $keepEdit = '';
                    $success  = 'Cập nhật nhà cung cấp ' . $maNCC . ' thành công.';
                }
                break;

            case 'ncc_status':
                $maNCC     = trim((string)($_POST['ma_ncc'] ?? ''));
                $trangThai = (string)($_POST['trang_thai'] ?? '');

                $error = setSupplierStatus($pdo, $maNCC, $trangThai);
                if ($error === '') {
                    $success = $trangThai === SUPPLIER_STATUS_INACTIVE
                        ? 'Đã chuyển nhà cung cấp ' . $maNCC . ' sang trạng thái Ngưng.'
                        : 'Đã chuyển nhà cung cấp ' . $maNCC . ' sang trạng thái Đang hợp tác.';
                }
                break;

            default:
                $error = 'Thao tác không hợp lệ.';
        }
    } catch (PDOException $ex) {
        error_log('US19 admin/suppliers.php: ' . $ex->getMessage());
        $error = 'Thao tác thất bại do lỗi dữ liệu. Vui lòng thử lại.';
    }

    // Thành công → Post/Redirect/Get.
    if ($error === '') {
        $_SESSION['flash_success'] = $success !== '' ? $success : 'Thao tác thành công.';
        header('Location: ' . BASE_URL . '/admin/suppliers.php');
        exit;
    }

    // Có lỗi → giữ giá trị đã nhập.
    if ($keepEdit !== null) {
        $editId = $keepEdit;
    }
}

/* ------------------------------------------------------------
 * Nạp dữ liệu cho giao diện
 * ------------------------------------------------------------ */
$flashSuccess = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);

$suppliers = getSuppliers($pdo);

// Bản ghi đang chỉnh sửa (nếu có).
$editRow = null;
if ($editId !== '') {
    $editRow = getSupplierById($pdo, $editId);
    if ($editRow === null) {
        if ($error === '') {
            $error = 'Không tìm thấy nhà cung cấp (mã ' . $editId . ').';
        }
        $editId = '';
    }
}

$valTen    = $old['ten_ncc']       ?? ($editRow['TenNCC']     ?? '');
$valSdt    = $old['so_dien_thoai'] ?? ($editRow['SoDienThoai'] ?? '');
$valEmail  = $old['email']         ?? ($editRow['Email']      ?? '');
$valDiaChi = $old['dia_chi']       ?? ($editRow['DiaChi']     ?? '');

$formAction = BASE_URL . '/admin/suppliers.php'
    . ($editId !== '' ? '?edit=' . rawurlencode($editId) : '');
$listAction = BASE_URL . '/admin/suppliers.php';

$pageTitle = 'Quản lý Nhà cung cấp';
require_once __DIR__ . '/../includes/header_admin.php';
?>

<h1 class="admin-page-title"><i class="bi bi-truck me-2"></i>Quản lý Nhà cung cấp</h1>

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

<!-- Form thêm / sửa nhà cung cấp -->
<div class="card border mb-4">
    <div class="card-header bg-white">
        <span class="fw-semibold">
            <i class="bi <?= $editId !== '' ? 'bi-pencil-square' : 'bi-plus-square' ?> me-1"></i>
            <?= $editId !== '' ? 'Chỉnh sửa nhà cung cấp: ' . e($editId) : 'Thêm nhà cung cấp mới' ?>
        </span>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e($formAction) ?>">
            <input type="hidden" name="action" value="<?= $editId !== '' ? 'ncc_edit' : 'ncc_add' ?>">
            <?php if ($editId !== ''): ?>
                <input type="hidden" name="ma_ncc" value="<?= e($editId) ?>">
            <?php endif; ?>

            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label" for="ten_ncc">Tên nhà cung cấp <span class="text-danger">*</span></label>
                    <input class="form-control" type="text" id="ten_ncc" name="ten_ncc" maxlength="150"
                           value="<?= e($valTen) ?>" placeholder="VD: Công ty TNHH SX HTD Bình Tiên" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="so_dien_thoai">Số điện thoại <span class="text-danger">*</span></label>
                    <input class="form-control" type="text" id="so_dien_thoai" name="so_dien_thoai" maxlength="15"
                           value="<?= e($valSdt) ?>" placeholder="02838753443" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="email">Email</label>
                    <input class="form-control" type="email" id="email" name="email" maxlength="100"
                           value="<?= e($valEmail) ?>" placeholder="ten@bitis.com.vn">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="dia_chi">Địa chỉ</label>
                    <input class="form-control" type="text" id="dia_chi" name="dia_chi" maxlength="255"
                           value="<?= e($valDiaChi) ?>" placeholder="Số nhà, đường, quận...">
                </div>
                <div class="col-md-1 d-flex gap-2 flex-wrap">
                    <button type="submit" class="btn btn-bitis"><i class="bi bi-save me-1"></i>Lưu</button>
                    <?php if ($editId !== ''): ?>
                        <a class="btn btn-outline-secondary"
                           href="<?= e(BASE_URL) ?>/admin/suppliers.php">Hủy</a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Bảng nhà cung cấp -->
<div class="admin-table table-responsive">
    <table class="table align-middle mb-0">
        <thead>
            <tr>
                <th>Mã NCC</th>
                <th>Tên nhà cung cấp</th>
                <th>Số điện thoại</th>
                <th>Email</th>
                <th>Địa chỉ</th>
                <th>Trạng thái</th>
                <th style="min-width: 200px;">Thao tác</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($suppliers === []): ?>
                <tr>
                    <td colspan="7" class="text-center text-muted py-4">Chưa có nhà cung cấp nào.</td>
                </tr>
            <?php endif; ?>
            <?php foreach ($suppliers as $ncc): ?>
                <?php
                $isActive = $ncc['TrangThai'] === SUPPLIER_STATUS_ACTIVE;
                ?>
                <tr>
                    <td><span class="fw-semibold"><?= e($ncc['MaNCC']) ?></span></td>
                    <td><?= e($ncc['TenNCC']) ?></td>
                    <td><?= e($ncc['SoDienThoai']) ?></td>
                    <td><?= $ncc['Email'] !== null ? e($ncc['Email']) : '—' ?></td>
                    <td><?= $ncc['DiaChi'] !== null ? e($ncc['DiaChi']) : '—' ?></td>
                    <td>
                        <span class="badge-status <?= $isActive ? 'badge-status--success' : 'badge-status--muted' ?>">
                            <?= e($ncc['TrangThai']) ?>
                        </span>
                    </td>
                    <td>
                        <div class="d-flex flex-wrap gap-2">
                            <a class="btn btn-sm btn-outline-primary"
                               href="<?= e(BASE_URL) ?>/admin/suppliers.php?edit=<?= rawurlencode($ncc['MaNCC']) ?>">
                                <i class="bi bi-pencil"></i> Sửa
                            </a>

                            <form method="post" action="<?= e($listAction) ?>">
                                <input type="hidden" name="action" value="ncc_status">
                                <input type="hidden" name="ma_ncc" value="<?= e($ncc['MaNCC']) ?>">
                                <input type="hidden" name="trang_thai"
                                       value="<?= e($isActive ? SUPPLIER_STATUS_INACTIVE : SUPPLIER_STATUS_ACTIVE) ?>">
                                <button type="submit"
                                        class="btn btn-sm <?= $isActive ? 'btn-outline-secondary' : 'btn-outline-success' ?>">
                                    <i class="bi <?= $isActive ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
                                    <?= $isActive ? 'Ngưng hợp tác' : 'Hợp tác lại' ?>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="form-text mt-2">
    Nhà cung cấp ở trạng thái <strong>Ngưng</strong> sẽ không xuất hiện trong form lập phiếu nhập kho (US20).
</div>

<?php require_once __DIR__ . '/../includes/footer_admin.php'; ?>

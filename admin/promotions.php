<?php
/**
 * admin/promotions.php (US23 – Sprint 4)
 * Quản lý Mã khuyến mãi (CRUD KHUYENMAI).
 *
 * Phân quyền: chỉ CV01 (Quản lý) – khớp sidebar "Khuyến mãi".
 *
 * Xử lý POST form TRỰC TIẾP (thêm / sửa) qua savePromotion()
 * trong models/cart_model.php, Post/Redirect/Get:
 *   - MaCode duy nhất, NgayKetThuc >= NgayBatDau, GiaTriGiam > 0,
 *     LoaiGiam = 'PhanTram' → GiaTriGiam <= 100.
 *   - Badge "Hết hạn" tự hiển thị khi ngày hiện tại > NgayKetThuc.
 *
 * GET: ?edit=KMxxx → form sửa khuyến mãi.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/cart_model.php';

// US23: chỉ Quản lý cửa hàng (CV01).
requireRole([ROLE_ADMIN]);

$editId = trim((string)($_GET['edit'] ?? ''));
$error  = '';
$old    = [];

/* ============================================================
 * XỬ LÝ POST
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action   = (string)($_POST['action'] ?? '');
    $keepEdit = null;
    $success  = '';

    try {
        if ($action === 'promo_add' || $action === 'promo_edit') {
            $maKM = $action === 'promo_edit' ? trim((string)($_POST['ma_km'] ?? '')) : '';
            $fields = [
                'ma_code'          => trim((string)($_POST['ma_code'] ?? '')),
                'ten_chuong_trinh' => trim((string)($_POST['ten_chuong_trinh'] ?? '')),
                'loai_giam'        => (string)($_POST['loai_giam'] ?? ''),
                'gia_tri_giam'     => (string)($_POST['gia_tri_giam'] ?? ''),
                'ngay_bat_dau'     => trim((string)($_POST['ngay_bat_dau'] ?? '')),
                'ngay_ket_thuc'    => trim((string)($_POST['ngay_ket_thuc'] ?? '')),
            ];
            $old = $fields;
            if ($action === 'promo_edit') {
                $keepEdit = $maKM;
            }

            $result = savePromotion(
                $pdo,
                $maKM,
                $fields['ma_code'],
                $fields['ten_chuong_trinh'],
                $fields['loai_giam'],
                $fields['gia_tri_giam'],
                $fields['ngay_bat_dau'],
                $fields['ngay_ket_thuc']
            );
            $error = $result['error'];
            if ($error === '') {
                $keepEdit = '';
                $old      = [];
                $success  = $action === 'promo_add'
                    ? 'Đã tạo khuyến mãi ' . $result['ma_km'] . ' (mã ' . $fields['ma_code'] . ').'
                    : 'Đã cập nhật khuyến mãi ' . $result['ma_km'] . '.';
            }
        } else {
            $error = 'Thao tác không hợp lệ.';
        }
    } catch (PDOException $ex) {
        error_log('US23 admin/promotions.php: ' . $ex->getMessage());
        $error = 'Thao tác thất bại do lỗi dữ liệu. Vui lòng thử lại.';
    }

    if ($error === '') {
        $_SESSION['flash_success'] = $success !== '' ? $success : 'Thao tác thành công.';
        header('Location: ' . BASE_URL . '/admin/promotions.php');
        exit;
    }

    if ($keepEdit !== null) {
        $editId = $keepEdit;
    }
}

/* ============================================================
 * ĐỌC DỮ LIỆU CHO GIAO DIỆN
 * ============================================================ */
$flashSuccess = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);

$promotions = getPromotions($pdo);
$today      = date('Y-m-d');

// Bản ghi đang chỉnh sửa (nếu có).
$editRow = null;
if ($editId !== '') {
    $editRow = getPromotionById($pdo, $editId);
    if ($editRow === null) {
        if ($error === '') {
            $error = 'Không tìm thấy khuyến mãi (mã ' . $editId . ').';
        }
        $editId = '';
    }
}

$val = static function (string $key, $default = '') use ($old, $editRow) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    $column = ['ma_code' => 'MaCode', 'ten_chuong_trinh' => 'TenChuongTrinh',
               'loai_giam' => 'LoaiGiam', 'gia_tri_giam' => 'GiaTriGiam',
               'ngay_bat_dau' => 'NgayBatDau', 'ngay_ket_thuc' => 'NgayKetThuc'][$key] ?? $key;
    if ($editRow !== null && $editRow[$column] !== null && $editRow[$column] !== '') {
        return $editRow[$column];
    }
    return $default;
};

$formAction = BASE_URL . '/admin/promotions.php'
    . ($editId !== '' ? '?edit=' . rawurlencode($editId) : '');

$pageTitle = 'Quản lý Mã khuyến mãi';
require_once __DIR__ . '/../includes/header_admin.php';
?>

<h1 class="admin-page-title"><i class="bi bi-badge-percent me-2"></i>Quản lý Mã khuyến mãi</h1>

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

<!-- ================= FORM THÊM / SỬA ================= -->
<div class="card border mb-4">
    <div class="card-header bg-white">
        <span class="fw-semibold">
            <i class="bi <?= $editId !== '' ? 'bi-pencil-square' : 'bi-plus-square' ?> me-1"></i>
            <?= $editId !== '' ? 'Chỉnh sửa khuyến mãi: ' . e($editId) : 'Thêm khuyến mãi mới' ?>
        </span>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e($formAction) ?>">
            <input type="hidden" name="action" value="<?= $editId !== '' ? 'promo_edit' : 'promo_add' ?>">
            <?php if ($editId !== ''): ?>
                <input type="hidden" name="ma_km" value="<?= e($editId) ?>">
            <?php endif; ?>

            <div class="row g-3">
                <div class="col-md-2">
                    <label class="form-label" for="ma_code">Mã code <span class="text-danger">*</span></label>
                    <input class="form-control text-uppercase" type="text" id="ma_code" name="ma_code"
                           maxlength="50" value="<?= e($val('ma_code')) ?>"
                           placeholder="VD: BITIS50K" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="ten_chuong_trinh">Tên chương trình <span class="text-danger">*</span></label>
                    <input class="form-control" type="text" id="ten_chuong_trinh" name="ten_chuong_trinh"
                           maxlength="150" value="<?= e($val('ten_chuong_trinh')) ?>"
                           placeholder="VD: Ưu đãi 50.000đ hóa đơn tại quầy" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="loai_giam">Loại giảm <span class="text-danger">*</span></label>
                    <select class="form-select" id="loai_giam" name="loai_giam" required>
                        <option value="<?= PROMO_TYPE_AMOUNT ?>"
                            <?= $val('loai_giam') === PROMO_TYPE_AMOUNT ? 'selected' : '' ?>>Số tiền (₫)</option>
                        <option value="<?= PROMO_TYPE_PERCENT ?>"
                            <?= $val('loai_giam', PROMO_TYPE_PERCENT) === PROMO_TYPE_PERCENT ? 'selected' : '' ?>>Phần trăm (%)</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="gia_tri_giam">Giá trị giảm <span class="text-danger">*</span></label>
                    <input class="form-control" type="number" id="gia_tri_giam" name="gia_tri_giam"
                           min="1" step="1" value="<?= e($val('gia_tri_giam', '10')) ?>" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="ngay_bat_dau">Từ ngày <span class="text-danger">*</span></label>
                    <input class="form-control" type="date" id="ngay_bat_dau" name="ngay_bat_dau"
                           value="<?= e($val('ngay_bat_dau', $today)) ?>" required>
                </div>

                <div class="col-md-2">
                    <label class="form-label" for="ngay_ket_thuc">Đến ngày <span class="text-danger">*</span></label>
                    <input class="form-control" type="date" id="ngay_ket_thuc" name="ngay_ket_thuc"
                           value="<?= e($val('ngay_ket_thuc', date('Y-m-d', strtotime('+30 days')))) ?>" required>
                </div>
            </div>

            <div class="d-flex gap-2 mt-3">
                <button type="submit" class="btn btn-bitis">
                    <i class="bi bi-save me-1"></i><?= $editId !== '' ? 'Lưu thay đổi' : 'Thêm khuyến mãi' ?>
                </button>
                <?php if ($editId !== ''): ?>
                    <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/admin/promotions.php">Hủy</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- ================= BẢNG DANH SÁCH ================= -->
<div class="admin-table table-responsive">
    <table class="table align-middle mb-0">
        <thead>
            <tr>
                <th>Mã KM</th>
                <th>Mã code</th>
                <th>Phân loại</th>
                <th>Tên chương trình</th>
                <th>Loại giảm</th>
                <th class="text-end">Giá trị</th>
                <th>Khoảng áp dụng</th>
                <th>Lượt đã dùng</th>
                <th>Trạng thái</th>
                <th style="min-width: 90px;">Thao tác</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($promotions === []): ?>
                <tr>
                    <td colspan="10" class="text-center text-muted py-4">Chưa có khuyến mãi nào.</td>
                </tr>
            <?php endif; ?>
            <?php foreach ($promotions as $km): ?>
                <?php
                // Badge hết hạn tự theo ngày hiện tại > NgayKetThuc.
                $hetHan = ($today > (string)$km['NgayKetThuc']);
                $sapBD  = ($today < (string)$km['NgayBatDau']);
                // Phân loại mã: Flash Sale / Thanh lý / Thường.
                $nhomCode = 'normal';
                if (isFlashSalePromoCode((string)$km['MaCode'])) {
                    $nhomCode = 'flash_sale';
                } elseif (isClearancePromoCode((string)$km['MaCode'])) {
                    $nhomCode = 'clearance';
                }
                $luotDaDung = getPromoUsedCount($pdo, (string)$km['MaKM']);
                ?>
                <tr>
                    <td><span class="fw-semibold"><?= e($km['MaKM']) ?></span></td>
                    <td><code><?= e($km['MaCode']) ?></code></td>
                    <td>
                        <?php if ($nhomCode === 'flash_sale'): ?>
                            <span class="badge text-bg-danger">Flash Sale</span>
                        <?php elseif ($nhomCode === 'clearance'): ?>
                            <span class="badge text-bg-info">Thanh lý</span>
                        <?php else: ?>
                            <span class="badge text-bg-light border text-dark">Thường</span>
                        <?php endif; ?>
                    </td>
                    <td><?= e($km['TenChuongTrinh']) ?></td>
                    <td>
                        <span class="badge <?= $km['LoaiGiam'] === PROMO_TYPE_PERCENT ? 'text-bg-primary' : 'text-bg-info' ?>">
                            <?= $km['LoaiGiam'] === PROMO_TYPE_PERCENT ? 'Phần trăm' : 'Số tiền' ?>
                        </span>
                    </td>
                    <td class="text-end fw-semibold">
                        <?= $km['LoaiGiam'] === PROMO_TYPE_PERCENT
                            ? e($km['GiaTriGiam']) . '%'
                            : e(formatVND($km['GiaTriGiam'])) ?>
                    </td>
                    <td>
                        <?= e(date('d/m/Y', strtotime((string)$km['NgayBatDau']))) ?>
                        – <?= e(date('d/m/Y', strtotime((string)$km['NgayKetThuc']))) ?>
                    </td>
                    <td>
                        <?php if ($nhomCode === 'flash_sale'): ?>
                            <span class="fw-semibold <?= $luotDaDung >= FLASH_SALE_DEFAULT_QUOTA ? 'text-danger' : '' ?>">
                                <?= e($luotDaDung . ' / ' . FLASH_SALE_DEFAULT_QUOTA . ' suất') ?>
                            </span>
                        <?php else: ?>
                            <span><?= e($luotDaDung . ' lượt') ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($hetHan): ?>
                            <span class="badge-status badge-status--muted">Hết hạn</span>
                        <?php elseif ($sapBD): ?>
                            <span class="badge-status badge-status--warning">Chưa áp dụng</span>
                        <?php else: ?>
                            <span class="badge-status badge-status--success">Còn hiệu lực</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a class="btn btn-sm btn-outline-primary"
                           href="<?= e(BASE_URL) ?>/admin/promotions.php?edit=<?= rawurlencode($km['MaKM']) ?>">
                            <i class="bi bi-pencil"></i> Sửa
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="form-text mt-2">
    Trạng thái <strong>Hết hạn</strong> hiển thị tự động khi ngày hiện tại vượt quá ngày kết thúc;
    mã đã hết hạn sẽ không khách hàng nào áp dụng được khi thanh toán.
</div>

<?php require_once __DIR__ . '/../includes/footer_admin.php'; ?>

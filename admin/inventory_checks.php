<?php
/**
 * admin/inventory_checks.php (US21 – Sprint 4)
 * Phiếu kiểm kê kho: CV01 + CV04 lập phiếu, CHỈ CV01 chốt kiểm kê.
 *
 * Phân quyền: CV01 (Quản lý), CV04 (Nhân viên kho) – khớp sidebar "Kiểm kê".
 *
 * Xử lý POST form TRỰC TIẾP:
 *   action=create_check  → createStockCheck()  (PHIEUKIEMKE 'Đang kiểm'
 *                           + CHITIETPHIEUKIEMKE – TonHeThong tự nạp từ
 *                           SoLuongTon, CHƯA đổi kho, Transaction)
 *   action=confirm_check → confirmStockCheck()  (CHỈ CV01: 'Đã hoàn tất'
 *                           + SoLuongTon = TonThucTe, Transaction)
 *   Áp dụng Post/Redirect/Get.
 *
 * GET: ?ma_pkk=PKK002 → xem chi tiết phiếu.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/inventory_model.php';

// US21: Quản lý (CV01) và Nhân viên kho (CV04) lập/chốt phiếu kiểm kê.
requireRole([ROLE_ADMIN, ROLE_WAREHOUSE]);

$isCv01 = (($_SESSION['ma_cv'] ?? '') === ROLE_ADMIN);

/* ============================================================
 * XỬ LÝ POST
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $maNV   = (string)($_SESSION['ma_nv'] ?? '');

    if ($action === 'create_check') {
        $ghiChu = trim((string)($_POST['ghi_chu'] ?? ''));

        // Gom dòng kiểm kê: ma_bien_the[] / ton_thuc_te[] / ly_do[] theo chỉ số.
        // TonHeThong KHÔNG nhận từ client – model tự nạp từ SoLuongTon.
        $lines       = [];
        $maBienThes  = (array)($_POST['ma_bien_the'] ?? []);
        $tonThucTes  = (array)($_POST['ton_thuc_te'] ?? []);
        $lyDos       = (array)($_POST['ly_do'] ?? '');
        foreach ($maBienThes as $i => $maBienThe) {
            $lines[] = [
                'ma_bien_the' => trim((string)$maBienThe),
                'ton_thuc_te' => (string)($tonThucTes[$i] ?? ''),
                'ly_do'       => trim((string)($lyDos[$i] ?? '')),
            ];
        }

        $result = createStockCheck($pdo, $maNV, $ghiChu, $lines);

        if ($result['error'] !== '') {
            $_SESSION['flash_error'] = $result['error'];
        } else {
            $_SESSION['flash_success'] = 'Đã lập phiếu kiểm kê ' . $result['ma_pkk']
                . ' (trạng thái Đang kiểm – chưa đổi kho).';
        }
        header('Location: ' . BASE_URL . '/admin/inventory_checks.php');
        exit;
    }

    if ($action === 'confirm_check') {
        $maPKK = trim((string)($_POST['ma_pkk'] ?? ''));

        // Chỉ CV01 được chốt kiểm kê.
        if (!$isCv01) {
            $_SESSION['flash_error'] = 'Chỉ Quản lý cửa hàng (CV01) được chốt phiếu kiểm kê.';
        } else {
            $result = confirmStockCheck($pdo, $maPKK);
            if ($result['error'] !== '') {
                $_SESSION['flash_error'] = $result['error'];
            } else {
                $_SESSION['flash_success'] = 'Phiếu kiểm kê ' . $result['ma_pkk']
                    . ' đã chốt – tồn kho đã bằng tồn thực tế.';
            }
        }
        $backUrl = BASE_URL . '/admin/inventory_checks.php'
            . ($maPKK !== '' ? '?ma_pkk=' . rawurlencode($maPKK) : '');
        header('Location: ' . $backUrl);
        exit;
    }

    $_SESSION['flash_error'] = 'Thao tác không hợp lệ.';
    header('Location: ' . BASE_URL . '/admin/inventory_checks.php');
    exit;
}

/* ============================================================
 * ĐỌC DỮ LIỆU CHO GIAO DIỆN
 * ============================================================ */
$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$checks  = getStockChecks($pdo);
$variants = getVariantsForImport($pdo);   // Dùng chung: có MaBienThe + MaSKU + SoLuongTon.

$maPKK   = trim((string)($_GET['ma_pkk'] ?? ''));
$detail  = $maPKK !== '' ? getStockCheckDetail($pdo, $maPKK) : null;

$pageTitle = 'Phiếu kiểm kê kho';
require_once __DIR__ . '/../includes/header_admin.php';
?>

<h1 class="admin-page-title"><i class="bi bi-clipboard-check me-2"></i>Phiếu kiểm kê kho</h1>

<?php if ($flashSuccess !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle-fill me-1"></i><?= e($flashSuccess) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<?php if ($flashError !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-1"></i><?= e($flashError) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<!-- ================= 1. LẬP PHIẾU KIỂM KÊ MỚI ================= -->
<div class="card border mb-4">
    <div class="card-header bg-white">
        <span class="fw-semibold"><i class="bi bi-plus-square me-1"></i>Lập phiếu kiểm kê mới</span>
        <small class="text-muted">– Trạng thái "Đang kiểm", chưa đổi kho. Tồn hệ thống tự nạp. Chỉ quản lý chốt.</small>
    </div>
    <div class="card-body">
        <?php if ($variants === []): ?>
            <div class="alert alert-warning mb-0" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-1"></i>Chưa có biến thể sản phẩm nào để kiểm kê.
            </div>
        <?php else: ?>
            <form method="post" action="<?= e(BASE_URL) ?>/admin/inventory_checks.php">
                <input type="hidden" name="action" value="create_check">

                <div class="row g-3 mb-3">
                    <div class="col-md-8">
                        <label class="form-label" for="ghi_chu">Ghi chú / Phạm vi kiểm kê</label>
                        <input class="form-control" type="text" id="ghi_chu" name="ghi_chu" maxlength="255"
                               placeholder="VD: Kiểm kê định kỳ cuối tháng tại kho tổng">
                    </div>
                    <div class="col-md-4">
                        <div class="form-text mt-4">
                            Nếu <strong>Tồn thực tế ≠ Tồn hệ thống</strong> thì bắt buộc nhập
                            <strong>Lý do chênh lệch</strong>. Bỏ qua dòng = không kiểm kê biến thể đó.
                        </div>
                    </div>
                </div>

                <div class="admin-table table-responsive mb-3">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Mã SP</th>
                                <th>Sản phẩm</th>
                                <th class="text-center">Tồn hệ thống</th>
                                <th style="min-width: 140px;">Tồn thực tế</th>
                                <th style="min-width: 260px;">Lý do chênh lệch</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($variants as $i => $v): ?>
                                <tr>
                                    <td>
                                        <span class="fw-semibold"><?= e($v['MaSKU']) ?></span>
                                        <input type="hidden" name="ma_bien_the[<?= $i ?>]"
                                               value="<?= e($v['MaBienThe']) ?>">
                                    </td>
                                    <td>
                                        <?= e($v['TenSP']) ?><br>
                                        <small class="text-muted"><?= e($v['TenMau']) ?> / <?= e($v['TenKT']) ?></small>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge text-bg-secondary"><?= (int)$v['SoLuongTon'] ?></span>
                                    </td>
                                    <td>
                                        <input class="form-control form-control-sm" type="number"
                                               name="ton_thuc_te[<?= $i ?>]" min="0" step="1"
                                               value="<?= (int)$v['SoLuongTon'] ?>">
                                    </td>
                                    <td>
                                        <input class="form-control form-control-sm" type="text"
                                               name="ly_do[<?= $i ?>]" maxlength="255"
                                               placeholder="Để trống nếu khớp tồn hệ thống">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <button type="submit" class="btn btn-bitis">
                    <i class="bi bi-save me-1"></i>Lập phiếu (Đang kiểm)
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<!-- ================= 2. CHI TIẾT PHIẾU (nếu có ?ma_pkk=) ================= -->
<?php if ($maPKK !== '' && $detail === null): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-1"></i>Không tìm thấy phiếu kiểm kê "<?= e($maPKK) ?>".
    </div>
<?php endif; ?>

<?php if ($detail !== null): ?>
    <?php $rcp = $detail['receipt']; ?>
    <div class="card border mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold"><i class="bi bi-receipt me-1"></i>Chi tiết phiếu kiểm kê <?= e($rcp['MaPKK']) ?></span>
            <span class="badge-status <?= $rcp['TrangThai'] === CHECK_STATUS_DONE ? 'badge-status--success' : 'badge-status--warning' ?>">
                <?= e($rcp['TrangThai']) ?>
            </span>
        </div>
        <div class="card-body">
            <div class="row mb-3">
                <div class="col-sm-4">
                    <p class="mb-1"><strong>Nhân viên kiểm kê:</strong> <?= e($rcp['HoTen']) ?>
                        (<?= e($rcp['MaNV']) ?>)</p>
                    <p class="mb-1"><strong>Ngày kiểm kê:</strong>
                        <?= e(date('d/m/Y H:i', strtotime((string)$rcp['NgayKiemKe']))) ?></p>
                </div>
                <div class="col-sm-8">
                    <p class="mb-1"><strong>Ghi chú:</strong>
                        <?= $rcp['GhiChu'] !== null ? e($rcp['GhiChu']) : '—' ?></p>
                </div>
            </div>

            <div class="admin-table table-responsive mb-3">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Mã SP</th>
                            <th>Sản phẩm</th>
                            <th class="text-center">Tồn hệ thống</th>
                            <th class="text-center">Tồn thực tế</th>
                            <th class="text-center">Chênh lệch</th>
                            <th>Lý do chênh lệch</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($detail['items'] as $item): ?>
                            <?php $chenhLech = (int)$item['TonThucTe'] - (int)$item['TonHeThong']; ?>
                            <tr>
                                <td><span class="fw-semibold"><?= e($item['MaSKU']) ?></span></td>
                                <td>
                                    <?= e($item['TenSP']) ?><br>
                                    <small class="text-muted"><?= e($item['TenMau']) ?> / <?= e($item['TenKT']) ?></small>
                                </td>
                                <td class="text-center"><?= (int)$item['TonHeThong'] ?></td>
                                <td class="text-center"><?= (int)$item['TonThucTe'] ?></td>
                                <td class="text-center">
                                    <?php if ($chenhLech === 0): ?>
                                        <span class="badge text-bg-success">Khớp</span>
                                    <?php else: ?>
                                        <span class="badge <?= $chenhLech < 0 ? 'text-bg-danger' : 'text-bg-primary' ?>">
                                            <?= $chenhLech > 0 ? '+' : '' ?><?= $chenhLech ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= $item['LyDoChenhLech'] !== null ? e($item['LyDoChenhLech']) : '—' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="d-flex gap-2 flex-wrap">
                <?php if ($rcp['TrangThai'] === CHECK_STATUS_IN_PROGRESS && $isCv01): ?>
                    <form method="post" action="<?= e(BASE_URL) ?>/admin/inventory_checks.php"
                          onsubmit="return confirm('Chốt phiếu kiểm kê <?= e($rcp['MaPKK']) ?>? Tồn kho sẽ được CẬP NHẬT bằng tồn thực tế.');">
                        <input type="hidden" name="action" value="confirm_check">
                        <input type="hidden" name="ma_pkk" value="<?= e($rcp['MaPKK']) ?>">
                        <button type="submit" class="btn btn-bitis">
                            <i class="bi bi-check-circle me-1"></i>Chốt kiểm kê
                        </button>
                    </form>
                <?php elseif ($rcp['TrangThai'] === CHECK_STATUS_IN_PROGRESS): ?>
                    <span class="badge-status badge-status--warning align-self-center">
                        Đang chờ quản lý chốt phiếu kiểm kê
                    </span>
                <?php endif; ?>
                <a class="btn btn-outline-secondary"
                   href="<?= e(BASE_URL) ?>/admin/inventory_checks.php">Đóng</a>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ================= 3. DANH SÁCH PHIẾU KIỂM KÊ ================= -->
<div class="card border mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-semibold"><i class="bi bi-list-ul me-1"></i>Danh sách phiếu kiểm kê</span>
        <span class="badge text-bg-secondary"><?= count($checks) ?> phiếu</span>
    </div>
    <div class="admin-table table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Mã phiếu</th>
                    <th>Ngày kiểm kê</th>
                    <th>Nhân viên</th>
                    <th class="text-center">Số dòng</th>
                    <th class="text-center">Tổng chênh lệch</th>
                    <th>Trạng thái</th>
                    <th style="min-width: 170px;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($checks === []): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Chưa có phiếu kiểm kê nào.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($checks as $pkk): ?>
                    <?php $isPending = $pkk['TrangThai'] === CHECK_STATUS_IN_PROGRESS; ?>
                    <tr>
                        <td><span class="fw-semibold"><?= e($pkk['MaPKK']) ?></span></td>
                        <td><?= e(date('d/m/Y H:i', strtotime((string)$pkk['NgayKiemKe']))) ?></td>
                        <td><?= e($pkk['HoTen']) ?> <small class="text-muted">(<?= e($pkk['MaNV']) ?>)</small></td>
                        <td class="text-center"><?= (int)$pkk['SoDong'] ?></td>
                        <td class="text-center"><?= (int)$pkk['TongChenhLech'] ?></td>
                        <td>
                            <span class="badge-status <?= $isPending ? 'badge-status--warning' : 'badge-status--success' ?>">
                                <?= e($pkk['TrangThai']) ?>
                            </span>
                        </td>
                        <td>
                            <div class="d-flex flex-wrap gap-2">
                                <a class="btn btn-sm btn-outline-primary"
                                   href="<?= e(BASE_URL) ?>/admin/inventory_checks.php?ma_pkk=<?= rawurlencode($pkk['MaPKK']) ?>">
                                    <i class="bi bi-eye"></i> Xem
                                </a>
                                <?php if ($isPending && $isCv01): ?>
                                    <form method="post" action="<?= e(BASE_URL) ?>/admin/inventory_checks.php"
                                          onsubmit="return confirm('Chốt phiếu kiểm kê <?= e($pkk['MaPKK']) ?>? Tồn kho sẽ được CẬP NHẬT bằng tồn thực tế.');">
                                        <input type="hidden" name="action" value="confirm_check">
                                        <input type="hidden" name="ma_pkk" value="<?= e($pkk['MaPKK']) ?>">
                                        <button type="submit" class="btn btn-sm btn-bitis">
                                            <i class="bi bi-check-circle"></i> Chốt kiểm kê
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
</div>

<?php require_once __DIR__ . '/../includes/footer_admin.php'; ?>

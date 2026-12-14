<?php
/**
 * admin/imports.php (US20 – Sprint 4)
 * Phiếu nhập kho: CV01 + CV04 lập phiếu, CHỈ CV01 xác nhận nhập kho.
 *
 * Phân quyền: CV01 (Quản lý), CV04 (Nhân viên kho) – khớp sidebar "Nhập kho".
 *
 * Xử lý POST form TRỰC TIẾP:
 *   action=create_import  → createImportReceipt()  (PHIEUNHAP 'Chờ xác nhận'
 *                            + CHITIETPHIEUNHAP – CHƯA cộng kho, Transaction)
 *   action=confirm_import → confirmImportReceipt() (CHỈ CV01: 'Đã nhập kho'
 *                            + CỘNG SoLuongNhap vào SoLuongTon, Transaction)
 *   Áp dụng Post/Redirect/Get.
 *
 * GET: ?ma_pn=PN005 → xem chi tiết phiếu.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/inventory_model.php';

// US20: Quản lý (CV01) và Nhân viên kho (CV04) lập/duyệt phiếu nhập.
requireRole([ROLE_ADMIN, ROLE_WAREHOUSE]);

$isCv01 = (($_SESSION['ma_cv'] ?? '') === ROLE_ADMIN);

/* ============================================================
 * XỬÝ LÝ POST
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $maNV   = (string)($_SESSION['ma_nv'] ?? '');

    if ($action === 'create_import') {
        $maNCC  = trim((string)($_POST['ma_ncc'] ?? ''));
        $ghiChu = trim((string)($_POST['ghi_chu'] ?? ''));

        // Gom dòng hàng: ma_bien_the[] / so_luong[] / don_gia[] theo chỉ số.
        $lines      = [];
        $maBienThes = (array)($_POST['ma_bien_the'] ?? []);
        $soLuongs   = (array)($_POST['so_luong'] ?? []);
        $donGias    = (array)($_POST['don_gia'] ?? []);
        foreach ($maBienThes as $i => $maBienThe) {
            $lines[] = [
                'ma_bien_the' => trim((string)$maBienThe),
                'so_luong'    => (string)($soLuongs[$i] ?? ''),
                'don_gia'     => (string)($donGias[$i] ?? ''),
            ];
        }

        $result = createImportReceipt($pdo, $maNCC, $maNV, $ghiChu, $lines);

        if ($result['error'] !== '') {
            $_SESSION['flash_error'] = $result['error'];
        } else {
            $_SESSION['flash_success'] = 'Đã lập phiếu nhập ' . $result['ma_pn']
                . ' (trạng thái Chờ xác nhận – chưa cộng kho).';
        }
        header('Location: ' . BASE_URL . '/admin/imports.php');
        exit;
    }

    if ($action === 'confirm_import') {
        $maPN = trim((string)($_POST['ma_pn'] ?? ''));

        // Chỉ CV01 được xác nhận nhập kho.
        if (!$isCv01) {
            $_SESSION['flash_error'] = 'Chỉ Quản lý cửa hàng (CV01) được xác nhận nhập kho.';
        } else {
            $result = confirmImportReceipt($pdo, $maPN);
            if ($result['error'] !== '') {
                $_SESSION['flash_error'] = $result['error'];
            } else {
                $_SESSION['flash_success'] = 'Phiếu nhập ' . $result['ma_pn']
                    . ' đã xác nhận – tồn kho đã được cộng.';
            }
        }
        $backUrl = BASE_URL . '/admin/imports.php'
            . ($maPN !== '' ? '?ma_pn=' . rawurlencode($maPN) : '');
        header('Location: ' . $backUrl);
        exit;
    }

    $_SESSION['flash_error'] = 'Thao tác không hợp lệ.';
    header('Location: ' . BASE_URL . '/admin/imports.php');
    exit;
}

/* ============================================================
 * ĐỌC DỮ LIỆU CHO GIAO DIỆN
 * ============================================================ */
$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$receipts   = getImportReceipts($pdo);
$suppliers  = getSuppliers($pdo, true);   // Chỉ NCC 'Đang hợp tác' (US19).
$variants   = getVariantsForImport($pdo);

$maPN       = trim((string)($_GET['ma_pn'] ?? ''));
$detail     = $maPN !== '' ? getImportReceiptDetail($pdo, $maPN) : null;

$pageTitle = 'Phiếu nhập kho';
require_once __DIR__ . '/../includes/header_admin.php';
?>

<h1 class="admin-page-title"><i class="bi bi-box-arrow-in-down me-2"></i>Phiếu nhập kho</h1>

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

<!-- ================= 1. LẬP PHIẾU NHẬP MỚI ================= -->
<div class="card border mb-4">
    <div class="card-header bg-white">
        <span class="fw-semibold"><i class="bi bi-plus-square me-1"></i>Lập phiếu nhập kho mới</span>
        <small class="text-muted">– Trạng thái "Chờ xác nhận", chưa cộng kho. Chỉ quản lý xác nhận.</small>
    </div>
    <div class="card-body">
        <?php if ($suppliers === []): ?>
            <div class="alert alert-warning mb-0" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                Chưa có nhà cung cấp nào đang "Đang hợp tác". Hãy thêm tại
                <a href="<?= e(BASE_URL) ?>/admin/suppliers.php">Quản lý nhà cung cấp</a>.
            </div>
        <?php else: ?>
            <form method="post" action="<?= e(BASE_URL) ?>/admin/imports.php">
                <input type="hidden" name="action" value="create_import">

                <div class="row g-3 mb-3">
                    <div class="col-md-5">
                        <label class="form-label" for="ma_ncc">Nhà cung cấp <span class="text-danger">*</span></label>
                        <select class="form-select" id="ma_ncc" name="ma_ncc" required>
                            <option value="">— Chọn nhà cung cấp —</option>
                            <?php foreach ($suppliers as $ncc): ?>
                                <option value="<?= e($ncc['MaNCC']) ?>">
                                    <?= e($ncc['MaNCC']) ?> – <?= e($ncc['TenNCC']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label" for="ghi_chu">Ghi chú</label>
                        <input class="form-control" type="text" id="ghi_chu" name="ghi_chu" maxlength="255"
                               placeholder="VD: Nhập lô dép EVA nam nữ đợt 2">
                    </div>
                </div>

                <div class="admin-table table-responsive mb-3">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="min-width: 280px;">Sản phẩm / Biến thể</th>
                                <th style="min-width: 130px;">Số lượng nhập</th>
                                <th style="min-width: 160px;">Đơn giá nhập (₫)</th>
                                <th style="min-width: 90px;"></th>
                            </tr>
                        </thead>
                        <tbody id="import-items">
                            <tr class="import-row">
                                <td>
                                    <select class="form-select form-select-sm" name="ma_bien_the[]" required>
                                        <option value="">— Chọn mã sản phẩm —</option>
                                        <?php foreach ($variants as $v): ?>
                                            <option value="<?= e($v['MaBienThe']) ?>">
                                                <?= e($v['MaSKU']) ?> – <?= e($v['TenSP']) ?>
                                                (<?= e($v['TenMau']) ?> / <?= e($v['TenKT']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <input class="form-control form-control-sm" type="number"
                                           name="so_luong[]" min="1" step="1" value="1" required>
                                </td>
                                <td>
                                    <input class="form-control form-control-sm" type="number"
                                           name="don_gia[]" min="0" step="1000" value="0" required>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-danger btn-remove-row"
                                            title="Xóa dòng"><i class="bi bi-x-lg"></i></button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="d-flex gap-2 flex-wrap">
                    <button type="button" class="btn btn-outline-primary btn-sm" id="btn-add-row">
                        <i class="bi bi-plus-lg me-1"></i>Thêm dòng
                    </button>
                    <button type="submit" class="btn btn-bitis">
                        <i class="bi bi-save me-1"></i>Lập phiếu (Chờ xác nhận)
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<!-- ================= 2. CHI TIẾT PHIẾU (nếu có ?ma_pn=) ================= -->
<?php if ($maPN !== '' && $detail === null): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-1"></i>Không tìm thấy phiếu nhập "<?= e($maPN) ?>".
    </div>
<?php endif; ?>

<?php if ($detail !== null): ?>
    <?php $rcp = $detail['receipt']; ?>
    <div class="card border mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold"><i class="bi bi-receipt me-1"></i>Chi tiết phiếu nhập <?= e($rcp['MaPN']) ?></span>
            <span class="badge-status <?= $rcp['TrangThai'] === IMPORT_STATUS_DONE ? 'badge-status--success' : 'badge-status--warning' ?>">
                <?= e($rcp['TrangThai']) ?>
            </span>
        </div>
        <div class="card-body">
            <div class="row mb-3">
                <div class="col-sm-4">
                    <p class="mb-1"><strong>Nhà cung cấp:</strong> <?= e($rcp['TenNCC']) ?>
                        (<?= e($rcp['SDTNCC']) ?>)</p>
                    <p class="mb-1"><strong>Nhân viên lập:</strong> <?= e($rcp['HoTen']) ?>
                        (<?= e($rcp['MaNV']) ?>)</p>
                </div>
                <div class="col-sm-4">
                    <p class="mb-1"><strong>Ngày nhập:</strong>
                        <?= e(date('d/m/Y H:i', strtotime((string)$rcp['NgayNhap']))) ?></p>
                    <p class="mb-1"><strong>Ghi chú:</strong>
                        <?= $rcp['GhiChu'] !== null ? e($rcp['GhiChu']) : '—' ?></p>
                </div>
                <div class="col-sm-4">
                    <p class="mb-1"><strong>Tổng tiền nhập:</strong>
                        <?= e(formatVND($rcp['TongTienNhap'])) ?></p>
                    <p class="mb-1"><strong>Số dòng:</strong> <?= count($detail['items']) ?></p>
                </div>
            </div>

            <div class="admin-table table-responsive mb-3">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Mã SP</th>
                            <th>Sản phẩm</th>
                            <th class="text-center">SL nhập</th>
                            <th class="text-end">Đơn giá nhập</th>
                            <th class="text-end">Thành tiền</th>
                            <th class="text-center">Tồn hiện tại</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($detail['items'] as $item): ?>
                            <tr>
                                <td><span class="fw-semibold"><?= e($item['MaSKU']) ?></span></td>
                                <td>
                                    <?= e($item['TenSP']) ?><br>
                                    <small class="text-muted"><?= e($item['TenMau']) ?> / <?= e($item['TenKT']) ?></small>
                                </td>
                                <td class="text-center"><?= (int)$item['SoLuongNhap'] ?></td>
                                <td class="text-end"><?= e(formatVND($item['DonGiaNhap'])) ?></td>
                                <td class="text-end">
                                    <?= e(formatVND((int)$item['SoLuongNhap'] * (float)$item['DonGiaNhap'])) ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge text-bg-secondary"><?= (int)$item['SoLuongTon'] ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="d-flex gap-2 flex-wrap">
                <?php if ($rcp['TrangThai'] === IMPORT_STATUS_PENDING && $isCv01): ?>
                    <form method="post" action="<?= e(BASE_URL) ?>/admin/imports.php"
                          onsubmit="return confirm('Xác nhận nhập kho phiếu <?= e($rcp['MaPN']) ?>? Tồn kho sẽ được CỘNG thêm.');">
                        <input type="hidden" name="action" value="confirm_import">
                        <input type="hidden" name="ma_pn" value="<?= e($rcp['MaPN']) ?>">
                        <button type="submit" class="btn btn-bitis">
                            <i class="bi bi-check-circle me-1"></i>Xác nhận nhập kho
                        </button>
                    </form>
                <?php elseif ($rcp['TrangThai'] === IMPORT_STATUS_PENDING): ?>
                    <span class="badge-status badge-status--warning align-self-center">
                        Đang chờ quản lý xác nhận nhập kho
                    </span>
                <?php endif; ?>
                <a class="btn btn-outline-secondary"
                   href="<?= e(BASE_URL) ?>/admin/imports.php">Đóng</a>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ================= 3. DANH SÁCH PHIẾU NHẬP ================= -->
<div class="card border mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-semibold"><i class="bi bi-list-ul me-1"></i>Danh sách phiếu nhập</span>
        <span class="badge text-bg-secondary"><?= count($receipts) ?> phiếu</span>
    </div>
    <div class="admin-table table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Mã phiếu</th>
                    <th>Ngày nhập</th>
                    <th>Nhà cung cấp</th>
                    <th>Nhân viên</th>
                    <th class="text-center">SL / Dòng</th>
                    <th class="text-end">Tổng tiền</th>
                    <th>Trạng thái</th>
                    <th style="min-width: 190px;">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($receipts === []): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">Chưa có phiếu nhập nào.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($receipts as $pn): ?>
                    <?php $isPending = $pn['TrangThai'] === IMPORT_STATUS_PENDING; ?>
                    <tr>
                        <td><span class="fw-semibold"><?= e($pn['MaPN']) ?></span></td>
                        <td><?= e(date('d/m/Y H:i', strtotime((string)$pn['NgayNhap']))) ?></td>
                        <td><?= e($pn['TenNCC']) ?></td>
                        <td><?= e($pn['HoTen']) ?> <small class="text-muted">(<?= e($pn['MaNV']) ?>)</small></td>
                        <td class="text-center">
                            <?= (int)$pn['TongSoLuong'] ?> / <?= (int)$pn['SoDong'] ?>
                        </td>
                        <td class="text-end"><?= e(formatVND($pn['TongTienNhap'])) ?></td>
                        <td>
                            <span class="badge-status <?= $isPending ? 'badge-status--warning' : 'badge-status--success' ?>">
                                <?= e($pn['TrangThai']) ?>
                            </span>
                        </td>
                        <td>
                            <div class="d-flex flex-wrap gap-2">
                                <a class="btn btn-sm btn-outline-primary"
                                   href="<?= e(BASE_URL) ?>/admin/imports.php?ma_pn=<?= rawurlencode($pn['MaPN']) ?>">
                                    <i class="bi bi-eye"></i> Xem
                                </a>
                                <?php if ($isPending && $isCv01): ?>
                                    <form method="post" action="<?= e(BASE_URL) ?>/admin/imports.php"
                                          onsubmit="return confirm('Xác nhận nhập kho phiếu <?= e($pn['MaPN']) ?>? Tồn kho sẽ được CỘNG thêm.');">
                                        <input type="hidden" name="action" value="confirm_import">
                                        <input type="hidden" name="ma_pn" value="<?= e($pn['MaPN']) ?>">
                                        <button type="submit" class="btn btn-sm btn-bitis">
                                            <i class="bi bi-check-circle"></i> Xác nhận nhập kho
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

<script>
// Thêm / xóa dòng nhập (JS thuần – không thư viện ngoài).
(function () {
    var tbody = document.getElementById('import-items');
    if (!tbody) return;

    document.getElementById('btn-add-row').addEventListener('click', function () {
        var first = tbody.querySelector('.import-row');
        if (!first) return;
        var clone = first.cloneNode(true);
        // Reset giá trị dòng mới.
        clone.querySelectorAll('select').forEach(function (el) { el.value = ''; });
        clone.querySelectorAll('input').forEach(function (el, idx) { el.value = idx === 0 ? '1' : '0'; });
        tbody.appendChild(clone);
    });

    tbody.addEventListener('click', function (ev) {
        var btn = ev.target.closest('.btn-remove-row');
        if (!btn) return;
        if (tbody.querySelectorAll('.import-row').length <= 1) return; // Luôn giữ 1 dòng.
        btn.closest('tr').remove();
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer_admin.php'; ?>

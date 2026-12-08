<?php
/**
 * admin/returns.php (US18 – Sprint 4)
 * Đổi trả tại quầy <= 07 ngày.
 *
 * Phân quyền: CV01 (Quản lý), CV02 (Thu ngân) – khớp sidebar "Đổi trả".
 *
 * Xử lý POST form TRỰC TIẾP (không tạo api/ riêng):
 *   action=create_return → createReturnReceipt() trong models/return_model.php
 *   (Transaction: PHIEUDOITRA + CHITIETDOITRA + cộng kho nếu DuocNhapLaiKho = 1).
 *   Áp dụng Post/Redirect/Get: thành công → flash xanh, thất bại → flash đỏ.
 *
 * GET: tra cứu hóa đơn qua ô ?ma_hd= → kiểm tra 3 điều kiện (Hoàn thành,
 * <= 7 ngày, không khuyến mãi/giảm giá) rồi hiển thị form lập phiếu kèm
 * SoLuongConCoTheTra từng dòng. Bảng lịch sử PHIEUDOITRA luôn hiển thị bên dưới.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/return_model.php';

// US18: Quản lý (CV01) hoặc Thu ngân (CV02) lập phiếu đổi trả.
requireRole([ROLE_ADMIN, ROLE_CASHIER]);

/* ============================================================
 * XỬ LÝ POST – LẬP PHIẾU ĐỔI TRẢ (form trực tiếp)
 * ============================================================ */
if (($_POST['action'] ?? '') === 'create_return') {
    $maHD       = trim((string)($_POST['ma_hd'] ?? ''));
    $lyDoChung  = trim((string)($_POST['ly_do_chung'] ?? ''));
    $maNV       = (string)($_SESSION['ma_nv'] ?? '');

    // Gom mảng dòng trả theo chỉ số: ma_cthd[] / so_luong_tra[] / tinh_trang[] / nhap_lai_kho[].
    $lines = [];
    $maCTHDs   = (array)($_POST['ma_cthd'] ?? []);
    $soLuongs  = (array)($_POST['so_luong_tra'] ?? []);
    $tinhTrangs = (array)($_POST['tinh_trang'] ?? '');
    $nhapLais  = (array)($_POST['nhap_lai_kho'] ?? []);

    foreach ($maCTHDs as $i => $maCTHD) {
        $lines[] = [
            'ma_cthd'           => trim((string)$maCTHD),
            'so_luong_tra'      => (string)($soLuongs[$i] ?? ''),
            'tinh_trang_sp'     => trim((string)($tinhTrangs[$i] ?? '')),
            'duoc_nhap_lai_kho' => isset($nhapLais[$i]),
        ];
    }

    $result = createReturnReceipt($pdo, $maHD, $maNV, $lyDoChung, $lines);

    if ($result['error'] !== '') {
        $_SESSION['flash_error'] = $result['error'];
    } else {
        $_SESSION['flash_success'] = 'Đã lập phiếu đổi trả ' . $result['ma_pdt']
            . ' cho hóa đơn ' . $maHD . ' – hoàn tiền '
            . formatVND($result['so_tien_hoan']) . '.';
    }

    // Quay lại trang tra cứu đúng hóa đơn (Post/Redirect/Get).
    $backUrl = BASE_URL . '/admin/returns.php'
        . ($maHD !== '' ? '?ma_hd=' . rawurlencode($maHD) : '');
    header('Location: ' . $backUrl);
    exit;
}

/* ============================================================
 * ĐỌC DỮ LIỆU CHO GIAO DIỆN
 * ============================================================ */
$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$maHD         = trim((string)($_GET['ma_hd'] ?? ''));
$orderInfo    = null;   // ['order' =>, 'items' =>] nếu tìm thấy
$eligibility  = '';     // Lỗi điều kiện đổi trả ('' = đủ điều kiện)

if ($maHD !== '') {
    $orderInfo = getReturnOrderInfo($pdo, $maHD);
    if ($orderInfo === null) {
        $eligibility = 'Không tìm thấy hóa đơn có mã "' . $maHD . '".';
    } else {
        $eligibility = validateReturnEligibility($orderInfo['order'], $orderInfo['items']);
    }
}

$returnHistory = getReturnHistory($pdo);

$pageTitle = 'Đổi trả tại quầy (<= 07 ngày)';
require_once __DIR__ . '/../includes/header_admin.php';
?>

<h1 class="admin-page-title"><i class="bi bi-arrow-repeat me-2"></i>Đổi trả tại quầy (<= 07 ngày)</h1>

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

<!-- ================= 1. TRA CỨU HÓA ĐƠN ================= -->
<div class="card border mb-4">
    <div class="card-header bg-white">
        <span class="fw-semibold"><i class="bi bi-search me-1"></i>Tra cứu hóa đơn cần đổi trả</span>
    </div>
    <div class="card-body">
        <form method="get" action="<?= e(BASE_URL) ?>/admin/returns.php" class="row g-3 align-items-end">
            <div class="col-md-5">
                <label class="form-label" for="ma_hd">Mã hóa đơn <span class="text-danger">*</span></label>
                <input class="form-control" type="text" id="ma_hd" name="ma_hd" maxlength="20"
                       value="<?= e($maHD) ?>" placeholder="VD: HD003, DH001" required>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-bitis"><i class="bi bi-search me-1"></i>Tra cứu</button>
                <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/admin/returns.php">Đặt lại</a>
            </div>
            <div class="col-md-4">
                <div class="form-text">
                    Hóa đơn đủ điều kiện: <strong>Hoàn thành</strong>, lập trong vòng
                    <strong><?= RETURN_DAYS_LIMIT ?> ngày</strong>, không khuyến mãi/không giảm giá.
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ================= 2. KẾT QUẢ TRA CỨU + FORM LẬP PHIẾU ================= -->
<?php if ($maHD !== '' && $orderInfo === null): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-1"></i><?= e($eligibility) ?>
    </div>
<?php endif; ?>

<?php if ($orderInfo !== null): ?>
    <?php $order = $orderInfo['order']; ?>
    <?php $items = $orderInfo['items']; ?>

    <!-- Thông tin hóa đơn -->
    <div class="card border mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold"><i class="bi bi-receipt me-1"></i>Hóa đơn <?= e($order['MaHD']) ?></span>
            <span class="badge-status <?= $order['TrangThai'] === 'Hoàn thành' ? 'badge-status--success' : 'badge-status--muted' ?>">
                <?= e($order['TrangThai']) ?>
            </span>
        </div>
        <div class="card-body">
            <div class="row mb-3">
                <div class="col-sm-4">
                    <p class="mb-1"><strong>Khách hàng:</strong>
                        <?= $order['TenKH'] !== null ? e($order['TenKH']) : 'Khách vãng lai' ?>
                        <?= $order['SoDienThoai'] !== null ? ' – ' . e($order['SoDienThoai']) : '' ?>
                    </p>
                    <p class="mb-1"><strong>Ngày lập:</strong>
                        <?= e(date('d/m/Y H:i', strtotime((string)$order['NgayLap']))) ?></p>
                </div>
                <div class="col-sm-4">
                    <p class="mb-1"><strong>Loại hóa đơn:</strong> <?= e($order['LoaiHoaDon']) ?></p>
                    <p class="mb-1"><strong>Khuyến mãi:</strong>
                        <?= $order['MaKM'] !== null ? e($order['MaKM']) : 'Không áp dụng' ?></p>
                </div>
                <div class="col-sm-4">
                    <p class="mb-1"><strong>Tổng tiền:</strong> <?= e(formatVND($order['TongTien'])) ?></p>
                    <p class="mb-1"><strong>Số dòng sản phẩm:</strong> <?= count($items) ?></p>
                </div>
            </div>

            <?php if ($eligibility !== ''): ?>
                <!-- Không đủ điều kiện đổi trả -->
                <div class="alert alert-warning mb-0" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i><?= e($eligibility) ?>
                </div>
            <?php else: ?>
                <!-- Đủ điều kiện → form lập phiếu đổi trả -->
                <form method="post" action="<?= e(BASE_URL) ?>/admin/returns.php"
                      onsubmit="return confirm('Xác nhận lập phiếu đổi trả cho hóa đơn <?= e($order['MaHD']) ?>?');">
                    <input type="hidden" name="action" value="create_return">
                    <input type="hidden" name="ma_hd" value="<?= e($order['MaHD']) ?>">

                    <div class="admin-table table-responsive mb-3">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Mã SP</th>
                                    <th>Sản phẩm</th>
                                    <th class="text-center">Đã bán</th>
                                    <th class="text-center">Đã trả</th>
                                    <th class="text-center">Còn trả được</th>
                                    <th class="text-end">Đơn giá</th>
                                    <th style="min-width: 110px;">SL trả</th>
                                    <th style="min-width: 190px;">Tình trạng SP</th>
                                    <th class="text-center" style="min-width: 130px;">Nhập lại kho</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $i => $item): ?>
                                    <?php
                                    $conTra       = (int)$item['SoLuongConCoTheTra'];
                                    $daTra        = (int)$item['SoLuong'] - $conTra;
                                    $khongTraDuoc = $conTra <= 0;
                                    ?>
                                    <tr>
                                        <td><span class="fw-semibold"><?= e($item['MaSKU']) ?></span></td>
                                        <td>
                                            <?= e($item['TenSP']) ?><br>
                                            <small class="text-muted"><?= e($item['TenMau']) ?> / <?= e($item['TenKT']) ?></small>
                                        </td>
                                        <td class="text-center"><?= (int)$item['SoLuong'] ?></td>
                                        <td class="text-center"><?= $daTra ?></td>
                                        <td class="text-center">
                                            <span class="badge <?= $khongTraDuoc ? 'text-bg-secondary' : 'text-bg-success' ?>">
                                                <?= $conTra ?>
                                            </span>
                                        </td>
                                        <td class="text-end"><?= e(formatVND($item['DonGia'])) ?></td>
                                        <td>
                                            <input type="hidden" name="ma_cthd[<?= $i ?>]"
                                                   value="<?= e($item['MaCTHD']) ?>">
                                            <input class="form-control form-control-sm" type="number"
                                                   name="so_luong_tra[<?= $i ?>]" min="0" max="<?= $conTra ?>"
                                                   value="0" <?= $khongTraDuoc ? 'disabled' : '' ?>>
                                        </td>
                                        <td>
                                            <input class="form-control form-control-sm" type="text"
                                                   name="tinh_trang[<?= $i ?>]" maxlength="100"
                                                   placeholder="VD: Nguyên tem, còn hộp"
                                                   <?= $khongTraDuoc ? 'disabled' : '' ?>>
                                        </td>
                                        <td class="text-center">
                                            <div class="form-check d-inline-block">
                                                <input class="form-check-input" type="checkbox"
                                                       name="nhap_lai_kho[<?= $i ?>]" value="1"
                                                       id="nhap-<?= $i ?>" checked
                                                       <?= $khongTraDuoc ? 'disabled' : '' ?>>
                                                <label class="form-check-label" for="nhap-<?= $i ?>">
                                                    <?= $khongTraDuoc ? '—' : 'Cộng kho' ?>
                                                </label>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="row g-3 align-items-end">
                        <div class="col-md-8">
                            <label class="form-label" for="ly_do_chung">Lý do chung <span class="text-danger">*</span></label>
                            <input class="form-control" type="text" id="ly_do_chung" name="ly_do_chung"
                                   maxlength="255" required
                                   placeholder="VD: Lỗi keo nhẹ ở quai, khách trả hàng hoàn tiền">
                        </div>
                        <div class="col-md-4 d-flex gap-2">
                            <button type="submit" class="btn btn-bitis">
                                <i class="bi bi-arrow-repeat me-1"></i>Lập phiếu đổi trả
                            </button>
                            <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/admin/returns.php">Hủy</a>
                        </div>
                    </div>

                    <div class="form-text mt-2">
                        Bỏ trống số lượng = không trả dòng đó. Bỏ chọn "Cộng kho" nếu hàng
                        lỗi hỏng không thể bán lại (DuocNhapLaiKho = 0).
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<!-- ================= 3. LỊCH SỬ PHIẾU ĐỔI TRẢ ================= -->
<div class="card border mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-semibold"><i class="bi bi-clock-history me-1"></i>Lịch sử phiếu đổi trả</span>
        <span class="badge text-bg-secondary"><?= count($returnHistory) ?> phiếu</span>
    </div>
    <div class="admin-table table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Mã phiếu</th>
                    <th>Mã hóa đơn</th>
                    <th>Ngày tiếp nhận</th>
                    <th>Nhân viên</th>
                    <th class="text-center">SL trả</th>
                    <th class="text-end">Số tiền hoàn</th>
                    <th>Lý do</th>
                    <th>Trạng thái</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($returnHistory === []): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">Chưa có phiếu đổi trả nào.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($returnHistory as $pdt): ?>
                    <tr>
                        <td><span class="fw-semibold"><?= e($pdt['MaPDT']) ?></span></td>
                        <td>
                            <a href="<?= e(BASE_URL) ?>/admin/returns.php?ma_hd=<?= rawurlencode($pdt['MaHD']) ?>">
                                <?= e($pdt['MaHD']) ?>
                            </a>
                        </td>
                        <td><?= e(date('d/m/Y H:i', strtotime((string)$pdt['NgayTiepNhan']))) ?></td>
                        <td><?= e($pdt['HoTen']) ?> <small class="text-muted">(<?= e($pdt['MaNV']) ?>)</small></td>
                        <td class="text-center">
                            <?= (int)$pdt['SoLuongTraTong'] ?> SP / <?= (int)$pdt['SoDongSP'] ?> dòng
                        </td>
                        <td class="text-end"><?= e(formatVND($pdt['SoTienHoan'])) ?></td>
                        <td>
                            <?= $pdt['LyDoChung'] !== null ? e($pdt['LyDoChung']) : '—' ?>
                        </td>
                        <td>
                            <span class="badge-status badge-status--success"><?= e($pdt['TrangThai']) ?></span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer_admin.php'; ?>

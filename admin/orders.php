<?php
/**
 * admin/orders.php (US16 + US17 – Sprint 3)
 * Quản lý & cập nhật trạng thái đơn hàng Online.
 *
 * Phân quyền: CV01 (Quản lý), CV02 (Thu ngân), CV03 (Nhân viên giao nhận)
 * – khớp sidebar menu "Đơn Online".
 *
 * Xử lý POST form TRỰC TIẾP (không tạo api/order_status.php – theo yêu cầu):
 *   action=update_status + ma_hd + new_status → updateOnlineOrderStatus()
 *   trong models/order_model.php (Transaction + trừ/cộng kho theo AGENTS §11).
 *   Áp dụng Post/Redirect/Get: thành công → flash xanh, thất bại → flash đỏ,
 *   luôn quay lại URL đang lọc.
 *
 * Bộ lọc (GET): loai (LoaiHoaDon), trang_thai (TrangThai), kw (MaHD / SĐT khách).
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/order_model.php';

// US16 + US17: Quản lý (CV01), Thu ngân (CV02), Nhân viên giao nhận (CV03).
requireRole([ROLE_ADMIN, ROLE_CASHIER, ROLE_SALES]);

/* ============================================================
 * Xử lý POST – CẬP NHẬT TRẠNG THÁI ĐƠN (form trực tiếp)
 * ============================================================ */
if (($_POST['action'] ?? '') === 'update_status') {
    $maHD      = trim((string)($_POST['ma_hd'] ?? ''));
    $newStatus = trim((string)($_POST['new_status'] ?? ''));
    $maNV      = (string)($_SESSION['ma_nv'] ?? '');

    $result = updateOnlineOrderStatus($pdo, $maHD, $newStatus, $maNV);

    if ($result['error'] !== '') {
        $_SESSION['flash_error'] = $result['error'];
    } else {
        $_SESSION['flash_success'] = 'Đơn hàng ' . $result['ma_hd']
            . ' đã chuyển sang trạng thái "' . $result['trang_thai'] . '".';
    }

    // Quay lại đúng bộ lọc đang xem (giữ cả tham số rỗng để không rơi về mặc định).
    $backUrl = BASE_URL . '/admin/orders.php?' . http_build_query([
        'loai'       => (string)($_GET['loai'] ?? ''),
        'trang_thai' => (string)($_GET['trang_thai'] ?? ''),
        'kw'         => (string)($_GET['kw'] ?? ''),
    ]);

    header('Location: ' . $backUrl);
    exit;
}

/* ============================================================
 * Đọc bộ lọc (GET) & nạp danh sách
 * ============================================================ */
$allowedLoai   = ['', ORDER_TYPE_ONLINE, ORDER_TYPE_POS];
$allowedStatus = [
    '',
    ORDER_STATUS_PENDING,
    ORDER_STATUS_CONFIRMED,
    ORDER_STATUS_SHIPPING,
    ORDER_STATUS_COMPLETED,
    ORDER_STATUS_CANCELLED,
];

$loai   = (string)($_GET['loai'] ?? ORDER_TYPE_ONLINE);   // Mặc định: Đơn Online.
$kw     = trim((string)($_GET['kw'] ?? ''));
$status = (string)($_GET['trang_thai'] ?? '');

// Giá trị lạ → rơi về mặc định.
if (!in_array($loai, $allowedLoai, true)) {
    $loai = ORDER_TYPE_ONLINE;
}
if (!in_array($status, $allowedStatus, true)) {
    $status = '';
}

$orders = getAdminOrders($pdo, [
    'loai_hoa_don' => $loai,
    'trang_thai'   => $status,
    'kw'           => $kw,
]);

/* Chi tiết sản phẩm trong từng đơn (1 truy vấn cho toàn bộ danh sách). */
$detailsByOrder = [];
if ($orders !== []) {
    $placeholders = [];
    $params       = [];
    foreach (array_values($orders) as $i => $row) {
        $placeholders[]       = ':d' . $i;
        $params[':d' . $i]    = $row['MaHD'];
    }
    $sql = 'SELECT ct.MaHD,
                   ct.MaBienThe,
                   ct.SoLuong,
                   ct.DonGia,
                   ct.ChietKhau,
                   (ct.SoLuong * ct.DonGia) AS ThanhTien,
                   bt.MaSKU,
                   sp.TenSP,
                   ms.TenMau,
                   kt.TenKT
            FROM CHITIETHOADON ct
            JOIN BIENTHE_SANPHAM bt ON bt.MaBienThe = ct.MaBienThe
            JOIN SANPHAM sp ON sp.MaSP = bt.MaSP
            JOIN MAUSAC ms ON ms.MaMau = bt.MaMau
            JOIN KICHTHUOC kt ON kt.MaKT = bt.MaKT
            WHERE ct.MaHD IN (' . implode(', ', $placeholders) . ')
            ORDER BY ct.MaHD, ct.MaCTHD';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    foreach ($stmt->fetchAll() as $line) {
        $detailsByOrder[$line['MaHD']][] = $line;
    }
}

$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

/**
 * Badge hiển thị theo trạng thái đơn hàng (dùng class có sẵn trong admin.css).
 */
if (!function_exists('orderStatusBadge')) {
    function orderStatusBadge(string $trangThai): string
    {
        $class = match ($trangThai) {
            ORDER_STATUS_PENDING   => 'badge-status--warning',
            ORDER_STATUS_CONFIRMED => 'badge-status--primary',
            ORDER_STATUS_SHIPPING  => 'badge-status--primary',
            ORDER_STATUS_COMPLETED => 'badge-status--success',
            ORDER_STATUS_CANCELLED => 'badge-status--danger',
            default                => 'badge-status--muted',
        };

        return '<span class="badge-status ' . $class . '">' . e($trangThai) . '</span>';
    }
}

/**
 * Badge trạng thái thanh toán THANHTOAN.
 */
if (!function_exists('paymentStatusBadge')) {
    function paymentStatusBadge(?string $trangThaiThanhToan): string
    {
        if ($trangThaiThanhToan === null || $trangThaiThanhToan === '') {
            return '<span class="badge-status badge-status--muted">Không có</span>';
        }
        $class = ($trangThaiThanhToan === PAYMENT_STATUS_PAID)
            ? 'badge-status--success'
            : 'badge-status--warning';

        return '<span class="badge-status ' . $class . '">' . e($trangThaiThanhToan) . '</span>';
    }
}

/**
 * URL giữ nguyên bộ lọc hiện tại (dùng cho form action & nút "Đặt lại").
 */
// Giữ nguyên cả tham số rỗng (loai=) để giá trị "Tất cả" không bị rơi về mặc định.
$currentUrl = BASE_URL . '/admin/orders.php?' . http_build_query([
    'loai'       => $loai,
    'trang_thai' => $status,
    'kw'         => $kw,
]);

$pageTitle = 'Đơn Online';
require_once __DIR__ . '/../includes/header_admin.php';
?>

<h1 class="admin-page-title"><i class="bi bi-cart-check me-2"></i>Đơn Online</h1>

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

<!-- Bộ lọc -->
<form class="row g-2 align-items-end mb-4" method="GET" action="<?= e(BASE_URL) ?>/admin/orders.php">
    <div class="col-md-3">
        <label class="form-label" for="f-loai">Loại hóa đơn</label>
        <select class="form-select" id="f-loai" name="loai">
            <option value="" <?= $loai === '' ? 'selected' : '' ?>>Tất cả</option>
            <option value="<?= e(ORDER_TYPE_ONLINE) ?>" <?= $loai === ORDER_TYPE_ONLINE ? 'selected' : '' ?>>Trực tuyến</option>
            <option value="<?= e(ORDER_TYPE_POS) ?>" <?= $loai === ORDER_TYPE_POS ? 'selected' : '' ?>>Tại quầy</option>
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label" for="f-trang-thai">Trạng thái</label>
        <select class="form-select" id="f-trang-thai" name="trang_thai">
            <option value="" <?= $status === '' ? 'selected' : '' ?>>Tất cả</option>
            <option value="<?= e(ORDER_STATUS_PENDING) ?>" <?= $status === ORDER_STATUS_PENDING ? 'selected' : '' ?>>Chờ xác nhận</option>
            <option value="<?= e(ORDER_STATUS_CONFIRMED) ?>" <?= $status === ORDER_STATUS_CONFIRMED ? 'selected' : '' ?>>Đã xác nhận</option>
            <option value="<?= e(ORDER_STATUS_SHIPPING) ?>" <?= $status === ORDER_STATUS_SHIPPING ? 'selected' : '' ?>>Đang giao</option>
            <option value="<?= e(ORDER_STATUS_COMPLETED) ?>" <?= $status === ORDER_STATUS_COMPLETED ? 'selected' : '' ?>>Hoàn thành</option>
            <option value="<?= e(ORDER_STATUS_CANCELLED) ?>" <?= $status === ORDER_STATUS_CANCELLED ? 'selected' : '' ?>>Đã hủy</option>
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label" for="f-kw">Tìm kiếm</label>
        <input class="form-control admin-search" type="text" id="f-kw" name="kw"
               value="<?= e($kw) ?>" placeholder="Mã đơn (VD: DH002) hoặc SĐT khách...">
    </div>
    <div class="col-md-2 d-flex gap-2">
        <button type="submit" class="btn btn-bitis flex-fill">
            <i class="bi bi-funnel me-1"></i>Lọc
        </button>
        <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/admin/orders.php" title="Đặt lại bộ lọc">
            <i class="bi bi-arrow-counterclockwise"></i>
        </a>
    </div>
</form>

<!-- Nút lọc nhanh theo trạng thái -->
<div class="d-flex flex-wrap gap-2 mb-3">
    <a class="btn btn-sm <?= $status === '' ? 'btn-bitis' : 'btn-outline-secondary' ?>"
       href="<?= e(BASE_URL) ?>/admin/orders.php?<?= e(http_build_query(['loai' => $loai, 'trang_thai' => '', 'kw' => $kw])) ?>">Tất cả</a>
    <?php foreach ([ORDER_STATUS_PENDING, ORDER_STATUS_CONFIRMED, ORDER_STATUS_SHIPPING, ORDER_STATUS_COMPLETED, ORDER_STATUS_CANCELLED] as $st): ?>
        <a class="btn btn-sm <?= $status === $st ? 'btn-bitis' : 'btn-outline-secondary' ?>"
           href="<?= e(BASE_URL) ?>/admin/orders.php?<?= e(http_build_query(['loai' => $loai, 'trang_thai' => $st, 'kw' => $kw])) ?>"><?= e($st) ?></a>
    <?php endforeach; ?>
</div>

<!-- Bảng đơn hàng -->
<div class="admin-table table-responsive">
    <table class="table align-middle mb-0">
        <thead>
            <tr>
                <th>Mã đơn</th>
                <th>Ngày lập</th>
                <th>Khách hàng</th>
                <th class="text-end">Tổng tiền</th>
                <th>Thanh toán</th>
                <th>Trạng thái</th>
                <th>Nhân viên</th>
                <th class="text-center">Thao tác</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($orders === []): ?>
                <tr>
                    <td colspan="8" class="text-center text-muted py-4">
                        Không tìm thấy đơn hàng nào khớp bộ lọc.
                    </td>
                </tr>
            <?php endif; ?>
            <?php foreach ($orders as $row): ?>
                <?php
                $maHD       = $row['MaHD'];
                $lines      = $detailsByOrder[$maHD] ?? [];
                $modalId    = 'detail-' . preg_replace('/[^A-Za-z0-9_-]/', '', $maHD);
                $trangThai  = $row['TrangThai'];
                $tongSP     = (int)$row['SoLuongSanPham'];
                ?>
                <tr>
                    <td>
                        <strong><?= e($maHD) ?></strong>
                        <?php if ($row['LoaiHoaDon'] === ORDER_TYPE_POS): ?>
                            <br><small class="text-muted">Tại quầy</small>
                        <?php endif; ?>
                        <?php if (($row['MaCode'] ?? '') !== ''): ?>
                            <br><small class="text-muted">KM: <?= e($row['MaCode']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td class="text-nowrap"><?= e($row['NgayLap'] !== null ? date('d/m/Y H:i', strtotime($row['NgayLap'])) : '') ?></td>
                    <td>
                        <?php if ($row['TenKhach'] !== null): ?>
                            <?= e($row['TenKhach']) ?>
                            <br><small class="text-muted"><?= e($row['SoDienThoaiKhach']) ?></small>
                        <?php else: ?>
                            <span class="text-muted">Khách vãng lai</span>
                        <?php endif; ?>
                        <?php if (($row['DiaChiGiaoHang'] ?? '') !== ''): ?>
                            <br><small class="text-muted"><i class="bi bi-geo-alt"></i> <?= e($row['DiaChiGiaoHang']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap"><?= e(formatVND($row['TongTien'])) ?></td>
                    <td class="text-nowrap">
                        <?= e($row['PhuongThucTT'] ?? '—') ?><br>
                        <?= paymentStatusBadge($row['TrangThaiThanhToan'] ?? null) ?>
                    </td>
                    <td><?= orderStatusBadge($trangThai) ?></td>
                    <td class="text-nowrap">
                        <?php if ($row['TenNhanVien'] !== null): ?>
                            <?= e($row['TenNhanVien']) ?>
                            <br><small class="text-muted"><?= e($row['MaNV']) ?></small>
                        <?php else: ?>
                            <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center text-nowrap">
                        <!-- Nút xem chi tiết (modal Bootstrap) -->
                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                data-bs-toggle="modal" data-bs-target="#<?= e($modalId) ?>"
                                title="Xem chi tiết">
                            <i class="bi bi-eye"></i> <?= $tongSP ?> SP
                        </button>

                        <?php if ($trangThai === ORDER_STATUS_PENDING): ?>
                            <!-- US16: Xác nhận đơn → trừ kho -->
                            <form method="POST" action="<?= e($currentUrl) ?>" class="d-inline">
                                <input type="hidden" name="action" value="update_status">
                                <input type="hidden" name="ma_hd" value="<?= e($maHD) ?>">
                                <input type="hidden" name="new_status" value="<?= e(ORDER_STATUS_CONFIRMED) ?>">
                                <button type="submit" class="btn btn-sm btn-bitis"
                                        title="US16: duyệt đơn và tự động trừ tồn kho">
                                    <i class="bi bi-check2-circle"></i> Xác nhận đơn
                                </button>
                            </form>
                            <!-- US17: Hủy lúc Chờ xác nhận → KHÔNG đổi kho -->
                            <form method="POST" action="<?= e($currentUrl) ?>" class="d-inline"
                                  onsubmit="return confirm('Hủy đơn <?= e($maHD) ?>? Đơn đang ở Chờ xác nhận nên KHÔNG ảnh hưởng tồn kho.');">
                                <input type="hidden" name="action" value="update_status">
                                <input type="hidden" name="ma_hd" value="<?= e($maHD) ?>">
                                <input type="hidden" name="new_status" value="<?= e(ORDER_STATUS_CANCELLED) ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Hủy đơn">
                                    <i class="bi bi-x-circle"></i> Hủy
                                </button>
                            </form>

                        <?php elseif ($trangThai === ORDER_STATUS_CONFIRMED): ?>
                            <!-- US17: Đã xác nhận → Đang giao -->
                            <form method="POST" action="<?= e($currentUrl) ?>" class="d-inline">
                                <input type="hidden" name="action" value="update_status">
                                <input type="hidden" name="ma_hd" value="<?= e($maHD) ?>">
                                <input type="hidden" name="new_status" value="<?= e(ORDER_STATUS_SHIPPING) ?>">
                                <button type="submit" class="btn btn-sm btn-bitis">
                                    <i class="bi bi-truck"></i> Chuyển Đang giao
                                </button>
                            </form>
                            <!-- US17: Hủy lúc Đã xác nhận → CỘNG HOÀN kho -->
                            <form method="POST" action="<?= e($currentUrl) ?>" class="d-inline"
                                  onsubmit="return confirm('Hủy đơn <?= e($maHD) ?>? Đơn đã trừ kho nên tồn kho sẽ được CỘNG HOÀN.');">
                                <input type="hidden" name="action" value="update_status">
                                <input type="hidden" name="ma_hd" value="<?= e($maHD) ?>">
                                <input type="hidden" name="new_status" value="<?= e(ORDER_STATUS_CANCELLED) ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                    <i class="bi bi-x-circle"></i> Hủy
                                </button>
                            </form>

                        <?php elseif ($trangThai === ORDER_STATUS_SHIPPING): ?>
                            <!-- US17: Đang giao → Hoàn thành (chốt thanh toán) -->
                            <form method="POST" action="<?= e($currentUrl) ?>" class="d-inline">
                                <input type="hidden" name="action" value="update_status">
                                <input type="hidden" name="ma_hd" value="<?= e($maHD) ?>">
                                <input type="hidden" name="new_status" value="<?= e(ORDER_STATUS_COMPLETED) ?>">
                                <button type="submit" class="btn btn-sm btn-bitis"
                                        title="Hoàn thành đơn và chốt THANHTOAN = Đã thanh toán">
                                    <i class="bi bi-trophy"></i> Hoàn thành
                                </button>
                            </form>
                            <!-- US17: Hủy lúc Đang giao → CỘNG HOÀN kho -->
                            <form method="POST" action="<?= e($currentUrl) ?>" class="d-inline"
                                  onsubmit="return confirm('Hủy đơn <?= e($maHD) ?>? Đơn đã trừ kho nên tồn kho sẽ được CỘNG HOÀN.');">
                                <input type="hidden" name="action" value="update_status">
                                <input type="hidden" name="ma_hd" value="<?= e($maHD) ?>">
                                <input type="hidden" name="new_status" value="<?= e(ORDER_STATUS_CANCELLED) ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                    <i class="bi bi-x-circle"></i> Hủy
                                </button>
                            </form>

                        <?php else: ?>
                            <!-- Trạng thái kết thúc: không còn thao tác -->
                            <span class="text-muted small">—</span>
                        <?php endif; ?>
                    </td>
                </tr>

                <!-- ===== Modal chi tiết sản phẩm trong đơn ===== -->
                <div class="modal fade" id="<?= e($modalId) ?>" tabindex="-1" aria-labelledby="<?= e($modalId) ?>-label" aria-hidden="true">
                    <div class="modal-dialog modal-lg modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="<?= e($modalId) ?>-label">
                                    <i class="bi bi-receipt me-1"></i>Đơn hàng <?= e($maHD) ?>
                                </h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                            </div>
                            <div class="modal-body">
                                <div class="row mb-3">
                                    <div class="col-sm-6">
                                        <p class="mb-1"><strong>Khách:</strong>
                                            <?= e($row['TenKhach'] ?? 'Khách vãng lai') ?>
                                            <?= ($row['SoDienThoaiKhach'] ?? '') !== '' ? ' – ' . e($row['SoDienThoaiKhach']) : '' ?>
                                        </p>
                                        <p class="mb-1"><strong>Ngày lập:</strong>
                                            <?= e($row['NgayLap'] !== null ? date('d/m/Y H:i', strtotime($row['NgayLap'])) : '') ?>
                                        </p>
                                        <p class="mb-1"><strong>Loại:</strong> <?= e($row['LoaiHoaDon']) ?></p>
                                    </div>
                                    <div class="col-sm-6">
                                        <p class="mb-1"><strong>Trạng thái:</strong> <?= orderStatusBadge($trangThai) ?></p>
                                        <p class="mb-1"><strong>Thanh toán:</strong>
                                            <?= e($row['PhuongThucTT'] ?? '—') ?> – <?= paymentStatusBadge($row['TrangThaiThanhToan'] ?? null) ?>
                                        </p>
                                        <p class="mb-1"><strong>Nhân viên:</strong>
                                            <?= e($row['TenNhanVien'] ?? '—') ?>
                                        </p>
                                    </div>
                                </div>
                                <?php if (($row['DiaChiGiaoHang'] ?? '') !== ''): ?>
                                    <p class="mb-3"><strong>Địa chỉ giao:</strong> <?= e($row['DiaChiGiaoHang']) ?></p>
                                <?php endif; ?>

                                <div class="table-responsive">
                                    <table class="table table-sm align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th>Mã SKU</th>
                                                <th>Sản phẩm</th>
                                                <th class="text-end">Đơn giá</th>
                                                <th class="text-center">SL</th>
                                                <th class="text-end">CK</th>
                                                <th class="text-end">Thành tiền</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if ($lines === []): ?>
                                                <tr><td colspan="6" class="text-center text-muted">Không có chi tiết.</td></tr>
                                            <?php endif; ?>
                                            <?php foreach ($lines as $line): ?>
                                                <tr>
                                                    <td><code><?= e($line['MaSKU']) ?></code></td>
                                                    <td>
                                                        <?= e($line['TenSP']) ?>
                                                        <br><small class="text-muted"><?= e($line['TenMau']) ?> / <?= e($line['TenKT']) ?></small>
                                                    </td>
                                                    <td class="text-end"><?= e(formatVND($line['DonGia'])) ?></td>
                                                    <td class="text-center"><?= (int)$line['SoLuong'] ?></td>
                                                    <td class="text-end"><?= e(formatVND($line['ChietKhau'])) ?></td>
                                                    <td class="text-end"><?= e(formatVND($line['ThanhTien'])) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <div class="modal-footer justify-content-between">
                                <span class="fw-bold">Tổng tiền: <?= e(formatVND($row['TongTien'])) ?></span>
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Đóng</button>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php require __DIR__ . '/../includes/footer_admin.php'; ?>

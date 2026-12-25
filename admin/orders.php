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
 *   action=confirm_payment + ma_hd → confirmOnlinePayment() (Chặng 4:
 *   THANHTOAN → 'Đã thanh toán' + NgayThanhToan = NOW() cho đơn chưa hủy).
 *   Áp dụng Post/Redirect/Get: thành công → flash xanh, thất bại → flash đỏ,
 *   luôn quay lại URL đang lọc.
 *
 * Bộ lọc (GET): loai (LoaiHoaDon), trang_thai (TrangThai), kw (MaHD / SĐT khách).
 *
 * Chặng 3: thanh tab trạng thái (6 tab) kèm badge đếm theo đúng bộ lọc
 * loai + kw (countAdminOrdersByStatus); mở mặc định chưa chọn tab mà có
 * đơn "Chờ xác nhận" → tự kích hoạt tab đó.
 * Chặng 5: bảng Bootstrap 6 cột trong card (Mã đơn & Ngày lập / Khách hàng /
 * Tổng tiền / Thanh toán / Trạng thái / Thao tác); tab "Tất cả" đẩy đơn
 * 'Chờ xác nhận' lên đầu; chi tiết sản phẩm chỉ xem qua Bootstrap Modal
 * (render NGOÀI <table> – không chèn <tr> chi tiết, không collapse trong bảng);
 * thao tác 1 dòng: Xem (N SP) → chuyển trạng thái → Xác nhận thu tiền → Hủy.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/order_model.php';

// US16 + US17: Quản lý (CV01), Thu ngân (CV02), Nhân viên giao nhận (CV03).
requireRole([ROLE_ADMIN, ROLE_CASHIER, ROLE_SALES]);

/* ============================================================
 * Xử lý POST – CẬP NHẬT TRẠNG THÁI / XÁC NHẬN TIỀN (form trực tiếp)
 * ============================================================ */
$postAction = (string)($_POST['action'] ?? '');

if ($postAction === 'update_status' || $postAction === 'confirm_payment') {
    $maHD = trim((string)($_POST['ma_hd'] ?? ''));

    if ($postAction === 'update_status') {
        $newStatus = trim((string)($_POST['new_status'] ?? ''));
        $maNV      = (string)($_SESSION['ma_nv'] ?? '');

        $result = updateOnlineOrderStatus($pdo, $maHD, $newStatus, $maNV);

        if ($result['error'] !== '') {
            $_SESSION['flash_error'] = $result['error'];
        } else {
            $_SESSION['flash_success'] = 'Đơn hàng ' . $result['ma_hd']
                . ' đã chuyển sang trạng thái "' . $result['trang_thai'] . '".';
        }
    } else {
        // Chặng 4: xác nhận đã thu tiền (đối soát chuyển khoản) –
        // THANHTOAN → 'Đã thanh toán', NgayThanhToan = NOW().
        $result = confirmOnlinePayment($pdo, $maHD);

        if ($result['error'] !== '') {
            $_SESSION['flash_error'] = $result['error'];
        } else {
            $_SESSION['flash_success'] = 'Đơn hàng ' . $result['ma_hd']
                . ' đã xác nhận thu tiền (THANHTOAN: ' . $result['trang_thai'] . ').';
        }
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

// Đếm số đơn theo từng trạng thái (badge trên thanh tab) –
// cùng bộ lọc loại hóa đơn + từ khóa với danh sách đang hiển thị.
$statusCounts = countAdminOrdersByStatus($pdo, [
    'loai_hoa_don' => $loai,
    'kw'           => $kw,
]);

// Mở mặc định (chưa chọn tab nào) mà đang có đơn chờ duyệt
// → tự kích hoạt tab "Chờ xác nhận" để nhân viên thấy hết, tránh bỏ sót.
if (!array_key_exists('trang_thai', $_GET) && (int)($statusCounts[ORDER_STATUS_PENDING] ?? 0) > 0) {
    $status = ORDER_STATUS_PENDING;
}

$orders = getAdminOrders($pdo, [
    'loai_hoa_don' => $loai,
    'trang_thai'   => $status,
    'kw'           => $kw,
]);

// Tab "Tất cả": đẩy đơn 'Chờ xác nhận' lên đầu (giữ nguyên thứ tự mới nhất
// bên trong từng nhóm) để nhân viên duyệt không bỏ sót.
if ($status === '' && $orders !== []) {
    $pendingFirst = [];
    $rest         = [];
    foreach ($orders as $oRow) {
        if ($oRow['TrangThai'] === ORDER_STATUS_PENDING) {
            $pendingFirst[] = $oRow;
        } else {
            $rest[] = $oRow;
        }
    }
    $orders = array_merge($pendingFirst, $rest);
}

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
                   bt.SoLuongTon,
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

/*
 * Chặng A 3: đơn "Chờ xác nhận" CHƯA trừ kho – so sánh tổng SoLuong đặt
 * của từng biến thể (CHITIETHOADON) với BIENTHE_SANPHAM.SoLuongTon hiện tại.
 * Thiếu bất kỳ dòng nào → gắn badge đỏ "Thiếu tồn" trên dòng đơn.
 */
$shortageByOrder = [];
foreach ($detailsByOrder as $orderId => $lines) {
    $needByVariant = [];
    foreach ($lines as $line) {
        $maBienThe = (string)$line['MaBienThe'];
        $needByVariant[$maBienThe] = ($needByVariant[$maBienThe] ?? 0) + (int)$line['SoLuong'];
    }

    $shortLines = [];
    foreach ($lines as $line) {
        $maBienThe = (string)$line['MaBienThe'];
        if (isset($shortLines[$maBienThe])) {
            continue;
        }
        $need  = (int)($needByVariant[$maBienThe] ?? 0);
        $stock = (int)$line['SoLuongTon'];
        if ($need > $stock) {
            $shortLines[$maBienThe] = [
                'ma_sku' => (string)$line['MaSKU'],
                'need'   => $need,
                'stock'  => $stock,
            ];
        }
    }

    if ($shortLines !== []) {
        $shortageByOrder[$orderId] = array_values($shortLines);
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
    <div class="col-md-5">
        <label class="form-label" for="f-kw">Tìm kiếm</label>
        <input class="form-control admin-search" type="text" id="f-kw" name="kw"
               value="<?= e($kw) ?>" placeholder="Mã đơn (VD: DH002) hoặc SĐT khách...">
    </div>
    <div class="col-md-4 d-flex gap-2">
        <button type="submit" class="btn btn-bitis flex-fill">
            <i class="bi bi-funnel me-1"></i>Lọc
        </button>
        <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/admin/orders.php" title="Đặt lại bộ lọc">
            <i class="bi bi-arrow-counterclockwise"></i>
        </a>
    </div>
</form>

<!-- Thanh tab trạng thái (kèm badge đếm – thay cho dropdown trùng lặp) -->
<ul class="nav nav-tabs mb-3" role="tablist">
    <?php
    $tabDefs = [
        ''                        => 'Tất cả',
        ORDER_STATUS_PENDING      => 'Chờ xác nhận',
        ORDER_STATUS_CONFIRMED    => 'Đã xác nhận',
        ORDER_STATUS_SHIPPING     => 'Đang giao',
        ORDER_STATUS_COMPLETED    => 'Hoàn thành',
        ORDER_STATUS_CANCELLED    => 'Đã hủy',
    ];
    $tabTotal = array_sum($statusCounts);
    foreach ($tabDefs as $tabVal => $tabLabel):
        $countTab   = $tabVal === '' ? $tabTotal : (int)($statusCounts[$tabVal] ?? 0);
        $isActive   = ($status === $tabVal);
        $badgeClass = $countTab === 0
            ? 'text-bg-light text-muted'
            : ($tabVal === ORDER_STATUS_PENDING ? 'text-bg-warning' : 'text-bg-secondary');
        $tabUrl     = BASE_URL . '/admin/orders.php?' . http_build_query([
            'loai'       => $loai,
            'trang_thai' => $tabVal,
            'kw'         => $kw,
        ]);
        ?>
        <li class="nav-item" role="presentation">
            <a class="nav-link <?= $isActive ? 'active' : '' ?>"
               href="<?= e($tabUrl) ?>" role="tab">
                <?= e($tabLabel) ?>
                <span class="badge <?= e($badgeClass) ?> ms-1"><?= $countTab ?></span>
            </a>
        </li>
    <?php endforeach; ?>
</ul>

<!-- Bảng đơn hàng (card trắng, đúng 6 cột) -->
<div class="card border mb-4">
    <div class="admin-table table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Mã đơn &amp; Ngày lập</th>
                    <th>Khách hàng</th>
                    <th class="text-end">Tổng tiền</th>
                    <th>Thanh toán</th>
                    <th>Trạng thái</th>
                    <th class="text-center">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($orders === []): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">
                            Không tìm thấy đơn hàng nào khớp bộ lọc.
                        </td>
                    </tr>
                <?php endif; ?>
                <?php $modalsHtml = '';   // Tích lũy modal chi tiết để render NGOÀI <table> ?>
                <?php foreach ($orders as $row): ?>
                    <?php
                    $maHD       = $row['MaHD'];
                    $lines      = $detailsByOrder[$maHD] ?? [];
                    $modalId    = 'detail-' . preg_replace('/[^A-Za-z0-9_-]/', '', $maHD);
                    $trangThai  = $row['TrangThai'];
                    $tongSP     = (int)$row['SoLuongSanPham'];

                    // Chỉ đơn đang "Chờ xác nhận" mới kiểm tra thiếu tồn.
                    $shortLines   = ($trangThai === ORDER_STATUS_PENDING)
                        ? ($shortageByOrder[$maHD] ?? [])
                        : [];
                    $hasShortage  = ($shortLines !== []);
                    $shortageNote = '';
                    if ($hasShortage) {
                        $parts = [];
                        foreach ($shortLines as $sl) {
                            $parts[] = $sl['ma_sku'] . ' (đặt ' . $sl['need']
                                . ', tồn ' . $sl['stock'] . ')';
                        }
                        $shortageNote = 'Thiếu tồn: ' . implode('; ', $parts);
                    }
                    ?>
                    <tr>
                        <td class="text-nowrap">
                            <strong><?= e($maHD) ?></strong>
                            <?php if ($row['LoaiHoaDon'] === ORDER_TYPE_POS): ?>
                                <br><small class="text-muted">Tại quầy</small>
                            <?php endif; ?>
                            <?php if (($row['MaCode'] ?? '') !== ''): ?>
                                <br><small class="text-muted">KM: <?= e($row['MaCode']) ?></small>
                            <?php endif; ?>
                            <br><small class="text-muted">
                                <?= e($row['NgayLap'] !== null ? date('d/m/Y H:i', strtotime($row['NgayLap'])) : '') ?>
                            </small>
                        </td>
                        <td>
                            <?php if ($row['TenKhach'] !== null): ?>
                                <?= e($row['TenKhach']) ?>
                                <br><small class="text-muted"><?= e($row['SoDienThoaiKhach']) ?></small>
                            <?php else: ?>
                                <span class="text-muted">Khách vãng lai</span>
                            <?php endif; ?>
                            <?php
                            $rcv    = parseReceiverAddress((string)($row['DiaChiGiaoHang'] ?? ''));
                            $diaChi = $rcv['ten'] !== '' ? $rcv['dia_chi'] : trim((string)($row['DiaChiGiaoHang'] ?? ''));
                            if ($diaChi !== ''): ?>
                                <br><small class="text-muted text-truncate d-block" style="max-width: 230px;"
                                           title="<?= e($diaChi) ?>">
                                    <i class="bi bi-geo-alt"></i> <?= e($diaChi) ?>
                                </small>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap fw-bold"><?= e(formatVND($row['TongTien'])) ?></td>
                        <td class="text-nowrap">
                            <?= e($row['PhuongThucTT'] ?? '—') ?><br>
                            <?= paymentStatusBadge($row['TrangThaiThanhToan'] ?? null) ?>
                        </td>
                        <td>
                            <?= orderStatusBadge($trangThai) ?>
                            <?php if ($hasShortage): ?>
                                <span class="badge text-bg-danger ms-1" title="<?= e($shortageNote) ?>">
                                    <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>Thiếu tồn
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center text-nowrap">
                            <!-- Thao tác gọn đồng đều (btn-sm) trên 1 dòng -->
                            <div class="d-flex gap-1 flex-nowrap justify-content-center align-items-center">
                                <!-- 1. Xem chi tiết sản phẩm – Bootstrap Modal (không chèn bảng vào <tr>) -->
                                <button type="button" class="btn btn-sm btn-outline-secondary"
                                        data-bs-toggle="modal" data-bs-target="#<?= e($modalId) ?>"
                                        title="Xem chi tiết sản phẩm trong đơn">
                                    <i class="bi bi-eye"></i> Xem (<?= $tongSP ?> SP)
                                </button>

                                <?php if (($row['TrangThaiThanhToan'] ?? '') === PAYMENT_STATUS_UNPAID
                                    && $trangThai !== ORDER_STATUS_CANCELLED): ?>
                                    <!-- 2. Xác nhận thu tiền (đối soát chuyển khoản) -->
                                    <form method="POST" action="<?= e($currentUrl) ?>" class="d-inline">
                                        <input type="hidden" name="action" value="confirm_payment">
                                        <input type="hidden" name="ma_hd" value="<?= e($maHD) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-success"
                                                title="Xác nhận thu tiền – đối soát tiền đã về tài khoản → THANHTOAN = Đã thanh toán">
                                            <i class="bi bi-cash-coin"></i> Xác nhận thu tiền
                                        </button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($trangThai === ORDER_STATUS_PENDING): ?>
                                    <!-- 3. US16: Chuyển trạng thái tiếp theo – Xác nhận đơn → trừ kho -->
                                    <form method="POST" action="<?= e($currentUrl) ?>" class="d-inline">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="ma_hd" value="<?= e($maHD) ?>">
                                        <input type="hidden" name="new_status" value="<?= e(ORDER_STATUS_CONFIRMED) ?>">
                                        <button type="submit" class="btn btn-sm btn-bitis"
                                                title="Duyệt đơn và tự động trừ tồn kho">
                                            <i class="bi bi-check2-circle"></i> Xác nhận đơn
                                        </button>
                                    </form>
                                    <!-- 4. US17: Hủy lúc Chờ xác nhận → KHÔNG đổi kho -->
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
                                    <!-- 3. US17: Đã xác nhận → Đang giao -->
                                    <form method="POST" action="<?= e($currentUrl) ?>" class="d-inline">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="ma_hd" value="<?= e($maHD) ?>">
                                        <input type="hidden" name="new_status" value="<?= e(ORDER_STATUS_SHIPPING) ?>">
                                        <button type="submit" class="btn btn-sm btn-bitis" title="Chuyển sang Đang giao">
                                            <i class="bi bi-truck"></i> Giao hàng
                                        </button>
                                    </form>
                                    <!-- 4. US17: Hủy lúc Đã xác nhận → CỘNG HOÀN kho -->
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
                                    <!-- 3. US17: Đang giao → Hoàn thành (chốt thanh toán) -->
                                    <form method="POST" action="<?= e($currentUrl) ?>" class="d-inline">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="ma_hd" value="<?= e($maHD) ?>">
                                        <input type="hidden" name="new_status" value="<?= e(ORDER_STATUS_COMPLETED) ?>">
                                        <button type="submit" class="btn btn-sm btn-bitis"
                                                title="Hoàn thành đơn và chốt THANHTOAN = Đã thanh toán">
                                            <i class="bi bi-trophy"></i> Hoàn thành
                                        </button>
                                    </form>
                                    <!-- 4. US17: Hủy lúc Đang giao → CỘNG HOÀN kho -->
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
                            </div>
                        </td>
                    </tr>

                <!-- ===== Modal chi tiết sản phẩm trong đơn (ngoài cấu trúc <tr>) ===== -->
                <?php ob_start(); ?>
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
                                <?php
                                $rcv = parseReceiverAddress((string)($row['DiaChiGiaoHang'] ?? ''));
                                if ($rcv['ten'] !== ''): ?>
                                    <p class="mb-1"><strong>Người nhận:</strong> <?= e($rcv['ten']) ?> – <?= e($rcv['sdt']) ?></p>
                                    <p class="mb-3"><strong>Địa chỉ giao:</strong> <?= e($rcv['dia_chi']) ?></p>
                                <?php elseif (($row['DiaChiGiaoHang'] ?? '') !== ''): ?>
                                    <p class="mb-3"><strong>Địa chỉ giao:</strong> <?= e($row['DiaChiGiaoHang']) ?></p>
                                <?php endif; ?>

                                <div class="table-responsive">
                                    <table class="table table-sm align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th>Mã sản phẩm</th>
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
                <?php $modalsHtml .= ob_get_clean(); ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Danh sách modal chi tiết – nằm NGOÀI <table>/<tbody> để không lồng <div> vào bảng -->
<?= $modalsHtml ?>

<?php require __DIR__ . '/../includes/footer_admin.php'; ?>

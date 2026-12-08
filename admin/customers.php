<?php
/**
 * admin/customers.php (US24 – Sprint 4)
 * Tra cứu Khách hàng & Lịch sử mua.
 *
 * Phân quyền: CV01 (Quản lý) + CV02 (Thu ngân) – khớp sidebar "Khách hàng".
 *
 * GET:
 *   ?kw=Dương   → tìm KHACHHANG theo HoTen hoặc SoDienThoai,
 *                 hiển thị tổng số đơn 'Hoàn thành' + tổng chi tiêu.
 *   ?ma_kh=KH001 → xem chi tiết: thông tin khách + TOÀN BỘ hóa đơn
 *                  ('Tại quầy' và 'Trực tuyến') của khách đó.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/user_model.php';

// US24: Quản lý (CV01) hoặc Thu ngân (CV02) tra cứu khách hàng.
requireRole([ROLE_ADMIN, ROLE_CASHIER]);

$flashError = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_error']);

$keyword = trim((string)($_GET['kw'] ?? ''));
$maKH    = trim((string)($_GET['ma_kh'] ?? ''));

$results    = [];
$detail     = null;   // ['customer' =>, 'orders' =>] khi có ?ma_kh=
$searched   = false;

if ($keyword !== '') {
    $results  = searchCustomersWithStats($pdo, $keyword);
    $searched = true;
}

if ($maKH !== '') {
    $customer = getCustomerById($pdo, $maKH);
    if ($customer === null) {
        $_SESSION['flash_error'] = 'Không tìm thấy khách hàng (mã ' . $maKH . ').';
        header('Location: ' . BASE_URL . '/admin/customers.php');
        exit;
    }
    $detail = [
        'customer' => $customer,
        'orders'   => getCustomerOrders($pdo, $maKH),
    ];
    // Thống kê cho khối chi tiết.
    $soDon       = 0;
    $tongChiTieu = 0;
    foreach ($detail['orders'] as $hd) {
        if ($hd['TrangThai'] === 'Hoàn thành') {
            $soDon++;
            $tongChiTieu += (float)$hd['TongTien'];
        }
    }
    $detail['so_don']        = $soDon;
    $detail['tong_chi_tieu'] = $tongChiTieu;
}

$pageTitle = 'Tra cứu Khách hàng & Lịch sử mua';
require_once __DIR__ . '/../includes/header_admin.php';
?>

<h1 class="admin-page-title"><i class="bi bi-person-vcard me-2"></i>Tra cứu Khách hàng &amp; Lịch sử mua</h1>

<?php if ($flashError !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-1"></i><?= e($flashError) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<!-- ================= 1. Ô TÌM KIẾM ================= -->
<div class="card border mb-4">
    <div class="card-header bg-white">
        <span class="fw-semibold"><i class="bi bi-search me-1"></i>Tìm khách hàng theo họ tên hoặc số điện thoại</span>
    </div>
    <div class="card-body">
        <form method="get" action="<?= e(BASE_URL) ?>/admin/customers.php" class="row g-3 align-items-end">
            <div class="col-md-6">
                <label class="form-label" for="kw">Từ khóa</label>
                <input class="form-control" type="text" id="kw" name="kw" maxlength="100"
                       value="<?= e($keyword) ?>" placeholder="VD: Dương Ánh hoặc 0912800081">
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-bitis"><i class="bi bi-search me-1"></i>Tra cứu</button>
                <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/admin/customers.php">Đặt lại</a>
            </div>
        </form>
    </div>
</div>

<?php if ($detail !== null): ?>
    <!-- ================= 2. CHI TIẾT KHÁCH HÀNG & LỊCH SỬ MUA ================= -->
    <?php $kh = $detail['customer']; ?>
    <div class="card border mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold"><i class="bi bi-person-lines-fill me-1"></i>
                <?= e($kh['HoTen']) ?> <small class="text-muted">(<?= e($kh['MaKH']) ?>)</small>
            </span>
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/admin/customers.php?kw=<?= rawurlencode($keyword) ?>">
                <i class="bi bi-arrow-left"></i> Quay lại kết quả
            </a>
        </div>
        <div class="card-body">
            <div class="row mb-3">
                <div class="col-sm-3">
                    <p class="mb-1"><strong>Số điện thoại:</strong> <?= e($kh['SoDienThoai']) ?></p>
                    <p class="mb-1"><strong>Email:</strong>
                        <?= $kh['Email'] !== null ? e($kh['Email']) : '—' ?></p>
                </div>
                <div class="col-sm-5">
                    <p class="mb-1"><strong>Địa chỉ:</strong>
                        <?= $kh['DiaChi'] !== null ? e($kh['DiaChi']) : '—' ?></p>
                </div>
                <div class="col-sm-2">
                    <p class="mb-1"><strong>Số đơn hoàn thành:</strong>
                        <span class="badge text-bg-success"><?= (int)$detail['so_don'] ?></span></p>
                </div>
                <div class="col-sm-2">
                    <p class="mb-1"><strong>Tổng chi tiêu:</strong>
                        <span class="fw-semibold text-success"><?= e(formatVND($detail['tong_chi_tieu'])) ?></span></p>
                </div>
            </div>

            <div class="admin-table table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Mã hóa đơn</th>
                            <th>Ngày lập</th>
                            <th>Loại</th>
                            <th class="text-center">Số dòng SP</th>
                            <th class="text-end">Tổng tiền</th>
                            <th>Khuyến mãi</th>
                            <th>Nhân viên</th>
                            <th>Trạng thái</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($detail['orders'] === []): ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">
                                    Khách hàng chưa có hóa đơn nào.
                                </td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($detail['orders'] as $hd): ?>
                            <tr>
                                <td>
                                    <?php if ($hd['LoaiHoaDon'] === 'Tại quầy'): ?>
                                        <a href="<?= e(BASE_URL) ?>/admin/invoice_print.php?id=<?= rawurlencode($hd['MaHD']) ?>">
                                            <span class="fw-semibold"><?= e($hd['MaHD']) ?></span>
                                        </a>
                                    <?php else: ?>
                                        <a href="<?= e(BASE_URL) ?>/admin/orders.php?loai=<?= rawurlencode('Trực tuyến') ?>&kw=<?= rawurlencode($hd['MaHD']) ?>">
                                            <span class="fw-semibold"><?= e($hd['MaHD']) ?></span>
                                        </a>
                                    <?php endif; ?>
                                </td>
                                <td><?= e(date('d/m/Y H:i', strtotime((string)$hd['NgayLap']))) ?></td>
                                <td>
                                    <span class="badge <?= $hd['LoaiHoaDon'] === 'Tại quầy' ? 'text-bg-info' : 'text-bg-primary' ?>">
                                        <?= e($hd['LoaiHoaDon']) ?>
                                    </span>
                                </td>
                                <td class="text-center"><?= (int)$hd['SoDongSP'] ?></td>
                                <td class="text-end"><?= e(formatVND($hd['TongTien'])) ?></td>
                                <td><?= $hd['MaCode'] !== null ? e($hd['MaCode']) : '—' ?></td>
                                <td><?= $hd['TenNV'] !== null ? e($hd['TenNV']) : '—' ?></td>
                                <td>
                                    <?php
                                    $badgeClass = match ($hd['TrangThai']) {
                                        'Hoàn thành'   => 'badge-status--success',
                                        'Chờ xác nhận' => 'badge-status--warning',
                                        'Đã hủy'       => 'badge-status--muted',
                                        default        => 'badge-status--info',
                                    };
                                    ?>
                                    <span class="badge-status <?= $badgeClass ?>"><?= e($hd['TrangThai']) ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ================= 3. KẾT QUẢ TÌM KIẾM ================= -->
<?php if ($searched): ?>
    <div class="card border mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold"><i class="bi bi-list-ul me-1"></i>Kết quả tra cứu</span>
            <span class="badge text-bg-secondary"><?= count($results) ?> khách hàng</span>
        </div>
        <div class="admin-table table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Mã KH</th>
                        <th>Họ tên</th>
                        <th>Số điện thoại</th>
                        <th>Email</th>
                        <th class="text-center">Số đơn hoàn thành</th>
                        <th class="text-end">Tổng chi tiêu</th>
                        <th style="min-width: 150px;">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($results === []): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                Không tìm thấy khách hàng nào khớp "<?= e($keyword) ?>".
                            </td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($results as $row): ?>
                        <tr>
                            <td><span class="fw-semibold"><?= e($row['MaKH']) ?></span></td>
                            <td><?= e($row['HoTen']) ?></td>
                            <td><?= e($row['SoDienThoai']) ?></td>
                            <td><?= $row['Email'] !== null ? e($row['Email']) : '—' ?></td>
                            <td class="text-center">
                                <span class="badge text-bg-success"><?= (int)$row['SoDon'] ?></span>
                            </td>
                            <td class="text-end"><?= e(formatVND($row['TongChiTieu'])) ?></td>
                            <td>
                                <a class="btn btn-sm btn-outline-primary"
                                   href="<?= e(BASE_URL) ?>/admin/customers.php?ma_kh=<?= rawurlencode($row['MaKH']) ?><?= $keyword !== '' ? '&kw=' . rawurlencode($keyword) : '' ?>">
                                    <i class="bi bi-eye"></i> Lịch sử mua
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php else: ?>
    <div class="form-text">
        Nhập họ tên (VD: <strong>Dương</strong>) hoặc số điện thoại (VD: <strong>0912800081</strong>) rồi bấm Tra cứu.
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer_admin.php'; ?>

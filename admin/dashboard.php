<?php
/**
 * admin/dashboard.php (US25 + US26 – Sprint 4)
 * Dashboard Thống kê, Cảnh báo SKU & Xuất CSV.
 *
 * Phân quyền: chỉ CV01 (Quản lý) – khớp sidebar "Tổng quan hệ thống".
 *
 * Bộ lọc ngày (?from=&to=, mặc định 2026-10-01 → hôm nay để hiện đủ dữ liệu mẫu):
 * - 5 thẻ KPI: Doanh thu thực (tách Tại quầy / Trực tuyến / Hoàn trả),
 *   Lợi nhuận gộp ước tính (Doanh thu thực − Giá vốn hàng bán),
 *   Đơn Chờ xác nhận, Tổng tiền nhập kho, Số SKU cảnh báo tồn kho.
 * - Biểu đồ Chart.js: cột + tròn so sánh doanh thu Tại quầy vs. Trực tuyến.
 * - Bảng Top 5 sản phẩm bán chạy, bảng Cảnh báo tồn kho
 *   (SoLuongTon <= LOW_STOCK_THRESHOLD) và bảng Biến động Nhập – Xuất – Tồn
 *   theo từng biến thể SKU.
 * - US26: ?export=csv xuất CSV (UTF-8 BOM) – xử lý TRƯỚC khi xuất HTML.
 * - Nút "Xem cửa hàng (Storefront)" mở client/index.php ở tab mới.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/report_model.php';

// US25: chỉ Quản lý cửa hàng (CV01).
requireRole([ROLE_ADMIN]);

/* ============================================================
 * BỘ LỌC NGÀY (mặc định 2026-10-01 → hôm nay)
 * ============================================================ */
$isDate = static function (string $value): bool {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
        return false;
    }
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
};

$from = trim((string)($_GET['from'] ?? ''));
$to   = trim((string)($_GET['to'] ?? ''));
if (!$isDate($from)) {
    $from = '2026-10-01';
}
if (!$isDate($to)) {
    $to = date('Y-m-d');
}
if ($to < $from) {
    [$from, $to] = [$to, $from];
}

$summary = getRevenueSummary($pdo, $from, $to);
$topList = getTopSellingProducts($pdo, $from, $to, 5);
$lowList = getLowStockVariants($pdo);

// Chặng 3: lợi nhuận gộp ước tính + biến động Nhập – Xuất – Tồn theo SKU.
$profit   = getGrossProfitSummary($pdo, $from, $to);
$movements = getStockMovementBySku($pdo, $from, $to);

/* ============================================================
 * XUẤT CSV (US26) – chạy TRƯỚC mọi đầu ra HTML
 * ============================================================ */
if (($_GET['export'] ?? '') === 'csv') {
    $filename = 'bao_cao_bitis_' . $from . '_den_' . $to . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    // BOM UTF-8 để Excel nhận đúng tiếng Việt.
    fwrite($out, "\xEF\xBB\xBF");

    // Mảng rows (null → dòng trống tách khối).
    $rows = [
        ['BÁO CÁO TỔNG HỢP BITI\'S STORE', 'Từ ngày', $from, 'Đến ngày', $to],
        null,
        ['CHỈ SỐ', 'GIÁ TRỊ (VNĐ)'],
        ['Doanh thu thực (sau hoàn trả)', round($summary['doanh_thu_thuc'])],
        ['Doanh thu tại quầy', round($summary['doanh_thu_tai_quay'])],
        ['Doanh thu trực tuyến', round($summary['doanh_thu_truc_tuyen'])],
        ['Hoàn trả đổi trả trong kỳ', round($summary['hoan_tra_trong_ky'])],
        ['Tổng tiền nhập kho', round($summary['tong_tien_nhap'])],
        ['Đơn Chờ xác nhận (đơn vị)', $summary['so_don_cho_xac_nhan']],
        null,
        ['TOP 5 SẢN PHẨM BÁN CHẠY'],
        ['Xếp hạng', 'Mã SP', 'Sản phẩm', 'Màu / Size', 'Số lượng bán', 'Doanh thu (VNĐ)'],
    ];
    foreach ($topList as $i => $row) {
        $rows[] = [
            $i + 1,
            $row['MaSKU'],
            $row['TenSP'],
            $row['TenMau'] . ' / ' . $row['TenKT'],
            (int)$row['SoLuongBan'],
            round((float)$row['DoanhThu']),
        ];
    }
    $rows[] = null;
    $rows[] = ['CẢNH BÁO TỒN KHO THẤP (SoLuongTon <= ' . LOW_STOCK_THRESHOLD . ')'];
    $rows[] = ['Mã SP', 'Sản phẩm', 'Màu / Size', 'Tồn kho'];
    foreach ($lowList as $row) {
        $rows[] = [
            $row['MaSKU'],
            $row['TenSP'],
            $row['TenMau'] . ' / ' . $row['TenKT'],
            (int)$row['SoLuongTon'],
        ];
    }

    foreach ($rows as $row) {
        if ($row === null) {
            fputcsv($out, ['']);
            continue;
        }
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

/* ============================================================
 * GIAO DIỆN
 * ============================================================ */
$pageTitle = 'Tổng quan hệ thống';
require_once __DIR__ . '/../includes/header_admin.php';
?>

<h1 class="admin-page-title"><i class="bi bi-speedometer2 me-2"></i>Tổng quan hệ thống</h1>

<!-- ================= BỘ LỌNG NGÀY + THAO TÁC ================= -->
<div class="card border mb-4">
    <div class="card-body">
        <form method="get" action="<?= e(BASE_URL) ?>/admin/dashboard.php"
              class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="from">Từ ngày</label>
                <input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="to">Đến ngày</label>
                <input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>">
            </div>
            <div class="col-md-6 d-flex gap-2 flex-wrap">
                <button type="submit" class="btn btn-bitis">
                    <i class="bi bi-funnel me-1"></i>Áp dụng
                </button>
                <a class="btn btn-outline-secondary"
                   href="<?= e(BASE_URL) ?>/admin/dashboard.php">Đặt lại</a>
                <a class="btn btn-outline-success"
                   href="<?= e(BASE_URL) ?>/admin/dashboard.php?export=csv&from=<?= rawurlencode($from) ?>&to=<?= rawurlencode($to) ?>">
                    <i class="bi bi-download me-1"></i>Xuất CSV
                </a>
                <a class="btn btn-outline-primary"
                   href="<?= e(BASE_URL) ?>/client/index.php" target="_blank" rel="noopener">
                    <i class="bi bi-box-arrow-up-right me-1"></i>Xem cửa hàng (Storefront)
                </a>
            </div>
        </form>
    </div>
</div>

<!-- ================= 5 THẺ KPI ================= -->
<div class="row g-3 mb-4">
    <div class="col-md-4 col-xl">
        <div class="card border h-100">
            <div class="card-body">
                <div class="text-muted small">Doanh thu thực (sau hoàn trả)</div>
                <div class="fs-4 fw-bold text-success">
                    <?= e(formatVND($summary['doanh_thu_thuc'])) ?>
                </div>
                <div class="small mt-2">
                    <span class="text-info">Tại quầy: <?= e(formatVND($summary['doanh_thu_tai_quay'])) ?></span><br>
                    <span class="text-primary">Trực tuyến: <?= e(formatVND($summary['doanh_thu_truc_tuyen'])) ?></span><br>
                    <span class="text-danger">Hoàn trả: <?= e(formatVND($summary['hoan_tra_trong_ky'])) ?></span>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4 col-xl">
        <div class="card border h-100">
            <div class="card-body">
                <div class="text-muted small">Lợi nhuận gộp ước tính</div>
                <div class="fs-4 fw-bold <?= $profit['loi_nhuan_gop'] >= 0 ? 'text-success' : 'text-danger' ?>">
                    <?= e(formatVND($profit['loi_nhuan_gop'])) ?>
                </div>
                <div class="small mt-2 text-muted">
                    Doanh thu thực − Giá vốn hàng bán<br>
                    Giá vốn: <?= e(formatVND($profit['gia_von_hang_ban'])) ?>
                    (<?= (int)$profit['so_duong_ban'] ?> đôi bán trong kỳ)
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4 col-xl">
        <div class="card border h-100">
            <div class="card-body">
                <div class="text-muted small">Đơn Chờ xác nhận</div>
                <div class="fs-4 fw-bold text-warning">
                    <?= (int)$summary['so_don_cho_xac_nhan'] ?>
                </div>
                <div class="small mt-2 text-muted">Đơn online chờ CV01/CV03 duyệt (chưa trừ kho).</div>
            </div>
        </div>
    </div>
    <div class="col-md-4 col-xl">
        <div class="card border h-100">
            <div class="card-body">
                <div class="text-muted small">Tổng tiền nhập kho</div>
                <div class="fs-4 fw-bold text-primary">
                    <?= e(formatVND($summary['tong_tien_nhap'])) ?>
                </div>
                <div class="small mt-2 text-muted">Phiếu nhập đã "Đã nhập kho" trong kỳ.</div>
            </div>
        </div>
    </div>
    <div class="col-md-4 col-xl">
        <div class="card border h-100">
            <div class="card-body">
                <div class="text-muted small">SKU cảnh báo tồn kho</div>
                <div class="fs-4 fw-bold <?= count($lowList) > 0 ? 'text-danger' : 'text-success' ?>">
                    <?= count($lowList) ?>
                </div>
                <div class="small mt-2 text-muted">
                    Biến thể còn &le; <?= (int)LOW_STOCK_THRESHOLD ?> đôi trong kho.
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ================= BIỂU ĐỒ DOANH THU THEO KÊNH (Chart.js) ================= -->
<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <div class="card border h-100">
            <div class="card-header bg-white fw-semibold">
                <i class="bi bi-pie-chart me-1"></i>Tỷ trọng doanh thu theo kênh
            </div>
            <div class="card-body">
                <div class="dash-chart">
                    <canvas id="chartRevenuePie" role="img"
                            aria-label="Biểu đồ tròn tỷ trọng doanh thu tại quầy và trực tuyến"></canvas>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card border h-100">
            <div class="card-header bg-white fw-semibold">
                <i class="bi bi-bar-chart me-1"></i>So sánh doanh thu: Tại quầy vs. Trực tuyến
                <small class="text-muted fw-normal">– <?= e(date('d/m/Y', strtotime($from))) ?> đến <?= e(date('d/m/Y', strtotime($to))) ?></small>
            </div>
            <div class="card-body">
                <div class="dash-chart">
                    <canvas id="chartRevenueBar" role="img"
                            aria-label="Biểu đồ cột so sánh doanh thu tại quầy và trực tuyến"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- ================= TOP BÁN CHẠY ================= -->
    <div class="col-lg-7">
        <div class="card border h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold"><i class="bi bi-trophy me-1"></i>Top 5 sản phẩm bán chạy</span>
                <small class="text-muted"><?= e(date('d/m/Y', strtotime($from))) ?> – <?= e(date('d/m/Y', strtotime($to))) ?></small>
            </div>
            <div class="admin-table table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="width: 60px;">#</th>
                            <th>Mã SP</th>
                            <th>Sản phẩm</th>
                            <th class="text-center">SL bán</th>
                            <th class="text-end">Doanh thu</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($topList === []): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4">
                                    Không có hóa đơn "Hoàn thành" trong khoảng ngày này.
                                </td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($topList as $i => $row): ?>
                            <tr>
                                <td>
                                    <span class="badge <?= $i === 0 ? 'text-bg-warning' : 'text-bg-secondary' ?>">
                                        <?= $i + 1 ?>
                                    </span>
                                </td>
                                <td><span class="fw-semibold"><?= e($row['MaSKU']) ?></span></td>
                                <td>
                                    <?= e($row['TenSP']) ?><br>
                                    <small class="text-muted"><?= e($row['TenMau']) ?> / <?= e($row['TenKT']) ?></small>
                                </td>
                                <td class="text-center">
                                    <span class="badge text-bg-success"><?= (int)$row['SoLuongBan'] ?></span>
                                </td>
                                <td class="text-end"><?= e(formatVND($row['DoanhThu'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ================= CẢNH BÁO TỒN KHO ================= -->
    <div class="col-lg-5">
        <div class="card border h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold"><i class="bi bi-exclamation-triangle me-1"></i>Cảnh báo tồn kho</span>
                <span class="badge <?= count($lowList) > 0 ? 'text-bg-danger' : 'text-bg-success' ?>">
                    <?= count($lowList) ?> SKU
                </span>
            </div>
            <div class="admin-table table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Mã SP</th>
                            <th>Sản phẩm</th>
                            <th class="text-center">Tồn</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($lowList === []): ?>
                            <tr>
                                <td colspan="3" class="text-center text-success py-4">
                                    <i class="bi bi-check-circle-fill me-1"></i>
                                    Tất cả biến thể đều trên ngưỡng <?= (int)LOW_STOCK_THRESHOLD ?> đôi.
                                </td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($lowList as $row): ?>
                            <tr>
                                <td><span class="fw-semibold"><?= e($row['MaSKU']) ?></span></td>
                                <td>
                                    <?= e($row['TenSP']) ?><br>
                                    <small class="text-muted"><?= e($row['TenMau']) ?> / <?= e($row['TenKT']) ?></small>
                                </td>
                                <td class="text-center">
                                    <span class="badge <?= (int)$row['SoLuongTon'] === 0 ? 'text-bg-danger' : 'text-bg-warning' ?>">
                                        <?= (int)$row['SoLuongTon'] ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white small text-muted">
                Dùng chung dữ liệu với nút "Xuất CSV" bên trên.
            </div>
        </div>
    </div>
</div>

<!-- ================= BIẾN ĐỘNG NHẬP – XUẤT – TỒN THEO SKU ================= -->
<div class="card border mb-4">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-semibold">
            <i class="bi bi-arrow-left-right me-1"></i>Biến động Nhập – Xuất – Tồn theo SKU
        </span>
        <small class="text-muted">
            <?= e(date('d/m/Y', strtotime($from))) ?> – <?= e(date('d/m/Y', strtotime($to))) ?>
        </small>
    </div>
    <div class="admin-table table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Mã SKU</th>
                    <th>Sản phẩm</th>
                    <th class="text-center">Nhập (đôi)</th>
                    <th class="text-center">Xuất (đôi)</th>
                    <th class="text-center">Tồn hiện tại (đôi)</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($movements === []): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">
                            Chưa có biến thể sản phẩm nào.
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($movements as $m): ?>
                    <?php
                    $tonM    = (int)$m['SoLuongTon'];
                    $tonClass = $tonM === 0
                        ? 'text-bg-danger'
                        : ($tonM <= (int)LOW_STOCK_THRESHOLD ? 'text-bg-warning' : 'text-bg-success');
                    ?>
                    <tr>
                        <td><code class="fw-semibold"><?= e($m['MaSKU']) ?></code></td>
                        <td>
                            <?= e($m['TenSP']) ?><br>
                            <small class="text-muted"><?= e($m['TenMau']) ?> / <?= e($m['TenKT']) ?></small>
                        </td>
                        <td class="text-center">
                            <span class="badge text-bg-info"><?= (int)$m['SoLuongNhap'] ?></span>
                        </td>
                        <td class="text-center">
                            <span class="badge text-bg-warning"><?= (int)$m['SoLuongXuat'] ?></span>
                        </td>
                        <td class="text-center">
                            <span class="badge <?= e($tonClass) ?>"><?= $tonM ?></span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white small text-muted">
        <strong>Nhập</strong> = phiếu "Đã nhập kho" trong kỳ ·
        <strong>Xuất</strong> = hóa đơn "Hoàn thành" trong kỳ ·
        <strong>Tồn</strong> = số đôi thực tế hiện tại trong kho.
    </div>
</div>

<!-- ================= BIỂU ĐỒ CHART.JS (CDN) ================= -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    (function () {
        'use strict';
        if (typeof Chart === 'undefined') {
            return; // Không tải được CDN → bỏ qua biểu đồ, phần còn lại vẫn chạy.
        }

        var taiQuay   = <?= json_encode((float)$summary['doanh_thu_tai_quay']) ?>;
        var trucTuyen = <?= json_encode((float)$summary['doanh_thu_truc_tuyen']) ?>;
        var labels    = ['Tại quầy', 'Trực tuyến'];
        var colors    = ['#0052B4', '#198754'];

        function tooltipLabel(context) {
            return context.label + ': '
                + Number(context.raw).toLocaleString('vi-VN') + ' ₫';
        }

        var pieCanvas = document.getElementById('chartRevenuePie');
        if (pieCanvas) {
            new Chart(pieCanvas, {
                type: 'pie',
                data: {
                    labels: labels,
                    datasets: [{
                        data: [taiQuay, trucTuyen],
                        backgroundColor: colors,
                        borderColor: '#FFFFFF',
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'bottom' },
                        tooltip: { callbacks: { label: tooltipLabel } }
                    }
                }
            });
        }

        var barCanvas = document.getElementById('chartRevenueBar');
        if (barCanvas) {
            new Chart(barCanvas, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'Doanh thu (₫)',
                        data: [taiQuay, trucTuyen],
                        backgroundColor: colors,
                        borderRadius: 6,
                        maxBarThickness: 96
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: { callbacks: { label: tooltipLabel } }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function (value) {
                                    return Number(value).toLocaleString('vi-VN');
                                }
                            }
                        }
                    }
                }
            });
        }
    })();
</script>

<?php require_once __DIR__ . '/../includes/footer_admin.php'; ?>

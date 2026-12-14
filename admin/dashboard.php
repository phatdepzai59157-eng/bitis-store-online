<?php
/**
 * admin/dashboard.php – Tổng quan hệ thống (cải cách Chặng 3).
 *
 * Phân quyền: chỉ Quản lý cửa hàng (ROLE_ADMIN) – khớp sidebar "Tổng quan hệ thống".
 *
 * Bộ lọc ngày (?from=&to=, mặc định 2026-10-01 → hôm nay để hiện đủ dữ liệu mẫu):
 * - Thanh điều khiển: Từ ngày – Đến ngày, nút "Xem báo cáo", "Xuất CSV", "Xem cửa hàng".
 * - Đúng 4 thẻ KPI: Doanh thu thực (bán hàng · hoàn trả), Đơn Online chờ duyệt
 *   (link sang trang duyệt đơn), Tổng tiền nhập kho, Sản phẩm sắp hết hàng
 *   (link sang nhập kho).
 * - 2 biểu đồ Chart.js (CDN): đường Xu hướng doanh thu theo ngày (8/12) và
 *   Doughnut Tỷ trọng kênh bán hàng – Tại quầy vs. Trực tuyến (4/12).
 * - 2 bảng 6/12: Top 5 sản phẩm bán chạy và Danh sách cần nhập thêm
 *   (SoLuongTon <= LOW_STOCK_THRESHOLD, hoặc trạng thái xanh khi kho ổn định).
 * - ?export=csv xuất CSV (UTF-8 BOM) – xử lý TRƯỚC khi xuất HTML.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/report_model.php';

// Chỉ Quản lý cửa hàng.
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

$summary  = getRevenueSummary($pdo, $from, $to);
$trend    = getDailyRevenueTrend($pdo, $from, $to);
$topList  = getTopSellingProducts($pdo, $from, $to, 5);
$lowList  = getLowStockVariants($pdo);

// Số liệu cho KPI 1 (bán hàng = tổng doanh thu 2 kênh trước hoàn trả).
$banHang = (float)$summary['doanh_thu_tai_quay'] + (float)$summary['doanh_thu_truc_tuyen'];
$hoanTra = (float)$summary['hoan_tra_trong_ky'];

// Tỷ trọng kênh cho Doughnut (tránh chia 0).
$tongKenh = $banHang;
$pctQuay  = $tongKenh > 0 ? (int)round((float)$summary['doanh_thu_tai_quay'] / $tongKenh * 100) : 0;
$pctOnline = $tongKenh > 0 ? 100 - $pctQuay : 0;

// Dữ liệu biểu đồ xu hướng.
$trendLabels = [];
$trendValues = [];
foreach ($trend as $t) {
    $trendLabels[] = date('d/m', strtotime((string)$t['Ngay']));
    $trendValues[] = (int)round((float)$t['DoanhThu']);
}

/* ============================================================
 * XUẤT CSV – chạy TRƯỚC mọi đầu ra HTML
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

<!-- ================= THANH ĐIỀU KHIỂN ================= -->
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
                    <i class="bi bi-funnel me-1"></i>Xem báo cáo
                </button>
                <a class="btn btn-outline-success"
                   href="<?= e(BASE_URL) ?>/admin/dashboard.php?export=csv&from=<?= rawurlencode($from) ?>&to=<?= rawurlencode($to) ?>">
                    <i class="bi bi-download me-1"></i>Xuất CSV
                </a>
                <a class="btn btn-outline-primary"
                   href="<?= e(BASE_URL) ?>/client/index.php" target="_blank" rel="noopener">
                    <i class="bi bi-box-arrow-up-right me-1"></i>Xem cửa hàng
                </a>
            </div>
        </form>
    </div>
</div>

<!-- ================= 4 THẺ KPI ================= -->
<div class="row g-3 mb-4">
    <div class="col-md-6 col-xl-3">
        <div class="card border h-100">
            <div class="card-body">
                <div class="text-muted small">Doanh thu thực tế</div>
                <div class="fs-2 fw-bold text-success">
                    <?= e(formatVND($summary['doanh_thu_thuc'])) ?>
                </div>
                <div class="small mt-2 text-muted">
                    Bán hàng: <?= e(formatVND($banHang)) ?> · Hoàn trả: <?= e(formatVND($hoanTra)) ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="card border h-100">
            <div class="card-body">
                <div class="text-muted small">Đơn Online chờ duyệt</div>
                <div class="fs-3 fw-bold text-warning">
                    <?= (int)$summary['so_don_cho_xac_nhan'] ?>
                </div>
                <div class="small mt-2">
                    <a href="<?= e(BASE_URL) ?>/admin/orders.php" class="text-decoration-none">
                        Xem &amp; duyệt đơn &rarr;
                    </a>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="card border h-100">
            <div class="card-body">
                <div class="text-muted small">Tổng tiền nhập kho</div>
                <div class="fs-3 fw-bold text-primary">
                    <?= e(formatVND($summary['tong_tien_nhap'])) ?>
                </div>
                <div class="small mt-2 text-muted">Phiếu nhập đã hoàn tất trong kỳ.</div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="card border h-100">
            <div class="card-body">
                <div class="text-muted small">Sản phẩm sắp hết hàng</div>
                <div class="fs-3 fw-bold <?= count($lowList) > 0 ? 'text-danger' : 'text-success' ?>">
                    <?= count($lowList) ?>
                </div>
                <div class="small mt-2">
                    <?php if (count($lowList) > 0): ?>
                        <a href="<?= e(BASE_URL) ?>/admin/imports.php" class="text-decoration-none">
                            Nhập hàng ngay &rarr;
                        </a>
                    <?php else: ?>
                        <span class="text-success">Kho hàng ổn định.</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ================= HÀNG BIỂU ĐỒ ================= -->
<div class="row g-4 mb-4">
    <!-- Xu hướng doanh thu theo ngày (8/12) -->
    <div class="col-lg-8">
        <div class="card border h-100">
            <div class="card-header bg-white fw-semibold">
                <i class="bi bi-graph-up me-1"></i>Xu hướng doanh thu theo ngày
                <small class="text-muted fw-normal">– <?= e(date('d/m/Y', strtotime($from))) ?> đến <?= e(date('d/m/Y', strtotime($to))) ?></small>
            </div>
            <div class="card-body">
                <div class="dash-chart">
                    <canvas id="chartDailyTrend" role="img"
                            aria-label="Biểu đồ đường xu hướng doanh thu theo từng ngày"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Tỷ trọng kênh bán hàng (4/12) -->
    <div class="col-lg-4">
        <div class="card border h-100">
            <div class="card-header bg-white fw-semibold">
                <i class="bi bi-pie-chart me-1"></i>Tỷ trọng kênh bán hàng
            </div>
            <div class="card-body">
                <div class="dash-chart">
                    <canvas id="chartChannelPie" role="img"
                            aria-label="Biểu đồ doughnut tỷ trọng doanh thu tại quầy và trực tuyến"></canvas>
                </div>
                <div class="small mt-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span><span class="badge rounded-pill me-1" style="background-color:#0052B4;">&nbsp;</span>Tại quầy</span>
                        <span class="fw-semibold"><?= e(formatVND($summary['doanh_thu_tai_quay'])) ?> · <?= $pctQuay ?>%</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span><span class="badge rounded-pill me-1" style="background-color:#198754;">&nbsp;</span>Trực tuyến</span>
                        <span class="fw-semibold"><?= e(formatVND($summary['doanh_thu_truc_tuyen'])) ?> · <?= $pctOnline ?>%</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ================= HÀNG BẢNG (6/12 + 6/12) ================= -->
<div class="row g-4">
    <!-- Top 5 sản phẩm bán chạy -->
    <div class="col-lg-6">
        <div class="card border h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold"><i class="bi bi-trophy me-1"></i>Top 5 sản phẩm bán chạy</span>
                <small class="text-muted"><?= e(date('d/m/Y', strtotime($from))) ?> – <?= e(date('d/m/Y', strtotime($to))) ?></small>
            </div>
            <div class="admin-table table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="width: 52px;">#</th>
                            <th>Sản phẩm</th>
                            <th class="text-center">Số đôi đã bán</th>
                            <th class="text-end">Doanh thu</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($topList === []): ?>
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">
                                    Chưa có hóa đơn hoàn thành trong khoảng ngày này.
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

    <!-- Danh sách cần nhập thêm -->
    <div class="col-lg-6">
        <div class="card border h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold"><i class="bi bi-box-seam me-1"></i>Danh sách cần nhập thêm</span>
                <span class="badge <?= count($lowList) > 0 ? 'text-bg-danger' : 'text-bg-success' ?>">
                    <?= count($lowList) ?> mẫu
                </span>
            </div>
            <div class="admin-table table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Sản phẩm</th>
                            <th class="text-center" style="width: 110px;">Còn lại (đôi)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($lowList === []): ?>
                            <tr>
                                <td colspan="2" class="text-center text-success py-4">
                                    <i class="bi bi-check-circle-fill me-1"></i>
                                    Kho hàng ổn định – tất cả mẫu đều trên <?= (int)LOW_STOCK_THRESHOLD ?> đôi
                                </td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($lowList as $row): ?>
                            <tr>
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
        </div>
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

        function vnd(value) {
            return Number(value).toLocaleString('vi-VN') + ' ₫';
        }

        /* ---- 1. Xu hướng doanh thu theo ngày (đường mượt) ---- */
        var trendCanvas = document.getElementById('chartDailyTrend');
        if (trendCanvas) {
            new Chart(trendCanvas, {
                type: 'line',
                data: {
                    labels: <?= json_encode($trendLabels, JSON_UNESCAPED_UNICODE) ?>,
                    datasets: [{
                        label: 'Doanh thu (₫)',
                        data: <?= json_encode($trendValues) ?>,
                        borderColor: '#0052B4',
                        backgroundColor: 'rgba(0, 82, 180, 0.12)',
                        borderWidth: 2,
                        tension: 0.35,
                        fill: true,
                        pointRadius: 3,
                        pointHoverRadius: 5
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function (context) {
                                    return ' ' + vnd(context.raw);
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 12 }
                        },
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

        /* ---- 2. Tỷ trọng kênh bán hàng (doughnut) ---- */
        var pieCanvas = document.getElementById('chartChannelPie');
        if (pieCanvas) {
            new Chart(pieCanvas, {
                type: 'doughnut',
                data: {
                    labels: ['Tại quầy', 'Trực tuyến'],
                    datasets: [{
                        data: [
                            <?= json_encode((float)$summary['doanh_thu_tai_quay']) ?>,
                            <?= json_encode((float)$summary['doanh_thu_truc_tuyen']) ?>
                        ],
                        backgroundColor: ['#0052B4', '#198754'],
                        borderColor: '#FFFFFF',
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function (context) {
                                    var total = context.dataset.data.reduce(function (a, b) {
                                        return a + b;
                                    }, 0);
                                    var pct = total > 0 ? Math.round(context.raw / total * 100) : 0;
                                    return ' ' + context.label + ': ' + vnd(context.raw) + ' (' + pct + '%)';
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

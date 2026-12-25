<?php
/**
 * admin/dashboard.php – Tổng quan hệ thống & Báo cáo doanh thu theo kỳ.
 *
 * Phân quyền: chỉ Quản lý cửa hàng (ROLE_ADMIN) – khớp sidebar "Tổng quan hệ thống".
 *
 * Bộ lọc kỳ báo cáo (?mode=range|month|quarter|year):
 * - range   : Từ ngày – Đến ngày.
 * - month   : Tháng (1–12) + Năm.
 * - quarter : Quý (1–4) + Năm.
 * - year    : Năm (biểu đồ đường theo 12 tháng T1–T12).
 *
 * Nội dung:
 * - Đúng 4 thẻ KPI: Doanh thu thực (kèm 1 dòng cơ cấu Bán thường / Flash Sale / Thanh lý
 *   ngay dưới hàng thẻ), Đơn Online chờ duyệt, Tổng tiền nhập kho, Sản phẩm sắp hết hàng.
 * - 2 biểu đồ Chart.js: Xu hướng doanh thu (ngày hoặc tháng khi mode=year) và
 *   Doughnut Tỷ trọng kênh bán hàng.
 * - Top 5 sản phẩm bán chạy và danh sách sản phẩm tồn kho thấp (theo cấp sản phẩm,
 *   không hiển thị màu / kích thước trên dashboard).
 * - ?export=csv xuất CSV UTF-8 BOM theo tên file kỳ báo cáo (xử lý TRƯỚC HTML).
 * - Nút "In / Lưu PDF" gọi window.print(); @media print ẩn sidebar / bộ lọc / nút và
 *   hiển thị báo cáo in chuẩn A4.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/report_model.php';

// Chỉ Quản lý cửa hàng.
requireRole([ROLE_ADMIN]);

/* ============================================================
 * BỘ LỌC KỲ BÁO CÁO (mode: range / month / quarter / year)
 * ============================================================ */
$isDate = static function (string $value): bool {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
        return false;
    }
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
};

$allowedModes = ['range', 'month', 'quarter', 'year'];
$mode = strtolower(trim((string)($_GET['mode'] ?? 'range')));
if (!in_array($mode, $allowedModes, true)) {
    $mode = 'range';
}

$currentYear    = (int)date('Y');
$currentMonth   = (int)date('n');
$currentQuarter = (int)floor(($currentMonth - 1) / 3) + 1;

$yearInput = filter_var($_GET['year'] ?? $currentYear, FILTER_VALIDATE_INT);
$year = ($yearInput !== false && (int)$yearInput >= 2000 && (int)$yearInput <= 2100)
    ? (int)$yearInput
    : $currentYear;

$monthInput = filter_var($_GET['month'] ?? $currentMonth, FILTER_VALIDATE_INT);
$month = ($monthInput !== false && (int)$monthInput >= 1 && (int)$monthInput <= 12)
    ? (int)$monthInput
    : $currentMonth;

$quarterInput = filter_var($_GET['quarter'] ?? $currentQuarter, FILTER_VALIDATE_INT);
$quarter = ($quarterInput !== false && (int)$quarterInput >= 1 && (int)$quarterInput <= 4)
    ? (int)$quarterInput
    : $currentQuarter;

$fromInput = trim((string)($_GET['from'] ?? ''));
$toInput   = trim((string)($_GET['to'] ?? ''));
// Giữ mặc định 2026-10-01 → hôm nay để hiện đủ dữ liệu mẫu (như trước Phần 4).
if (!$isDate($fromInput)) {
    $fromInput = '2026-10-01';
}
if (!$isDate($toInput)) {
    $toInput = date('Y-m-d');
}
if ($toInput < $fromInput) {
    [$fromInput, $toInput] = [$toInput, $fromInput];
}

if ($mode === 'month') {
    $from = sprintf('%04d-%02d-01', $year, $month);
    $to   = date('Y-m-t', strtotime($from));
    $periodLabel = 'Tháng ' . $month . '/' . $year;
} elseif ($mode === 'quarter') {
    $startMonth = ($quarter - 1) * 3 + 1;
    $endMonth   = $startMonth + 2;
    $from = sprintf('%04d-%02d-01', $year, $startMonth);
    $to   = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $endMonth)));
    $periodLabel = 'Quý ' . $quarter . '/' . $year;
} elseif ($mode === 'year') {
    $from = sprintf('%04d-01-01', $year);
    $to   = sprintf('%04d-12-31', $year);
    $periodLabel = 'Năm ' . $year;
} else {
    $from = $fromInput;
    $to   = $toInput;
    $periodLabel = 'Từ ' . date('d/m/Y', strtotime($from)) . ' đến ' . date('d/m/Y', strtotime($to));
}

$summary  = getRevenueSummary($pdo, $from, $to);
$saleType = getRevenueBySaleType($pdo, $from, $to);
$isYearMode = ($mode === 'year');

// Dữ liệu biểu đồ xu hướng: theo tháng nếu mode=year, còn lại theo ngày.
$trendLabels = [];
$trendValues = [];
if ($isYearMode) {
    $monthlyTrend = getMonthlyRevenueTrend($pdo, $year);
    foreach ($monthlyTrend as $row) {
        $trendLabels[] = 'T' . (int)$row['Thang'];
        $trendValues[] = (int)round((float)$row['DoanhThu']);
    }
} else {
    $trend = getDailyRevenueTrend($pdo, $from, $to);
    foreach ($trend as $row) {
        $trendLabels[] = date('d/m', strtotime((string)$row['Ngay']));
        $trendValues[] = (int)round((float)$row['DoanhThu']);
    }
}

$topList = getTopSellingProducts($pdo, $from, $to, 5);
$lowList = getLowStockProducts($pdo);

// Số liệu cho KPI 1 (bán hàng = tổng doanh thu 2 kênh trước hoàn trả).
$banHang = (float)$summary['doanh_thu_tai_quay'] + (float)$summary['doanh_thu_truc_tuyen'];
$hoanTra = (float)$summary['hoan_tra_trong_ky'];

// Tỷ trọng kênh cho Doughnut (tránh chia 0).
$tongKenh  = $banHang;
$pctQuay   = $tongKenh > 0 ? (int)round((float)$summary['doanh_thu_tai_quay'] / $tongKenh * 100) : 0;
$pctOnline = $tongKenh > 0 ? 100 - $pctQuay : 0;

// Link xuất CSV luôn truyền đủ toàn bộ tham số kỳ báo cáo.
$exportUrl = BASE_URL . '/admin/dashboard.php?' . http_build_query([
    'export'  => 'csv',
    'mode'    => $mode,
    'year'    => $year,
    'month'   => $month,
    'quarter' => $quarter,
    'from'    => $from,
    'to'      => $to,
]);

/* ============================================================
 * XUẤT CSV – chạy TRƯỚC mọi đầu ra HTML
 * ============================================================ */
if (($_GET['export'] ?? '') === 'csv') {
    if ($mode === 'month') {
        $filename = 'bao_cao_bitis_thang_' . $month . '_' . $year . '.csv';
    } elseif ($mode === 'quarter') {
        $filename = 'bao_cao_bitis_Q' . $quarter . '_' . $year . '.csv';
    } elseif ($mode === 'year') {
        $filename = 'bao_cao_bitis_nam_' . $year . '.csv';
    } else {
        $filename = 'bao_cao_bitis_' . $from . '_den_' . $to . '.csv';
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    // BOM UTF-8 để Excel nhận đúng tiếng Việt.
    fwrite($out, "\xEF\xBB\xBF");

    // Mảng rows (null → dòng trống tách khối).
    $rows = [
        ['BÁO CÁO TỔNG HỢP BITI\'S STORE', $periodLabel],
        ['Kỳ báo cáo', $periodLabel, 'Từ ngày', $from, 'Đến ngày', $to],
        null,
        ['CHỈ SỐ', 'GIÁ TRỊ (VNĐ)'],
        ['Doanh thu thực (sau hoàn trả)', (int)round($summary['doanh_thu_thuc'])],
        ['Doanh thu tại quầy', (int)round($summary['doanh_thu_tai_quay'])],
        ['Doanh thu trực tuyến', (int)round($summary['doanh_thu_truc_tuyen'])],
        ['Hoàn trả đổi trả trong kỳ', (int)round($summary['hoan_tra_trong_ky'])],
        ['Tổng tiền nhập kho', (int)round($summary['tong_tien_nhap'])],
        ['Đơn Chờ xác nhận (đơn vị)', (int)$summary['so_don_cho_xac_nhan']],
        null,
        ['CƠ CẤU DOANH THU THEO LOẠI BÁN HÀNG (TRƯỚC HOÀN TRẢ)'],
        ['Loại bán hàng', 'Doanh thu (VNĐ)'],
        ['Bán thường', (int)round($saleType['ban_thuong'])],
        ['Flash Sale', (int)round($saleType['flash_sale'])],
        ['Thanh lý', (int)round($saleType['thanh_ly'])],
        ['Tổng cộng', (int)round($saleType['tong'])],
        null,
        ['TOP 5 SẢN PHẨM BÁN CHẠY'],
        ['Xếp hạng', 'Mã SKU', 'Sản phẩm', 'Số lượng bán', 'Doanh thu (VNĐ)'],
    ];
    foreach ($topList as $i => $row) {
        $rows[] = [
            $i + 1,
            $row['MaSKU'],
            $row['TenSP'],
            (int)$row['SoLuongBan'],
            (int)round((float)$row['DoanhThu']),
        ];
    }
    $rows[] = null;
    $rows[] = ['CẢNH BÁO TỒN KHO THẤP (SoLuongTon <= ' . (int)LOW_STOCK_THRESHOLD . ' đôi)'];
    $rows[] = ['Mã SP', 'Sản phẩm', 'Số biến thể sắp hết', 'Tổng biến thể', 'Tồn thấp nhất (đôi)'];
    foreach ($lowList as $row) {
        $rows[] = [
            $row['MaSP'],
            $row['TenSP'],
            (int)$row['SoBienTheThap'],
            (int)$row['TongBienThe'],
            (int)$row['TonThapNhat'],
        ];
    }

    foreach ($rows as $row) {
        if ($row === null) {
            fputcsv($out, [''], ',', '"', '');
            continue;
        }
        fputcsv($out, $row, ',', '"', '');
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

<style>
    /* Báo cáo in / lưu PDF: chỉ hiển thị khối .print-only khi in. */
    .print-only { display: none; }
    .dash-toolbar [hidden] { display: none !important; }
    .dash-sale-mix { font-size: 0.875rem; line-height: 1.5; }

    @media print {
        @page { size: A4; margin: 12mm; }

        body.admin-body { background: #FFFFFF !important; color: #000000 !important; }
        .admin-layout { display: block !important; }
        .admin-sidebar,
        .dash-toolbar,
        .admin-page-title,
        .dash-screen,
        .no-print { display: none !important; }
        .admin-content { padding: 0 !important; background: #FFFFFF !important; }

        .print-only { display: block !important; }
        .print-report { color: #000000; font-family: "Times New Roman", Times, serif; font-size: 11pt; }
        .print-report h2 { font-size: 17pt; font-weight: 700; text-align: center; margin: 0 0 6px; }
        .print-report .print-meta { text-align: center; font-size: 10.5pt; margin-bottom: 4px; }
        .print-report h3 { font-size: 12pt; font-weight: 700; margin: 14px 0 6px; }
        .print-report table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .print-report th,
        .print-report td { border: 1px solid #333333; padding: 4px 7px; vertical-align: top; }
        .print-report th { background: #EEF3FA !important; font-weight: 700; }
        .print-report .num { text-align: right; white-space: nowrap; }
        .print-report .center { text-align: center; }
        .print-report thead { display: table-header-group; }
        .print-report tr { page-break-inside: avoid; }
    }
</style>

<?php
// Khối báo cáo chuyên dùng khi in / lưu PDF.
$exportDate = date('d/m/Y H:i');
?>
<div class="print-only print-report">
    <h2>BÁO CÁO DOANH THU BITI'S STORE HUẾ 2 – <?= e($periodLabel) ?></h2>
    <div class="print-meta">
        Kỳ báo cáo: <?= e($periodLabel) ?> (<?= e(date('d/m/Y', strtotime($from))) ?> – <?= e(date('d/m/Y', strtotime($to))) ?>)
    </div>
    <div class="print-meta">Ngày xuất báo cáo: <?= e($exportDate) ?></div>

    <h3>1. Chỉ số tổng hợp (KPI)</h3>
    <table>
        <thead>
            <tr>
                <th>Chỉ số</th>
                <th style="width: 35%;">Giá trị</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Doanh thu thực (sau hoàn trả)</td>
                <td class="num"><?= e(formatVND($summary['doanh_thu_thuc'])) ?></td>
            </tr>
            <tr>
                <td>Bán hàng (Tại quầy + Trực tuyến)</td>
                <td class="num"><?= e(formatVND($banHang)) ?></td>
            </tr>
            <tr>
                <td>Hoàn trả đổi trả trong kỳ</td>
                <td class="num"><?= e(formatVND($hoanTra)) ?></td>
            </tr>
            <tr>
                <td>Đơn Online chờ xác nhận</td>
                <td class="num"><?= (int)$summary['so_don_cho_xac_nhan'] ?></td>
            </tr>
            <tr>
                <td>Tổng tiền nhập kho</td>
                <td class="num"><?= e(formatVND($summary['tong_tien_nhap'])) ?></td>
            </tr>
            <tr>
                <td>Sản phẩm sắp hết hàng (tồn thấp)</td>
                <td class="num"><?= count($lowList) ?> sản phẩm</td>
            </tr>
        </tbody>
    </table>

    <h3>2. Cơ cấu doanh thu theo loại hình bán hàng</h3>
    <table>
        <thead>
            <tr>
                <th>Loại bán hàng</th>
                <th style="width: 35%;">Doanh thu (VNĐ)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Bán thường</td>
                <td class="num"><?= e(formatVND($saleType['ban_thuong'])) ?></td>
            </tr>
            <tr>
                <td>Flash Sale</td>
                <td class="num"><?= e(formatVND($saleType['flash_sale'])) ?></td>
            </tr>
            <tr>
                <td>Thanh lý</td>
                <td class="num"><?= e(formatVND($saleType['thanh_ly'])) ?></td>
            </tr>
            <tr>
                <th>Tổng cộng (trước hoàn trả)</th>
                <th class="num"><?= e(formatVND($saleType['tong'])) ?></th>
            </tr>
        </tbody>
    </table>

    <h3>3. Cơ cấu doanh thu theo kênh bán hàng</h3>
    <table>
        <thead>
            <tr>
                <th>Kênh bán hàng</th>
                <th style="width: 35%;">Doanh thu (VNĐ)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Tại quầy (POS)</td>
                <td class="num"><?= e(formatVND($summary['doanh_thu_tai_quay'])) ?></td>
            </tr>
            <tr>
                <td>Trực tuyến (Online)</td>
                <td class="num"><?= e(formatVND($summary['doanh_thu_truc_tuyen'])) ?></td>
            </tr>
        </tbody>
    </table>

    <h3>4. Top 5 sản phẩm bán chạy</h3>
    <table>
        <thead>
            <tr>
                <th class="center" style="width: 6%;">#</th>
                <th style="width: 18%;">Mã SKU</th>
                <th>Sản phẩm</th>
                <th class="center" style="width: 16%;">Số đôi đã bán</th>
                <th class="num" style="width: 18%;">Doanh thu (VNĐ)</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($topList === []): ?>
                <tr>
                    <td colspan="5" class="center">Chưa có hóa đơn hoàn thành trong kỳ báo cáo này.</td>
                </tr>
            <?php endif; ?>
            <?php foreach ($topList as $i => $row): ?>
                <tr>
                    <td class="center"><?= $i + 1 ?></td>
                    <td><?= e($row['MaSKU']) ?></td>
                    <td><?= e($row['TenSP']) ?></td>
                    <td class="center"><?= (int)$row['SoLuongBan'] ?></td>
                    <td class="num"><?= e(formatVND($row['DoanhThu'])) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <h3>5. Danh sách sản phẩm tồn kho thấp cần nhập thêm (≤ <?= (int)LOW_STOCK_THRESHOLD ?> đôi)</h3>
    <table>
        <thead>
            <tr>
                <th style="width: 13%;">Mã SP</th>
                <th>Sản phẩm</th>
                <th class="center" style="width: 18%;">Biến thể sắp hết</th>
                <th class="center" style="width: 18%;">Tồn thấp nhất (đôi)</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($lowList === []): ?>
                <tr>
                    <td colspan="4" class="center">Kho hàng ổn định – tất cả sản phẩm đều trên ngưỡng cảnh báo.</td>
                </tr>
            <?php endif; ?>
            <?php foreach ($lowList as $row): ?>
                <tr>
                    <td><?= e($row['MaSP']) ?></td>
                    <td><?= e($row['TenSP']) ?></td>
                    <td class="center"><?= (int)$row['SoBienTheThap'] ?>/<?= (int)$row['TongBienThe'] ?> biến thể</td>
                    <td class="center"><?= (int)$row['TonThapNhat'] ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="dash-screen">
<h1 class="admin-page-title"><i class="bi bi-speedometer2 me-2"></i>Tổng quan hệ thống</h1>

<!-- ================= THANH ĐIỀU KHIỂN ================= -->
<div class="card border mb-4 dash-toolbar no-print">
    <div class="card-body">
        <form method="get" action="<?= e(BASE_URL) ?>/admin/dashboard.php" class="row g-3 align-items-end">
            <div class="col-md-4 col-xl-2">
                <label class="form-label" for="mode">Kỳ báo cáo</label>
                <select class="form-select" id="mode" name="mode">
                    <option value="range" <?= $mode === 'range' ? 'selected' : '' ?>>Khoảng ngày</option>
                    <option value="month" <?= $mode === 'month' ? 'selected' : '' ?>>Tháng</option>
                    <option value="quarter" <?= $mode === 'quarter' ? 'selected' : '' ?>>Quý</option>
                    <option value="year" <?= $mode === 'year' ? 'selected' : '' ?>>Năm</option>
                </select>
            </div>

            <div class="col-md-8 col-xl-4" data-period-group="range" <?= $mode === 'range' ? '' : 'hidden' ?>>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label" for="from">Từ ngày</label>
                        <input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>">
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="to">Đến ngày</label>
                        <input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>">
                    </div>
                </div>
            </div>

            <div class="col-md-4 col-xl-2" data-period-group="month" <?= $mode === 'month' ? '' : 'hidden' ?>>
                <label class="form-label" for="month">Tháng</label>
                <select class="form-select" id="month" name="month">
                    <?php for ($m = 1; $m <= 12; $m++): ?>
                        <option value="<?= $m ?>" <?= $month === $m ? 'selected' : '' ?>>Tháng <?= $m ?></option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="col-md-4 col-xl-2" data-period-group="quarter" <?= $mode === 'quarter' ? '' : 'hidden' ?>>
                <label class="form-label" for="quarter">Quý</label>
                <select class="form-select" id="quarter" name="quarter">
                    <?php for ($q = 1; $q <= 4; $q++): ?>
                        <option value="<?= $q ?>" <?= $quarter === $q ? 'selected' : '' ?>>Quý <?= $q ?></option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="col-md-4 col-xl-2"
                 data-period-group="month quarter year"
                 <?= in_array($mode, ['month', 'quarter', 'year'], true) ? '' : 'hidden' ?>>
                <label class="form-label" for="year">Năm</label>
                <input class="form-control" type="number" id="year" name="year" min="2000" max="2100" step="1"
                       value="<?= (int)$year ?>">
            </div>

            <div class="col-12 d-flex gap-2 flex-wrap">
                <button type="submit" class="btn btn-bitis">
                    <i class="bi bi-funnel me-1"></i>Xem báo cáo
                </button>
                <a class="btn btn-outline-success" href="<?= e($exportUrl) ?>">
                    <i class="bi bi-download me-1"></i>Xuất CSV
                </a>
                <button type="button" class="btn btn-outline-danger" onclick="window.print()">
                    <i class="bi bi-printer me-1"></i>In / Lưu PDF
                </button>
                <a class="btn btn-outline-primary"
                   href="<?= e(BASE_URL) ?>/client/index.php" target="_blank" rel="noopener">
                    <i class="bi bi-box-arrow-up-right me-1"></i>Xem cửa hàng
                </a>
            </div>
        </form>
    </div>
</div>

<!-- ================= 4 THẺ KPI ================= -->
<div class="row g-3 mb-2">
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

<!-- Cơ cấu doanh thu bán hàng theo loại hình: 1 dòng gọn ngay dưới hàng KPI -->
<div class="dash-sale-mix text-muted mb-4">
    <i class="bi bi-tags me-1"></i>
    <span class="fw-semibold text-body">Cơ cấu doanh thu bán hàng:</span>
    Bán thường <span class="fw-semibold text-body"><?= e(formatVND($saleType['ban_thuong'])) ?></span>
    · Flash Sale <span class="fw-semibold text-body"><?= e(formatVND($saleType['flash_sale'])) ?></span>
    · Thanh lý <span class="fw-semibold text-body"><?= e(formatVND($saleType['thanh_ly'])) ?></span>
</div>

<!-- ================= HÀNG BIỂU ĐỒ ================= -->
<div class="row g-4 mb-4">
    <!-- Xu hướng doanh thu theo ngày / theo tháng khi mode=year -->
    <div class="col-lg-8">
        <div class="card border h-100">
            <div class="card-header bg-white fw-semibold">
                <i class="bi bi-graph-up me-1"></i>
                <?php if ($isYearMode): ?>
                    Xu hướng doanh thu theo tháng
                    <small class="text-muted fw-normal">– Năm <?= (int)$year ?> (T1–T12)</small>
                <?php else: ?>
                    Xu hướng doanh thu theo ngày
                    <small class="text-muted fw-normal">– <?= e(date('d/m/Y', strtotime($from))) ?> đến <?= e(date('d/m/Y', strtotime($to))) ?></small>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <div class="dash-chart">
                    <canvas id="chartDailyTrend" role="img"
                            aria-label="Biểu đồ đường xu hướng doanh thu <?= $isYearMode ? 'theo từng tháng' : 'theo từng ngày' ?>"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Tỷ trọng kênh bán hàng -->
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
                <small class="text-muted"><?= e($periodLabel) ?></small>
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
                                    Chưa có hóa đơn hoàn thành trong kỳ báo cáo này.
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
                                    <small class="text-muted"><?= e($row['MaSKU']) ?></small>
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

    <!-- Danh sách sản phẩm cần nhập thêm (tổng hợp theo sản phẩm, không hiển thị màu/size) -->
    <div class="col-lg-6">
        <div class="card border h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold"><i class="bi bi-box-seam me-1"></i>Danh sách cần nhập thêm</span>
                <span class="badge <?= count($lowList) > 0 ? 'text-bg-danger' : 'text-bg-success' ?>">
                    <?= count($lowList) ?> sản phẩm
                </span>
            </div>
            <div class="admin-table table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Sản phẩm</th>
                            <th class="text-center" style="width: 130px;">Biến thể sắp hết</th>
                            <th class="text-center" style="width: 140px;">Tồn thấp nhất (đôi)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($lowList === []): ?>
                            <tr>
                                <td colspan="3" class="text-center text-success py-4">
                                    <i class="bi bi-check-circle-fill me-1"></i>
                                    Kho hàng ổn định – tất cả sản phẩm đều trên <?= (int)LOW_STOCK_THRESHOLD ?> đôi
                                </td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($lowList as $row): ?>
                            <tr>
                                <td>
                                    <?= e($row['TenSP']) ?><br>
                                    <small class="text-muted"><?= e($row['MaSP']) ?></small>
                                </td>
                                <td class="text-center">
                                    <span class="badge text-bg-warning">
                                        <?= (int)$row['SoBienTheThap'] ?>/<?= (int)$row['TongBienThe'] ?> biến thể
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span class="badge <?= (int)$row['TonThapNhat'] === 0 ? 'text-bg-danger' : 'text-bg-warning' ?>">
                                        <?= (int)$row['TonThapNhat'] ?>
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
</div><!-- /.dash-screen -->

<!-- ================= BIỂU ĐỒ CHART.JS (CDN) ================= -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    (function () {
        'use strict';

        /* ---- 0. Hiện/ẩn trường nhập theo kỳ báo cáo ---- */
        var modeSelect = document.getElementById('mode');
        if (modeSelect) {
            var groups = document.querySelectorAll('[data-period-group]');
            var updatePeriodFields = function () {
                var mode = modeSelect.value;
                groups.forEach(function (group) {
                    var modes = (group.getAttribute('data-period-group') || '').split(/\s+/);
                    group.hidden = modes.indexOf(mode) === -1;
                });
            };
            modeSelect.addEventListener('change', updatePeriodFields);
            updatePeriodFields();
        }

        if (typeof Chart === 'undefined') {
            return; // Không tải được CDN → bỏ qua biểu đồ, phần còn lại vẫn chạy.
        }

        function vnd(value) {
            return Number(value).toLocaleString('vi-VN') + ' ₫';
        }

        /* ---- 1. Xu hướng doanh thu (đường mượt) ---- */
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

<?php
/**
 * admin/invoice_print.php (US15 – Sprint 3 – Lượt B: Giao diện)
 * Trang in hóa đơn bán tại quầy POS – layout hóa đơn nhiệt (80mm).
 * Chỉ CV01 (Quản lý) hoặc CV02 (Thu ngân) truy cập.
 *
 * Nhận ?id=MaHD → getInvoiceForPrint() lấy đủ dữ liệu:
 *   ho_don (+TenNhanVien), khach_hang, khuyen_mai, thanhtoan, chi_tiet.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/order_model.php';

requireRole([ROLE_ADMIN, ROLE_CASHIER]);

$maHD     = trim((string)($_GET['id'] ?? ''));
$invoice  = ($maHD === '') ? null : getInvoiceForPrint($pdo, $maHD);

/* Hóa đơn không tồn tại → 404 ngay (TRƯỚC mọi output). */
if ($invoice === null) {
    http_response_code(404);
    echo '<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>404 – Không tìm thấy hóa đơn</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center" style="min-height:100vh">
    <div class="text-center">
        <h1 class="display-4 text-danger">404</h1>
        <p class="lead">Không tìm thấy hóa đơn <strong>' . htmlspecialchars($maHD, ENT_QUOTES, 'UTF-8') . '</strong>.</p>
        <a class="btn btn-primary" href="' . htmlspecialchars(BASE_URL . '/admin/pos.php', ENT_QUOTES, 'UTF-8') . '">Về trang POS</a>
    </div>
</body>
</html>';
    exit;
}

$hoDon     = $invoice['ho_don'];
$khachHang = $invoice['khach_hang'];
$khuyenMai = $invoice['khuyen_mai'];
$thanhToan = $invoice['thanhtoan'];
$chiTiet   = $invoice['chi_tiet'];

/* Tính tổng từ dòng chi tiết (không tin giá trị client). */
$subTotal = 0;
$discount = 0;
foreach ($chiTiet as $line) {
    $subTotal += (float)$line['ThanhTien'];
    $discount += (float)$line['ChietKhau'];
}
$finalTotal = (float)$hoDon['TongTien'];
$tendered   = (float)$hoDon['TienKhachTra'];
$change     = $tendered - $finalTotal;

$ngayLap = ($hoDon['NgayLap'] ?? '') !== ''
    ? date('d/m/Y H:i', strtotime($hoDon['NgayLap']))
    : '--/--/-------- --:--';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hóa đơn <?= e($hoDon['MaHD']) ?> – Biti's Huế 2</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: "Segoe UI", system-ui, Arial, sans-serif;
            background: #F4F7FB;
            color: #1F2937;
            font-size: 14px;
        }

        /* ===== Khung trang ===== */
        .print-toolbar {
            max-width: 420px; margin: 24px auto 0;
            display: flex; gap: 10px; justify-content: center;
        }
        .receipt-wrapper {
            max-width: 400px; margin: 16px auto 40px;
            background: #fff; border-radius: 12px;
            box-shadow: 0 4px 16px rgba(16,24,40,.08);
            overflow: hidden;
        }
        .receipt {
            padding: 24px 28px;
            font-family: "Courier New", Courier, monospace;
            font-size: 13px; line-height: 1.55;
        }

        /* ===== Đầu hóa đơn ===== */
        .rc-header { text-align: center; border-bottom: 2px dashed #000; padding-bottom: 10px; }
        .rc-header .company { font-weight: 700; font-size: 13px; letter-spacing: .5px; }
        .rc-header .store   { font-weight: 700; font-size: 15px; margin-top: 4px; color: #0052B4; }
        .rc-header .addr    { font-size: 12px; margin-top: 2px; }
        .rc-title { text-align: center; font-weight: 700; font-size: 15px; margin: 10px 0 6px; letter-spacing: 1px; }

        /* ===== Thông tin chung ===== */
        .rc-info { margin-bottom: 8px; }
        .rc-info .row-line { display: flex; justify-content: space-between; gap: 8px; }
        .rc-info .label { color: #444; }

        /* ===== Bảng sản phẩm ===== */
        .rc-table { width: 100%; border-collapse: collapse; margin: 8px 0; }
        .rc-table th, .rc-table td { padding: 4px 2px; font-size: 12px; text-align: left; vertical-align: top; }
        .rc-table thead th { border-bottom: 1.5px dashed #000; font-weight: 700; }
        .rc-table tbody td { border-bottom: 1px dotted #ccc; }
        .rc-table .num { text-align: right; white-space: nowrap; }
        .rc-table .sku  { font-size: 11px; word-break: break-all; }
        .rc-table .prod-name { font-size: 11px; color: #333; }

        /* ===== Tổng cộng ===== */
        .rc-totals { border-top: 2px dashed #000; padding-top: 8px; margin-top: 4px; }
        .rc-totals .row-line { display: flex; justify-content: space-between; margin: 3px 0; }
        .rc-totals .grand {
            font-size: 17px; font-weight: 700;
            border-top: 1.5px dashed #000;
            padding-top: 6px; margin-top: 6px;
        }
        .rc-totals .change { font-size: 15px; font-weight: 700; color: #198754; }

        /* ===== Chú thích ===== */
        .rc-notes {
            margin-top: 12px; padding-top: 8px;
            border-top: 2px dashed #000;
            font-size: 11px; text-align: center; color: #333;
        }
        .rc-notes .tax { font-weight: 700; margin-bottom: 4px; }
        .rc-notes .policy { margin-bottom: 6px; }
        .rc-notes .thanks  { font-weight: 700; font-size: 13px; }

        /* ===== Nút in ===== */
        .btn-print {
            background: #0052B4; color: #fff; border: none;
            padding: 10px 28px; border-radius: 8px;
            font-size: 16px; cursor: pointer;
            display: inline-flex; align-items: center; gap: 8px;
            text-decoration: none;
        }
        .btn-print:hover { background: #003D8A; color: #fff; }
        .btn-back {
            background: #fff; color: #0052B4; border: 1.5px solid #0052B4;
            padding: 10px 20px; border-radius: 8px;
            font-size: 16px; cursor: pointer;
            display: inline-flex; align-items: center; gap: 8px;
            text-decoration: none;
        }
        .btn-back:hover { background: #E8F0FE; color: #003D8A; }

        /* ===== In ấn ===== */
        @media print {
            body { background: #fff; }
            .print-toolbar { display: none !important; }
            .receipt-wrapper {
                margin: 0; padding: 0;
                max-width: none; border-radius: 0;
                box-shadow: none;
            }
            .receipt { padding: 0; }
            @page { margin: 6mm; }
        }
    </style>
</head>
<body>

<!-- Thanh công cụ (không in) -->
<div class="print-toolbar">
    <button type="button" class="btn-print" onclick="window.print()">
        <i class="bi bi-printer"></i>In hóa đơn
    </button>
    <a class="btn-back" href="<?= e(BASE_URL) ?>/admin/pos.php">
        <i class="bi bi-arrow-left"></i>Về POS
    </a>
</div>

<!-- Hóa đơn -->
<div class="receipt-wrapper">
    <div class="receipt">

        <!-- Đầu hóa đơn -->
        <div class="rc-header">
            <div class="company">CÔNG TY TNHH SX HTD BÌNH TIÊN</div>
            <div class="store">BITI'S CỬA HÀNG TIẾP THỊ HUẾ 2</div>
            <div class="addr">232 Hùng Vương, P. An Cựu, TP. Huế</div>
        </div>

        <div class="rc-title">HÓA ĐƠN BÁN HÀNG</div>

        <!-- Thông tin chung -->
        <div class="rc-info">
            <div class="row-line">
                <span class="label">Số chứng từ:</span>
                <strong><?= e($hoDon['MaHD']) ?></strong>
            </div>
            <div class="row-line">
                <span class="label">Ngày bán:</span>
                <span><?= e($ngayLap) ?></span>
            </div>
            <div class="row-line">
                <span class="label">Thu ngân:</span>
                <span><?= e($hoDon['TenNhanVien'] ?? 'N/A') ?></span>
            </div>
            <div class="row-line">
                <span class="label">Khách hàng:</span>
                <span><?= e($khachHang['HoTen'] ?? 'Khách vãng lai') ?></span>
            </div>
            <?php if ($khachHang !== null): ?>
            <div class="row-line">
                <span class="label">SĐT:</span>
                <span><?= e($khachHang['SoDienThoai']) ?></span>
            </div>
            <?php endif; ?>
            <div class="row-line">
                <span class="label">Thanh toán:</span>
                <span><?= e($thanhToan['PhuongThucTT'] ?? 'Tiền mặt') ?></span>
            </div>
        </div>

        <!-- Bảng sản phẩm -->
        <table class="rc-table">
            <thead>
                <tr>
                    <th>Mã sản phẩm</th>
                    <th class="num">Đơn giá</th>
                    <th class="num">SL</th>
                    <th class="num">CK</th>
                    <th class="num">Thành tiền</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($chiTiet as $line): ?>
                <tr>
                    <td class="sku">
                        <?= e($line['MaSKU']) ?>
                        <div class="prod-name">
                            <?= e($line['TenSP']) ?>
                            (<?= e($line['TenMau']) ?> / <?= e($line['TenKT']) ?>)
                        </div>
                    </td>
                    <td class="num"><?= number_format((float)$line['DonGia'], 0, ',', '.') ?></td>
                    <td class="num"><?= (int)$line['SoLuong'] ?></td>
                    <td class="num"><?= number_format((float)$line['ChietKhau'], 0, ',', '.') ?></td>
                    <td class="num"><?= number_format((float)$line['ThanhTien'], 0, ',', '.') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Tổng cộng -->
        <div class="rc-totals">
            <div class="row-line">
                <span>Tổng tiền:</span>
                <span><?= number_format($subTotal, 0, ',', '.') ?> ₫</span>
            </div>
            <div class="row-line">
                <span>Giảm giá:</span>
                <span><?= number_format($discount, 0, ',', '.') ?> ₫</span>
            </div>
            <div class="row-line grand">
                <span>Thành tiền:</span>
                <span><?= number_format($finalTotal, 0, ',', '.') ?> ₫</span>
            </div>
            <div class="row-line">
                <span>Tiền khách trả:</span>
                <span><?= number_format($tendered, 0, ',', '.') ?> ₫</span>
            </div>
            <div class="row-line change">
                <span>Tiền thừa:</span>
                <span><?= number_format($change, 0, ',', '.') ?> ₫</span>
            </div>
        </div>

        <!-- Chú thích -->
        <div class="rc-notes">
            <div class="tax">Bao gồm thuế GTGT 8%</div>
            <div class="policy">
                Sản phẩm được đổi trong vòng 07 ngày khi còn nguyên tem, nhãn,
                chưa qua sử dụng. Hàng giảm giá xin vui lòng không đổi trả.
            </div>
            <div class="thanks">Cảm ơn quý khách!</div>
        </div>

    </div>
</div>

</body>
</html>

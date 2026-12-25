<?php
/**
 * admin/pos.php (US15 – Sprint 3 – Lượt B: Giao diện)
 * Màn hình bán hàng tại quầy POS – quét SKU, tìm khách, tính tiền, lập hóa đơn.
 * Chỉ CV01 (Quản lý) hoặc CV02 (Thu ngân) truy cập.
 *
 * Xử lý POST:
 *   - action=check_promo     : AJAX kiểm tra mã khuyến mãi (trả JSON, trước mọi HTML).
 *   - action=create_customer : tạo nhanh KHACHHANG rồi redirect về POS.
 *   - action=create_order    : gọi createPosOrder() rồi redirect sang trang in.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/user_model.php';
require_once __DIR__ . '/../models/cart_model.php';
require_once __DIR__ . '/../models/order_model.php';
require_once __DIR__ . '/../models/product_model.php';   // searchVariantsQuick() – lưới chọn nhanh (Chặng 3)

requireRole([ROLE_ADMIN, ROLE_CASHIER]);

/* ---------- AJAX: kiểm tra mã khuyến mãi (trả JSON – trước mọi output HTML) ---------- */
if (($_POST['action'] ?? '') === 'check_promo') {
    header('Content-Type: application/json; charset=utf-8');
    $maCode     = trim((string)($_POST['ma_code'] ?? ''));
    $subtotal   = (int)($_POST['subtotal'] ?? 0);
    $variantIds = json_decode((string)($_POST['cart_variants'] ?? '[]'), true);
    if (!is_array($variantIds)) {
        $variantIds = [];
    }
    $cartItems = getProductMetaByVariants($pdo, $variantIds);
    $result    = validatePromoCode($pdo, $maCode, $subtotal, $cartItems);
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- POST: tạo nhanh khách hàng ---------- */
if (($_POST['action'] ?? '') === 'create_customer') {
    $hoTen  = trim((string)($_POST['ho_ten'] ?? ''));
    $sdt    = trim((string)($_POST['so_dien_thoai'] ?? ''));
    $diaChi = trim((string)($_POST['dia_chi'] ?? ''));

    $result = createCustomerQuick($pdo, $hoTen, $sdt, $diaChi);

    if ($result['error'] !== '') {
        $_SESSION['flash_error'] = $result['error'];
    } else {
        $_SESSION['flash_success'] = 'Đã tạo khách hàng "' . $result['ho_ten'] . '" (' . $result['ma_kh'] . ').';
        $_SESSION['pos_new_customer'] = [
            'ma_kh'         => $result['ma_kh'],
            'ho_ten'        => $result['ho_ten'],
            'so_dien_thoai' => $sdt,
        ];
    }
    header('Location: ' . BASE_URL . '/admin/pos.php');
    exit;
}

/* ---------- POST: tạo hóa đơn POS ---------- */
if (($_POST['action'] ?? '') === 'create_order') {
    $maNV         = (string)($_SESSION['ma_nv'] ?? '');
    $items        = json_decode((string)($_POST['items'] ?? '[]'), true);
    if (!is_array($items)) {
        $items = [];
    }
    $phuongThucTT = (string)($_POST['phuong_thuc_tt'] ?? '');
    $tienKhachTra = (string)($_POST['tien_khach_tra'] ?? '0');
    $maKH         = trim((string)($_POST['ma_kh'] ?? ''));
    $maCode       = trim((string)($_POST['ma_code'] ?? ''));

    $result = createPosOrder(
        $pdo,
        $maNV,
        $items,
        $phuongThucTT,
        (float)$tienKhachTra,
        ($maKH === '') ? null : $maKH,
        $maCode
    );

    if ($result['error'] !== '') {
        $_SESSION['flash_error'] = $result['error'];
        header('Location: ' . BASE_URL . '/admin/pos.php');
        exit;
    }

    // Thành công → chuyển thẳng sang trang in hóa đơn (tab mới / redirect).
    header('Location: ' . BASE_URL . '/admin/invoice_print.php?id=' . urlencode($result['ma_hd']));
    exit;
}

/* ---------- Chuẩn bị dữ liệu render ---------- */
$pageTitle    = 'Bán hàng tại quầy POS';
$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError   = $_SESSION['flash_error'] ?? '';
$newCustomer  = $_SESSION['pos_new_customer'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error'], $_SESSION['pos_new_customer']);

/* ---------- Lưới SKU chọn nhanh bên cạnh ô quét mã (Chặng 3) ----------
 * Chỉ lấy biến thể còn hàng và sản phẩm đang "Đang bán" – đọc bằng
 * searchVariantsQuick() có sẵn trong models/product_model.php (chỉ đọc).
 * JSON được nhúng vào 1 thẻ ẩn (text) thay vì attribute, tránh vỡ bởi
 * nháy kép / nháy đơn trong tên sản phẩm ("Biti's"). */
$quickSkus = [];
foreach (searchVariantsQuick($pdo) as $quickRow) {
    if ((int)$quickRow['SoLuongTon'] <= 0) {
        continue;
    }
    if (($quickRow['TrangThaiSP'] ?? '') !== PRODUCT_STATUS_SELLING) {
        continue;
    }
    $quickSkus[] = [
        'MaBienThe'   => (string)$quickRow['MaBienThe'],
        'MaSKU'       => (string)$quickRow['MaSKU'],
        'TenSP'       => (string)$quickRow['TenSP'],
        'TenMau'      => (string)$quickRow['TenMau'],
        'TenKT'       => (string)$quickRow['TenKT'],
        'GiaBan'      => (int)$quickRow['GiaBan'],
        'SoLuongTon'  => (int)$quickRow['SoLuongTon'],
    ];
}
$quickSkusJson = json_encode($quickSkus, JSON_UNESCAPED_UNICODE);

require __DIR__ . '/../includes/header_admin.php';
?>

<style>
    /* ===== POS layout ===== */
    .pos-layout { display: flex; gap: 20px; align-items: flex-start; }
    .pos-left   { flex: 2; min-width: 0; }
    .pos-right  { flex: 1; min-width: 300px; max-width: 420px; }

    .pos-card {
        background: var(--bs-card-bg, #fff);
        border-radius: var(--bs-radius-card, 12px);
        padding: 16px;
        margin-bottom: 16px;
        box-shadow: var(--bs-shadow-soft, 0 1px 3px rgba(16,24,40,.06));
        position: relative;
    }

    /* ===== Ô tìm kiếm + dropdown kết quả ===== */
    .pos-search-results {
        position: absolute; left: 16px; right: 16px; top: 100%;
        z-index: 100; background: #fff;
        border: 1px solid var(--bs-border, #E5EAF2);
        border-radius: 8px;
        box-shadow: 0 8px 24px rgba(0,0,0,.12);
        max-height: 320px; overflow-y: auto;
        margin-top: 4px;
    }
    .pos-search-item {
        padding: 10px 14px; cursor: pointer;
        border-bottom: 1px solid #F0F2F5;
    }
    .pos-search-item:last-child { border-bottom: none; }
    .pos-search-item:hover { background: #F4F7FB; }
    .pos-search-item-name { font-weight: 600; font-size: 14px; }
    .pos-search-item-meta {
        display: flex; gap: 12px; flex-wrap: wrap;
        font-size: 12px; color: var(--bs-text-muted, #6B7280); margin-top: 2px;
    }
    .pos-search-item-sku   { font-family: monospace; }
    .pos-search-item-price { color: var(--bs-primary, #0052B4); font-weight: 600; }
    .pos-search-item-stock { color: var(--bs-success, #198754); }

    /* ===== Kết quả tìm kiếm: biến thể hết hàng (Chặng A 3) ===== */
    .pos-search-item.pos-search-item--out {
        opacity: 0.68;
        cursor: not-allowed;
        background-color: #fff5f5;
    }
    .pos-search-item.pos-search-item--out:hover {
        background-color: #fff5f5;
    }
    .pos-search-item--out .pos-search-item-stock {
        color: #ffffff;
        font-size: 11px;
        font-weight: 700;
    }

    /* ===== Ô tìm kiếm: neo dropdown ngay dưới cột ô nhập ===== */
    .pos-search-field { position: relative; }
    .pos-search-field .pos-search-results { left: 0; right: 0; }

    /* ===== Bảng giỏ hàng POS ===== */
    .pos-cart-table td { vertical-align: middle; }
    .pos-qty-controls { display: flex; align-items: center; gap: 4px; justify-content: center; }
    .pos-qty-input    { width: 52px; text-align: center; }

    /* ===== Tiền thừa ===== */
    .pos-change { font-size: 1.3rem; font-weight: 700; }

    /* ===== Toast cảnh báo phía JS ===== */
    .pos-alert {
        position: fixed; top: 20px; right: 20px;
        z-index: 9999; min-width: 320px; max-width: 420px;
        box-shadow: 0 8px 24px rgba(0,0,0,.15);
    }

    @media (max-width: 991.98px) {
        .pos-layout { flex-direction: column; }
        .pos-right  { max-width: none; }
    }
</style>

<!-- Container cảnh báo phía JS -->
<div id="pos-alerts"></div>

<!-- Flash messages (server) -->
<?php if ($flashSuccess !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle me-1"></i><?= e($flashSuccess) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle me-1"></i><?= e($flashError) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<!-- Cấu hình cho pos.js (đọc qua data-*) -->
<div id="pos-config" style="display:none"
     data-base-url="<?= e(BASE_URL) ?>"
     data-search-api="<?= e(BASE_URL) ?>/api/pos_search.php"
     data-pos-url="<?= e(BASE_URL) ?>/admin/pos.php"
     <?php if ($newCustomer !== null): ?>
     data-new-customer="<?= e(json_encode($newCustomer, JSON_UNESCAPED_UNICODE)) ?>"
     <?php endif; ?>
></div>

<div class="pos-layout">


    <div class="pos-left">

        <!-- Ô quét / tìm SKU + lưới chọn nhanh (Chặng 3) -->
        <div class="pos-card pos-search-box">
            <div class="row g-3">
                <!-- Cột trái: ô quét / tìm mã SKU -->
                <div class="col-lg-4 pos-search-field">
                    <label class="form-label fw-bold mb-2" for="pos-sku-search">
                        <i class="bi bi-upc-scan me-1"></i>Quét mã sản phẩm / Tìm sản phẩm
                    </label>
                    <input type="text" id="pos-sku-search" class="form-control form-control-lg"
                           placeholder='VD: BEG005600CAM34 hoặc "sandal"...' autocomplete="off" autofocus>
                    <div id="pos-sku-results" class="pos-search-results" style="display:none"></div>
                </div>

                <!-- Cột phải: lưới sản phẩm / SKU chọn nhanh bằng click -->
                <div class="col-lg-8">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <span class="fw-bold mb-0">
                            <i class="bi bi-grid-3x3-gap me-1"></i>Gợi ý bán nhanh
                        </span>
                    </div>

                    <?php if ($quickSkus === []): ?>
                        <div class="text-muted small border rounded p-3 text-center">
                            Chưa có sản phẩm nào còn hàng để chọn nhanh.
                        </div>
                    <?php else: ?>
                        <div id="pos-quick-grid" class="pos-quick-grid">
                            <?php foreach ($quickSkus as $quickIdx => $sku): ?>
                                <button type="button"
                                        class="pos-quick-item"
                                        data-idx="<?= (int)$quickIdx ?>"
                                        title="Thêm <?= e($sku['TenSP']) ?> vào giỏ">
                                    <span class="pos-quick-name"><?= e($sku['TenSP']) ?></span>
                                    <span class="pos-quick-meta">
                                        <span class="pos-quick-variant"><?= e($sku['TenMau']) ?> · <?= e($sku['TenKT']) ?></span>
                                        <span class="pos-quick-stock">Còn <?= (int)$sku['SoLuongTon'] ?></span>
                                    </span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- JSON dữ liệu lưới chọn nhanh – đọc bằng textContent (không nhúng vào attribute). -->
            <div id="pos-quick-data" hidden><?= e($quickSkusJson) ?></div>
        </div>

        <!-- Giỏ hàng POS -->
        <div class="pos-card">
            <h6 class="fw-bold mb-3"><i class="bi bi-cart3 me-1"></i>Giỏ hàng POS</h6>

            <div id="pos-cart-empty" class="text-center text-muted py-4">
                <i class="bi bi-basket fs-1 d-block mb-2"></i>
                Chưa có sản phẩm nào. Quét mã hoặc tìm kiếm để thêm.
            </div>

            <div class="table-responsive">
                <table class="table pos-cart-table mb-0" id="pos-cart-table" style="display:none">
                    <thead>
                        <tr>
                            <th>Mã sản phẩm</th>
                            <th>Sản phẩm</th>
                            <th class="text-end">Đơn giá</th>
                            <th class="text-center" style="width:150px">Số lượng</th>
                            <th class="text-end">Thành tiền</th>
                            <th style="width:50px"></th>
                        </tr>
                    </thead>
                    <tbody id="pos-cart-body"></tbody>
                    <tfoot>
                        <tr>
                            <td colspan="4" class="text-end fw-bold">Tổng cộng:</td>
                            <td class="text-end fw-bold" id="pos-cart-total">0 ₫</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>


    <div class="pos-right">

        <!-- Khách hàng -->
        <div class="pos-card pos-customer-box">
            <h6 class="fw-bold mb-3"><i class="bi bi-person me-1"></i>Khách hàng</h6>
            <input type="text" id="pos-customer-phone" class="form-control"
                   placeholder="Nhập SĐT khách..." autocomplete="off" maxlength="15">
            <div id="pos-customer-results" class="pos-search-results" style="display:none"></div>

            <div id="pos-customer-info" class="mt-2">
                <span class="text-muted"><i class="bi bi-person me-1"></i>Khách vãng lai</span>
            </div>

            <button type="button" id="btn-quick-customer"
                    class="btn btn-sm btn-outline-primary mt-2 w-100">
                <i class="bi bi-person-plus me-1"></i>Tạo nhanh khách hàng
            </button>
        </div>

        <!-- Khuyến mãi -->
        <div class="pos-card">
            <h6 class="fw-bold mb-3"><i class="bi bi-tags me-1"></i>Khuyến mãi</h6>
            <div class="input-group">
                <input type="text" id="pos-promo-code" class="form-control"
                       placeholder="Nhập mã KM..." maxlength="50" autocomplete="off">
                <button type="button" id="btn-apply-promo" class="btn btn-outline-primary">Áp dụng</button>
            </div>
            <div id="pos-promo-result" class="mt-2 small"></div>
        </div>

        <!-- Tổng tiền -->
        <div class="pos-card">
            <div class="d-flex justify-content-between mb-1">
                <span>Tổng tiền:</span>
                <span id="pos-subtotal">0 ₫</span>
            </div>
            <div class="d-flex justify-content-between mb-1">
                <span>Giảm giá:</span>
                <span id="pos-discount" class="text-danger">0 ₫</span>
            </div>
            <hr class="my-2">
            <div class="d-flex justify-content-between fw-bold fs-5">
                <span>Thành tiền:</span>
                <span id="pos-final-total" class="text-primary">0 ₫</span>
            </div>
        </div>

        <!-- Thanh toán -->
        <div class="pos-card">
            <h6 class="fw-bold mb-3"><i class="bi bi-credit-card me-1"></i>Thanh toán</h6>

            <label class="form-label" for="pos-payment-method">Phương thức</label>
            <select id="pos-payment-method" class="form-select mb-3">
                <option value="Tiền mặt">Tiền mặt</option>
                <option value="Chuyển khoản">Chuyển khoản</option>
            </select>

            <div id="pos-cash-section">
                <label class="form-label" for="pos-tendered">Tiền khách trả</label>
                <input type="number" id="pos-tendered" class="form-control form-control-lg"
                       min="0" step="1000" placeholder="0" value="">
                <div id="pos-change" class="pos-change mt-2 text-success">
                    Tiền thừa: 0 ₫
                </div>
            </div>
        </div>

        <!-- Nút thanh toán -->
        <form id="pos-order-form" method="POST" autocomplete="off">
            <input type="hidden" name="action" value="create_order">
            <input type="hidden" name="items" id="pos-items-json" value="[]">
            <input type="hidden" name="ma_kh" id="pos-ma-kh" value="">
            <input type="hidden" name="ma_code" id="pos-ma-code" value="">
            <input type="hidden" name="phuong_thuc_tt" id="pos-payment-hidden" value="Tiền mặt">
            <input type="hidden" name="tien_khach_tra" id="pos-tendered-hidden" value="0">
            <button type="submit" id="btn-checkout" class="btn btn-bitis btn-lg w-100" disabled>
                <i class="bi bi-cash-coin me-2"></i>Thanh toán
            </button>
        </form>
    </div>
</div>

<!-- ===== Modal tạo nhanh khách hàng ===== -->
<div class="modal fade" id="modalQuickCustomer" tabindex="-1" aria-labelledby="modalQuickCustomerLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" autocomplete="off">
                <input type="hidden" name="action" value="create_customer">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalQuickCustomerLabel">
                        <i class="bi bi-person-plus me-2"></i>Tạo nhanh khách hàng
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label" for="qc-ho-ten">Họ tên <span class="text-danger">*</span></label>
                        <input type="text" id="qc-ho-ten" name="ho_ten" class="form-control"
                               required maxlength="100" placeholder="VD: Nguyễn Văn A">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="qc-sdt">Số điện thoại <span class="text-danger">*</span></label>
                        <input type="text" id="qc-sdt" name="so_dien_thoai" class="form-control"
                               required maxlength="15" pattern="0[0-9]{9,10}"
                               placeholder="VD: 0905123456">
                        <div class="form-text">Bắt buộc – dùng để tìm khách ở lần sau.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="qc-dia-chi">Địa chỉ</label>
                        <input type="text" id="qc-dia-chi" name="dia_chi" class="form-control"
                               maxlength="255" placeholder="VD: 123 Lê Lợi, TP. Huế">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-bitis">
                        <i class="bi bi-check-lg me-1"></i>Tạo khách hàng
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="<?= e(BASE_URL) ?>/assets/js/pos.js"></script>
<script>
/**
 * admin/pos.php – Đồng bộ trạng thái hết hàng ở kết quả tìm kiếm (Chặng A 3).
 * api/pos_search.php trả cả biến thể SoLuongTon <= 0; pos.js render "Còn 0 đôi"
 * → đổi thành badge đỏ "Hết hàng", làm mờ dòng và chặn click thêm vào giỏ.
 */
(function () {
    'use strict';

    var resultsBox = document.getElementById('pos-sku-results');
    if (!resultsBox) { return; }

    function normalizeText(value) {
        return String(value || '').replace(/\s+/g, ' ').trim();
    }

    function showOutOfStockToast() {
        var alertBox = document.getElementById('pos-alerts');
        if (!alertBox) { return; }

        var alertDiv = document.createElement('div');
        alertDiv.className = 'alert alert-danger alert-dismissible fade show pos-alert';
        alertDiv.setAttribute('role', 'alert');

        var msg = document.createElement('span');
        msg.textContent = 'Sản phẩm đã hết hàng – không thể thêm vào giỏ.';
        alertDiv.appendChild(msg);

        var closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'btn-close';
        closeBtn.setAttribute('data-bs-dismiss', 'alert');
        closeBtn.setAttribute('aria-label', 'Đóng');
        alertDiv.appendChild(closeBtn);

        alertBox.appendChild(alertDiv);
        window.setTimeout(function () {
            if (alertDiv.parentNode) { alertDiv.parentNode.removeChild(alertDiv); }
        }, 4000);
    }

    function markOutOfStockResults() {
        var items = resultsBox.querySelectorAll('.pos-search-item[data-idx]');
        Array.prototype.forEach.call(items, function (item) {
            if (item.getAttribute('data-het-hang') === '1') { return; }

            var stockEl = item.querySelector('.pos-search-item-stock');
            if (!stockEl) { return; }

            var match = normalizeText(stockEl.textContent).match(/^Còn\s+(-?\d+)\s+đôi$/);
            if (!match || parseInt(match[1], 10) > 0) { return; }

            item.setAttribute('data-het-hang', '1');
            item.classList.add('pos-search-item--out');
            item.setAttribute('title', 'Hết hàng – không thể thêm vào giỏ');
            stockEl.className = 'pos-search-item-stock badge rounded-pill text-bg-danger';
            stockEl.textContent = 'Hết hàng';
        });
    }

    // Chặn click vào kết quả hết hàng trước listener thêm giỏ của pos.js.
    resultsBox.addEventListener('click', function (event) {
        var target = event.target;
        var item = (target && target.closest)
            ? target.closest('.pos-search-item[data-idx]')
            : null;
        if (!item || item.getAttribute('data-het-hang') !== '1') { return; }

        event.preventDefault();
        event.stopPropagation();
        showOutOfStockToast();
    }, true);

    if (typeof MutationObserver !== 'undefined') {
        new MutationObserver(markOutOfStockResults).observe(resultsBox, {
            childList: true,
            subtree: true,
            characterData: true
        });
    }
    markOutOfStockResults();
})();
</script>

<?php require __DIR__ . '/../includes/footer_admin.php'; ?>

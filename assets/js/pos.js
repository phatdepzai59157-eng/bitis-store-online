/**
 * assets/js/pos.js (US15 – Sprint 3 – Lượt B)
 * Màn hình bán hàng tại quầy POS – dùng cho admin/pos.php.
 *
 *   1. Quét / tìm mã SKU hoặc tên giày → gọi api/pos_search.php?type=sku,
 *      bấm chọn để thêm vào bảng giỏ hàng POS (tăng / giảm số lượng,
 *      không vượt SoLuongTon, nút xóa dòng).
 *      Kèm lưới SKU chọn nhanh render sẵn trong admin/pos.php – bấm 1 ô
 *      sản phẩm ngay bên cạnh ô tìm kiếm là thêm vào giỏ (Chặng 3).
 *   2. Nhập SĐT khách → gọi api/pos_search.php?type=customer để hiện tên
 *      khách hàng (hoặc bấm "Tạo nhanh" → modal POST tạo KHACHHANG mới);
 *      bỏ trống = "Khách vãng lai".
 *   3. Nhập mã khuyến mãi → AJAX kiểm tra & tính giảm giá theo LoaiGiam.
 *   4. Nhập "Tiền khách trả" (Tiền mặt) → tự tính & hiển thị "Tiền thừa
 *      trả khách" ngay lập tức; chặn submit nếu tiền khách trả < tổng tiền.
 *
 * Không dùng thư viện ngoài (JS thuần theo AGENTS.md).
 */
(function () {
    'use strict';

    /* ============================================================
     * 0. ĐỌC CẤU HÌNH + DOM
     * ============================================================ */
    var cfg = document.getElementById('pos-config');
    var baseUrl   = (cfg && cfg.getAttribute('data-base-url'))   || '/bitis-store-online';
    var searchApi = (cfg && cfg.getAttribute('data-search-api')) || (baseUrl + '/api/pos_search.php');
    var posUrl    = (cfg && cfg.getAttribute('data-pos-url'))    || (baseUrl + '/admin/pos.php');

    // Khách vừa tạo nhanh (server gửi lại qua data-new-customer).
    var newCustomerRaw = cfg ? cfg.getAttribute('data-new-customer') : null;

    var el = {
        skuSearch:      document.getElementById('pos-sku-search'),
        skuResults:     document.getElementById('pos-sku-results'),
        quickGrid:      document.getElementById('pos-quick-grid'),
        quickData:      document.getElementById('pos-quick-data'),
        cartBody:       document.getElementById('pos-cart-body'),
        cartEmpty:      document.getElementById('pos-cart-empty'),
        cartTable:      document.getElementById('pos-cart-table'),
        cartTotal:      document.getElementById('pos-cart-total'),
        customerPhone:  document.getElementById('pos-customer-phone'),
        customerResults:document.getElementById('pos-customer-results'),
        customerInfo:   document.getElementById('pos-customer-info'),
        promoCode:      document.getElementById('pos-promo-code'),
        promoResult:    document.getElementById('pos-promo-result'),
        paymentMethod:  document.getElementById('pos-payment-method'),
        cashSection:    document.getElementById('pos-cash-section'),
        tenderedInput:  document.getElementById('pos-tendered'),
        changeDisplay:  document.getElementById('pos-change'),
        subtotal:       document.getElementById('pos-subtotal'),
        discount:       document.getElementById('pos-discount'),
        finalTotal:     document.getElementById('pos-final-total'),
        checkoutBtn:    document.getElementById('btn-checkout'),
        orderForm:      document.getElementById('pos-order-form'),
        itemsJson:      document.getElementById('pos-items-json'),
        maKh:           document.getElementById('pos-ma-kh'),
        maCode:         document.getElementById('pos-ma-code'),
        paymentHidden:  document.getElementById('pos-payment-hidden'),
        tenderedHidden: document.getElementById('pos-tendered-hidden'),
        alertBox:       document.getElementById('pos-alerts')
    };

    /* ============================================================
     * 1. TRẠNG THÁI
     * ============================================================ */
    // Giỏ hàng POS: [{ma_bien_the, ma_sku, ten_sp, ten_mau, ten_kt,
    //                 gia_ban, so_luong_ton, so_luong}]
    var cart = [];
    // Khách đang chọn (null = khách vãng lai).
    var selectedCustomer = null;
    // Mã KM đang áp dụng (null = không có).
    // {ma_code, loai_giam: 'PhanTram'|'SoTien', gia_tri_giam}
    var appliedPromo = null;
    var discountAmount = 0;

    // Cache kết quả dropdown (bấm chọn đọc theo chỉ số data-idx).
    // KHÔNG nhúng JSON vào attribute dạng đơn '' vì tên sản phẩm có dấu
    // nháy đơn "Biti's" sẽ làm vỡ attribute → JSON.parse lỗi → bấm không thêm được.
    var skuCache       = [];
    var customerCache  = [];

    // Lưới SKU chọn nhanh (server render trong admin/pos.php – Chặng 3):
    // JSON đọc từ textContent của #pos-quick-data, bấm ô → data-idx → addToCart.
    var quickCache     = [];

    /* ============================================================
     * 2. TIỆN ÍCH
     * ============================================================ */
    function formatVND(n) {
        return Number(n).toLocaleString('vi-VN') + ' ₫';
    }

    function debounce(fn, ms) {
        var timer;
        return function () {
            var args = arguments;
            var ctx  = this;
            clearTimeout(timer);
            timer = setTimeout(function () { fn.apply(ctx, args); }, ms);
        };
    }

    function escapeHtml(s) {
        var d = document.createElement('div');
        d.textContent = String(s);
        return d.innerHTML;
    }

    function showAlert(message, type) {
        if (!el.alertBox) { return; }
        var div = document.createElement('div');
        div.className = 'alert alert-' + (type || 'info') + ' alert-dismissible fade show pos-alert';
        div.setAttribute('role', 'alert');
        div.innerHTML = escapeHtml(message)
            + '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>';
        el.alertBox.appendChild(div);
        setTimeout(function () {
            if (div.parentNode) { div.parentNode.removeChild(div); }
        }, 5000);
    }

    /** Tổng tiền trước khuyến mãi. */
    function getSubtotal() {
        return cart.reduce(function (sum, item) {
            return sum + item.gia_ban * item.so_luong;
        }, 0);
    }

    /** Tính lại giảm giá theo appliedPromo (capped tại subtotal). */
    function calcDiscount(subtotal) {
        if (!appliedPromo || subtotal <= 0) { return 0; }
        var d;
        if (appliedPromo.loai_giam === 'PhanTram') {
            d = Math.round(subtotal * appliedPromo.gia_tri_giam / 100);
        } else { // SoTien
            d = appliedPromo.gia_tri_giam;
        }
        return Math.min(d, subtotal);
    }

    /* ============================================================
     * 3. TÌM KIẾM SKU (US14)
     * ============================================================ */
    var doSearchSku = debounce(function () {
        var q = el.skuSearch.value.trim();
        if (q === '') {
            el.skuResults.style.display = 'none';
            el.skuResults.innerHTML = '';
            return;
        }
        fetch(searchApi + '?type=sku&q=' + encodeURIComponent(q))
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.success || !Array.isArray(data.items) || data.items.length === 0) {
                    skuCache = [];
                    el.skuResults.innerHTML =
                        '<div class="pos-search-item text-muted">Không tìm thấy sản phẩm.</div>';
                    el.skuResults.style.display = 'block';
                    return;
                }
                skuCache = data.items;
                var html = '';
                data.items.forEach(function (item, idx) {
                    html += '<div class="pos-search-item" data-idx="' + idx + '">'
                        + '<div class="pos-search-item-name">' + escapeHtml(item.TenSP) + '</div>'
                        + '<div class="pos-search-item-meta">'
                        + '<span class="pos-search-item-sku">' + escapeHtml(item.MaSKU) + '</span>'
                        + '<span class="pos-search-item-price">' + formatVND(item.GiaBan) + '</span>'
                        + '<span class="pos-search-item-stock">Còn ' + item.SoLuongTon + ' đôi</span>'
                        + '</div></div>';
                });
                el.skuResults.innerHTML = html;
                el.skuResults.style.display = 'block';
            })
            .catch(function () {
                el.skuResults.innerHTML =
                    '<div class="pos-search-item text-danger">Lỗi kết nối. Vui lòng thử lại.</div>';
                el.skuResults.style.display = 'block';
            });
    }, 300);

    /* ============================================================
     * 4. GIỎ HÀNG POS
     * ============================================================ */
    function addToCart(item) {
        // item: {ma_bien_the, ma_sku, ten_sp, ten_mau, ten_kt, gia_ban, so_luong_ton}
        var existing = null;
        for (var i = 0; i < cart.length; i++) {
            if (cart[i].ma_bien_the === item.ma_bien_the) { existing = cart[i]; break; }
        }

        if (existing) {
            if (existing.so_luong >= existing.so_luong_ton) {
                showAlert('Sản phẩm "' + item.ten_sp + '" chỉ còn ' + existing.so_luong_ton + ' đôi trong kho.', 'warning');
                return;
            }
            existing.so_luong++;
        } else {
            if (item.so_luong_ton < 1) {
                showAlert('Sản phẩm "' + item.ten_sp + '" đã hết hàng.', 'danger');
                return;
            }
            cart.push({
                ma_bien_the:  item.ma_bien_the,
                ma_sku:       item.ma_sku,
                ten_sp:       item.ten_sp,
                ten_mau:      item.ten_mau,
                ten_kt:       item.ten_kt,
                gia_ban:      item.gia_ban,
                so_luong_ton: item.so_luong_ton,
                so_luong:     1
            });
        }
        renderCart();
        updateTotals();
    }

    function renderCart() {
        if (cart.length === 0) {
            el.cartBody.innerHTML  = '';
            el.cartTable.style.display = 'none';
            el.cartEmpty.style.display = 'block';
            return;
        }
        el.cartTable.style.display  = 'table';
        el.cartEmpty.style.display  = 'none';

        var html = '';
        cart.forEach(function (item, i) {
            var lineTotal = item.gia_ban * item.so_luong;
            html += '<tr>'
                + '<td class="text-nowrap"><code>' + escapeHtml(item.ma_sku) + '</code></td>'
                + '<td>'
                +   '<div class="fw-semibold">' + escapeHtml(item.ten_sp) + '</div>'
                +   '<small class="text-muted">' + escapeHtml(item.ten_mau) + ' / size ' + escapeHtml(item.ten_kt) + '</small>'
                + '</td>'
                + '<td class="text-end text-nowrap">' + formatVND(item.gia_ban) + '</td>'
                + '<td class="text-center">'
                +   '<div class="pos-qty-controls">'
                +     '<button type="button" class="btn btn-sm btn-outline-secondary" data-action="decrease" data-index="' + i + '" title="Giảm">&minus;</button>'
                +     '<input type="number" class="form-control form-control-sm pos-qty-input" data-index="' + i + '"'
                +       ' value="' + item.so_luong + '" min="1" max="' + item.so_luong_ton + '">'
                +     '<button type="button" class="btn btn-sm btn-outline-secondary" data-action="increase" data-index="' + i + '" title="Tăng">+</button>'
                +   '</div>'
                +   '<small class="text-muted">Tối đa ' + item.so_luong_ton + '</small>'
                + '</td>'
                + '<td class="text-end text-nowrap fw-semibold">' + formatVND(lineTotal) + '</td>'
                + '<td class="text-center">'
                +   '<button type="button" class="btn btn-sm btn-outline-danger" data-action="remove" data-index="' + i + '" title="Xóa dòng">'
                +     '<i class="bi bi-trash"></i>'
                +   '</button>'
                + '</td>'
                + '</tr>';
        });
        el.cartBody.innerHTML = html;
    }

    function updateTotals() {
        var subtotal   = getSubtotal();
        discountAmount = calcDiscount(subtotal);
        var finalTotal = subtotal - discountAmount;
        if (finalTotal < 0) { finalTotal = 0; }

        el.subtotal.textContent   = formatVND(subtotal);
        el.discount.textContent   = formatVND(discountAmount);
        el.finalTotal.textContent = formatVND(finalTotal);
        el.cartTotal.textContent  = formatVND(subtotal);

        updateChange(finalTotal);
        validateForm(finalTotal);
    }

    function updateChange(finalTotal) {
        var method = el.paymentMethod.value;

        if (method === 'Chuyển khoản') {
            // Chuyển khoản: tiền khách trả = tổng tiền (không có tiền thừa).
            el.tenderedInput.value  = finalTotal;
            el.changeDisplay.textContent = 'Tiền thừa: ' + formatVND(0);
            el.changeDisplay.className   = 'pos-change text-success';
            el.tenderedHidden.value = finalTotal;
            return;
        }

        var tendered = parseFloat(el.tenderedInput.value);
        if (isNaN(tendered) || tendered < 0) { tendered = 0; }
        var change = tendered - finalTotal;

        el.changeDisplay.textContent = 'Tiền thừa: ' + formatVND(Math.max(0, change));
        el.changeDisplay.className   = 'pos-change ' + (change >= 0 ? 'text-success' : 'text-danger');
        el.tenderedHidden.value = tendered;
    }

    function validateForm(finalTotal) {
        var hasItems = cart.length > 0;
        var method   = el.paymentMethod.value;
        var tendered = parseFloat(el.tenderedInput.value);
        if (isNaN(tendered) || tendered < 0) { tendered = 0; }

        var valid = hasItems;
        // Tiền mặt: chặn submit nếu tiền khách trả < tổng tiền.
        if (method === 'Tiền mặt' && tendered < finalTotal) {
            valid = false;
        }
        el.checkoutBtn.disabled = !valid;
    }

    /* ============================================================
     * 5. KHÁCH HÀNG (US14)
     * ============================================================ */
    var doSearchCustomer = debounce(function () {
        var phone = el.customerPhone.value.trim();
        if (phone === '') {
            clearCustomer();
            el.customerResults.style.display = 'none';
            el.customerResults.innerHTML = '';
            return;
        }
        fetch(searchApi + '?type=customer&phone=' + encodeURIComponent(phone))
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.success || !Array.isArray(data.items) || data.items.length === 0) {
                    customerCache = [];
                    el.customerResults.innerHTML =
                        '<div class="pos-search-item text-muted">Không tìm thấy khách hàng. Bấm "Tạo nhanh" nếu là khách mới.</div>';
                    el.customerResults.style.display = 'block';
                    return;
                }
                customerCache = data.items;
                var html = '';
                data.items.forEach(function (item, idx) {
                    html += '<div class="pos-search-item" data-idx="' + idx + '">'
                        + '<div class="pos-search-item-name">' + escapeHtml(item.HoTen) + '</div>'
                        + '<div class="pos-search-item-meta">'
                        + '<span>' + escapeHtml(item.SoDienThoai) + '</span>'
                        + '</div></div>';
                });
                el.customerResults.innerHTML = html;
                el.customerResults.style.display = 'block';
            })
            .catch(function () {
                el.customerResults.innerHTML =
                    '<div class="pos-search-item text-danger">Lỗi kết nối. Vui lòng thử lại.</div>';
                el.customerResults.style.display = 'block';
            });
    }, 300);

    function selectCustomer(c) {
        // c: {ma_kh, ho_ten, so_dien_thoai, dia_chi?}
        selectedCustomer = c;
        el.customerInfo.innerHTML =
            '<span class="fw-semibold text-primary"><i class="bi bi-person-check me-1"></i>'
            + escapeHtml(c.ho_ten) + '</span>'
            + '<br><small class="text-muted">' + escapeHtml(c.so_dien_thoai)
            + (c.dia_chi ? ' – ' + escapeHtml(c.dia_chi) : '') + '</small>'
            + ' <button type="button" class="btn btn-sm btn-link text-danger p-0 ms-1" id="btn-clear-customer" title="Bỏ chọn khách">'
            + '<i class="bi bi-x-circle"></i> Bỏ chọn</button>';
        el.maKh.value = c.ma_kh;
        el.customerPhone.value = c.so_dien_thoai;

        var btnClear = document.getElementById('btn-clear-customer');
        if (btnClear) {
            btnClear.addEventListener('click', clearCustomer);
        }
    }

    function clearCustomer() {
        selectedCustomer = null;
        el.customerInfo.innerHTML =
            '<span class="text-muted"><i class="bi bi-person me-1"></i>Khách vãng lai</span>';
        el.maKh.value = '';
        el.customerPhone.value = '';
    }

    /* ============================================================
     * 6. KHUYẾN MÃI (AJAX tới pos.php?action=check_promo)
     * ============================================================ */
    function applyPromo() {
        var code = el.promoCode.value.trim();
        if (code === '') {
            appliedPromo = null;
            discountAmount = 0;
            el.promoResult.innerHTML = '';
            el.maCode.value = '';
            updateTotals();
            return;
        }

        var subtotal = getSubtotal();
        if (subtotal <= 0) {
            showAlert('Thêm sản phẩm vào giỏ trước khi áp dụng mã khuyến mãi.', 'warning');
            return;
        }

        var fd = new FormData();
        fd.append('action', 'check_promo');
        fd.append('ma_code', code);
        fd.append('subtotal', subtotal);
        fd.append('cart_variants', JSON.stringify(cart.map(function (item) {
            return item.ma_bien_the;
        })));

        fetch(posUrl, { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.valid) {
                    appliedPromo = {
                        ma_code:      code,
                        loai_giam:    data.promo.LoaiGiam,
                        gia_tri_giam: data.promo.GiaTriGiam
                    };
                    el.maCode.value = code;
                    el.promoResult.innerHTML =
                        '<span class="text-success"><i class="bi bi-check-circle me-1"></i>'
                        + escapeHtml(data.message || 'Áp dụng thành công!')
                        + ' – Giảm ' + formatVND(data.discount_amount) + '</span>';
                } else {
                    appliedPromo = null;
                    discountAmount = 0;
                    el.maCode.value = '';
                    el.promoResult.innerHTML =
                        '<span class="text-danger"><i class="bi bi-x-circle me-1"></i>'
                        + escapeHtml(data.message) + '</span>';
                }
                updateTotals();
            })
            .catch(function () {
                showAlert('Lỗi kết nối khi kiểm tra mã khuyến mãi.', 'danger');
            });
    }

    /* ============================================================
     * 7. SỰ KIỆN
     * ============================================================ */

    // --- Tìm SKU ---
    el.skuSearch.addEventListener('input', doSearchSku);

    el.skuResults.addEventListener('click', function (e) {
        var node = e.target.closest('[data-idx]');
        if (!node) { return; }
        var idx  = parseInt(node.getAttribute('data-idx'), 10);
        var item = skuCache[idx];
        if (!item) { return; }

        addToCart({
            ma_bien_the:  item.MaBienThe,
            ma_sku:       item.MaSKU,
            ten_sp:       item.TenSP,
            ten_mau:      item.TenMau,
            ten_kt:       item.TenKT,
            gia_ban:      item.GiaBan,
            so_luong_ton: item.SoLuongTon
        });
        el.skuSearch.value = '';
        el.skuResults.innerHTML = '';
        el.skuResults.style.display = 'none';
        el.skuSearch.focus();
    });

    // --- Lưới SKU chọn nhanh: bấm ô sản phẩm để thêm vào giỏ (Chặng 3) ---
    if (el.quickGrid) {
        el.quickGrid.addEventListener('click', function (e) {
            var node = e.target.closest('[data-idx]');
            if (!node) { return; }
            var idx  = parseInt(node.getAttribute('data-idx'), 10);
            var item = quickCache[idx];
            if (!item) { return; }

            addToCart({
                ma_bien_the:  item.MaBienThe,
                ma_sku:       item.MaSKU,
                ten_sp:       item.TenSP,
                ten_mau:      item.TenMau,
                ten_kt:       item.TenKT,
                gia_ban:      item.GiaBan,
                so_luong_ton: item.SoLuongTon
            });
            el.skuSearch.value = '';
            el.skuResults.innerHTML = '';
            el.skuResults.style.display = 'none';
        });
    }

    // --- Tìm khách ---
    el.customerPhone.addEventListener('input', doSearchCustomer);

    el.customerResults.addEventListener('click', function (e) {
        var node = e.target.closest('[data-idx]');
        if (!node) { return; }
        var idx = parseInt(node.getAttribute('data-idx'), 10);
        var raw = customerCache[idx];
        if (!raw) { return; }

        // API trả key PascalCase (MaKH/HoTen/SoDienThoai/DiaChi) còn
        // selectCustomer đọc key snake_case → chuẩn hoá tại đây để
        // không hiển thị "undefined".
        selectCustomer({
            ma_kh:         raw.MaKH,
            ho_ten:        raw.HoTen,
            so_dien_thoai: raw.SoDienThoai,
            dia_chi:       raw.DiaChi || ''
        });
        el.customerResults.innerHTML = '';
        el.customerResults.style.display = 'none';
    });

    // --- Giỏ hàng: tăng / giảm / xóa / nhập tay ---
    el.cartBody.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-action]');
        if (!btn) { return; }
        var action = btn.getAttribute('data-action');
        var idx    = parseInt(btn.getAttribute('data-index'), 10);
        if (isNaN(idx) || !cart[idx]) { return; }

        if (action === 'decrease') {
            if (cart[idx].so_luong > 1) { cart[idx].so_luong--; }
        } else if (action === 'increase') {
            if (cart[idx].so_luong < cart[idx].so_luong_ton) {
                cart[idx].so_luong++;
            } else {
                showAlert('Chỉ còn ' + cart[idx].so_luong_ton + ' đôi "' + cart[idx].ten_sp + '" trong kho.', 'warning');
            }
        } else if (action === 'remove') {
            cart.splice(idx, 1);
        }
        renderCart();
        updateTotals();
    });

    el.cartBody.addEventListener('change', function (e) {
        if (!e.target.classList || !e.target.classList.contains('pos-qty-input')) { return; }
        var idx = parseInt(e.target.getAttribute('data-index'), 10);
        if (isNaN(idx) || !cart[idx]) { return; }

        var val = parseInt(e.target.value, 10);
        if (isNaN(val) || val < 1) { val = 1; }
        if (val > cart[idx].so_luong_ton) {
            val = cart[idx].so_luong_ton;
            showAlert('Chỉ còn ' + val + ' đôi "' + cart[idx].ten_sp + '" trong kho.', 'warning');
        }
        cart[idx].so_luong = val;
        renderCart();
        updateTotals();
    });

    // --- Phương thức thanh toán ---
    el.paymentMethod.addEventListener('change', function () {
        el.cashSection.style.display = (el.paymentMethod.value === 'Tiền mặt') ? 'block' : 'none';
        el.paymentHidden.value = el.paymentMethod.value;
        updateTotals();
    });

    // --- Tiền khách trả → tính tiền thừa ngay lập tức ---
    el.tenderedInput.addEventListener('input', function () {
        var subtotal   = getSubtotal();
        var finalTotal = subtotal - discountAmount;
        if (finalTotal < 0) { finalTotal = 0; }
        updateChange(finalTotal);
        validateForm(finalTotal);
    });

    // --- Áp dụng mã khuyến mãi ---
    document.getElementById('btn-apply-promo').addEventListener('click', applyPromo);
    el.promoCode.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); applyPromo(); }
    });

    // --- Modal tạo nhanh khách hàng ---
    document.getElementById('btn-quick-customer').addEventListener('click', function () {
        var modalEl = document.getElementById('modalQuickCustomer');
        if (modalEl && typeof bootstrap !== 'undefined') {
            new bootstrap.Modal(modalEl).show();
        }
    });

    // --- Submit: serialize giỏ hàng JSON trước khi POST ---
    el.orderForm.addEventListener('submit', function () {
        el.itemsJson.value = JSON.stringify(cart.map(function (item) {
            return { ma_bien_the: item.ma_bien_the, so_luong: item.so_luong };
        }));
        // Đảm bảo hidden fields đồng bộ lần cuối.
        el.paymentHidden.value  = el.paymentMethod.value;
        var subtotal   = getSubtotal();
        var finalTotal = subtotal - discountAmount;
        if (finalTotal < 0) { finalTotal = 0; }
        var tendered = parseFloat(el.tenderedInput.value);
        if (isNaN(tendered) || tendered < 0) { tendered = 0; }
        if (el.paymentMethod.value === 'Chuyển khoản') { tendered = finalTotal; }
        el.tenderedHidden.value = tendered;
    });

    // --- Đóng dropdown khi bấm ra ngoài ---
    document.addEventListener('click', function (e) {
        if (!e.target.closest('.pos-search-box')) {
            el.skuResults.style.display = 'none';
        }
        if (!e.target.closest('.pos-customer-box')) {
            el.customerResults.style.display = 'none';
        }
    });

    /* ============================================================
     * 8. KHỞI TẠO
     * ============================================================ */
    // Đọc dữ liệu lưới SKU chọn nhanh (JSON trong thẻ ẩn #pos-quick-data).
    if (el.quickData) {
        try {
            var parsedQuick = JSON.parse(el.quickData.textContent || '[]');
            if (Array.isArray(parsedQuick)) {
                quickCache = parsedQuick;
            }
        } catch (err) {
            quickCache = [];   // Dữ liệu hỏng → lưới bấm không thêm, phần còn lại vẫn chạy.
        }
    }

    // Tự chọn khách vừa tạo nhanh (server redirect về kèm data-new-customer).
    if (newCustomerRaw) {
        try {
            var nc = JSON.parse(newCustomerRaw);
            if (nc && nc.ma_kh) { selectCustomer(nc); }
        } catch (err) { /* bỏ qua dữ liệu hỏng */ }
    }

    renderCart();
    updateTotals();
    el.skuSearch.focus();
})();

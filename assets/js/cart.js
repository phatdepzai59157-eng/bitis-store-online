/**
 * assets/js/cart.js (US06 + US07)
 * Giỏ hàng trực tuyến – dùng chung cho client/product_detail.php và client/cart.php.
 *
 *   1. Bấm "Thêm vào giỏ hàng" (product_detail) → POST api/cart_action.php (action=add),
 *      cập nhật badge giỏ hàng trên navbar, hiện thông báo ngay tại trang.
 *   2. Bấm tăng / giảm / xóa trên trang giỏ hàng → action=update / remove,
 *      cập nhật thành tiền từng dòng, tổng tạm tính và badge.
 *   3. Vượt tồn kho → hiện thông báo lỗi NGAY (kiểm phía client) và server
 *      cũng chặn lại lần nữa (transaction trong models/cart_model.php).
 *   4. US07: nút "Áp dụng mã" → POST api/apply_promo.php, hiện số tiền giảm,
 *      tổng tiền thanh toán mới, hoặc thông báo lỗi đỏ (mã hết hạn / sai).
 *      Đổi số lượng / xóa dòng → tự tính lại khuyến mãi đang áp dụng.
 *
 * Không dùng thư viện ngoài (JS thuần theo AGENTS.md).
 */
(function () {
    'use strict';

    var body = document.body;
    var baseUrl = body.getAttribute('data-base-url') || '/bitis-store-online';
    var apiUrl = body.getAttribute('data-cart-api') || (baseUrl + '/api/cart_action.php');
    var promoApiUrl = body.getAttribute('data-promo-api') || (baseUrl + '/api/apply_promo.php');

    /* ============================================================
     * 0. Tiện ích chung
     * ============================================================ */

    /** Định dạng tiền giống helpers.php → formatVND(): "899.000 ₫". */
    function formatVND(amount) {
        var value = Math.round(Number(amount) || 0);
        var grouped;
        try {
            grouped = new Intl.NumberFormat('vi-VN').format(value);
        } catch (err) {
            grouped = String(value).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        }
        return grouped + ' ₫';
    }

    /** Cập nhật badge số lượng trên navbar (tạo mới nếu chưa có). */
    function updateCartBadge(count) {
        var link = document.getElementById('cart_link');
        if (!link) {
            return;
        }
        var badge = document.getElementById('cart_badge');
        count = Number(count) || 0;

        if (count <= 0) {
            if (badge) {
                badge.parentNode.removeChild(badge);
            }
            return;
        }
        if (!badge) {
            badge = document.createElement('span');
            badge.id = 'cart_badge';
            badge.className = 'cart-badge';
            link.appendChild(badge);
        }
        badge.textContent = String(count);
    }

    /** Đẩy thông báo vào 1 container (textContent – an toàn XSS). */
    function renderAlert(container, type, text, withCartLink) {
        if (!container) {
            return;
        }
        container.innerHTML = '';

        var box = document.createElement('div');
        box.className = 'alert alert-' + type + ' py-2 mb-0';
        box.setAttribute('role', 'alert');
        box.appendChild(document.createTextNode(text));

        if (withCartLink) {
            box.appendChild(document.createTextNode(' '));
            var link = document.createElement('a');
            link.href = baseUrl + '/client/cart.php';
            link.className = 'alert-link fw-semibold';
            link.textContent = 'Xem giỏ hàng';
            box.appendChild(link);
        }

        container.appendChild(box);
    }

    /** Gọi 1 endpoint POST (form-url-encoded) → Promise<payload|null>. */
    function postJson(url, fields) {
        var encoded = [];
        Object.keys(fields).forEach(function (key) {
            encoded.push(encodeURIComponent(key) + '=' + encodeURIComponent(fields[key]));
        });

        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: encoded.join('&')
        })
            .then(function (response) {
                return response.json().catch(function () {
                    return {
                        success: false,
                        message: 'Phản hồi không hợp lệ từ máy chủ. Vui lòng thử lại.'
                    };
                });
            })
            .then(function (payload) {
                if (payload && payload.require_login) {
                    // Chưa đăng nhập → đưa tới trang đăng nhập (US03).
                    window.location.href = baseUrl + '/auth/login.php';
                    return null;
                }
                return payload;
            })
            .catch(function () {
                return {
                    success: false,
                    message: 'Không kết nối được máy chủ. Vui lòng thử lại.'
                };
            });
    }

    /** Gọi api/cart_action.php. */
    function postCart(fields) {
        return postJson(apiUrl, fields);
    }

    /** Gọi api/apply_promo.php (US07). */
    function postPromo(fields) {
        return postJson(promoApiUrl, fields);
    }

    /* ============================================================
     * 0b. KHUYENMAI – nút "Áp dụng mã" (US07)
     * ============================================================ */

    // Mã đang áp dụng (để tự tính lại khi giỏ hàng thay đổi).
    var appliedPromoCode = '';
    var promoForm = document.getElementById('promo_form');

    function setPromoFeedback(type, message) {
        renderAlert(document.getElementById('promo_feedback'), type, message);
    }

    /**
     * Cập nhật ô "Tổng thanh toán" trong form đặt hàng (client/checkout.php, US08).
     * Các ô này có thuộc tính data-final-total; data-subtotal dùng để
     * khôi phục tổng tạm tính khi mã khuyến mãi bị gỡ.
     * @param {number|null} finalAmount Số tiền sau giảm; null → dùng subtotal.
     */
    function updateFinalTotals(finalAmount) {
        var nodes = document.querySelectorAll('[data-final-total]');
        for (var i = 0; i < nodes.length; i++) {
            var value = finalAmount;
            if (value === null || value === undefined) {
                value = parseInt(nodes[i].getAttribute('data-subtotal') || '0', 10);
            }
            nodes[i].textContent = formatVND(value);
        }
    }

    function showPromoResult(payload) {
        var box = document.getElementById('promo_result');
        if (!box || !payload || !payload.promo) {
            return;
        }
        box.classList.remove('d-none');
        box.setAttribute('data-code', payload.promo.MaCode);

        var ma = document.getElementById('promo_ma_ap_dung');
        if (ma) {
            ma.textContent = payload.promo.MaCode;
        }
        var ten = document.getElementById('promo_ten');
        if (ten) {
            ten.textContent = payload.promo.TenChuongTrinh;
        }
        var loai = document.getElementById('promo_loai');
        if (loai) {
            loai.textContent = payload.promo.LoaiGiam === 'PhanTram'
                ? ('Giảm ' + payload.promo.GiaTriGiam + '%')
                : ('Giảm ' + formatVND(payload.promo.GiaTriGiam));
        }
        var giam = document.getElementById('promo_giam');
        if (giam) {
            giam.textContent = '-' + formatVND(payload.discount_amount);
        }
        var tong = document.getElementById('promo_tong');
        if (tong) {
            tong.textContent = formatVND(payload.final_total);
        }
        updateFinalTotals(payload.final_total);
    }

    function hidePromoResult() {
        updateFinalTotals(null);

        var box = document.getElementById('promo_result');
        if (!box) {
            return;
        }
        box.classList.add('d-none');
        box.removeAttribute('data-code');

        var ma = document.getElementById('promo_ma_ap_dung');
        if (ma) {
            ma.textContent = '';
        }
        var ten = document.getElementById('promo_ten');
        if (ten) {
            ten.textContent = '';
        }
        var loai = document.getElementById('promo_loai');
        if (loai) {
            loai.textContent = '';
        }
        var giam = document.getElementById('promo_giam');
        if (giam) {
            giam.textContent = '-' + formatVND(0);
        }
        var tong = document.getElementById('promo_tong');
        if (tong) {
            tong.textContent = formatVND(0);
        }
    }

    /**
     * Gửi yêu cầu áp dụng mã.
     * @param {string}  code      Mã khuyến mãi.
     * @param {boolean} announce  true: hiện thông báo thành công; false: chỉ hiện khi lỗi
     *                            (dùng khi tự tính lại sau khi đổi giỏ hàng).
     */
    function applyPromoCode(code, announce) {
        var btn = document.getElementById('btn_ap_dung_ma');
        if (btn) {
            btn.disabled = true;
        }

        return postPromo({ ma_code: code }).then(function (payload) {
            if (btn) {
                btn.disabled = false;
            }
            if (!payload) {
                return null;   // Đang chuyển hướng trang đăng nhập.
            }

            if (!payload.success) {
                appliedPromoCode = '';
                hidePromoResult();
                setPromoFeedback('danger', payload.message || 'Mã khuyến mãi không hợp lệ.');
                return payload;
            }

            appliedPromoCode = payload.promo.MaCode;
            showPromoResult(payload);
            if (announce) {
                setPromoFeedback('success', payload.message || 'Đã áp dụng mã khuyến mãi.');
            }
            return payload;
        });
    }

    /** Tính lại mã đang áp dụng sau khi giỏ hàng đổi (số lượng / xóa / xóa hết). */
    function refreshAppliedPromo() {
        if (appliedPromoCode !== '' && promoForm) {
            applyPromoCode(appliedPromoCode, false);
        }
    }

    if (promoForm) {
        // Mã đã áp dụng từ trước (server render từ $_SESSION['ma_khuyen_mai']).
        var promoResultBox = document.getElementById('promo_result');
        if (promoResultBox && promoResultBox.getAttribute('data-code')) {
            appliedPromoCode = promoResultBox.getAttribute('data-code');
        }

        promoForm.addEventListener('submit', function (event) {
            // Chặn gửi form thường – chạy hoàn toàn bằng Fetch API.
            event.preventDefault();

            var input = document.getElementById('ma_khuyen_mai');
            var code = input ? input.value.trim() : '';

            if (code === '') {
                appliedPromoCode = '';
                hidePromoResult();
                setPromoFeedback('warning', 'Vui lòng nhập mã khuyến mãi.');
                return;
            }
            applyPromoCode(code, true);
        });
    }

    /* ============================================================
     * 1. TRANG CHI TIẾT SẢN PHẨM – nút "Thêm vào giỏ hàng"
     * ============================================================ */

    var addForm = document.getElementById('form_them_gio_hang');

    if (addForm) {
        var btnAdd = document.getElementById('btn_them_gio_hang');
        var feedback = document.getElementById('cart_feedback');
        var originalLabel = btnAdd ? btnAdd.innerHTML : '';

        addForm.addEventListener('submit', function (event) {
            // Chặn gửi form thường – mọi thao tác chạy bằng Fetch API.
            event.preventDefault();

            if (addForm.getAttribute('data-busy') === '1') {
                return;
            }

            var variantInput = document.getElementById('ma_bien_the');
            var qtyInput = document.getElementById('so_luong');
            var maBienThe = variantInput ? variantInput.value.trim() : '';
            var soLuong = qtyInput ? (parseInt(qtyInput.value, 10) || 1) : 1;

            if (maBienThe === '') {
                renderAlert(feedback, 'warning',
                    'Vui lòng chọn Màu sắc và Kích cỡ trước khi thêm vào giỏ hàng.');
                return;
            }
            if (soLuong < 1) {
                renderAlert(feedback, 'warning', 'Số lượng phải là số nguyên lớn hơn 0.');
                return;
            }

            addForm.setAttribute('data-busy', '1');
            if (btnAdd) {
                btnAdd.disabled = true;
                btnAdd.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Đang thêm...';
            }

            postCart({
                action: 'add',
                ma_bien_the: maBienThe,
                so_luong: soLuong
            }).then(function (payload) {
                addForm.setAttribute('data-busy', '0');
                if (btnAdd) {
                    btnAdd.disabled = false;
                    btnAdd.innerHTML = originalLabel;
                }
                if (!payload) {
                    return; // Đang chuyển hướng trang đăng nhập.
                }
                if (!payload.success) {
                    renderAlert(feedback, 'danger', payload.message || 'Không thêm được vào giỏ hàng.');
                    return;
                }

                updateCartBadge(payload.cart_count);
                renderAlert(feedback, 'success', payload.message, true);
            });
        });
    }

    /* ============================================================
     * 2. TRANG GIỎ HÀNG – tăng / giảm / xóa / xóa hết
     * ============================================================ */

    var cartPage = document.getElementById('cart-page');

    if (cartPage) {
        var alertBox = document.getElementById('cart_alert');
        var busy = false;   // chống bấm song song

        /** Cập nhật thành tiền 1 dòng + tổng tạm tính. */
        function refreshTotals(row, soLuong, payload) {
            if (row) {
                var gia = Number(row.getAttribute('data-gia')) || 0;
                var cell = row.querySelector('[data-cell="thanh_tien"]');
                if (cell) {
                    cell.textContent = formatVND(gia * soLuong);
                }
            }
            if (payload) {
                var tongTien = document.getElementById('cart_tong_tien');
                if (tongTien && typeof payload.tong_tien === 'number') {
                    tongTien.textContent = formatVND(payload.tong_tien);
                }
                var tongSoLuong = document.getElementById('cart_tong_so_luong');
                if (tongSoLuong && typeof payload.cart_count === 'number') {
                    tongSoLuong.textContent = String(payload.cart_count);
                }
            }
        }

        /** Bật/tắt trạng thái bận cho toàn bảng (chặn bấm chồng). */
        function setBusy(state) {
            busy = state;
            var controls = cartPage.querySelectorAll('button, input');
            Array.prototype.forEach.call(controls, function (el) {
                if (state) {
                    el.setAttribute('data-was-disabled', el.disabled ? '1' : '0');
                    el.disabled = true;
                } else if (el.getAttribute('data-was-disabled') === '0') {
                    el.disabled = false;
                }
            });
        }

        /** Gửi yêu cầu cập nhật số lượng 1 dòng. */
        function requestUpdate(row, soLuong) {
            var maBienThe = row.getAttribute('data-ma-bien-the');
            var input = row.querySelector('[data-qty-input]');
            var previous = input ? (parseInt(input.value, 10) || 1) : 1;

            if (busy) {
                return;
            }
            setBusy(true);

            postCart({
                action: 'update',
                ma_bien_the: maBienThe,
                so_luong: soLuong
            }).then(function (payload) {
                setBusy(false);
                if (!payload) {
                    return;
                }
                if (!payload.success) {
                    // Server chặn (đã có người khác mua hết, ...) → khôi phục số lượng cũ.
                    renderAlert(alertBox, 'danger', payload.message || 'Không cập nhật được số lượng.');
                    if (input) {
                        input.value = String(typeof payload.so_luong === 'number' && payload.so_luong > 0
                            ? payload.so_luong
                            : previous);
                    }
                    refreshTotals(row, parseInt(input ? input.value : previous, 10), payload);
                    updateCartBadge(payload.cart_count);
                    return;
                }

                var newQty = payload.so_luong || soLuong;
                if (input) {
                    input.value = String(newQty);
                }
                refreshTotals(row, newQty, payload);
                updateCartBadge(payload.cart_count);
                renderAlert(alertBox, 'success', payload.message || 'Đã cập nhật số lượng.');
                // Tổng tiền đổi → tính lại mã khuyến mãi đang áp dụng (US07).
                refreshAppliedPromo();
            });
        }

        /** Xóa 1 dòng khỏi giỏ hàng. */
        function requestRemove(row) {
            if (busy) {
                return;
            }
            var maBienThe = row.getAttribute('data-ma-bien-the');
            setBusy(true);

            postCart({
                action: 'remove',
                ma_bien_the: maBienThe
            }).then(function (payload) {
                setBusy(false);
                if (!payload) {
                    return;
                }
                if (!payload.success) {
                    renderAlert(alertBox, 'danger', payload.message || 'Không xóa được sản phẩm.');
                    return;
                }

                updateCartBadge(payload.cart_count);

                var tbody = row.parentNode;
                if (tbody) {
                    tbody.removeChild(row);
                }

                // Hết hàng trong giỏ → tải lại trang để hiện giao diện "giỏ trống".
                if (tbody && tbody.querySelectorAll('tr[data-ma-bien-the]').length === 0) {
                    window.location.reload();
                    return;
                }

                refreshTotals(null, 0, payload);
                renderAlert(alertBox, 'success', payload.message || 'Đã xóa sản phẩm khỏi giỏ hàng.');
                // Tổng tiền đổi → tính lại mã khuyến mãi đang áp dụng (US07).
                refreshAppliedPromo();
            });
        }

        /** Đọc số lượng hợp lệ từ ô nhập của 1 dòng (null nếu rỗng / âm / không phải số). */
        function readQty(row) {
            var input = row.querySelector('[data-qty-input]');
            if (!input) {
                return null;
            }
            var raw = input.value.trim();
            if (raw === '' || !/^\d+$/.test(raw)) {
                return null;
            }
            return parseInt(raw, 10);
        }

        /** Kiểm tra số lượng trước khi gửi: 1 <= qty <= tồn kho. */
        function validateQty(row, qty) {
            var stock = parseInt(row.getAttribute('data-ton'), 10) || 0;

            if (qty === null || qty < 1) {
                renderAlert(alertBox, 'danger',
                    'Số lượng phải là số nguyên lớn hơn 0. Nhấn "Xóa" nếu bạn muốn bỏ sản phẩm khỏi giỏ.');
                return false;
            }
            if (stock > 0 && qty > stock) {
                // Thông báo lỗi NGAY theo yêu cầu US06.
                renderAlert(alertBox, 'danger',
                    'Chỉ còn ' + stock + ' đôi trong kho cho sản phẩm này.');
                return false;
            }
            return true;
        }

        // Sự kiện bấm nút tăng / giảm / xóa / xóa hết (event delegation).
        cartPage.addEventListener('click', function (event) {
            var button = event.target.closest ? event.target.closest('[data-cart-action]') : null;
            if (!button || busy) {
                return;
            }

            var action = button.getAttribute('data-cart-action');
            var row = button.closest('tr[data-ma-bien-the]');

            if (action === 'clear') {
                var agreed = window.confirm('Bạn có chắc muốn xóa toàn bộ giỏ hàng?');
                if (!agreed) {
                    return;
                }
                setBusy(true);
                postCart({ action: 'clear' }).then(function (payload) {
                    if (payload && payload.success) {
                        window.location.reload();
                        return;
                    }
                    setBusy(false);
                    renderAlert(alertBox, 'danger',
                        (payload && payload.message) || 'Không xóa được giỏ hàng.');
                });
                return;
            }

            if (!row) {
                return;
            }

            if (action === 'remove') {
                requestRemove(row);
                return;
            }

            if (action === 'inc' || action === 'dec') {
                var current = readQty(row);
                if (current === null) {
                    current = 1;
                    var input = row.querySelector('[data-qty-input]');
                    if (input) {
                        input.value = '1';
                    }
                }
                var next = (action === 'inc') ? current + 1 : current - 1;

                if (!validateQty(row, next)) {
                    // Khôi phục ô nhập về giá trị hợp lệ hiện tại.
                    var qtyInput = row.querySelector('[data-qty-input]');
                    if (qtyInput) {
                        qtyInput.value = String(current);
                    }
                    return;
                }
                requestUpdate(row, next);
            }
        });

        // Thay đổi trực tiếp số lượng trong ô nhập.
        cartPage.addEventListener('change', function (event) {
            var input = event.target.closest ? event.target.closest('[data-qty-input]') : null;
            if (!input || busy) {
                return;
            }
            var row = input.closest('tr[data-ma-bien-the]');
            if (!row) {
                return;
            }

            var qty = readQty(row);
            var stock = parseInt(row.getAttribute('data-ton'), 10) || 0;
            var fallback = stock > 0 ? Math.min(stock, Math.max(qty === null ? 1 : qty, 1)) : 1;

            if (!validateQty(row, qty)) {
                // Giữ nguyên giá trị server đang có nếu ô nhập không hợp lệ.
                var serverQty = parseInt(input.getAttribute('data-server-qty'), 10);
                input.value = String(serverQty > 0 ? serverQty : fallback);
                return;
            }
            requestUpdate(row, qty);
        });
    }
})();

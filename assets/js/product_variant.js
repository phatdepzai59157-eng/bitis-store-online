/**
 * assets/js/product_variant.js (US05)
 * Trang chi tiết sản phẩm – client/product_detail.php:
 *   1. Bấm chọn Màu sắc → tự đổi ảnh chính sang ảnh có MaMau tương ứng.
 *   2. Chọn đủ Màu sắc + Kích cỡ → fetch() api/check_variant.php để lấy
 *      MaSKU, SoLuongTon và gắn MaBienThe vào input ẩn.
 *   3. Biến thể không tồn tại hoặc SoLuongTon <= 0 → hiển thị "Hết hàng"
 *      và disabled nút "Thêm vào giỏ hàng".
 *
 * Không dùng thư viện ngoài (JS thuần theo AGENTS.md).
 */
(function () {
    'use strict';

    var root = document.getElementById('product-variant');
    if (!root) {
        return; // Không phải trang chi tiết sản phẩm.
    }

    /* ---------- 1. Tham chiếu DOM ---------- */
    var urlCheck   = root.getAttribute('data-url-check') || '';
    var buyBlocked = root.getAttribute('data-buy-blocked') === '1';

    var colorButtons = Array.prototype.slice.call(root.querySelectorAll('.js-color'));
    var sizeButtons  = Array.prototype.slice.call(root.querySelectorAll('.js-size'));
    var thumbs       = Array.prototype.slice.call(root.querySelectorAll('.js-thumb'));

    var inputMau      = document.getElementById('ma_mau_chon');
    var inputKt       = document.getElementById('ma_kt_chon');
    var inputBienThe  = document.getElementById('ma_bien_the');
    var inputSoLuong  = document.getElementById('so_luong');
    var spanSKU       = document.getElementById('sku_hien_thi');
    var spanTonKho    = document.getElementById('ton_kho_hien_thi');
    var btnThemGio    = document.getElementById('btn_them_gio_hang');
    var mainImage     = document.getElementById('anh_chinh');

    if (!inputMau || !inputKt || !inputBienThe || !spanSKU || !spanTonKho || !btnThemGio) {
        return;
    }

    /* ---------- 2. Bộ nhớ trạng thái ---------- */
    // Các cặp Màu–Size hợp lệ: "M01:S39" (từ data-combos của trang).
    var combos = {};
    (root.getAttribute('data-combos') || '').split(',').forEach(function (item) {
        item = item.trim();
        if (item !== '') {
            combos[item] = true;
        }
    });

    // Các cặp Màu–Size CÓ biến thể nhưng SoLuongTon = 0 (từ data-empty).
    var emptyCombos = {};
    (root.getAttribute('data-empty') || '').split(',').forEach(function (item) {
        item = item.trim();
        if (item !== '') {
            emptyCombos[item] = true;
        }
    });

    /** Size tổng tồn = 0 (server đã đánh dấu data-out="1") → luôn làm mờ. */
    function isSizeOutOfStock(btn) {
        return btn.getAttribute('data-out') === '1';
    }

    /** Tổ hợp vừa có biến thể VỪA còn hàng (> 0). */
    function isComboAvailable(key) {
        return !!combos[key] && !emptyCombos[key];
    }

    // Ảnh theo màu: MaMau → đường dẫn ảnh (lấy từ các thumbnail).
    var imageByColor = {};
    var coverSrc = mainImage ? (mainImage.getAttribute('data-cover-src') || '') : '';
    thumbs.forEach(function (thumb) {
        var mau = thumb.getAttribute('data-ma-mau');
        var src = thumb.getAttribute('data-src') || '';
        if (mau && src) {
            imageByColor[mau] = src;
        }
    });

    var currentColor = '';
    var currentSize  = '';
    var requestId    = 0;   // Chặn hiển thị kết quả của request cũ khi bấm nhanh.

    /* ---------- 3. Hiển thị trạng thái ---------- */
    function setText(element, text, cssClass) {
        element.textContent = text;
        element.className = cssClass;
    }

    function resetVariantInfo(message, cssClass) {
        spanSKU.textContent = '—';
        inputBienThe.value = '';
        setText(spanTonKho, message, cssClass || 'text-muted');
        btnThemGio.disabled = true;
    }

    /** Ảnh bìa (không gắn màu) làm mặc định khi màu chọn không có ảnh riêng. */
    function switchImageToColor(mau) {
        if (!mainImage) {
            return;
        }
        var src = imageByColor[mau] || coverSrc;
        if (src && mainImage.getAttribute('src') !== src) {
            mainImage.setAttribute('src', src);
        }
    }

    /** Chỉ bật các nút Màu/Size còn tổ hợp biến thể còn hàng với lựa chọn đối diện. */
    function refreshOptionStates() {
        sizeButtons.forEach(function (btn) {
            var kt = btn.getAttribute('data-ma-kt');
            btn.disabled = isSizeOutOfStock(btn)
                || (currentColor !== '' && !isComboAvailable(currentColor + ':' + kt));
        });
        colorButtons.forEach(function (btn) {
            var mau = btn.getAttribute('data-ma-mau');
            btn.disabled = currentSize !== '' && !isComboAvailable(mau + ':' + currentSize);
        });
    }

    function markActive(buttons, activeButton) {
        buttons.forEach(function (btn) {
            btn.classList.toggle('active', btn === activeButton);
            btn.setAttribute('aria-pressed', btn === activeButton ? 'true' : 'false');
        });
    }

    /* ---------- 4. Gọi API kiểm tra biến thể ---------- */
    function checkVariant() {
        requestId++;
        var myRequest = requestId;

        if (currentColor === '' || currentSize === '') {
            resetVariantInfo('Chọn Màu sắc và Kích cỡ', 'text-muted');
            return;
        }
        if (urlCheck === '') {
            resetVariantInfo('Không kiểm tra được tồn kho', 'text-warning fw-bold');
            return;
        }

        setText(spanTonKho, 'Đang kiểm tra...', 'text-muted fst-italic');

        var url = urlCheck
            + '?ma_sp=' + encodeURIComponent(root.getAttribute('data-ma-sp') || '')
            + '&ma_mau=' + encodeURIComponent(currentColor)
            + '&ma_kt=' + encodeURIComponent(currentSize);

        fetch(url, { method: 'GET', credentials: 'same-origin' })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.json();
            })
            .then(function (data) {
                if (myRequest !== requestId) {
                    return; // Bỏ qua – người dùng đã chọn tổ hợp khác.
                }
                applyVariantResult(data);
            })
            .catch(function () {
                if (myRequest !== requestId) {
                    return;
                }
                spanSKU.textContent = '—';
                inputBienThe.value = '';
                setText(spanTonKho, 'Không kiểm tra được tồn kho', 'text-warning fw-bold');
                btnThemGio.disabled = true;
            });
    }

    function applyVariantResult(data) {
        var found = data && data.found === true;
        var ton = found ? Number(data.SoLuongTon) || 0 : 0;

        if (!found) {
            // Biến thể không tồn tại → "Hết hàng" + tắt nút (yêu cầu US05).
            spanSKU.textContent = '—';
            inputBienThe.value = '';
            setText(spanTonKho, 'Hết hàng', 'text-danger fw-bold');
            btnThemGio.disabled = true;
            resetQty(0);
            return;
        }

        spanSKU.textContent = data.MaSKU || '—';
        inputBienThe.value = data.MaBienThe || '';

        if (ton <= 0) {
            // Đúng cặp nhưng đã hết → "Hết hàng" + tắt nút (yêu cầu US05).
            setText(spanTonKho, 'Hết hàng', 'text-danger fw-bold');
            btnThemGio.disabled = true;
            resetQty(0);
            return;
        }

        setText(spanTonKho, 'Còn ' + ton + ' đôi', 'text-success fw-bold');
        resetQty(ton);
        // Sản phẩm đang bị chặn bán (Tạm ẩn / chưa có biến thể) thì vẫn không bật nút.
        btnThemGio.disabled = buyBlocked;
    }

    /** Đặt lại số lượng về 1 và chặn vượt tồn kho của biến thể đang chọn. */
    function resetQty(max) {
        if (!inputSoLuong) {
            return;
        }
        inputSoLuong.value = '1';
        if (max > 0) {
            inputSoLuong.setAttribute('max', String(max));
        } else {
            inputSoLuong.removeAttribute('max');
        }
    }

    /* ---------- 5. Sự kiện chọn Màu / Size ---------- */
    colorButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (btn.disabled) {
                return;
            }
            var mau = btn.getAttribute('data-ma-mau') || '';
            currentColor = (currentColor === mau) ? '' : mau;
            inputMau.value = currentColor;
            markActive(colorButtons, currentColor === '' ? null : btn);

            if (currentColor === '') {
                // Bỏ chọn màu → quay về ảnh bìa.
                switchImageToColor('');
            } else {
                switchImageToColor(currentColor);
            }

            // Size đang chọn không còn biến thể còn hàng với màu mới → bỏ chọn.
            if (currentColor !== '' && currentSize !== '' && !isComboAvailable(currentColor + ':' + currentSize)) {
                currentSize = '';
                inputKt.value = '';
                markActive(sizeButtons, null);
            }

            refreshOptionStates();
            checkVariant();
        });
    });

    sizeButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (btn.disabled) {
                return;
            }
            var kt = btn.getAttribute('data-ma-kt') || '';
            currentSize = (currentSize === kt) ? '' : kt;
            inputKt.value = currentSize;
            markActive(sizeButtons, currentSize === '' ? null : btn);

            // Màu đang chọn không có size còn hàng → bỏ chọn màu.
            if (currentSize !== '' && currentColor !== '' && !isComboAvailable(currentColor + ':' + currentSize)) {
                currentColor = '';
                inputMau.value = '';
                markActive(colorButtons, null);
            }

            refreshOptionStates();
            checkVariant();
        });
    });

    /* ---------- 6. Thumbnail ảnh: bấm để chọn màu tương ứng ---------- */
    thumbs.forEach(function (thumb) {
        thumb.addEventListener('click', function () {
            var src = thumb.getAttribute('data-src') || '';
            var mau = thumb.getAttribute('data-ma-mau') || '';

            // Ảnh chung (không gắn màu): bấm để xem, không đổi lựa chọn màu.
            if (!mau) {
                if (mainImage && src) {
                    mainImage.setAttribute('src', src);
                }
                return;
            }

            var target = colorButtons.filter(function (btn) {
                return btn.getAttribute('data-ma-mau') === mau;
            })[0];
            if (target && !target.disabled) {
                target.click();
            } else {
                switchImageToColor(mau);
            }
        });
    });

    /* ---------- 7. Chống gửi form khi chưa có biến thể ---------- */
    var form = btnThemGio.closest('form');
    if (form) {
        form.addEventListener('submit', function (event) {
            if (inputBienThe.value === '' || btnThemGio.disabled) {
                event.preventDefault();
            }
        });
    }

    /* ---------- 8. Trạng thái ban đầu ---------- */
    refreshOptionStates();
    resetVariantInfo('Chọn Màu sắc và Kích cỡ', 'text-muted');
})();

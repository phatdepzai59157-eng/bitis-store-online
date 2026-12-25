<?php
/**
 * includes/helpers.php
 * Hàm tiện ích dùng chung: escape HTML, format tiền, sinh mã tự động, validate.
 * Quy ước: hàm validate trả về chuỗi thông báo lỗi tiếng Việt đầu tiên,
 *          hoặc chuỗi rỗng "" nếu dữ liệu hợp lệ.
 */

/**
 * Escape chuỗi trước khi xuất ra HTML (UTF-8, chống XSS).
 * Nhận null → trả về chuỗi rỗng.
 */
function e($str): string
{
    if ($str === null) {
        return '';
    }
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

/**
 * Format số tiền theo VNĐ: 899000 → "899.000 ₫".
 * Lưu ý: SANPHAM.GiaBan ĐÃ bao gồm VAT 8% – KHÔNG cộng thêm VAT khi tính tiền.
 * Trên hóa đơn chỉ hiển thị dòng ghi chú "(Giá đã bao gồm thuế GTGT 8%)".
 */
function formatVND($amount): string
{
    return number_format((float)$amount, 0, ',', '.') . ' ₫';
}

/**
 * Sinh mã tự động tăng dần theo prefix, ví dụ:
 *   generateCode($pdo, 'KHACHHANG',      'MaKH', 'KH')   → "KH005"
 *   generateCode($pdo, 'TAIKHOAN',       'MaTK', 'TK')   → "TK008"
 *   generateCode($pdo, 'SANPHAM',        'MaSP', 'SP')   → "SP006"
 *   generateCode($pdo, 'HOADON',         'MaHD', 'HD')   → "HD004"
 *   generateCode($pdo, 'PHIEUNHAP',      'MaPN', 'PN')   → "PN005"
 *
 * @param PDO    $pdo       Kết nối PDO.
 * @param string $table     Tên bảng (chỉ chứa [A-Za-z0-9_]).
 * @param string $column    Tên cột mã (chỉ chứa [A-Za-z0-9_]).
 * @param string $prefix    Tiền tố mã.
 * @param int    $padLength Số chữ số sau prefix (mặc định 3).
 * @return string Mã kế tiếp, ví dụ "KH005".
 */
function generateCode(PDO $pdo, string $table, string $column, string $prefix, int $padLength = 3): string
{
    // Chặn identifier lạ lọt vào câu SQL (bảo mật lớp bổ sung; giá trị vẫn truyền bằng prepared statement).
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) {
        throw new InvalidArgumentException('Tên bảng hoặc tên cột không hợp lệ trong generateCode().');
    }

    $sql = "SELECT `{$column}` FROM `{$table}` WHERE `{$column}` LIKE :prefix";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':prefix' => $prefix . '%']);
    $codes = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $max = 0;
    foreach ($codes as $code) {
        $number = (int)substr((string)$code, strlen($prefix));
        if ($number > $max) {
            $max = $number;
        }
    }

    return $prefix . str_pad((string)($max + 1), $padLength, '0', STR_PAD_LEFT);
}

/**
 * Kiểm tra bắt buộc phải nhập.
 * @return string Lỗi tiếng Việt, hoặc "" nếu hợp lệ.
 */
function validateRequired($value, string $label): string
{
    if ($value === null || trim((string)$value) === '') {
        return "Vui lòng nhập {$label}.";
    }
    return '';
}

/**
 * Kiểm tra độ dài tối thiểu (dùng cho mật khẩu, tên...).
 * Giá trị rỗng → hợp lệ (gọi kèm validateRequired nếu trường bắt buộc).
 * @return string Lỗi tiếng Việt, hoặc "" nếu hợp lệ.
 */
function validateMinLength($value, int $minLength, string $label): string
{
    if ($value === null || $value === '') {
        return '';
    }
    if (mb_strlen((string)$value) < $minLength) {
        return "{$label} cần có ít nhất {$minLength} ký tự.";
    }
    return '';
}

/**
 * Kiểm tra định dạng email. Theo database.sql, KHACHHANG.Email được phép NULL
 * nên email rỗng được coi là hợp lệ (trường bắt buộc thì gọi kèm validateRequired).
 * @return string Lỗi tiếng Việt, hoặc "" nếu hợp lệ.
 */
function validateEmail($value, string $label = 'Email'): string
{
    if ($value === null || trim((string)$value) === '') {
        return '';
    }
    if (!filter_var(trim((string)$value), FILTER_VALIDATE_EMAIL)) {
        return "{$label} không hợp lệ (VD: ten@gmail.com).";
    }
    return '';
}

/**
 * Kiểm tra số điện thoại Việt Nam: bắt đầu bằng 0, tổng 10–11 chữ số
 * (di động 10 số: 0905123456 – bàn: 02838753443).
 * Số điện thoại luôn bắt buộc theo database.sql (NOT NULL, UNIQUE).
 * @return string Lỗi tiếng Việt, hoặc "" nếu hợp lệ.
 */
function validatePhone($value, string $label = 'Số điện thoại'): string
{
    $value = trim((string)$value);
    if ($value === '') {
        return "Vui lòng nhập {$label}.";
    }
    if (!preg_match('/^0[0-9]{9,10}$/', $value)) {
        return "{$label} không hợp lệ (VD: 0905123456).";
    }
    return '';
}

/**
 * Kiểm tra số nguyên dương (số lượng, ...).
 * @return string Lỗi tiếng Việt, hoặc "" nếu hợp lệ.
 */
function validatePositiveInt($value, string $label): string
{
    if ($value === null || trim((string)$value) === '') {
        return "Vui lòng nhập {$label}.";
    }
    $int = filter_var($value, FILTER_VALIDATE_INT);
    if ($int === false || $int <= 0) {
        return "{$label} phải là số nguyên lớn hơn 0.";
    }
    return '';
}

/**
 * Kiểm tra số tiền lớn hơn hoặc bằng 0.
 * @return string Lỗi tiếng Việt, hoặc "" nếu hợp lệ.
 */
function validateAmount($value, string $label): string
{
    if ($value === null || trim((string)$value) === '') {
        return "Vui lòng nhập {$label}.";
    }
    if (!is_numeric($value) || (float)$value < 0) {
        return "{$label} phải là số lớn hơn hoặc bằng 0.";
    }
    return '';
}

/**
 * Lấy URL hiển thị cho ảnh sản phẩm (dùng ở Storefront US04 và khu admin).
 *
 * Chỉ nhận đường dẫn tương đối bắt đầu bằng "assets/images/" và có đuôi file
 * ảnh hợp lệ: .jpg, .jpeg, .png, .webp (không phân biệt hoa thường – giúp
 * nhận diện đúng ảnh thật định dạng .webp vừa thêm vào dự án).
 *
 * Trả về chuỗi rỗng "" khi:
 *   - không có đường dẫn;
 *   - đuôi file không phải định dạng ảnh cho phép;
 *   - đường dẫn không nằm trong thư mục assets/images/ của dự án
 *     (chặn trỏ ra ngoài và chặn "../" – chống lộ file ngoài webroot);
 *   - file ảnh không tồn tại trên đĩa → trang gọi sẽ hiển thị ô placeholder,
 *     nhờ đó KHÔNG BAO GIỜ bị lỗi ảnh 404 khi trình duyệt tải trang.
 *
 * @return string URL tương đối dạng "/bitis-store-online/assets/images/..." hoặc "".
 */
function getProductImageUrl(?string $duongDan): string
{
    $duongDan = trim((string)$duongDan);
    if ($duongDan === '') {
        return '';
    }

    // Chỉ nhận file nằm trong assets/images/ và không chứa "..".
    if (strpos($duongDan, 'assets/images/') !== 0 || strpos($duongDan, '..') !== false) {
        return '';
    }

    // Chỉ nhận đuôi ảnh hợp lệ (jpg / jpeg / png / webp).
    $ext = strtolower((string)pathinfo($duongDan, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        return '';
    }

    $fullPath = dirname(__DIR__) . '/' . $duongDan;
    if (!is_file($fullPath)) {
        return '';
    }

    return BASE_URL . '/' . $duongDan;
}

/**
 * Mã màu CSS (HEX) cho 1 tên màu tiếng Việt – dùng cho chấm tròn màu sắc
 * trên lưới sản phẩm (client/index.php) và bộ sưu tập ảnh theo màu
 * (client/product_detail.php) – Chặng 2.
 *
 * Bảng MAUSAC chỉ có MaMau / TenMau (không có cột mã màu) nên tra theo tên.
 * Không khớp tên nào → xám trung tính (#9CA3AF).
 *
 * @param string $tenMau Tên màu trong MAUSAC.TenMau, vd "Xanh Lá Cây".
 * @return string Chuỗi HEX hợp lệ cho CSS, vd "#16A34A".
 */
function colorHexByName(string $tenMau): string
{
    $map = [
        'đen'         => '#1F2937',
        'trắng'       => '#FFFFFF',
        'xanh lá cây' => '#16A34A',
        'xanh lá'     => '#16A34A',
        'xanh dương'  => '#2563EB',
        'xanh duong'  => '#2563EB',
        'xanh'        => '#2563EB',
        'nâu đậm'     => '#6B3F1D',
        'nâu'         => '#6B3F1D',
        'đỏ'          => '#DC2626',
        'hồng'        => '#DB2777',
        'vàng'        => '#EAB308',
        'be'          => '#D9C7A3',
        'xám'         => '#6B7280',
        'cam'         => '#EA580C',
        'tím'         => '#7C3AED',
    ];

    $key = mb_strtolower(trim($tenMau));

    return $map[$key] ?? '#9CA3AF';
}

/**
 * Tên chức vụ tiếng Việt theo mã (khớp bảng CHUCVU trong database.sql).
 * Dùng khi hiển thị cho người dùng thay cho mã kỹ thuật CV01–CV04.
 * Không khớp mã nào → trả về chính mã đó (không bao giờ lỗi).
 */
function positionName(string $maCv): string
{
    $map = [
        'CV01' => 'Quản lý cửa hàng',
        'CV02' => 'Nhân viên bán hàng kiêm thu ngân',
        'CV03' => 'Nhân viên bán hàng',
        'CV04' => 'Nhân viên kho',
    ];

    return $map[$maCv] ?? $maCv;
}

/**
 * Tách thông tin người nhận từ HOADON.DiaChiGiaoHang (định dạng mới
 * "[Tên người nhận] - [SĐT người nhận] | [Địa chỉ chi tiết]" do
 * formatReceiverAddress() trong models/order_model.php tạo ra).
 *
 * Đơn cũ chỉ lưu địa chỉ thuần → trả về dia_chi = giá trị gốc, 2 trường
 * còn lại rỗng để trang hiển thị fallback về tên/SĐT khách hàng.
 *
 * @return array{ten: string, sdt: string, dia_chi: string}
 */
function parseReceiverAddress(string $diaChiGiaoHang): array
{
    $diaChiGiaoHang = trim($diaChiGiaoHang);
    if ($diaChiGiaoHang === '') {
        return ['ten' => '', 'sdt' => '', 'dia_chi' => ''];
    }

    // "Tên - SĐT | Địa chỉ"  (SĐT 9–11 chữ số theo quy tắc validate).
    if (preg_match('/^(.+?)\s-\s(\d{9,11})\s\|\s(.+)$/su', $diaChiGiaoHang, $m)) {
        return [
            'ten'      => trim($m[1]),
            'sdt'      => trim($m[2]),
            'dia_chi'  => trim($m[3]),
        ];
    }

    return ['ten' => '', 'sdt' => '', 'dia_chi' => $diaChiGiaoHang];
}

/**
 * Bóc tách nhãn kỹ thuật ở đầu SANPHAM.MoTa thành metadata giao diện.
 *
 * Nhận diện các tiền tố:
 *   [Flash Sale -XX% | Giá gốc ...đ]  → type = 'flash_sale'
 *   [Hàng Mới Về]                     → type = 'new_arrival'
 *   [Thanh Lý -XX% | Giá gốc ...đ]    → type = 'clearance'
 * Không có nhãn (hoặc nhãn khác)      → type = 'regular'.
 *
 * clean_description luôn cắt bỏ phần [...] ở đầu để không lộ tag kỹ thuật
 * ra giao diện khách hàng.
 *
 * @return array{type: string, discount_pct: int, original_price: int|null, clean_description: string}
 */
function parseProductBadgeMeta(?string $moTa): array
{
    $raw = trim((string)($moTa ?? ''));
    $meta = [
        'type'              => 'regular',
        'discount_pct'      => 0,
        'original_price'    => null,
        'clean_description' => $raw,
    ];
    if ($raw === '') {
        return $meta;
    }

    $rest          = $raw;
    $type          = 'regular';
    $discountPct   = 0;
    $originalPrice = null;

    // Bóc toàn bộ nhãn [...] ở đầu mô tả (nếu có).
    while (preg_match('/^\s*\[([^\]]*)\]\s*/u', $rest, $m)) {
        $tag  = trim($m[1]);
        $rest = substr($rest, strlen($m[0]));

        if (preg_match('/^Flash\s*Sale\b/iu', $tag)) {
            if ($type === 'regular') {
                $type = 'flash_sale';
            }
            if (preg_match('/(\d+)\s*%/u', $tag, $pct)) {
                $discountPct = (int)$pct[1];
            }
            if ($originalPrice === null && preg_match('/Giá\s*gốc\s*([0-9][0-9\.,\s]*)/iu', $tag, $price)) {
                $digits = preg_replace('/[^0-9]/', '', $price[1]);
                if ($digits !== null && $digits !== '') {
                    $originalPrice = (int)$digits;
                }
            }
        } elseif (preg_match('/^Hàng\s*Mới\s*Về/iu', $tag)) {
            if ($type === 'regular') {
                $type = 'new_arrival';
            }
        } elseif (preg_match('/^Thanh\s*L[ýy]/iu', $tag)) {
            if ($type === 'regular') {
                $type = 'clearance';
            }
            if (preg_match('/(\d+)\s*%/u', $tag, $pct)) {
                $discountPct = (int)$pct[1];
            }
            if ($originalPrice === null && preg_match('/Giá\s*gốc\s*([0-9][0-9\.,\s]*)/iu', $tag, $price)) {
                $digits = preg_replace('/[^0-9]/', '', $price[1]);
                if ($digits !== null && $digits !== '') {
                    $originalPrice = (int)$digits;
                }
            }
        }
    }

    $meta['type']              = $type;
    $meta['discount_pct']      = $discountPct;
    $meta['original_price']    = $originalPrice;
    $meta['clean_description'] = trim($rest);

    return $meta;
}

/**
 * Tạo URL ảnh mã VietQR tĩnh (dịch vụ img.vietqr.io) cho luồng đặt hàng
 * "Chuyển khoản" – Chặng 7.
 *
 * URL dạng:
 *   https://img.vietqr.io/image/{BANK_ID}-{ACCOUNT_NO}-{TEMPLATE}.png
 *       ?amount={amount}&addInfo={urlencode}&accountName={urlencode}
 *
 * Tài khoản nhận lấy từ hằng VIETQR_* trong config/constants.php
 * (trang gọi bắt buộc đã require config/constants.php – như getProductImageUrl()
 * dùng BASE_URL).
 *
 * @param float|int $amount  Số tiền VNĐ cần chuyển (sau khuyến mãi nếu có).
 * @param string    $addInfo Nội dung chuyển khoản, vd "BITIS DH002".
 * @return string URL ảnh PNG VietQR.
 */
function getVietQrUrl(float|int $amount, string $addInfo): string
{
    $amount = max(0, (int)$amount);

    return 'https://img.vietqr.io/image/'
        . rawurlencode(VIETQR_BANK_ID) . '-'
        . rawurlencode(VIETQR_ACCOUNT_NO) . '-'
        . rawurlencode(VIETQR_TEMPLATE) . '.png'
        . '?amount=' . $amount
        . '&addInfo=' . urlencode($addInfo)
        . '&accountName=' . urlencode(VIETQR_ACCOUNT_NAME);
}

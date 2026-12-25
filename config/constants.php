<?php
/**
 * config/constants.php
 * Hằng số nghiệp vụ dùng chung toàn hệ thống.
 */

// Đường dẫn thư mục dự án trên web server (không có dấu '/' ở cuối).
define('BASE_URL', '/bitis-store-online');

// Mã chức vụ – khớp 100% với bảng CHUCVU trong database.sql.
define('ROLE_ADMIN', 'CV01');      // Quản lý cửa hàng
define('ROLE_CASHIER', 'CV02');    // Thu ngân / Bán hàng
define('ROLE_SALES', 'CV03');      // Nhân viên bán hàng
define('ROLE_WAREHOUSE', 'CV04');  // Nhân viên kho

// Hằng số nghiệp vụ.
define('VAT_RATE', 0.08);            // VAT 8% – SANPHAM.GiaBan ĐÃ bao gồm VAT, không cộng thêm khi tính tiền.
define('RETURN_DAYS_LIMIT', 7);      // Thời hạn đổi trả (ngày).
define('LOW_STOCK_THRESHOLD', 10);   // Ngưỡng cảnh báo tồn kho thấp.
define('FLASH_SALE_DEFAULT_QUOTA', 10); // Số suất ưu đãi tối đa mỗi mã Flash Sale / sản phẩm khi tính tiến độ bán.
define('CLEARANCE_MAX_STOCK', 5);    // Ngưỡng lẻ size gợi ý thanh lý.

// VietQR – tài khoản nhận tiền demo cho luồng đặt hàng "Chuyển khoản" (Chặng 7).
// Dùng cho ảnh QR tĩnh img.vietqr.io ở client/checkout.php và client/order_detail.php.
define('VIETQR_BANK_ID', 'MB');                      // Mã ngân hàng (hoặc BIN '970422').
define('VIETQR_ACCOUNT_NO', '0123456789');           // Số tài khoản nhận tiền.
define('VIETQR_ACCOUNT_NAME', 'BITIS CUA HANG HUE 2'); // Tên chủ tài khoản (không dấu).
define('VIETQR_TEMPLATE', 'compact2');               // Kiểu mẫu ảnh QR.

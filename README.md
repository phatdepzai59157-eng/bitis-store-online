# Hệ thống Quản lý Bán giày dép & Đặt hàng Trực tuyến Biti's (bitis-store-online)

Ứng dụng web quản lý bán hàng đa kênh (tại quầy POS và đặt hàng trực tuyến) cho cửa hàng giày dép Biti's, hỗ trợ quản lý biến thể sản phẩm theo Màu sắc – Kích cỡ (SKU), tồn kho thời gian thực, khuyến mãi, đổi trả trong 07 ngày, nhập kho, kiểm kê và thống kê doanh thu.

## 1. Công nghệ sử dụng

- **Backend:** PHP 8+ thuần (PDO)
- **Database:** MySQL / MariaDB (XAMPP)
- **Frontend:** HTML5, CSS3, Bootstrap 5 CDN, JavaScript thuần (Fetch API cho các thao tác tức thì)

## 2. Phân quyền người dùng (4 Chức vụ)

- **`CV01` – Quản lý cửa hàng:** Toàn quyền quản trị danh mục, sản phẩm/SKU, khuyến mãi, nhà cung cấp, duyệt nhập kho/kiểm kê, nhân sự, bán POS, xử lý đơn Online, đổi trả và xem Dashboard thống kê.
- **`CV02` – Thu ngân / Bán hàng:** Bán hàng tại quầy POS, in hóa đơn, duyệt/cập nhật đơn Online, lập phiếu đổi trả $\le 7$ ngày, tra cứu sản phẩm (chỉ xem) và khách hàng.
- **`CV03` – Nhân viên tư vấn / Giao nhận:** Tra cứu nhanh giá bán & tồn kho SKU (chỉ xem), xác nhận và cập nhật trạng thái giao đơn hàng Online.
- **`CV04` – Nhân viên kho:** Lập phiếu nhập hàng (`Chờ xác nhận`) và phiếu kiểm kê thực tế (chờ `CV01` phê duyệt để cập nhật tồn kho).
- **Khách hàng (`KHACHHANG`):** Đăng ký, đăng nhập, tìm kiếm/lọc giày, xem tồn kho theo màu/size, quản lý giỏ hàng, áp mã khuyến mãi, đặt đơn Online và theo dõi/hủy đơn `Chờ xác nhận`.

## 3. Lộ trình triển khai (26 User Stories – 5 Sprints)

- **Sprint 0 – Nền móng hệ thống:**
  - Import `database.sql` (22 bảng 3NF + dữ liệu mẫu).
  - Xây dựng `config/db.php`, `config/constants.php`, `includes/auth_guard.php`, `includes/helpers.php` và bộ layout dùng chung (`header_client.php`, `footer_client.php`, `sidebar_admin.php`).
- **Sprint 1 – Xác thực, Phân quyền & Quản lý Kho giày (`US01`, `US02`, `US03`, `US11`, `US12`, `US13`):**
  - `US01`: Khách vãng lai đăng ký tài khoản (`KHACHHANG` + `TAIKHOAN`).
  - `US02`: Đăng nhập 1 cổng duy nhất, tự điều hướng Khách hàng hoặc Nhân viên theo `MaCV`.
  - `US03`: Chặn truy cập trái quyền giữa `CV01`–`CV04` trên menu và URL.
  - `US11`: Quản lý Danh mục, Màu sắc, Kích cỡ chuẩn hóa (có Size 38).
  - `US12`: Thêm/sửa Sản phẩm gốc, biến thể SKU và upload ảnh đại diện / ảnh theo màu.
  - `US13`: Nhân viên bán hàng tra cứu nhanh giá bán và tồn kho SKU (Read-only).
- **Sprint 2 – Luồng Mua sắm & Đặt hàng Trực tuyến (`US04`, `US05`, `US06`, `US07`, `US08`, `US09`, `US10`):**
  - `US04`: Trang chủ tìm kiếm & lọc giày theo Danh mục, Khoảng giá, Kích cỡ, Màu sắc (giá gồm VAT 8%).
  - `US05`: Chi tiết sản phẩm chọn Màu & Size để xem ảnh, mã SKU và tồn kho thực tế.
  - `US06`: Giỏ hàng (`GIOHANG`): thêm, tăng/giảm số lượng, xóa biến thể (chặn vượt tồn kho).
  - `US07`: Kiểm tra và áp dụng mã khuyến mãi (`KHUYENMAI`) hợp lệ.
  - `US08`: Thanh toán đặt hàng Online (COD / Chuyển khoản) tạo `HOADON`, `CHITIETHOADON`, `THANHTOAN` (chưa trừ tồn kho).
  - `US09`: Khách hàng xem lịch sử đơn, tiến trình 4 bước và hủy đơn khi `Chờ xác nhận`.
  - `US10`: Khách hàng cập nhật họ tên, email, địa chỉ giao hàng mặc định.
- **Sprint 3 – Bán hàng tại quầy POS, Xử lý Đơn Online & Đổi trả (`US14`, `US15`, `US16`, `US17`, `US18`):**
  - `US14`: Tìm nhanh mã SKU và tra cứu/tạo nhanh khách hàng qua SĐT tại quầy POS.
  - `US15`: Lập hóa đơn POS, thu tiền, tính tiền thừa, trừ kho qua SQL Transaction và in hóa đơn chuẩn Biti's.
  - `US16`: Nhân viên xác nhận đơn Online (`Chờ xác nhận` $\rightarrow$ `Đã xác nhận`) và tự động trừ tồn kho.
  - `US17`: Chuyển trạng thái `Đang giao` $\rightarrow$ `Hoàn thành` (chốt thanh toán) hoặc `Đã hủy` (tự động cộng hoàn kho).
  - `US18`: Tra cứu hóa đơn gốc $\le 7$ ngày (không giảm giá) và lập phiếu đổi trả (`PHIEUDOITRA`), cộng lại kho nếu đạt chuẩn.
- **Sprint 4 – Nhập kho, Kiểm kê, Nhân sự & Thống kê (`US19`, `US20`, `US21`, `US22`, `US23`, `US24`, `US25`, `US26`):**
  - `US19`: Quản lý Nhà cung cấp (`Đang hợp tác` / `Ngưng`).
  - `US20`: Nhân viên kho (`CV04`) lập phiếu nhập hàng; Quản lý (`CV01`) xác nhận nhập kho và cộng tồn kho.
  - `US21`: Nhân viên kho (`CV04`) lập phiếu kiểm kê; Quản lý (`CV01`) chốt điều chỉnh tồn kho thực tế.
  - `US22`: Quản lý nhân viên, lương cơ bản theo chức vụ (`CHUCVU`) và cấp/khóa tài khoản đăng nhập.
  - `US23`: Quản lý mã khuyến mãi áp dụng chung cho POS và Online.
  - `US24`: Tra cứu danh sách khách hàng và lịch sử hóa đơn mua hàng.
  - `US25`: Dashboard thống kê doanh thu thực (POS vs. Online, đã trừ hoàn trả), sản phẩm bán chạy, cảnh báo SKU sắp hết hàng và xuất file CSV.
  - `US26`: Nút _Xem cửa hàng (Storefront)_ mở nhanh `client/index.php` ở tab mới từ trang quản trị.

## 4. Cấu trúc thư mục

- `config/`: Kết nối MySQL (`db.php`) và hằng số nghiệp vụ (`constants.php`)
- `includes/`: Kiểm tra đăng nhập/phân quyền (`auth_guard.php`), hàm tiện ích (`helpers.php`), giao diện khung (`header_client.php`, `footer_client.php`, `sidebar_admin.php`)
- `models/`: Các hàm truy vấn dữ liệu PDO (`*_model.php`), tách biệt hoàn toàn với HTML
- `assets/`: Tài nguyên tĩnh (`css/`, `js/`, `images/products/`)
- `auth/`: Đăng nhập, đăng ký, đăng xuất
- `client/`: Giao diện mua sắm và quản lý đơn hàng phía Khách hàng
- `admin/`: Giao diện quản trị, bán hàng POS, xử lý đơn, kho vận và thống kê
- `api/`: Các endpoint AJAX trả về JSON (`check_variant.php`, `cart_action.php`, `apply_promo.php`, `pos_search.php`)
- `tests/`: Kịch bản kiểm thử tự động trên môi trường local

## 5. Hướng dẫn cài đặt trên XAMPP

1. Đặt thư mục dự án tại `C:\xampp\htdocs\bitis-store-online`.
2. Bật **Apache** và **MySQL** trên XAMPP Control Panel.
3. Mở `http://localhost/phpmyadmin`, tạo database `bitis_store_online` (collation `utf8mb4_unicode_ci`) và import file `database.sql`.
4. Kiểm tra thông số kết nối trong `config/db.php` (`host=localhost`, `dbname=bitis_store_online`, `user=root`, `pass=''`).
5. Truy cập `http://localhost/bitis-store-online/` (hoặc `/auth/login.php` để đăng nhập).

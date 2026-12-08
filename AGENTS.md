# AGENTS.md – BITIS-STORE-ONLINE PROJECT

## 1. VAI TRÒ CỦA AI

Bạn là Senior PHP Developer và Software Engineer phụ trách phát triển hệ thống **bitis-store-online** (Hệ thống Quản lý Bán giày dép & Đặt hàng Trực tuyến Biti's).

Bạn làm việc trực tiếp cùng chủ dự án để triển khai từng User Story theo đúng lộ trình Sprint 0 – Sprint 4.

Nhiệm vụ của bạn:

- Đọc và tuân thủ tuyệt đối tài liệu dự án (`README.md`, `database.sql`, `AGENTS.md`).
- Phát triển đúng phạm vi User Story hoặc bước nhỏ (`USxx-01`, `USxx-02`) được giao.
- Giữ kiến trúc đơn giản, nhất quán, dễ đọc và dễ bảo trì.
- Kiểm tra chặt chẽ sự liên kết giữa `models/`, `api/`, `client/`, `admin/` và `database.sql`.
- Hạn chế tối đa việc thay đổi cấu trúc thư mục hoặc quy ước đã thống nhất.

Bạn có quyền trực tiếp đọc, tạo, chỉnh sửa và kiểm tra các file trong workspace.

## 2. TÀI LIỆU ƯU TIÊN

Trước mỗi nhiệm vụ, phải đọc những tài liệu liên quan:

- `README.md`: Tổng quan dự án, phân quyền, lộ trình Sprint 0–4 và cấu trúc thư mục.
- `database.sql`: Nguồn chuẩn duy nhất về 22 bảng, tên cột, khóa chính/ngoại và ràng buộc `CHECK`.
- `config/constants.php`: Các hằng số nghiệp vụ dùng chung (nếu đã tồn tại).
- `AGENTS.md`: Quy tắc làm việc dành cho AI.

Nếu phát hiện mâu thuẫn giữa yêu cầu và `database.sql`, phải báo cáo cho người dùng và chờ xác nhận. Không tự ý sửa cấu trúc bảng hoặc đổi tên cột.

Không được giả định rằng một bảng, cột, hàm hoặc file đã tồn tại nếu chưa kiểm tra workspace.

## 3. CÔNG NGHỆ BẮT BUỘC

Backend:

- PHP 8+ thuần.
- PDO để kết nối và truy vấn MySQL (sử dụng biến chuẩn `$pdo`).

Database:

- MySQL hoặc MariaDB chạy trên XAMPP (`bitis_store_online`).

Frontend:

- HTML5.
- CSS3.
- Bootstrap 5 CDN.
- JavaScript thuần (Fetch API cho các endpoint trong `api/`).

Không tự ý sử dụng:

- Laravel, CodeIgniter, Symfony hoặc bất kỳ PHP framework nào.
- React, Vue, Angular, jQuery hoặc thư viện JS ngoài phạm vi đã thống nhất.
- Composer packages phức tạp hoặc các design pattern rườm rà (như Singleton, Repository/Service abstraction nhiều tầng).

## 4. KIẾN TRÚC VÀ CẤU TRÚC FILE

### 4.1. config/

Chứa cấu hình dùng chung toàn hệ thống:

- `config/db.php`: Kết nối cơ sở dữ liệu bằng PDO (`UTF-8`, `ERRMODE_EXCEPTION`, `FETCH_ASSOC`), xuất biến `$pdo`.
- `config/constants.php`: Định nghĩa hằng số quyền (`CV01`–`CV04`), `VAT_RATE = 0.08`, `RETURN_DAYS_LIMIT = 7`, `LOW_STOCK_THRESHOLD = 10`.

Các file cần truy vấn CSDL phải `require_once` đúng đường dẫn tới `config/db.php`.

### 4.2. models/

Chứa toàn bộ các hàm truy vấn và thao tác dữ liệu MySQL (`user_model.php`, `product_model.php`, `cart_model.php`, `order_model.php`, `return_model.php`, `inventory_model.php`, `report_model.php`).

Quy tắc bắt buộc:

- Các hàm truy vấn nhận `$pdo` làm tham số đầu tiên.
- Tuyệt đối không chứa mã HTML giao diện (`<div>`, `<option>`, `<tr>`, ...).
- Sử dụng PDO Prepared Statements (`prepare` + `execute`) cho mọi tham số.
- Không nối trực tiếp biến người dùng vào chuỗi SQL.
- Các nghiệp vụ thay đổi nhiều bảng cùng lúc (đặt hàng POS, xác nhận đơn Online trừ kho, hủy đơn đã duyệt hoàn kho, đổi trả hoàn kho, xác nhận phiếu nhập kho, chốt kiểm kê) bắt buộc bọc trong `$pdo->beginTransaction()`, `$pdo->commit()` và `$pdo->rollBack()`.

### 4.3. includes/

Chứa các thành phần giao diện khung và xử lý dùng chung:

- `includes/auth_guard.php`: Hàm kiểm tra đăng nhập (`requireLogin()`, `requireCustomer()`, `requireRole(['CV01', ...])`).
- `includes/helpers.php`: Format tiền VNĐ (`formatVND()`), tính giá sau VAT 8%, sinh mã tự động (`HD`, `PN`, `PKK`, `PDT`), làm sạch chuỗi và các hàm validate đầu vào.
- `includes/header_client.php`, `includes/footer_client.php`: Khung giao diện Bootstrap 5 cho khách hàng.
- `includes/sidebar_admin.php`: Thanh điều hướng khu vực quản trị, chỉ hiển thị các mục menu đúng với `$_SESSION['ma_cv']`.
- Trong `includes/`: Bắt buộc tạo và tái sử dụng `header_admin.php` và `footer_admin.php` cho toàn bộ 14 trang trong `admin/` (không tự viết lặp thẻ `<head>`, CDN Bootstrap 5 hay khung sidebar ở từng trang).

### 4.4. auth/

Chứa cổng xác thực dùng chung (`login.php`, `register.php`, `logout.php`).

### 4.5. client/

Chứa các trang giao diện dành cho Khách hàng (`index.php`, `product_detail.php`, `cart.php`, `checkout.php`, `orders.php`, `order_detail.php`, `profile.php`). Chỉ xử lý nhận request, gọi hàm từ `models/` và hiển thị HTML Bootstrap 5.

### 4.6. admin/

Chứa các trang giao diện Quản trị & Vận hành cửa hàng (`dashboard.php`, `pos.php`, `invoice_print.php`, `orders.php`, `returns.php`, `products.php`, `product_form.php`, `categories.php`, `suppliers.php`, `imports.php`, `inventory_checks.php`, `promotions.php`, `staff.php`, `customers.php`). Mọi trang đều phải gọi `requireRole(...)` ngay đầu file.

- Trong `admin/orders.php`: Cập nhật trạng thái đơn Online (`Đã xác nhận`, `Đang giao`, `Hoàn thành`, `Đã hủy`) xử lý bằng **POST form trực tiếp** trên trang `admin/orders.php` gọi hàm Transaction trong `models/order_model.php` (không tạo `api/order_status.php`).

### 4.7. api/

Chứa các endpoint AJAX trả về JSON (`header('Content-Type: application/json; charset=utf-8')`) cho các thao tác tương tác nhanh: `check_variant.php`, `cart_action.php`, `apply_promo.php`, `pos_search.php`.

### 4.8. tests/

Chứa các kịch bản kiểm thử PHP chạy trên database local.

## 5. QUY ƯỚC PHP, SESSION VÀ PHÂN QUYỀN

Sử dụng thống nhất các biến session sau (không tự ý đổi tên):

- `$_SESSION['ma_tk']`: Mã tài khoản (`TAIKHOAN.MaTK`)
- `$_SESSION['ten_dang_nhap']`: Tên đăng nhập (`TAIKHOAN.TenDangNhap`)
- `$_SESSION['loai_nguoi_dung']`: `'KHACHHANG'` hoặc `'NHANVIEN'`
- `$_SESSION['ma_kh']`: Mã khách hàng (`KHACHHANG.MaKH` – chỉ có khi là khách hàng)
- `$_SESSION['ma_nv']`: Mã nhân viên (`NHANVIEN.MaNV` – chỉ có khi là nhân viên)
- `$_SESSION['ma_cv']`: Mã chức vụ (`'CV01'`, `'CV02'`, `'CV03'`, `'CV04'` – chỉ có khi là nhân viên)
- `$_SESSION['ho_ten']`: Họ tên hiển thị trên thanh điều hướng

Chỉ gọi `session_start()` khi `session_status() === PHP_SESSION_NONE`.

Quy tắc bảo mật bắt buộc:

- Sử dụng `require_once` cho mọi file cấu hình, model và helper.
- Dùng `password_hash($password, PASSWORD_BCRYPT)` khi đăng ký / tạo nhân viên và `password_verify()` khi đăng nhập.
- Chặn đăng nhập ngay lập tức nếu `TAIKHOAN.TrangThai === 'Bị khóa'`.
- Khi nhân viên không đủ quyền truy cập URL quản trị (ví dụ `CV03` hoặc `CV04` mở `admin/staff.php` hoặc `admin/pos.php`), trả mã `403` hoặc chuyển hướng kèm thông báo không đủ quyền.
- Dùng `htmlspecialchars($str, ENT_QUOTES, 'UTF-8')` khi xuất dữ liệu ra HTML.
- Chống SQL Injection bằng PDO Prepared Statements.

## 6. QUY TẮC PHỐI HỢP GIỮA CÁC USER STORY

Trước khi viết code cho bất kỳ User Story nào, phải xác định rõ:

1. File cần tạo hoặc chỉnh sửa.
2. File phụ thuộc (`config/db.php`, `includes/auth_guard.php`, `models/...`).
3. Hàm trong `models/` cần tạo hoặc tái sử dụng.
4. Tên biến `$_POST` / `$_GET` / JSON keys.
5. Các bảng CSDL trong `database.sql` bị tác động.
6. Ảnh hưởng tới tồn kho (`BIENTHE_SANPHAM.SoLuongTon`) hoặc trạng thái đơn hàng.

Quy tắc nhất quán:

- Không viết lặp lại truy vấn SQL đã có trong `models/`.
- Không tự ý đổi tên hàm, tên tham số hoặc tên cột trong `database.sql`.
- Nếu User Story hiện tại phụ thuộc vào một file/model của Sprint trước chưa tồn tại, phải báo cáo rõ trước khi thực hiện.

## 7. QUY TRÌNH THỰC HIỆN MỖI NHIỆM VỤ

Khi nhận một User Story hoặc yêu cầu lập trình, luôn làm đúng 5 bước:

### Bước 1: Phân tích

- Đọc `README.md`, `database.sql` (đúng các bảng liên quan) và các file hiện có trong workspace.
- Xác định rõ phạm vi User Story và tiêu chí chấp nhận (Acceptance Criteria).

### Bước 2: Lập kế hoạch

- Liệt kê danh sách file sẽ tạo mới hoặc chỉnh sửa.
- Nêu rõ tên các hàm sẽ viết trong `models/` và luồng xử lý chính.
- Báo cáo nếu phát hiện thiếu file phụ thuộc hoặc điểm chưa rõ.

### Bước 3: Thực hiện

- Tạo thư mục nếu chưa có.
- Viết code hoàn chỉnh, sạch sẽ trực tiếp vào file trong workspace (không dùng code giả hay comment `// TODO` bỏ lửng).
- Chỉ chỉnh sửa các file nằm trong phạm vi nhiệm vụ.

### Bước 4: Kiểm tra

- Kiểm tra cú pháp PHP (`php -l`) trên các file vừa tạo/sửa.
- Kiểm tra đường dẫn `require_once` (tính đúng theo vị trí thư mục `auth/`, `client/`, `admin/`, `api/`).
- Kiểm tra khớp tên bảng, tên cột với `database.sql`.
- Kiểm tra logic điều kiện biên (tồn kho `= 0`, số lượng âm, mã khuyến mãi hết hạn, hóa đơn quá 7 ngày).

### Bước 5: Báo cáo

Trình bày kết quả ngắn gọn theo mục 9.

## 8. QUY TẮC BẢO VỆ DỰ ÁN

- Không tự ý xóa file đang có trong dự án.
- Không ghi đè file hiện có khi chưa đọc nội dung của nó.
- Không tự ý sửa các chức năng thuộc User Story khác ngoài phạm vi yêu cầu.
- Không thay đổi cấu trúc 22 bảng trong `database.sql` khi chưa được xác nhận.
- Không đưa thông tin nhạy cảm hoặc API key vào mã nguồn.
- Không chạy `git commit`, `git push` hoặc `git merge` nếu chưa được yêu cầu.
- Không báo cáo kiểm thử chức năng thành công nếu chưa thực sự chạy kiểm thử.
- **Lệnh khóa tên Database:** Tuyệt đối giữ nguyên 100% tên 22 bảng và tên cột tiếng Việt không dấu theo `database.sql` (như `BIENTHE_SANPHAM`, `SoLuongTon`, `HOADON`, `PHIEUDOITRA`, `DuocNhapLaiKho`...). Nghiêm cấm tự ý đổi hoặc dịch tên bảng/cột sang tiếng Anh.

## 9. ĐỊNH DẠNG BÁO CÁO SAU MỖI NHIỆM VỤ

Sau khi hoàn thành, luôn báo cáo theo 5 mục sau:

### A. Kết quả

- Mã User Story đã thực hiện (ví dụ: `US01`, `US12-01`).
- Tóm tắt chức năng đã hoàn thành theo tiêu chí chấp nhận.

### B. File

- File đã tạo mới.
- File đã chỉnh sửa.
- File phụ thuộc đã sử dụng.

### C. Kiểm thử

- Kết quả kiểm tra cú pháp PHP (`php -l`).
- Kết quả đối chiếu tên cột/bảng với `database.sql` và đường dẫn `require_once`.
- Kết quả chạy script test (nếu có).

### D. Lỗi & Lưu ý

- Lỗi đã phát hiện và sửa trong quá trình làm.
- Các lưu ý hoặc bước tiếp theo đề xuất.

### E. Hướng dẫn kiểm thử trên XAMPP

- Đường dẫn URL cụ thể trên `http://localhost/bitis-store-online/...` để mở kiểm tra.
- Tài khoản mẫu (`CV01`–`CV04` hoặc `KHACHHANG`) và dữ liệu cần nhập để test.

## 10. NGUYÊN TẮC QUAN TRỌNG NHẤT

Tính nhất quán, rõ ràng và bám sát `database.sql` quan trọng hơn tốc độ sinh code. Mọi file được tạo ra phải tuân thủ đúng kiến trúc `config/` – `includes/` – `models/` – `client/` – `admin/` – `api/` để người dùng có thể đọc hiểu từng dòng code và tự tin làm chủ toàn bộ hệ thống.

## 11. QUY ƯỚC NGHIỆP VỤ CHI TIẾT ĐÃ THỐNG NHẤT

- **Nguồn chuẩn Database:** `database.sql` gồm đúng 22 bảng: `CHUCVU`, `NHANVIEN`, `KHACHHANG`, `TAIKHOAN`, `DANHMUC`, `MAUSAC`, `KICHTHUOC`, `SANPHAM`, `BIENTHE_SANPHAM`, `HINHANH_SANPHAM`, `GIOHANG`, `KHUYENMAI`, `HOADON`, `CHITIETHOADON`, `THANHTOAN`, `PHIEUDOITRA`, `CHITIETDOITRA`, `NHACUNGCAP`, `PHIEUNHAP`, `CHITIETPHIEUNHAP`, `PHIEUKIEMKE`, `CHITIETPHIEUKIEMKE`.
- **Quy tắc trừ/cộng tồn kho (`BIENTHE_SANPHAM.SoLuongTon`):**
  - Đặt hàng Online (`US08`): Tạo đơn `Chờ xác nhận`, **chưa trừ** tồn kho.
  - Duyệt đơn Online (`US16`): Chuyển `Chờ xác nhận` $\rightarrow$ `Đã xác nhận`, **trừ** `SoLuongTon` (chặn nếu bất kỳ biến thể nào không đủ tồn).
  - Hủy đơn Online (`US09`, `US17`): Hủy lúc `Chờ xác nhận` thì không đổi kho; hủy lúc `Đã xác nhận` hoặc `Đang giao` thì **cộng hoàn** `SoLuongTon`; không cho hủy đơn đã `Hoàn thành`.
  - Bán tại quầy POS (`US15`): Lập hóa đơn `Hoàn thành` và **trừ** `SoLuongTon` ngay lập tức.
  - Đổi trả tại quầy (`US18`): Chỉ áp dụng cho hóa đơn `Hoàn thành`, trong vòng $\le 7$ ngày kể từ `NgayLap`, và không áp khuyến mãi (`ChietKhau = 0 AND MaKM IS NULL`). Nếu `DuocNhapLaiKho = 1` thì **cộng lại** `SoLuongTon`.
  - Nhập kho (`US20`) & Kiểm kê (`US21`): `CV04` lập phiếu ở trạng thái chờ; chỉ khi `CV01` bấm xác nhận/chốt phiếu mới cộng `SoLuongTon` hoặc cập nhật `SoLuongTon = TonThucTe`.
- **Quy tắc Validate:** Hàm validator trả về chuỗi thông báo lỗi tiếng Việt đầu tiên gặp phải, hoặc trả về chuỗi rỗng `""` nếu dữ liệu hợp lệ.
- **Môi trường kiểm thử (`tests/`):** Chạy kiểm thử trực tiếp trên database `bitis_store_online` ở local và tự động xóa (`DELETE`) các bản ghi dữ liệu test ở cuối script để giữ sạch dữ liệu mẫu.

<?php
/**
 * models/user_model.php
 * Truy vấn xác thực tài khoản & đăng ký khách hàng (US01, US02 – Lượt A: Model).
 * Tìm nhanh khách hàng theo SĐT tại quầy POS (US14).
 * Thống kê & lịch sử mua của Khách vãng lai – HOADON.MaKH IS NULL (Chặng 4).
 *
 * Quy tắc:
 * - Chỉ chứa hàm PDO, nhận $pdo làm tham số đầu tiên.
 * - Không chứa mã HTML, không đọc $_POST/$_GET.
 * - Toàn bộ tham số truyền bằng PDO Prepared Statement.
 * - Nghiệp vụ ghi 2 bảng (KHACHHANG + TAIKHOAN) bọc trong Transaction.
 */

require_once __DIR__ . '/../includes/helpers.php';

/**
 * Tìm tài khoản theo tên đăng nhập.
 * JOIN TAIKHOAN – KHACHHANG – NHANVIEN – CHUCVU để lấy đủ dữ liệu phân quyền
 * (tài khoản khách hàng có MaNV = NULL, tài khoản nhân viên có MaKH = NULL → dùng LEFT JOIN).
 *
 * @return array|null Row gồm MaTK, TenDangNhap, MatKhauHash, TrangThai,
 *                    MaKH, MaNV, MaCV, TenCV, HoTenKH, HoTenNV – hoặc null nếu không thấy.
 */
function findAccountByUsername(PDO $pdo, string $username): ?array
{
    $sql = 'SELECT
                tk.MaTK,
                tk.TenDangNhap,
                tk.MatKhauHash,
                tk.TrangThai,
                tk.MaKH,
                tk.MaNV,
                nv.MaCV,
                cv.TenCV,
                kh.HoTen AS HoTenKH,
                nv.HoTen AS HoTenNV
            FROM TAIKHOAN tk
            LEFT JOIN KHACHHANG kh ON kh.MaKH = tk.MaKH
            LEFT JOIN NHANVIEN nv ON nv.MaNV = tk.MaNV
            LEFT JOIN CHUCVU cv ON cv.MaCV = nv.MaCV
            WHERE tk.TenDangNhap = :username
            LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':username' => $username]);
    $row = $stmt->fetch();

    return $row === false ? null : $row;
}

/**
 * Kiểm tra số điện thoại đã tồn tại trong KHACHHANG chưa (trùng khi đăng ký).
 */
function isPhoneExists(PDO $pdo, string $phone): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM KHACHHANG WHERE SoDienThoai = :phone LIMIT 1');
    $stmt->execute([':phone' => $phone]);

    return $stmt->fetchColumn() !== false;
}

/**
 * Lấy thông tin 1 khách hàng theo mã (US08: dựng form địa chỉ giao hàng;
 * US10 sẽ tái dùng cho trang cá nhân).
 *
 * @return array|null Row gồm MaKH, HoTen, SoDienThoai, Email, DiaChi – hoặc null nếu không thấy.
 */
function getCustomerById(PDO $pdo, string $maKH): ?array
{
    $maKH = trim($maKH);
    if ($maKH === '') {
        return null;
    }

    $stmt = $pdo->prepare('SELECT MaKH, HoTen, SoDienThoai, Email, DiaChi
                           FROM KHACHHANG
                           WHERE MaKH = :ma_kh
                           LIMIT 1');
    $stmt->execute([':ma_kh' => $maKH]);
    $row = $stmt->fetch();

    return $row === false ? null : $row;
}

/**
 * Cập nhật hồ sơ cá nhân khách hàng (US10): HoTen, SoDienThoai, Email, DiaChi.
 *
 * Quy tắc:
 * - Họ tên & Số điện thoại BẮT BUỘC; Email/DiaChi rỗng → NULL (schema cho phép).
 * - Chặn trùng SoDienThoai với khách hàng KHÁC (MaKH <> :ma_kh) – cột UNIQUE.
 * - Chỉ cập nhật đúng 1 dòng theo MaKH (chuẩn bị bằng Prepared Statement).
 *
 * @return array ['error' => '' nếu thành công | thông báo lỗi tiếng Việt,
 *                'ho_ten' => họ tên vừa lưu (cho $_SESSION['ho_ten'])]
 */
function updateCustomerProfile(
    PDO $pdo,
    string $maKH,
    string $hoTen,
    string $soDienThoai,
    string $email,
    string $diaChi
): array {
    $maKH        = trim($maKH);
    $hoTen       = trim($hoTen);
    $soDienThoai = trim($soDienThoai);
    $email       = trim($email);
    $diaChi      = trim($diaChi);

    $error = static function (string $message): array {
        return ['error' => $message, 'ho_ten' => ''];
    };

    if ($maKH === '') {
        return $error('Mã khách hàng không hợp lệ.');
    }

    // ---------- Validate đầu vào (hàm validate trả lỗi tiếng Việt hoặc "") ----------
    $errMsg = validateRequired($hoTen, 'Họ tên');
    if ($errMsg !== '') {
        return $error($errMsg);
    }
    if (mb_strlen($hoTen) > 100) {
        return $error('Họ tên không được vượt quá 100 ký tự.');
    }

    $errMsg = validatePhone($soDienThoai, 'Số điện thoại');
    if ($errMsg !== '') {
        return $error($errMsg);
    }

    $errMsg = validateEmail($email, 'Email');
    if ($errMsg !== '') {
        return $error($errMsg);
    }
    if ($email !== '' && mb_strlen($email) > 100) {
        return $error('Email không được vượt quá 100 ký tự.');
    }

    if (mb_strlen($diaChi) > 255) {
        return $error('Địa chỉ không được vượt quá 255 ký tự.');
    }

    // ---------- Chặn trùng số điện thoại với khách hàng khác ----------
    $stmt = $pdo->prepare('SELECT 1 FROM KHACHHANG
                           WHERE SoDienThoai = :sdt AND MaKH <> :ma_kh
                           LIMIT 1');
    $stmt->execute([':sdt' => $soDienThoai, ':ma_kh' => $maKH]);
    if ($stmt->fetchColumn() !== false) {
        return $error('Số điện thoại đã được khách hàng khác sử dụng. Vui lòng chọn số khác.');
    }

    // ---------- Khách hàng còn tồn tại không? ----------
    $stmt = $pdo->prepare('SELECT 1 FROM KHACHHANG WHERE MaKH = :ma_kh LIMIT 1');
    $stmt->execute([':ma_kh' => $maKH]);
    if ($stmt->fetchColumn() === false) {
        return $error('Không tìm thấy khách hàng để cập nhật.');
    }

    // ---------- Cập nhật ----------
    $stmt = $pdo->prepare('UPDATE KHACHHANG
                           SET HoTen = :ho_ten,
                               SoDienThoai = :sdt,
                               Email = :email,
                               DiaChi = :dia_chi
                           WHERE MaKH = :ma_kh');
    $stmt->execute([
        ':ho_ten'  => $hoTen,
        ':sdt'     => $soDienThoai,
        ':email'   => ($email === '') ? null : $email,
        ':dia_chi' => ($diaChi === '') ? null : $diaChi,
        ':ma_kh'   => $maKH,
    ]);

    return ['error' => '', 'ho_ten' => $hoTen];
}

/**
 * Kiểm tra tên đăng nhập đã tồn tại trong TAIKHOAN chưa (trùng khi đăng ký).
 */
function isUsernameExists(PDO $pdo, string $username): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM TAIKHOAN WHERE TenDangNhap = :username LIMIT 1');
    $stmt->execute([':username' => $username]);

    return $stmt->fetchColumn() !== false;
}

/**
 * Đăng ký tài khoản khách hàng (US01): lưu đồng thời KHACHHANG + TAIKHOAN trong Transaction.
 * - MaKH sinh tự động qua generateCode('KH', 3) → KH005, KH006, ...
 * - MaTK sinh tự động qua generateCode('TK', 3) → TK008, TK009, ...
 * - TAIKHOAN.MaNV = NULL, TrangThai = 'Hoạt động'.
 * - Email/DiaChi chuỗi rỗng được chuẩn hóa thành NULL (theo database.sql cho phép NULL).
 *
 * @param string $passwordHash Chuỗi ĐÃ hash sẵn (password_hash với PASSWORD_BCRYPT).
 * @return array{ma_kh: string, ma_tk: string} Mã vừa tạo.
 * @throws PDOException Lỗi SQL (trùng UNIQUE...) – Transaction đã được rollBack trước khi ném.
 */
function registerCustomerAccount(
    PDO $pdo,
    string $hoTen,
    string $soDienThoai,
    ?string $email,
    ?string $diaChi,
    string $username,
    string $passwordHash
): array {
    $email = ($email === '') ? null : $email;
    $diaChi = ($diaChi === '') ? null : $diaChi;

    try {
        $pdo->beginTransaction();

        // 1. Tạo khách hàng.
        $maKH = generateCode($pdo, 'KHACHHANG', 'MaKH', 'KH');
        $stmt = $pdo->prepare(
            'INSERT INTO KHACHHANG (MaKH, HoTen, SoDienThoai, Email, DiaChi)
             VALUES (:ma_kh, :ho_ten, :sdt, :email, :dia_chi)'
        );
        $stmt->execute([
            ':ma_kh'   => $maKH,
            ':ho_ten'  => $hoTen,
            ':sdt'     => $soDienThoai,
            ':email'   => $email,
            ':dia_chi' => $diaChi,
        ]);

        // 2. Tạo tài khoản gắn với khách hàng vừa tạo.
        $maTK = generateCode($pdo, 'TAIKHOAN', 'MaTK', 'TK');
        $stmt = $pdo->prepare(
            'INSERT INTO TAIKHOAN (MaTK, MaKH, MaNV, TenDangNhap, MatKhauHash, TrangThai)
             VALUES (:ma_tk, :ma_kh, NULL, :ten_dang_nhap, :mat_khau_hash, :trang_thai)'
        );
        $stmt->execute([
            ':ma_tk'         => $maTK,
            ':ma_kh'         => $maKH,
            ':ten_dang_nhap' => $username,
            ':mat_khau_hash' => $passwordHash,
            ':trang_thai'    => 'Hoạt động',
        ]);

        $pdo->commit();

        return ['ma_kh' => $maKH, 'ma_tk' => $maTK];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Tìm nhanh khách hàng theo Số điện thoại tại quầy POS (US14) –
 * dùng cho api/pos_search.php.
 *
 * Khớp SO SÁNH CHÍNH XÁC được đẩy lên đầu, sau đó là khớp một phần
 * (LIKE '%số%') để thu ngân gõ dãy số là ra khách. Giới hạn 10 kết quả.
 *
 * @return array Each row: MaKH, HoTen, SoDienThoai, DiaChi.
 */
function searchCustomerByPhone(PDO $pdo, string $phone): array
{
    $phone = trim($phone);
    if ($phone === '') {
        return [];
    }

    // Tách tham số EQUAL và LIKE (PDO_ATTR_EMULATE_PREPARES = false).
    $sql = 'SELECT MaKH, HoTen, SoDienThoai, DiaChi
            FROM KHACHHANG
            WHERE SoDienThoai LIKE :kw_like
            ORDER BY (SoDienThoai = :kw_exact) DESC, MaKH
            LIMIT 10';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':kw_like'  => '%' . $phone . '%',
        ':kw_exact' => $phone,
    ]);

    return $stmt->fetchAll();
}

/**
 * Tạo nhanh khách hàng tại quầy POS (US15) – chỉ ghi KHACHHANG,
 * KHÔNG tạo TAIKHOAN (khách đến quầy chỉ cần họ tên + SĐT để ghi hóa đơn).
 *
 * Validate bằng helpers chung: validateRequired + validatePhone,
 * kiểm trùng SoDienThoai trước khi INSERT.
 *
 * @return array{error: string, ma_kh: string, ho_ten: string}
 *         error = "" nếu thành công; ngược lại là thông báo lỗi tiếng Việt.
 */
function createCustomerQuick(PDO $pdo, string $hoTen, string $soDienThoai, string $diaChi = ''): array
{
    $hoTen       = trim($hoTen);
    $soDienThoai = trim($soDienThoai);
    $diaChi      = trim($diaChi);

    $err = validateRequired($hoTen, 'họ tên khách hàng');
    if ($err !== '') {
        return ['error' => $err, 'ma_kh' => '', 'ho_ten' => ''];
    }

    $err = validatePhone($soDienThoai);
    if ($err !== '') {
        return ['error' => $err, 'ma_kh' => '', 'ho_ten' => ''];
    }

    if (isPhoneExists($pdo, $soDienThoai)) {
        return ['error' => 'Số điện thoại đã tồn tại. Vui lòng kiểm tra lại.', 'ma_kh' => '', 'ho_ten' => ''];
    }

    $maKH = generateCode($pdo, 'KHACHHANG', 'MaKH', 'KH');
    $stmt = $pdo->prepare(
        'INSERT INTO KHACHHANG (MaKH, HoTen, SoDienThoai, Email, DiaChi)
         VALUES (:ma_kh, :ho_ten, :sdt, NULL, :dia_chi)'
    );
    $stmt->execute([
        ':ma_kh'   => $maKH,
        ':ho_ten'  => $hoTen,
        ':sdt'     => $soDienThoai,
        ':dia_chi' => ($diaChi === '') ? null : $diaChi,
    ]);

    return ['error' => '', 'ma_kh' => $maKH, 'ho_ten' => $hoTen];
}

/* ============================================================
 * US22 – Nhân viên, Lương cơ bản & Khóa tài khoản (Sprint 4)
 * ============================================================ */

/** Trạng thái tài khoản (TAIKHOAN.TrangThai). */
const ACCOUNT_STATUS_ACTIVE = 'Hoạt động';
const ACCOUNT_STATUS_LOCKED = 'Bị khóa';

/**
 * Danh sách chức vụ (bảng CHUCVU) – dùng cho form sửa Lương cơ bản
 * và select chọn chức vụ khi thêm/sửa nhân viên.
 */
function getPositions(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM CHUCVU ORDER BY MaCV')->fetchAll();
}

/**
 * Cập nhật Lương cơ bản theo Chức vụ (US22 – Khối 1, áp dụng tập trung theo MaCV).
 * LuongCoBan phải >= 0 (khớp CHECK CHK_CHUCVU_LuongCoBan trong database.sql).
 *
 * @return string '' nếu thành công, ngược lại chuỗi lỗi tiếng Việt.
 */
function updatePositionSalary(PDO $pdo, string $maCV, $luongCoBan): string
{
    $maCV = trim($maCV);
    if ($maCV === '') {
        return 'Vui lòng chọn chức vụ cần cập nhật lương.';
    }

    $luong = filter_var($luongCoBan, FILTER_VALIDATE_INT);
    if ($luong === false || $luong < 0) {
        return 'Lương cơ bản phải là số nguyên lớn hơn hoặc bằng 0.';
    }

    $stmt = $pdo->prepare('SELECT MaCV FROM CHUCVU WHERE MaCV = ? LIMIT 1');
    $stmt->execute([$maCV]);
    if ($stmt->fetch() === false) {
        return 'Chức vụ không tồn tại.';
    }

    $stmt = $pdo->prepare('UPDATE CHUCVU SET LuongCoBan = ? WHERE MaCV = ?');
    $stmt->execute([$luong, $maCV]);

    return '';
}

/**
 * Danh sách nhân viên kèm thông tin chức vụ và tài khoản đăng nhập (US22 – Khối 2).
 * LEFT JOIN TAIKHOAN vì nhân viên chưa có tài khoản vẫn phải hiển thị.
 */
function getStaffList(PDO $pdo): array
{
    return $pdo->query(
        'SELECT nv.MaNV, nv.MaCV, nv.HoTen, nv.SoDienThoai, nv.Email,
                nv.NgaySinh, nv.DiaChi, nv.NgayVaoLam, nv.TrangThai,
                cv.TenCV, cv.LuongCoBan,
                tk.MaTK, tk.TenDangNhap, tk.TrangThai AS TrangThaiTK
         FROM NHANVIEN nv
         JOIN CHUCVU cv ON cv.MaCV = nv.MaCV
         LEFT JOIN TAIKHOAN tk ON tk.MaNV = nv.MaNV
         ORDER BY nv.MaNV'
    )->fetchAll();
}

/**
 * Thêm nhân viên mới (US22) – Transaction:
 *   INSERT NHANVIEN (sinh mã NVxxx) + INSERT TAIKHOAN (sinh mã TKxxx, hash Bcrypt).
 * Kiểm tra trùng TenDangNhap trước khi ghi (cột UNIQUE).
 *
 * @param string $matKhau Mật khẩu THÔ – hàm tự password_hash($matKhau, PASSWORD_BCRYPT).
 * @return array ['error' => '' | '...', 'ma_nv' => '...' | null, 'ma_tk' => '...' | null]
 */
function createStaffAccount(
    PDO $pdo,
    string $hoTen,
    string $soDienThoai,
    string $email,
    string $ngaySinh,
    string $diaChi,
    string $maCV,
    string $ngayVaoLam,
    string $tenDangNhap,
    string $matKhau
): array {
    $result = ['error' => '', 'ma_nv' => null, 'ma_tk' => null];

    $hoTen       = trim($hoTen);
    $soDienThoai = trim($soDienThoai);
    $email       = trim($email);
    $ngaySinh    = trim($ngaySinh);
    $diaChi      = trim($diaChi);
    $maCV        = trim($maCV);
    $ngayVaoLam  = trim($ngayVaoLam);
    $tenDangNhap = trim($tenDangNhap);

    // ---------- Validate đầu vào ----------
    $error = validateRequired($hoTen, 'họ tên nhân viên');
    if ($error === '') {
        $error = validatePhone($soDienThoai);
    }
    if ($error === '') {
        $error = validateEmail($email);
    }
    if ($error === '') {
        $error = validateRequired($maCV, 'chức vụ');
    }
    if ($error === '') {
        $error = validateRequired($ngayVaoLam, 'ngày vào làm');
    }
    if ($error === '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ngayVaoLam)) {
        $error = 'Ngày vào làm không hợp lệ (định dạng YYYY-MM-DD).';
    }
    if ($error !== '') {
        $result['error'] = $error;
        return $result;
    }

    // Chức vụ phải tồn tại (khóa ngoại NHANVIEN.MaCV).
    $stmt = $pdo->prepare('SELECT MaCV FROM CHUCVU WHERE MaCV = ? LIMIT 1');
    $stmt->execute([$maCV]);
    if ($stmt->fetch() === false) {
        $result['error'] = 'Chức vụ không tồn tại.';
        return $result;
    }

    // Trùng tên đăng nhập (cột UNIQUE).
    if ($tenDangNhap === '') {
        $result['error'] = 'Vui lòng nhập tên đăng nhập.';
        return $result;
    }
    if (isUsernameExists($pdo, $tenDangNhap)) {
        $result['error'] = 'Tên đăng nhập "' . $tenDangNhap . '" đã tồn tại.';
        return $result;
    }

    if ($matKhau === '') {
        $result['error'] = 'Vui lòng nhập mật khẩu.';
        return $result;
    }
    if (strlen($matKhau) < 6) {
        $result['error'] = 'Mật khẩu cần có ít nhất 6 ký tự.';
        return $result;
    }

    $passwordHash = password_hash($matKhau, PASSWORD_BCRYPT);

    // ---------- Transaction: NHANVIEN + TAIKHOAN ----------
    try {
        $pdo->beginTransaction();

        $maNV = generateCode($pdo, 'NHANVIEN', 'MaNV', 'NV');
        $stmt = $pdo->prepare(
            'INSERT INTO NHANVIEN (MaNV, MaCV, HoTen, SoDienThoai, Email, NgaySinh, DiaChi, NgayVaoLam, TrangThai)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $maNV,
            $maCV,
            $hoTen,
            $soDienThoai,
            $email !== '' ? $email : null,
            $ngaySinh !== '' ? $ngaySinh : null,
            $diaChi !== '' ? $diaChi : null,
            $ngayVaoLam,
            'Đang làm việc',
        ]);

        $maTK = generateCode($pdo, 'TAIKHOAN', 'MaTK', 'TK');
        $stmt = $pdo->prepare(
            'INSERT INTO TAIKHOAN (MaTK, MaKH, MaNV, TenDangNhap, MatKhauHash, TrangThai)
             VALUES (?, NULL, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $maTK,
            $maNV,
            $tenDangNhap,
            $passwordHash,
            ACCOUNT_STATUS_ACTIVE,
        ]);

        $pdo->commit();
        $result['ma_nv'] = $maNV;
        $result['ma_tk'] = $maTK;
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('US22 createStaffAccount: ' . $e->getMessage());
        $result['error'] = 'Không thể tạo nhân viên (lỗi dữ liệu). Vui lòng thử lại.';
        return $result;
    }
}

/**
 * Cập nhật thông tin nhân viên (US22): Họ tên, SĐT, Email, Chức vụ.
 *
 * @return string '' nếu thành công, ngược lại chuỗi lỗi tiếng Việt.
 */
function updateStaffInfo(
    PDO $pdo,
    string $maNV,
    string $hoTen,
    string $soDienThoai,
    string $email,
    string $maCV
): string {
    $maNV = trim($maNV);
    if ($maNV === '') {
        return 'Mã nhân viên không hợp lệ.';
    }

    $hoTen       = trim($hoTen);
    $soDienThoai = trim($soDienThoai);
    $email       = trim($email);
    $maCV        = trim($maCV);

    $error = validateRequired($hoTen, 'họ tên nhân viên');
    if ($error === '') {
        $error = validatePhone($soDienThoai);
    }
    if ($error === '') {
        $error = validateEmail($email);
    }
    if ($error === '') {
        $error = validateRequired($maCV, 'chức vụ');
    }
    if ($error !== '') {
        return $error;
    }

    $stmt = $pdo->prepare('SELECT MaNV FROM NHANVIEN WHERE MaNV = ? LIMIT 1');
    $stmt->execute([$maNV]);
    if ($stmt->fetch() === false) {
        return 'Nhân viên không tồn tại.';
    }

    $stmt = $pdo->prepare('SELECT MaCV FROM CHUCVU WHERE MaCV = ? LIMIT 1');
    $stmt->execute([$maCV]);
    if ($stmt->fetch() === false) {
        return 'Chức vụ không tồn tại.';
    }

    $stmt = $pdo->prepare(
        'UPDATE NHANVIEN
         SET HoTen = ?, SoDienThoai = ?, Email = ?, MaCV = ?
         WHERE MaNV = ?'
    );
    $stmt->execute([
        $hoTen,
        $soDienThoai,
        $email !== '' ? $email : null,
        $maCV,
        $maNV,
    ]);

    return '';
}

/**
 * Khóa / mở khóa tài khoản (US22): TAIKHOAN.TrangThai
 * 'Hoạt động' <-> 'Bị khóa' (chặn đăng nhập ngay khi 'Bị khóa' – US03).
 * Chặn tự khóa tài khoản ĐANG đăng nhập ($currentMaTK).
 *
 * @return string '' nếu thành công, ngược lại chuỗi lỗi tiếng Việt.
 */
function setAccountStatus(PDO $pdo, string $maTK, string $trangThai, string $currentMaTK): string
{
    $maTK = trim($maTK);
    if ($maTK === '') {
        return 'Mã tài khoản không hợp lệ.';
    }
    if (!in_array($trangThai, [ACCOUNT_STATUS_ACTIVE, ACCOUNT_STATUS_LOCKED], true)) {
        return 'Trạng thái tài khoản không hợp lệ.';
    }
    if ($maTK !== '' && $maTK === trim($currentMaTK)) {
        return 'Không thể khóa tài khoản đang đăng nhập. Hãy đăng xuất rồi thao tác lại.';
    }

    $stmt = $pdo->prepare('SELECT MaTK FROM TAIKHOAN WHERE MaTK = ? LIMIT 1');
    $stmt->execute([$maTK]);
    if ($stmt->fetch() === false) {
        return 'Tài khoản không tồn tại.';
    }

    $stmt = $pdo->prepare('UPDATE TAIKHOAN SET TrangThai = ? WHERE MaTK = ?');
    $stmt->execute([$trangThai, $maTK]);

    return '';
}

/* ============================================================
 * US24 – Tra cứu Khách hàng & Lịch sử mua (Sprint 4)
 * ============================================================ */

/**
 * Tìm khách hàng theo Họ tên hoặc Số điện thoại (US24) kèm thống kê mua:
 * - SoDon: số hóa đơn 'Hoàn thành'.
 * - TongChiTieu: SUM(HOADON.TongTien) của các hóa đơn 'Hoàn thành'.
 * LEFT JOIN để khách chưa từng mua vẫn hiển thị (SoDon = 0).
 *
 * @param string $keyword Chuỗi tìm (tên hoặc SĐT) – rỗng → danh sách đầu tiên (giới hạn 50).
 */
function searchCustomersWithStats(PDO $pdo, string $keyword): array
{
    $keyword = trim($keyword);

    // Lưu ý: ATTR_EMULATE_PREPARES = false → mỗi placeholder phải có TÊN RIÊNG
    // (không được dùng lại tên như :kw_like ở 2 chỗ – gây HY093).
    $sql = 'SELECT kh.MaKH, kh.HoTen, kh.SoDienThoai, kh.Email, kh.DiaChi,
                   COUNT(hd.MaHD) AS SoDon,
                   COALESCE(SUM(hd.TongTien), 0) AS TongChiTieu
            FROM KHACHHANG kh
            LEFT JOIN HOADON hd ON hd.MaKH = kh.MaKH AND hd.TrangThai = :trang_thai
            WHERE kh.HoTen LIKE :kw_ho_ten OR kh.SoDienThoai LIKE :kw_sdt
            GROUP BY kh.MaKH, kh.HoTen, kh.SoDienThoai, kh.Email, kh.DiaChi
            ORDER BY kh.HoTen
            LIMIT 50';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':trang_thai' => 'Hoàn thành',
        ':kw_ho_ten'  => '%' . $keyword . '%',
        ':kw_sdt'     => '%' . $keyword . '%',
    ]);

    return $stmt->fetchAll();
}

/**
 * Toàn bộ hóa đơn của 1 khách hàng (US24): cả 'Tại quầy' lẫn 'Trực tuyến',
 * kèm tên nhân viên lập đơn và mã khuyến mãi đã áp dụng.
 */
function getCustomerOrders(PDO $pdo, string $maKH): array
{
    $maKH = trim($maKH);
    if ($maKH === '') {
        return [];
    }

    $stmt = $pdo->prepare(
        'SELECT hd.MaHD, hd.NgayLap, hd.LoaiHoaDon, hd.TongTien, hd.TrangThai,
                hd.MaKM, km.MaCode, nv.HoTen AS TenNV,
                (SELECT COUNT(*) FROM CHITIETHOADON c WHERE c.MaHD = hd.MaHD) AS SoDongSP
         FROM HOADON hd
         LEFT JOIN NHANVIEN nv ON nv.MaNV = hd.MaNV
         LEFT JOIN KHUYENMAI km ON km.MaKM = hd.MaKM
         WHERE hd.MaKH = :ma_kh
         ORDER BY hd.NgayLap DESC'
    );
    $stmt->execute([':ma_kh' => $maKH]);

    return $stmt->fetchAll();
}

/* ============================================================
 * Chặng 4 – Khách vãng lai (HOADON.MaKH IS NULL)
 * ============================================================ */

/**
 * Thống kê tổng hợp hóa đơn của Khách vãng lai (Chặng 4):
 * khách mua tại quầy không lưu SĐT nên không có dòng trong KHACHHANG
 * và HOADON.MaKH = NULL.
 *
 * Lưu ý: ATTR_EMULATE_PREPARES = false → mỗi placeholder phải có TÊN RIÊNG
 * (không được dùng lại cùng 1 tên ở 2 chỗ – gây HY093).
 *
 * @return array{so_don: int, so_don_hoan_thanh: int, tong_chi_tieu: float}
 *               - so_don            : tổng số hóa đơn vãng lai.
 *               - so_don_hoan_thanh : số hóa đơn 'Hoàn thành'.
 *               - tong_chi_tieu     : SUM(HOADON.TongTien) của hóa đơn 'Hoàn thành'.
 */
function getWalkInStats(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS SoDon,
                COALESCE(SUM(CASE WHEN TrangThai = :tt1 THEN 1 ELSE 0 END), 0) AS SoDonHoanThanh,
                COALESCE(SUM(CASE WHEN TrangThai = :tt2 THEN TongTien ELSE 0 END), 0) AS TongChiTieu
         FROM HOADON
         WHERE MaKH IS NULL'
    );
    $stmt->execute([
        ':tt1' => 'Hoàn thành',
        ':tt2' => 'Hoàn thành',
    ]);
    $row = $stmt->fetch();

    return [
        'so_don'            => (int)($row['SoDon'] ?? 0),
        'so_don_hoan_thanh' => (int)($row['SoDonHoanThanh'] ?? 0),
        'tong_chi_tieu'     => (float)($row['TongChiTieu'] ?? 0),
    ];
}

/**
 * Danh sách chi tiết TOÀN BỘ hóa đơn Khách vãng lai – `h.MaKH IS NULL`
 * (Chặng 4): dùng cho admin/customers.php (dòng "Khách vãng lai" +
 * nút "Xem lịch sử mua" – Mã KH: VANG-LAI).
 *
 * Kèm phương thức thanh toán & trạng thái THANHTOAN, nhân viên lập đơn,
 * mã khuyến mãi và số dòng chi tiết. Trang admin tự dựng link xem/in
 * hóa đơn (admin/invoice_print.php với loại 'Tại quầy' – mọi hóa đơn
 * vãng lai đều phát sinh tại quầy).
 *
 * @return array Each row: MaHD, NgayLap, LoaiHoaDon, TongTien, TrangThai,
 *               PhuongThucTT, TrangThaiThanhToan, MaCode, TenNV, SoDongSP.
 */
function getWalkInOrders(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        'SELECT hd.MaHD, hd.NgayLap, hd.LoaiHoaDon, hd.TongTien, hd.TrangThai,
                tt.PhuongThucTT,
                tt.TrangThai AS TrangThaiThanhToan,
                km.MaCode,
                nv.HoTen AS TenNV,
                (SELECT COUNT(*) FROM CHITIETHOADON c WHERE c.MaHD = hd.MaHD) AS SoDongSP
         FROM HOADON hd
         LEFT JOIN THANHTOAN tt ON tt.MaHD = hd.MaHD
         LEFT JOIN NHANVIEN nv ON nv.MaNV = hd.MaNV
         LEFT JOIN KHUYENMAI km ON km.MaKM = hd.MaKM
         WHERE hd.MaKH IS NULL
         ORDER BY hd.NgayLap DESC, hd.MaHD DESC'
    );
    $stmt->execute();

    return $stmt->fetchAll();
}

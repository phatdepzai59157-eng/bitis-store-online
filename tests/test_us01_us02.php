<?php
/**
 * tests/test_us01_us02.php
 * Kiểm thử US01 & US02 (Lượt A – Model): models/user_model.php
 * Chạy trực tiếp trên database local:  php tests/test_us01_us02.php
 * Tự động DELETE toàn bộ bản ghi test ở cuối script (try/finally).
 */

$root = dirname(__DIR__);
require_once $root . '/config/db.php';
require_once $root . '/includes/helpers.php';
require_once $root . '/models/user_model.php';

$fails = 0;
$passes = 0;

function check(string $label, bool $ok): void
{
    global $fails, $passes;
    if ($ok) {
        $passes++;
        echo "[PASS] $label\n";
    } else {
        $fails++;
        echo "[FAIL] $label\n";
    }
}

// Dữ liệu test (không trùng dữ liệu mẫu trong database.sql).
const TEST_USERNAME = 'test_us01_register';
const TEST_PASSWORD = 'MatKhauTest@123';
const TEST_PHONE = '0900111001';
const TEST_PHONE_DUP = '0900111003';   // case trùng TenDangNhap → KHACHHANG phải rollBack
const DUP_USERNAME = 'admin_quan';     // tài khoản mẫu đã tồn tại

try {
    // ---------- 1. findAccountByUsername: nhân viên ----------
    $acc = findAccountByUsername($pdo, 'admin_quan');
    check('find_nv_tontai', $acc !== null);
    check('find_nv_matk', ($acc['MaTK'] ?? '') === 'TK004');
    check('find_nv_manv_ma', ($acc['MaNV'] ?? '') === 'NV001' && $acc['MaKH'] === null);
    check('find_nv_macv', ($acc['MaCV'] ?? '') === 'CV01');
    check('find_nv_tencv', ($acc['TenCV'] ?? '') === 'Quản lý cửa hàng');
    check('find_nv_hoten', ($acc['HoTenNV'] ?? '') === 'Trần Văn Quản');
    check('find_nv_trangthai', ($acc['TrangThai'] ?? '') === 'Hoạt động');
    check('find_nv_matkhaubatbuoc', !empty($acc['MatKhauHash']));

    // ---------- 2. findAccountByUsername: khách hàng ----------
    $accKh = findAccountByUsername($pdo, 'duonganh');
    check('find_kh_tontai', $accKh !== null);
    check('find_kh_makh', ($accKh['MaKH'] ?? '') === 'KH001' && $accKh['MaNV'] === null);
    check('find_kh_macv_null', $accKh['MaCV'] === null && $accKh['TenCV'] === null);
    check('find_kh_hoten', ($accKh['HoTenKH'] ?? '') === 'Dương Ánh');

    // ---------- 3. findAccountByUsername: không tồn tại ----------
    check('find_khong_tontai', findAccountByUsername($pdo, 'tai_khoan_khong_ton_tai_xyz') === null);

    // ---------- 4. isPhoneExists / isUsernameExists ----------
    check('phone_mau_co', isPhoneExists($pdo, '0912800081') === true);
    check('phone_khong_co', isPhoneExists($pdo, '0900999888') === false);
    check('username_mau_co', isUsernameExists($pdo, 'admin_quan') === true);
    check('username_khong_co', isUsernameExists($pdo, 'username_khong_ton_tai_xyz') === false);

    // ---------- 5. registerCustomerAccount – thành công ----------
    $hash = password_hash(TEST_PASSWORD, PASSWORD_BCRYPT);
    $result = registerCustomerAccount(
        $pdo,
        'Khách Test US01',
        TEST_PHONE,
        '',                                // email rỗng → phải lưu NULL
        '123 Đường Test, TP. Huế',
        TEST_USERNAME,
        $hash
    );
    check('reg_co_ma_kh', str_starts_with($result['ma_kh'], 'KH'));
    check('reg_co_ma_tk', str_starts_with($result['ma_tk'], 'TK'));
    check('reg_ma_kh_lech_mau', $result['ma_kh'] !== 'KH001');
    check('reg_ma_tk_lech_mau', $result['ma_tk'] !== 'TK001');

    // Tra lại qua JOIN để xác nhận dữ liệu đã ghi đúng.
    $accNew = findAccountByUsername($pdo, TEST_USERNAME);
    check('reg_find_lai_duoc', $accNew !== null);
    check('reg_khop_ma', ($accNew['MaKH'] ?? '') === $result['ma_kh']
        && ($accNew['MaTK'] ?? '') === $result['ma_tk']);
    check('reg_la_khach_hang', $accNew['MaNV'] === null && $accNew['MaCV'] === null);
    check('reg_hoten_kh', ($accNew['HoTenKH'] ?? '') === 'Khách Test US01');
    // Email không nằm trong SELECT của findAccountByUsername (đúng spec) → kiểm tra trực tiếp.
    $stmt = $pdo->prepare('SELECT Email FROM KHACHHANG WHERE MaKH = :ma_kh');
    $stmt->execute([':ma_kh' => $result['ma_kh']]);
    check('reg_email_null', $stmt->fetchColumn() === null);
    check('reg_trang_thai_hoat_dong', ($accNew['TrangThai'] ?? '') === 'Hoạt động');
    check('reg_password_verify', password_verify(TEST_PASSWORD, $accNew['MatKhauHash']));
    check('reg_khong_dung_hash_thuong', password_verify(TEST_PASSWORD . 'sai', $accNew['MatKhauHash']) === false);
    check('reg_phone_sau_dang_ky', isPhoneExists($pdo, TEST_PHONE) === true);
    check('reg_username_sau_dang_ky', isUsernameExists($pdo, TEST_USERNAME) === true);

    // ---------- 6. Trùng SoDienThoai → exception + rollback ----------
    $countBefore = (int)$pdo->query('SELECT COUNT(*) FROM KHACHHANG')->fetchColumn();
    $dupPhoneThrown = false;
    try {
        registerCustomerAccount($pdo, 'Trùng SĐT', TEST_PHONE, null, null, 'test_us01_dupphone', $hash);
    } catch (PDOException $e) {
        $dupPhoneThrown = true;
    }
    check('dup_phone_throw', $dupPhoneThrown);
    $countAfter = (int)$pdo->query('SELECT COUNT(*) FROM KHACHHANG')->fetchColumn();
    check('dup_phone_rollback_kh', $countAfter === $countBefore);
    check('dup_phone_khong_tao_tk', isUsernameExists($pdo, 'test_us01_dupphone') === false);

    // ---------- 7. Trùng TenDangNhap → exception + rollback KHACHHANG ----------
    $dupUserThrown = false;
    try {
        registerCustomerAccount($pdo, 'Trùng Tên Đăng Nhập', TEST_PHONE_DUP, null, null, DUP_USERNAME, $hash);
    } catch (PDOException $e) {
        $dupUserThrown = true;
    }
    check('dup_username_throw', $dupUserThrown);
    check('dup_username_rollback_kh', isPhoneExists($pdo, TEST_PHONE_DUP) === false);
} catch (Throwable $e) {
    $fails++;
    echo '[FAIL] Ngoại lệ không mong muốn: ' . $e->getMessage() . PHP_EOL;
} finally {
    // ---------- DỌN DỮ LIỆU TEST (bắt buộc theo AGENTS §11) ----------
    try {
        $stmt = $pdo->prepare('DELETE FROM TAIKHOAN WHERE TenDangNhap IN (?, ?)');
        $stmt->execute([TEST_USERNAME, 'test_us01_dupphone']);
        $stmt = $pdo->prepare('DELETE FROM KHACHHANG WHERE SoDienThoai IN (?, ?)');
        $stmt->execute([TEST_PHONE, TEST_PHONE_DUP]);

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM TAIKHOAN WHERE TenDangNhap LIKE ?');
        $stmt->execute(['test_us01_%']);
        $leftTk = (int)$stmt->fetchColumn();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM KHACHHANG WHERE SoDienThoai IN (?, ?)');
        $stmt->execute([TEST_PHONE, TEST_PHONE_DUP]);
        $leftKh = (int)$stmt->fetchColumn();
        check('cleanup_con_lai_0', $leftTk === 0 && $leftKh === 0);
        echo "CLEANUP: đã xóa dữ liệu test (TAIKHOAN còn $leftTk, KHACHHANG còn $leftKh).\n";
    } catch (PDOException $e) {
        echo '[WARN] Cleanup lỗi: ' . $e->getMessage() . PHP_EOL;
    }
}

echo "\nKẾT QUẢ: $passes passed, $fails failed.\n";
exit($fails > 0 ? 1 : 0);

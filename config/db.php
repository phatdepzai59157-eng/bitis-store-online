<?php
/**
 * config/db.php
 * Kết nối PDO tới MySQL / MariaDB (XAMPP) – database: bitis_store_online.
 * Xuất biến chuẩn $pdo để các file khác dùng qua require_once.
 */

$host = 'localhost';
$dbName = 'bitis_store_online';
$dbUser = 'root';
$dbPass = '';

try {
    $pdo = new PDO(
        "mysql:host={$host};dbname={$dbName};charset=utf8mb4",
        $dbUser,
        $dbPass,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    // Ghi log chi tiết cho developer, không hiển thị thông tin kết nối ra trình duyệt.
    error_log('Lỗi kết nối CSDL: ' . $e->getMessage());
    http_response_code(500);
    exit('Không thể kết nối cơ sở dữ liệu. Vui lòng bật MySQL trên XAMPP và kiểm tra file config/db.php.');
}

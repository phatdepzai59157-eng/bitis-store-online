<?php
/**
 * includes/header_admin.php
 * Khung đầu trang (Head + Mở layout 2 cột + Sidebar) cho khu vực quản trị.
 * Các trang trong admin/ đặt biến $pageTitle (tùy chọn) rồi require file này.
 * LƯU Ý: mỗi trang admin vẫn phải tự gọi requireRole(...) ngay đầu file.
 */

require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/helpers.php';

$pageTitle = $pageTitle ?? 'Quản trị Biti\'s Store';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(BASE_URL) ?>/assets/css/admin.css" rel="stylesheet">
</head>
<body class="admin-body">

<!-- Mở khung layout Admin 2 cột -->
<div class="admin-layout">

    <!-- Sidebar trái -->
    <?php require __DIR__ . '/sidebar_admin.php'; ?>

    <!-- Nội dung chính bên phải -->
    <main class="admin-content">

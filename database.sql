-- ============================================================================
-- HỆ THỐNG QUẢN LÝ BÁN GIÀY DÉP & ĐẶT HÀNG TRỰC TUYẾN BITI'S
-- Database: bitis_store_online (MySQL / MariaDB - XAMPP)
-- Chuẩn hóa 3NF gồm 22 bảng theo Baitieuluan_TinhGon_v2.docx (Chương III & IV)
-- Mật khẩu mặc định cho tất cả tài khoản mẫu: 123456 (Bcrypt)
-- ============================================================================

DROP DATABASE IF EXISTS `bitis_store_online`;
CREATE DATABASE `bitis_store_online`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `bitis_store_online`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================================
-- PHẦN 1: TẠO CẤU TRÚC 22 BẢNG (3NF)
-- ============================================================================

-- 1. Bảng CHUCVU (Chức vụ nhân viên)
CREATE TABLE `CHUCVU` (
    `MaCV` VARCHAR(20) NOT NULL,
    `TenCV` VARCHAR(100) NOT NULL,
    `MoTa` VARCHAR(255) NULL,
    `LuongCoBan` DECIMAL(18,0) NOT NULL DEFAULT 0,
    `TrangThai` VARCHAR(50) NOT NULL DEFAULT 'Đang áp dụng',
    PRIMARY KEY (`MaCV`),
    CONSTRAINT `CHK_CHUCVU_LuongCoBan` CHECK (`LuongCoBan` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Bảng NHANVIEN (Hồ sơ nhân viên)
CREATE TABLE `NHANVIEN` (
    `MaNV` VARCHAR(20) NOT NULL,
    `MaCV` VARCHAR(20) NOT NULL,
    `HoTen` VARCHAR(100) NOT NULL,
    `SoDienThoai` VARCHAR(15) NOT NULL,
    `Email` VARCHAR(100) NULL,
    `NgaySinh` DATE NULL,
    `DiaChi` VARCHAR(255) NULL,
    `NgayVaoLam` DATE NOT NULL,
    `TrangThai` VARCHAR(50) NOT NULL DEFAULT 'Đang làm việc',
    PRIMARY KEY (`MaNV`),
    CONSTRAINT `FK_NHANVIEN_CHUCVU` FOREIGN KEY (`MaCV`) REFERENCES `CHUCVU` (`MaCV`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Bảng KHACHHANG (Khách hàng)
CREATE TABLE `KHACHHANG` (
    `MaKH` VARCHAR(20) NOT NULL,
    `HoTen` VARCHAR(100) NOT NULL,
    `SoDienThoai` VARCHAR(15) NOT NULL,
    `Email` VARCHAR(100) NULL,
    `DiaChi` VARCHAR(255) NULL,
    PRIMARY KEY (`MaKH`),
    UNIQUE KEY `UQ_KHACHHANG_SoDienThoai` (`SoDienThoai`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Bảng TAIKHOAN (Tài khoản xác thực hệ thống)
CREATE TABLE `TAIKHOAN` (
    `MaTK` VARCHAR(20) NOT NULL,
    `MaKH` VARCHAR(20) NULL,
    `MaNV` VARCHAR(20) NULL,
    `TenDangNhap` VARCHAR(50) NOT NULL,
    `MatKhauHash` VARCHAR(255) NOT NULL,
    `TrangThai` VARCHAR(50) NOT NULL DEFAULT 'Hoạt động',
    PRIMARY KEY (`MaTK`),
    UNIQUE KEY `UQ_TAIKHOAN_TenDangNhap` (`TenDangNhap`),
    UNIQUE KEY `UQ_TAIKHOAN_MaKH` (`MaKH`),
    UNIQUE KEY `UQ_TAIKHOAN_MaNV` (`MaNV`),
    CONSTRAINT `FK_TAIKHOAN_KHACHHANG` FOREIGN KEY (`MaKH`) REFERENCES `KHACHHANG` (`MaKH`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `FK_TAIKHOAN_NHANVIEN` FOREIGN KEY (`MaNV`) REFERENCES `NHANVIEN` (`MaNV`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Bảng DANHMUC (Danh mục loại sản phẩm)
CREATE TABLE `DANHMUC` (
    `MaDM` VARCHAR(20) NOT NULL,
    `TenDM` VARCHAR(100) NOT NULL,
    `MoTa` VARCHAR(255) NULL,
    `TrangThai` VARCHAR(50) NOT NULL DEFAULT 'Đang hiển thị',
    PRIMARY KEY (`MaDM`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Bảng SANPHAM (Sản phẩm gốc)
CREATE TABLE `SANPHAM` (
    `MaSP` VARCHAR(20) NOT NULL,
    `MaDM` VARCHAR(20) NOT NULL,
    `TenSP` VARCHAR(150) NOT NULL,
    `ThuongHieu` VARCHAR(100) NOT NULL DEFAULT 'Biti''s',
    `GiaBan` DECIMAL(18,0) NOT NULL,
    `MoTa` TEXT NULL,
    `TrangThai` VARCHAR(50) NOT NULL DEFAULT 'Đang bán',
    PRIMARY KEY (`MaSP`),
    CONSTRAINT `CHK_SANPHAM_GiaBan` CHECK (`GiaBan` >= 0),
    CONSTRAINT `FK_SANPHAM_DANHMUC` FOREIGN KEY (`MaDM`) REFERENCES `DANHMUC` (`MaDM`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Bảng MAUSAC (Danh mục màu sắc)
CREATE TABLE `MAUSAC` (
    `MaMau` VARCHAR(10) NOT NULL,
    `TenMau` VARCHAR(50) NOT NULL,
    PRIMARY KEY (`MaMau`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Bảng KICHTHUOC (Danh mục kích thước / Size)
CREATE TABLE `KICHTHUOC` (
    `MaKT` VARCHAR(10) NOT NULL,
    `TenKT` VARCHAR(10) NOT NULL,
    PRIMARY KEY (`MaKT`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Bảng BIENTHE_SANPHAM (Biến thể SKU & Tồn kho)
CREATE TABLE `BIENTHE_SANPHAM` (
    `MaBienThe` VARCHAR(20) NOT NULL,
    `MaSP` VARCHAR(20) NOT NULL,
    `MaMau` VARCHAR(10) NOT NULL,
    `MaKT` VARCHAR(10) NOT NULL,
    `MaSKU` VARCHAR(50) NOT NULL,
    `SoLuongTon` INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`MaBienThe`),
    UNIQUE KEY `UQ_BIENTHE_MaSKU` (`MaSKU`),
    UNIQUE KEY `UQ_BIENTHE_SP_Mau_KT` (`MaSP`, `MaMau`, `MaKT`),
    CONSTRAINT `CHK_BIENTHE_SoLuongTon` CHECK (`SoLuongTon` >= 0),
    CONSTRAINT `FK_BIENTHE_SANPHAM` FOREIGN KEY (`MaSP`) REFERENCES `SANPHAM` (`MaSP`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `FK_BIENTHE_MAUSAC` FOREIGN KEY (`MaMau`) REFERENCES `MAUSAC` (`MaMau`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `FK_BIENTHE_KICHTHUOC` FOREIGN KEY (`MaKT`) REFERENCES `KICHTHUOC` (`MaKT`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Bảng HINHANH_SANPHAM (Hình ảnh sản phẩm)
CREATE TABLE `HINHANH_SANPHAM` (
    `MaHinhAnh` VARCHAR(20) NOT NULL,
    `MaSP` VARCHAR(20) NOT NULL,
    `MaMau` VARCHAR(10) NULL,
    `DuongDanAnh` VARCHAR(500) NOT NULL,
    `LaAnhDaiDien` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`MaHinhAnh`),
    CONSTRAINT `FK_HINHANH_SANPHAM` FOREIGN KEY (`MaSP`) REFERENCES `SANPHAM` (`MaSP`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `FK_HINHANH_MAUSAC` FOREIGN KEY (`MaMau`) REFERENCES `MAUSAC` (`MaMau`)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Bảng NHACUNGCAP (Nhà cung cấp thành phẩm)
CREATE TABLE `NHACUNGCAP` (
    `MaNCC` VARCHAR(20) NOT NULL,
    `TenNCC` VARCHAR(150) NOT NULL,
    `SoDienThoai` VARCHAR(15) NOT NULL,
    `Email` VARCHAR(100) NULL,
    `DiaChi` VARCHAR(255) NULL,
    `TrangThai` VARCHAR(50) NOT NULL DEFAULT 'Đang hợp tác',
    PRIMARY KEY (`MaNCC`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Bảng PHIEUNHAP (Phiếu nhập hàng)
CREATE TABLE `PHIEUNHAP` (
    `MaPN` VARCHAR(20) NOT NULL,
    `MaNCC` VARCHAR(20) NOT NULL,
    `MaNV` VARCHAR(20) NOT NULL,
    `NgayNhap` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `TongTienNhap` DECIMAL(18,0) NOT NULL DEFAULT 0,
    `GhiChu` VARCHAR(255) NULL,
    `TrangThai` VARCHAR(50) NOT NULL DEFAULT 'Đã nhập kho',
    PRIMARY KEY (`MaPN`),
    CONSTRAINT `FK_PHIEUNHAP_NCC` FOREIGN KEY (`MaNCC`) REFERENCES `NHACUNGCAP` (`MaNCC`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `FK_PHIEUNHAP_NV` FOREIGN KEY (`MaNV`) REFERENCES `NHANVIEN` (`MaNV`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Bảng CHITIETPHIEUNHAP (Chi tiết phiếu nhập)
CREATE TABLE `CHITIETPHIEUNHAP` (
    `MaCTPN` VARCHAR(20) NOT NULL,
    `MaPN` VARCHAR(20) NOT NULL,
    `MaBienThe` VARCHAR(20) NOT NULL,
    `SoLuongNhap` INT NOT NULL,
    `DonGiaNhap` DECIMAL(18,0) NOT NULL,
    PRIMARY KEY (`MaCTPN`),
    CONSTRAINT `CHK_CTPN_SoLuongNhap` CHECK (`SoLuongNhap` > 0),
    CONSTRAINT `CHK_CTPN_DonGiaNhap` CHECK (`DonGiaNhap` >= 0),
    CONSTRAINT `FK_CTPN_PHIEUNHAP` FOREIGN KEY (`MaPN`) REFERENCES `PHIEUNHAP` (`MaPN`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `FK_CTPN_BIENTHE` FOREIGN KEY (`MaBienThe`) REFERENCES `BIENTHE_SANPHAM` (`MaBienThe`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Bảng PHIEUKIEMKE (Phiếu kiểm kê kho)
CREATE TABLE `PHIEUKIEMKE` (
    `MaPKK` VARCHAR(20) NOT NULL,
    `MaNV` VARCHAR(20) NOT NULL,
    `NgayKiemKe` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `GhiChu` VARCHAR(255) NULL,
    `TrangThai` VARCHAR(50) NOT NULL DEFAULT 'Đã hoàn tất',
    PRIMARY KEY (`MaPKK`),
    CONSTRAINT `FK_PHIEUKIEMKE_NV` FOREIGN KEY (`MaNV`) REFERENCES `NHANVIEN` (`MaNV`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Bảng CHITIETPHIEUKIEMKE (Chi tiết kiểm kê kho)
CREATE TABLE `CHITIETPHIEUKIEMKE` (
    `MaCTKK` VARCHAR(20) NOT NULL,
    `MaPKK` VARCHAR(20) NOT NULL,
    `MaBienThe` VARCHAR(20) NOT NULL,
    `TonHeThong` INT NOT NULL DEFAULT 0,
    `TonThucTe` INT NOT NULL DEFAULT 0,
    `LyDoChenhLech` VARCHAR(255) NULL,
    PRIMARY KEY (`MaCTKK`),
    CONSTRAINT `FK_CTKK_PHIEUKIEMKE` FOREIGN KEY (`MaPKK`) REFERENCES `PHIEUKIEMKE` (`MaPKK`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `FK_CTKK_BIENTHE` FOREIGN KEY (`MaBienThe`) REFERENCES `BIENTHE_SANPHAM` (`MaBienThe`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. Bảng GIOHANG (Giỏ hàng trực tuyến - Khóa chính kép)
CREATE TABLE `GIOHANG` (
    `MaKH` VARCHAR(20) NOT NULL,
    `MaBienThe` VARCHAR(20) NOT NULL,
    `SoLuong` INT NOT NULL DEFAULT 1,
    PRIMARY KEY (`MaKH`, `MaBienThe`),
    CONSTRAINT `CHK_GIOHANG_SoLuong` CHECK (`SoLuong` > 0),
    CONSTRAINT `FK_GIOHANG_KHACHHANG` FOREIGN KEY (`MaKH`) REFERENCES `KHACHHANG` (`MaKH`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `FK_GIOHANG_BIENTHE` FOREIGN KEY (`MaBienThe`) REFERENCES `BIENTHE_SANPHAM` (`MaBienThe`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. Bảng KHUYENMAI (Mã khuyến mãi)
CREATE TABLE `KHUYENMAI` (
    `MaKM` VARCHAR(20) NOT NULL,
    `MaCode` VARCHAR(50) NOT NULL,
    `TenChuongTrinh` VARCHAR(150) NOT NULL,
    `LoaiGiam` VARCHAR(20) NOT NULL,
    `GiaTriGiam` DECIMAL(18,0) NOT NULL,
    `NgayBatDau` DATE NOT NULL,
    `NgayKetThuc` DATE NOT NULL,
    `TrangThai` VARCHAR(50) NOT NULL DEFAULT 'Còn hiệu lực',
    PRIMARY KEY (`MaKM`),
    UNIQUE KEY `UQ_KHUYENMAI_MaCode` (`MaCode`),
    CONSTRAINT `CHK_KHUYENMAI_LoaiGiam` CHECK (`LoaiGiam` IN ('PhanTram', 'SoTien')),
    CONSTRAINT `CHK_KHUYENMAI_GiaTriGiam` CHECK (`GiaTriGiam` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. Bảng HOADON (Hóa đơn tại quầy & Đơn đặt hàng trực tuyến)
CREATE TABLE `HOADON` (
    `MaHD` VARCHAR(20) NOT NULL,
    `MaKH` VARCHAR(20) NULL,
    `MaNV` VARCHAR(20) NULL,
    `MaKM` VARCHAR(20) NULL,
    `NgayLap` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `LoaiHoaDon` VARCHAR(30) NOT NULL,
    `DiaChiGiaoHang` VARCHAR(255) NULL,
    `TongTien` DECIMAL(18,0) NOT NULL DEFAULT 0,
    `TienKhachTra` DECIMAL(18,0) NULL DEFAULT 0,
    `TrangThai` VARCHAR(50) NOT NULL DEFAULT 'Hoàn thành',
    PRIMARY KEY (`MaHD`),
    CONSTRAINT `CHK_HOADON_LoaiHoaDon` CHECK (`LoaiHoaDon` IN ('Tại quầy', 'Trực tuyến')),
    CONSTRAINT `FK_HOADON_KHACHHANG` FOREIGN KEY (`MaKH`) REFERENCES `KHACHHANG` (`MaKH`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `FK_HOADON_NHANVIEN` FOREIGN KEY (`MaNV`) REFERENCES `NHANVIEN` (`MaNV`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `FK_HOADON_KHUYENMAI` FOREIGN KEY (`MaKM`) REFERENCES `KHUYENMAI` (`MaKM`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19. Bảng CHITIETHOADON (Chi tiết hóa đơn)
CREATE TABLE `CHITIETHOADON` (
    `MaCTHD` VARCHAR(20) NOT NULL,
    `MaHD` VARCHAR(20) NOT NULL,
    `MaBienThe` VARCHAR(20) NOT NULL,
    `SoLuong` INT NOT NULL,
    `DonGia` DECIMAL(18,0) NOT NULL,
    `ChietKhau` DECIMAL(18,0) NOT NULL DEFAULT 0,
    PRIMARY KEY (`MaCTHD`),
    CONSTRAINT `CHK_CTHD_SoLuong` CHECK (`SoLuong` > 0),
    CONSTRAINT `CHK_CTHD_DonGia` CHECK (`DonGia` >= 0),
    CONSTRAINT `FK_CTHD_HOADON` FOREIGN KEY (`MaHD`) REFERENCES `HOADON` (`MaHD`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `FK_CTHD_BIENTHE` FOREIGN KEY (`MaBienThe`) REFERENCES `BIENTHE_SANPHAM` (`MaBienThe`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 20. Bảng THANHTOAN (Giao dịch thanh toán)
CREATE TABLE `THANHTOAN` (
    `MaTT` VARCHAR(20) NOT NULL,
    `MaHD` VARCHAR(20) NOT NULL,
    `PhuongThucTT` VARCHAR(50) NOT NULL,
    `SoTien` DECIMAL(18,0) NOT NULL,
    `NgayThanhToan` DATETIME NULL,
    `TrangThai` VARCHAR(50) NOT NULL DEFAULT 'Đã thanh toán',
    PRIMARY KEY (`MaTT`),
    CONSTRAINT `CHK_THANHTOAN_SoTien` CHECK (`SoTien` > 0),
    CONSTRAINT `FK_THANHTOAN_HOADON` FOREIGN KEY (`MaHD`) REFERENCES `HOADON` (`MaHD`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 21. Bảng PHIEUDOITRA (Phiếu đổi trả hàng tại cửa hàng - Trong 07 ngày)
CREATE TABLE `PHIEUDOITRA` (
    `MaPDT` VARCHAR(20) NOT NULL,
    `MaHD` VARCHAR(20) NOT NULL,
    `MaNV` VARCHAR(20) NOT NULL,
    `NgayTiepNhan` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `LyDoChung` VARCHAR(255) NULL,
    `SoTienHoan` DECIMAL(18,0) NOT NULL DEFAULT 0,
    `TrangThai` VARCHAR(50) NOT NULL DEFAULT 'Đã hoàn tất',
    PRIMARY KEY (`MaPDT`),
    CONSTRAINT `FK_PHIEUDOITRA_HOADON` FOREIGN KEY (`MaHD`) REFERENCES `HOADON` (`MaHD`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `FK_PHIEUDOITRA_NHANVIEN` FOREIGN KEY (`MaNV`) REFERENCES `NHANVIEN` (`MaNV`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 22. Bảng CHITIETDOITRA (Chi tiết phiếu đổi trả)
CREATE TABLE `CHITIETDOITRA` (
    `MaCTDT` VARCHAR(20) NOT NULL,
    `MaPDT` VARCHAR(20) NOT NULL,
    `MaCTHD` VARCHAR(20) NOT NULL,
    `SoLuongTra` INT NOT NULL,
    `TinhTrangSP` VARCHAR(100) NOT NULL,
    `DuocNhapLaiKho` TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (`MaCTDT`),
    CONSTRAINT `CHK_CTDT_SoLuongTra` CHECK (`SoLuongTra` > 0),
    CONSTRAINT `FK_CTDT_PHIEUDOITRA` FOREIGN KEY (`MaPDT`) REFERENCES `PHIEUDOITRA` (`MaPDT`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `FK_CTDT_CTHD` FOREIGN KEY (`MaCTHD`) REFERENCES `CHITIETHOADON` (`MaCTHD`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- PHẦN 2: DỮ LIỆU MẪU CHUẨN HÓA (ĐÃ ĐỒNG BỘ TỒN KHO, SKU & BỔ SUNG SIZE 38)
-- ============================================================================

-- 1. CHUCVU
INSERT INTO `CHUCVU` (`MaCV`, `TenCV`, `MoTa`, `LuongCoBan`, `TrangThai`) VALUES
('CV01', 'Quản lý cửa hàng', 'Toàn quyền quản trị cửa hàng, duyệt phiếu nhập, kiểm kê và xem báo cáo', 12000000, 'Đang áp dụng'),
('CV02', 'Nhân viên bán hàng kiêm thu ngân', 'Tư vấn bán hàng, lập hóa đơn tại quầy, thu tiền và xử lý đổi trả', 7500000, 'Đang áp dụng'),
('CV03', 'Nhân viên bán hàng', 'Tư vấn sản phẩm, tra cứu tồn kho và xác nhận đơn đặt hàng trực tuyến', 6500000, 'Đang áp dụng'),
('CV04', 'Nhân viên kho', 'Tiếp nhận hàng nhập từ nhà cung cấp và kiểm đếm tồn kho định kỳ', 6500000, 'Đang áp dụng');

-- 2. NHANVIEN
INSERT INTO `NHANVIEN` (`MaNV`, `MaCV`, `HoTen`, `SoDienThoai`, `Email`, `NgaySinh`, `DiaChi`, `NgayVaoLam`, `TrangThai`) VALUES
('NV001', 'CV01', 'Trần Văn Quản', '0905123456', 'quan.tran@bitishue.vn', '1990-05-15', '45 Hùng Vương, P. Phú Hội, TP. Huế', '2022-01-10', 'Đang làm việc'),
('NV002', 'CV02', 'Nguyễn Thị Thu', '0914234567', 'thu.nguyen@bitishue.vn', '1998-08-20', '120 Bà Triệu, P. Xuân Phú, TP. Huế', '2023-03-01', 'Đang làm việc'),
('NV003', 'CV04', 'Lê Văn Kho', '0935345678', 'kho.le@bitishue.vn', '1995-11-10', '78 Nguyễn Huệ, P. Vĩnh Ninh, TP. Huế', '2023-06-15', 'Đang làm việc'),
('NV004', 'CV03', 'Phạm Minh Anh', '0978456789', 'anh.pham@bitishue.vn', '2000-02-28', '15 Lê Lợi, P. Phú Nhuận, TP. Huế', '2024-09-01', 'Đang làm việc');

-- 3. KHACHHANG
INSERT INTO `KHACHHANG` (`MaKH`, `HoTen`, `SoDienThoai`, `Email`, `DiaChi`) VALUES
('KH001', 'Dương Ánh', '0912800081', 'duonganh.hue@gmail.com', '88 Phan Bội Châu, P. Trường An, TP. Huế'),
('KH002', 'Nguyễn Văn An', '0987654321', 'an.nguyen@gmail.com', '24 Trần Hưng Đạo, P. Phú Hòa, TP. Huế'),
('KH003', 'Lê Hoàng Cường', '0965432109', 'cuong.le@gmail.com', '56 Bến Nghé, P. Phú Hội, TP. Huế'),
('KH004', 'Đỗ Thu Hà', '0954321098', 'ha.do@gmail.com', '112 Mai Thúc Loan, P. Thuận Lộc, TP. Huế');

-- 4. TAIKHOAN (Mật khẩu test cho tất cả tài khoản: 123456)
INSERT INTO `TAIKHOAN` (`MaTK`, `MaKH`, `MaNV`, `TenDangNhap`, `MatKhauHash`, `TrangThai`) VALUES
('TK001', 'KH001', NULL, 'duonganh', '$2b$12$l7cnPd2/bJ8pYAUtIkydyu0o8DYl1zcenLfdcHUMeKWGdQPCMScTG', 'Hoạt động'),
('TK002', 'KH002', NULL, 'an.nguyen', '$2b$12$l7cnPd2/bJ8pYAUtIkydyu0o8DYl1zcenLfdcHUMeKWGdQPCMScTG', 'Hoạt động'),
('TK003', 'KH003', NULL, 'cuong.le', '$2b$12$l7cnPd2/bJ8pYAUtIkydyu0o8DYl1zcenLfdcHUMeKWGdQPCMScTG', 'Hoạt động'),
('TK004', NULL, 'NV001', 'admin_quan', '$2b$12$l7cnPd2/bJ8pYAUtIkydyu0o8DYl1zcenLfdcHUMeKWGdQPCMScTG', 'Hoạt động'),
('TK005', NULL, 'NV002', 'thungan_thu', '$2b$12$l7cnPd2/bJ8pYAUtIkydyu0o8DYl1zcenLfdcHUMeKWGdQPCMScTG', 'Hoạt động'),
('TK006', NULL, 'NV003', 'kho_le', '$2b$12$l7cnPd2/bJ8pYAUtIkydyu0o8DYl1zcenLfdcHUMeKWGdQPCMScTG', 'Hoạt động'),
('TK007', NULL, 'NV004', 'banhang_anh', '$2b$12$l7cnPd2/bJ8pYAUtIkydyu0o8DYl1zcenLfdcHUMeKWGdQPCMScTG', 'Hoạt động');

-- 5. DANHMUC
INSERT INTO `DANHMUC` (`MaDM`, `TenDM`, `MoTa`, `TrangThai`) VALUES
('DM01', 'Giày Thể Thao Biti''s Hunter', 'Dòng giày thể thao năng động, đế LiteFlex nhẹ êm', 'Đang hiển thị'),
('DM02', 'Giày Sandal', 'Sandal quai dán thoáng mát cho nam và nữ', 'Đang hiển thị'),
('DM03', 'Giày Chạy Bộ', 'Dòng giày chuyên dụng tập luyện và chạy bộ', 'Đang hiển thị'),
('DM04', 'Giày Dép Trẻ Em', 'Giày sandal và giày thể thao dành cho bé trai, bé gái', 'Đang hiển thị'),
('DM05', 'Dép Quai Ngang & Dép Kẹp', 'Dép EVA nhẹ, chống trượt đi hằng ngày', 'Đang hiển thị');

-- 6. SANPHAM (Đồng bộ tên, giá bán VAT thực tế từ bitis.com.vn)
INSERT INTO `SANPHAM` (`MaSP`, `MaDM`, `TenSP`, `ThuongHieu`, `GiaBan`, `MoTa`, `TrangThai`) VALUES
('SP001', 'DM01', 'Giày Thể Thao Nam Biti''s Hunter Street HSM008602', 'Biti''s Hunter', 765000, 'Thiết kế đường phố trẻ trung, đế cao su bám tốt, phối màu hiện đại (đã gồm VAT)', 'Đang bán'),
('SP002', 'DM02', 'Giày Sandal Nữ Biti''s Glowy BPW008988', 'Biti''s', 640000, 'Sandal nữ đế bánh mì cá tính, quai dán chắc chắn, êm chân (đã gồm VAT)', 'Đang bán'),
('SP003', 'DM05', 'Dép Nữ Biti''s Quai Vải Kim Tuyến BXW030300', 'Biti''s', 225000, 'Quai vải kim tuyến ánh nhũ tinh tế, mặt dép ép hoa văn nổi, đế cao su bám tốt (đã gồm VAT)', 'Đang bán'),
('SP004', 'DM05', 'Dép Nam Biti''s Quai Da BDM002777', 'Biti''s', 475000, 'Quai da bền đẹp dễ vệ sinh, đế cao su có rãnh tạo ma sát chống trượt (đã gồm VAT)', 'Đang bán'),
('SP005', 'DM04', 'Giày Sandal Bé Gái Biti''s Lovely BEG007700', 'Biti''s Kids', 360000, 'Thiết kế đính hoa dễ thương, quai dán tiện lợi, đế êm nhẹ cho bé (đã gồm VAT)', 'Đang bán');

-- 7. MAUSAC (Cập nhật đúng màu thực tế của 5 sản phẩm)
INSERT INTO `MAUSAC` (`MaMau`, `TenMau`) VALUES
('M01', 'Đen'),
('M02', 'Trắng'),
('M03', 'Xanh Lá Cây'),
('M04', 'Nâu Đậm');

-- 8. KICHTHUOC
INSERT INTO `KICHTHUOC` (`MaKT`, `TenKT`) VALUES
('S34', '34'),
('S37', '37'),
('S38', '38'),
('S39', '39'),
('S40', '40');

-- 9. BIENTHE_SANPHAM (Đồng bộ mã SKU chuẩn Biti's & tồn kho)
INSERT INTO `BIENTHE_SANPHAM` (`MaBienThe`, `MaSP`, `MaMau`, `MaKT`, `MaSKU`, `SoLuongTon`) VALUES
('BT001', 'SP004', 'M04', 'S39', 'BDM002777NAD39', 48),
('BT002', 'SP003', 'M01', 'S39', 'BXW030300DEN39', 39),
('BT003', 'SP002', 'M01', 'S37', 'BPW008988DEF37', 29),
('BT004', 'SP005', 'M03', 'S34', 'BEG007700XLC34', 30),
('BT005', 'SP001', 'M02', 'S40', 'HSM008602TRG40', 20),
('BT006', 'SP001', 'M04', 'S39', 'HSM008602NAD39', 18),
('BT007', 'SP002', 'M01', 'S38', 'BPW008988DEF38', 15);

-- 10. HINHANH_SANPHAM (Trỏ đúng 6 file ảnh thật)
INSERT INTO `HINHANH_SANPHAM` (`MaHinhAnh`, `MaSP`, `MaMau`, `DuongDanAnh`, `LaAnhDaiDien`) VALUES
('HA001', 'SP001', 'M02', 'assets/images/products/hsm008602_trang.webp', 1),
('HA002', 'SP001', 'M04', 'assets/images/products/hsm008602_naudam.webp', 0),
('HA003', 'SP002', 'M01', 'assets/images/products/bpw008988_den.webp', 1),
('HA004', 'SP003', 'M01', 'assets/images/products/bxw030300_den.webp', 1),
('HA005', 'SP004', 'M04', 'assets/images/products/bdm002777_naudam.webp', 1),
('HA006', 'SP005', 'M03', 'assets/images/products/beg007700_xanhlacay.webp', 1);
-- 11. NHACUNGCAP
INSERT INTO `NHACUNGCAP` (`MaNCC`, `TenNCC`, `SoDienThoai`, `Email`, `DiaChi`, `TrangThai`) VALUES
('NCC01', 'Công ty TNHH SX HTD Bình Tiên (Kho Tổng Biti''s)', '02838753443', 'khotong@bitis.com.vn', '22 Lý Chiêu Hoàng, P.10, Q.6, TP.HCM', 'Đang hợp tác'),
('NCC02', 'Chi nhánh Phân phối Biti''s Miền Trung', '02363821999', 'mientrung@bitis.com.vn', '185 Nguyễn Văn Linh, Q. Thanh Khê, TP. Đà Nẵng', 'Đang hợp tác');

-- 12. PHIEUNHAP (Cập nhật tổng tiền nhập tương ứng giá nhập mới)
INSERT INTO `PHIEUNHAP` (`MaPN`, `MaNCC`, `MaNV`, `NgayNhap`, `TongTienNhap`, `GhiChu`, `TrangThai`) VALUES
('PN001', 'NCC01', 'NV001', '2026-10-15 08:30:00', 20600000, 'Nhập lô dép nam nữ đợt 1', 'Đã nhập kho'),
('PN002', 'NCC01', 'NV003', '2026-10-20 14:00:00', 18600000, 'Nhập lô sandal nữ Glowy và sandal bé gái Lovely', 'Đã nhập kho'),
('PN003', 'NCC02', 'NV003', '2026-11-01 09:00:00', 19200000, 'Nhập bổ sung dòng Hunter Street HSM008602', 'Đã nhập kho'),
('PN004', 'NCC02', 'NV003', '2026-11-05 10:00:00', 6000000, 'Nhập bổ sung Sandal Nữ Glowy size 38 màu Đen', 'Đã nhập kho');

-- 13. CHITIETPHIEUNHAP
INSERT INTO `CHITIETPHIEUNHAP` (`MaCTPN`, `MaPN`, `MaBienThe`, `SoLuongNhap`, `DonGiaNhap`) VALUES
('CTPN001', 'PN001', 'BT001', 50, 300000),
('CTPN002', 'PN001', 'BT002', 40, 140000),
('CTPN003', 'PN002', 'BT003', 30, 400000),
('CTPN004', 'PN002', 'BT004', 30, 220000),
('CTPN005', 'PN003', 'BT005', 20, 480000),
('CTPN006', 'PN003', 'BT006', 20, 480000),
('CTPN007', 'PN004', 'BT007', 15, 400000);

-- 14. PHIEUKIEMKE
INSERT INTO `PHIEUKIEMKE` (`MaPKK`, `MaNV`, `NgayKiemKe`, `GhiChu`, `TrangThai`) VALUES
('PKK001', 'NV001', '2026-11-30 17:30:00', 'Kiểm kê định kỳ cuối tháng 11 tại CHTT Huế 2', 'Đã hoàn tất');

-- 15. CHITIETPHIEUKIEMKE
INSERT INTO `CHITIETPHIEUKIEMKE` (`MaCTKK`, `MaPKK`, `MaBienThe`, `TonHeThong`, `TonThucTe`, `LyDoChenhLech`) VALUES
('CTKK001', 'PKK001', 'BT001', 49, 48, '1 đôi trưng bày bị trầy xước không đạt chuẩn bán'),
('CTKK002', 'PKK001', 'BT002', 39, 39, 'Khớp số liệu'),
('CTKK003', 'PKK001', 'BT003', 29, 29, 'Khớp số liệu'),
('CTKK004', 'PKK001', 'BT004', 30, 30, 'Khớp số liệu'),
('CTKK005', 'PKK001', 'BT005', 20, 20, 'Khớp số liệu'),
('CTKK006', 'PKK001', 'BT006', 20, 20, 'Khớp số liệu'),
('CTKK007', 'PKK001', 'BT007', 15, 15, 'Khớp số liệu');

-- 16. GIOHANG
INSERT INTO `GIOHANG` (`MaKH`, `MaBienThe`, `SoLuong`) VALUES
('KH001', 'BT007', 1),
('KH002', 'BT005', 1),
('KH003', 'BT001', 2);

-- 17. KHUYENMAI
INSERT INTO `KHUYENMAI` (`MaKM`, `MaCode`, `TenChuongTrinh`, `LoaiGiam`, `GiaTriGiam`, `NgayBatDau`, `NgayKetThuc`, `TrangThai`) VALUES
('KM001', 'BITIS50K', 'Ưu đãi 50.000đ hóa đơn tại quầy', 'SoTien', 50000, '2026-10-20', '2026-12-31', 'Còn hiệu lực'),
('KM002', 'BITIS10', 'Giảm 10% Mua Sắm Trực Tuyến', 'PhanTram', 10, '2026-11-01', '2026-12-31', 'Còn hiệu lực'),
('KM003', 'SUMMER30', 'Giảm 30.000đ chào hè Biti''s', 'SoTien', 30000, '2026-06-01', '2026-08-31', 'Hết hạn');
-- 18. HOADON (Cập nhật tổng tiền khớp giá bán thực tế & khuyến mãi)
INSERT INTO `HOADON` (`MaHD`, `MaKH`, `MaNV`, `MaKM`, `NgayLap`, `LoaiHoaDon`, `DiaChiGiaoHang`, `TongTien`, `TienKhachTra`, `TrangThai`) VALUES
('HD001', NULL, 'NV002', 'KM001', '2026-10-29 20:30:00', 'Tại quầy', NULL, 650000, 700000, 'Hoàn thành'),
('HD002', NULL, 'NV002', NULL, '2026-11-10 14:23:00', 'Tại quầy', NULL, 640000, 640000, 'Hoàn thành'),
('HD003', 'KH001', 'NV002', NULL, '2026-11-17 12:45:00', 'Tại quầy', NULL, 360000, 400000, 'Hoàn thành'),
('DH001', 'KH002', 'NV004', 'KM002', '2026-11-20 10:15:00', 'Trực tuyến', '24 Trần Hưng Đạo, P. Phú Hòa, TP. Huế', 688500, NULL, 'Hoàn thành'),
('DH002', 'KH003', NULL, NULL, '2026-11-28 09:00:00', 'Trực tuyến', '56 Bến Nghé, P. Phú Hội, TP. Huế', 1530000, NULL, 'Chờ xác nhận');

-- 19. CHITIETHOADON
INSERT INTO `CHITIETHOADON` (`MaCTHD`, `MaHD`, `MaBienThe`, `SoLuong`, `DonGia`, `ChietKhau`) VALUES
('CTHD001', 'HD001', 'BT001', 1, 475000, 25000),
('CTHD002', 'HD001', 'BT002', 1, 225000, 25000),
('CTHD003', 'HD002', 'BT003', 1, 640000, 0),
('CTHD004', 'HD003', 'BT004', 1, 360000, 0),
('CTHD005', 'DH001', 'BT005', 1, 765000, 76500),
('CTHD006', 'DH002', 'BT006', 2, 765000, 0);

-- 20. THANHTOAN
INSERT INTO `THANHTOAN` (`MaTT`, `MaHD`, `PhuongThucTT`, `SoTien`, `NgayThanhToan`, `TrangThai`) VALUES
('TT001', 'HD001', 'Tiền mặt', 650000, '2026-10-29 20:30:00', 'Đã thanh toán'),
('TT002', 'HD002', 'Chuyển khoản', 640000, '2026-11-10 14:23:00', 'Đã thanh toán'),
('TT003', 'HD003', 'Tiền mặt', 360000, '2026-11-17 12:45:00', 'Đã thanh toán'),
('TT004', 'DH001', 'COD', 688500, '2026-11-22 14:30:00', 'Đã thanh toán'),
('TT005', 'DH002', 'Chuyển khoản', 1530000, NULL, 'Chưa thanh toán');

-- 21. PHIEUDOITRA
INSERT INTO `PHIEUDOITRA` (`MaPDT`, `MaHD`, `MaNV`, `NgayTiepNhan`, `LyDoChung`, `SoTienHoan`, `TrangThai`) VALUES
('PDT001', 'HD002', 'NV002', '2026-11-15 15:00:00', 'Lỗi keo nhẹ ở quai, khách trả hàng hoàn tiền', 640000, 'Đã hoàn tất'),
('PDT002', 'HD003', 'NV002', '2026-11-20 16:00:00', 'Bé mang rộng, trả hàng tại quầy để lập hóa đơn đổi size nhỏ hơn', 360000, 'Đã hoàn tất'),
('PDT003', 'DH001', 'NV002', '2026-11-24 10:15:00', 'Khách đặt nhầm size 40, mang trực tiếp ra quầy trả hàng hoàn tiền', 688500, 'Đã hoàn tất');

-- 22. CHITIETDOITRA
INSERT INTO `CHITIETDOITRA` (`MaCTDT`, `MaPDT`, `MaCTHD`, `SoLuongTra`, `TinhTrangSP`, `DuocNhapLaiKho`) VALUES
('CTDT001', 'PDT001', 'CTHD003', 1, 'Lỗi keo nhẹ nhà sản xuất', 0),
('CTDT002', 'PDT002', 'CTHD004', 1, 'Nguyên tem nhãn, còn hộp, chưa qua sử dụng', 1),
('CTDT003', 'PDT003', 'CTHD005', 1, 'Nguyên hộp, nguyên tem nhãn, chưa qua sử dụng', 1);

-- ============================================================================
-- 23. DỮ LIỆU BỔ SUNG CHO BỘ LỌC SẢN PHẨM (Chặng 8)
--     4 màu mới, 8 size mới, 8 sản phẩm SP006–SP013, 23 biến thể, 9 hình ảnh.
--     Giữ nguyên toàn bộ dữ liệu SP001–SP005 và các bảng khác ở trên.
--     (Bản chạy an toàn trên DB đang có: sql_seed_more_products.sql – INSERT IGNORE)
-- ============================================================================

-- 23.1. MAUSAC – 4 màu mới (giữ nguyên M01–M04)
INSERT INTO `MAUSAC` (`MaMau`, `TenMau`) VALUES
('M05', 'Xanh Dương'),
('M06', 'Cam'),
('M07', 'Xanh Nhớt'),
('M08', 'Hồng');

-- 23.2. KICHTHUOC – 8 size mới (giữ nguyên S34, S37–S40)
INSERT INTO `KICHTHUOC` (`MaKT`, `TenKT`) VALUES
('S30', '30'),
('S31', '31'),
('S32', '32'),
('S35', '35'),
('S36', '36'),
('S41', '41'),
('S42', '42'),
('S43', '43');

-- 23.3. SANPHAM – 8 mẫu mới SP006–SP013 (trạng thái 'Đang bán')
INSERT INTO `SANPHAM` (`MaSP`, `MaDM`, `TenSP`, `ThuongHieu`, `GiaBan`, `MoTa`, `TrangThai`) VALUES
('SP006', 'DM01', 'Giày Thể Thao Nam Biti''s Hunter Baseline HSM017600', 'Biti''s Hunter', 835000, 'Đế LiteFlex nhẹ êm, phong cách tối giản phù hợp đi lại hằng ngày (đã gồm VAT)', 'Đang bán'),
('SP007', 'DM01', 'Giày Thể Thao Nam Biti''s Hunter Flash HSM016800', 'Biti''s Hunter', 1295000, 'Thiết kế bắt sáng với lớp vỏ Flash, hỗ trợ chuyển động linh hoạt (đã gồm VAT)', 'Đang bán'),
('SP008', 'DM02', 'Sandal Nam Biti''s Strip BYM000700', 'Biti''s', 475000, 'Quai dán tiện lợi, đế nhẹ thoáng mát cho nam giới (đã gồm VAT)', 'Đang bán'),
('SP009', 'DM02', 'Sandal Biti''s Hunter Nam HEM001600', 'Biti''s Hunter', 495000, 'Sandal phong cách Hunter, quai vải thoáng, đế bám tốt (đã gồm VAT)', 'Đang bán'),
('SP010', 'DM05', 'Dép Xốp Biti''s Nam BXM002600', 'Biti''s', 275000, 'Dép xốp siêu nhẹ, chống trượt, tiện lợi đi lại hằng ngày (đã gồm VAT)', 'Đang bán'),
('SP011', 'DM04', 'Sandal Bé Trai Biti''s Iron Man BEB009598', 'Biti''s Kids', 470000, 'Nhân vật Iron Man yêu thích, quai dán tiện lợi, đế êm cho bé (đã gồm VAT)', 'Đang bán'),
('SP012', 'DM04', 'Sandal Bé Gái Biti''s Mickey BEG000797', 'Biti''s Kids', 470000, 'Họa tiết Mickey đáng yêu, quai dán tiện lợi, đế êm nhẹ cho bé (đã gồm VAT)', 'Đang bán'),
('SP013', 'DM03', 'Giày Chạy Bộ Biti''s Hunter Running Nữ HSW011000', 'Biti''s Hunter', 1335000, 'Đế LiteFlex hỗ trợ chạy bộ, thoáng khí, phù hợp nữ giới (đã gồm VAT)', 'Đang bán');

-- 23.4. BIENTHE_SANPHAM – 23 biến thể mới (BT008–BT030)
--     Dải size: Nam 39–43, Nữ 35–38, Trẻ em 30–34.
--     8 biến thể tồn kho 3–6 đôi (< ngưỡng 10) để Dashboard hiển thị
--     thực tế mục "Cảnh báo tồn kho thấp".
INSERT INTO `BIENTHE_SANPHAM` (`MaBienThe`, `MaSP`, `MaMau`, `MaKT`, `MaSKU`, `SoLuongTon`) VALUES
-- SP006 – Hunter Baseline (Nam)
('BT008', 'SP006', 'M01', 'S39', 'HSM017600DEN39', 12),
('BT009', 'SP006', 'M05', 'S40', 'HSM017600XDU40', 5),
('BT010', 'SP006', 'M02', 'S41', 'HSM017600TRG41', 18),
-- SP007 – Hunter Flash (Nam)
('BT011', 'SP007', 'M04', 'S39', 'HSM016800NAD39', 9),
('BT012', 'SP007', 'M06', 'S40', 'HSM016800CAM40', 4),
('BT013', 'SP007', 'M01', 'S41', 'HSM016800DEN41', 15),
-- SP008 – Sandal Strip (Nam)
('BT014', 'SP008', 'M01', 'S39', 'BYM000700DEN39', 22),
('BT015', 'SP008', 'M04', 'S40', 'BYM000700NAD40', 6),
('BT016', 'SP008', 'M02', 'S41', 'BYM000700TRG41', 14),
-- SP009 – Sandal Hunter (Nam)
('BT017', 'SP009', 'M01', 'S39', 'HEM001600DEN39', 17),
('BT018', 'SP009', 'M05', 'S40', 'HEM001600XDU40', 3),
-- SP010 – Dép Xốp (Nam)
('BT019', 'SP010', 'M02', 'S40', 'BXM002600TRG40', 25),
('BT020', 'SP010', 'M07', 'S41', 'BXM002600XNH41', 5),
('BT021', 'SP010', 'M01', 'S42', 'BXM002600DEN42', 30),
-- SP011 – Sandal Bé Trai (Trẻ em)
('BT022', 'SP011', 'M06', 'S30', 'BEB009598CAM30', 8),
('BT023', 'SP011', 'M01', 'S31', 'BEB009598DEN31', 16),
('BT024', 'SP011', 'M05', 'S32', 'BEB009598XDU32', 4),
-- SP012 – Sandal Bé Gái (Trẻ em)
('BT025', 'SP012', 'M08', 'S30', 'BEG000797HON30', 12),
('BT026', 'SP012', 'M02', 'S31', 'BEG000797TRG31', 6),
('BT027', 'SP012', 'M03', 'S32', 'BEG000797XLC32', 10),
-- SP013 – Hunter Running Nữ (đủ 2 màu Xanh Dương + Trắng)
('BT028', 'SP013', 'M05', 'S35', 'HSW011000XDU35', 11),
('BT029', 'SP013', 'M05', 'S36', 'HSW011000XDU36', 5),
('BT030', 'SP013', 'M02', 'S38', 'HSW011000TRG38', 14);

-- 23.5. HINHANH_SANPHAM – ảnh theo tên file chuẩn (6 file thật hiện có
--       đã trỏ cho SP001–SP005; mẫu mới đặt đường dẫn gợi ý theo tên model,
--       trang sẽ tự hiển thị placeholder khi file chưa tồn tại).
INSERT INTO `HINHANH_SANPHAM` (`MaHinhAnh`, `MaSP`, `MaMau`, `DuongDanAnh`, `LaAnhDaiDien`) VALUES
('HA007', 'SP006', 'M01', 'assets/images/products/hsm017600_den.webp', 1),
('HA008', 'SP007', 'M06', 'assets/images/products/hsm016800_cam.webp', 1),
('HA009', 'SP008', 'M01', 'assets/images/products/bym000700_den.webp', 1),
('HA010', 'SP009', 'M01', 'assets/images/products/hem001600_den.webp', 1),
('HA011', 'SP010', 'M02', 'assets/images/products/bxm002600_trang.webp', 1),
('HA012', 'SP011', 'M06', 'assets/images/products/beb009598_cam.webp', 1),
('HA013', 'SP012', 'M08', 'assets/images/products/beg000797_hong.webp', 1),
('HA014', 'SP013', 'M05', 'assets/images/products/hsw011000_xanhduong.webp', 1),
('HA015', 'SP013', 'M02', 'assets/images/products/hsw011000_trang.webp', 0);
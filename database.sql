-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 25, 2026 at 04:47 PM
-- Server version: 10.11.19-MariaDB
-- PHP Version: 8.5.13

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `bitis_store_online`
--

-- --------------------------------------------------------

--
-- Table structure for table `bienthe_sanpham`
--

DROP TABLE IF EXISTS `bienthe_sanpham`;
CREATE TABLE `bienthe_sanpham` (
  `MaBienThe` varchar(20) NOT NULL,
  `MaSP` varchar(20) NOT NULL,
  `MaMau` varchar(10) NOT NULL,
  `MaKT` varchar(10) NOT NULL,
  `MaSKU` varchar(50) NOT NULL,
  `SoLuongTon` int(11) NOT NULL DEFAULT 0
) ;

--
-- Dumping data for table `bienthe_sanpham`
--

INSERT INTO `bienthe_sanpham` (`MaBienThe`, `MaSP`, `MaMau`, `MaKT`, `MaSKU`, `SoLuongTon`) VALUES
('BT001', 'SP004', 'M04', 'S39', 'BDM002777NAD39', 46),
('BT002', 'SP003', 'M01', 'S39', 'BXW030300DEN39', 40),
('BT003', 'SP002', 'M01', 'S37', 'BPW008988DEF37', 29),
('BT004', 'SP005', 'M03', 'S34', 'BEG007700XLC34', 26),
('BT005', 'SP001', 'M02', 'S40', 'HSM008602TRG40', 20),
('BT006', 'SP001', 'M04', 'S39', 'HSM008602NAD39', 18),
('BT007', 'SP002', 'M01', 'S38', 'BPW008988DEF38', 15),
('BT008', 'SP006', 'M01', 'S39', 'HSM017600DEN39', 12),
('BT009', 'SP006', 'M05', 'S40', 'HSM017600XDU40', 5),
('BT010', 'SP006', 'M02', 'S41', 'HSM017600TRG41', 18),
('BT011', 'SP007', 'M04', 'S39', 'HSM016800NAD39', 9),
('BT012', 'SP007', 'M06', 'S40', 'HSM016800CAM40', 4),
('BT013', 'SP007', 'M01', 'S41', 'HSM016800DEN41', 15),
('BT014', 'SP008', 'M01', 'S39', 'BYM000700DEN39', 22),
('BT015', 'SP008', 'M04', 'S40', 'BYM000700NAD40', 6),
('BT016', 'SP008', 'M02', 'S41', 'BYM000700TRG41', 14),
('BT017', 'SP009', 'M01', 'S39', 'HEM001600DEN39', 17),
('BT018', 'SP009', 'M05', 'S40', 'HEM001600XDU40', 3),
('BT019', 'SP010', 'M02', 'S40', 'BXM002600TRG40', 25),
('BT020', 'SP010', 'M07', 'S41', 'BXM002600XNH41', 5),
('BT021', 'SP010', 'M01', 'S42', 'BXM002600DEN42', 30),
('BT022', 'SP011', 'M06', 'S30', 'BEB009598CAM30', 8),
('BT023', 'SP011', 'M01', 'S31', 'BEB009598DEN31', 16),
('BT024', 'SP011', 'M05', 'S32', 'BEB009598XDU32', 4),
('BT025', 'SP012', 'M08', 'S30', 'BEG000797HON30', 12),
('BT026', 'SP012', 'M02', 'S31', 'BEG000797TRG31', 6),
('BT027', 'SP012', 'M03', 'S32', 'BEG000797XLC32', 10),
('BT028', 'SP013', 'M05', 'S35', 'HSW011000XDU35', 11),
('BT029', 'SP013', 'M05', 'S36', 'HSW011000XDU36', 5),
('BT030', 'SP013', 'M02', 'S38', 'HSW011000TRG38', 14),
('BT031', 'SP014', 'M10', 'S39', 'HSM016300XAM39', 18),
('BT032', 'SP014', 'M10', 'S40', 'HSM016300XAM40', 22),
('BT033', 'SP014', 'M10', 'S41', 'HSM016300XAM41', 15),
('BT034', 'SP014', 'M10', 'S42', 'HSM016300XAM42', 7),
('BT035', 'SP015', 'M09', 'S39', 'HSM017702KEM39', 12),
('BT036', 'SP015', 'M09', 'S40', 'HSM017702KEM40', 16),
('BT037', 'SP015', 'M09', 'S41', 'HSM017702KEM41', 6),
('BT038', 'SP016', 'M06', 'S39', 'HSM012001CAM39', 14),
('BT039', 'SP016', 'M06', 'S40', 'HSM012001CAM40', 19),
('BT040', 'SP016', 'M05', 'S41', 'HSM012001XDG41', 11),
('BT041', 'SP016', 'M05', 'S42', 'HSM012001XDG42', 5),
('BT042', 'SP017', 'M10', 'S40', 'HSM010702XAM40', 15),
('BT043', 'SP017', 'M10', 'S41', 'HSM010702XAM41', 20),
('BT044', 'SP017', 'M10', 'S42', 'HSM010702XAM42', 14),
('BT045', 'SP017', 'M10', 'S43', 'HSM010702XAM43', 8),
('BT046', 'SP018', 'M01', 'S36', 'BSW007200DEN36', 24),
('BT047', 'SP018', 'M01', 'S37', 'BSW007200DEN37', 28),
('BT048', 'SP018', 'M09', 'S37', 'BSW007200KEM37', 20),
('BT049', 'SP018', 'M09', 'S38', 'BSW007200KEM38', 9),
('BT050', 'SP019', 'M03', 'S36', 'BFW011388XLC36', 16),
('BT051', 'SP019', 'M03', 'S37', 'BFW011388XLC37', 21),
('BT052', 'SP019', 'M01', 'S38', 'BFW011388DEN38', 15),
('BT053', 'SP020', 'M09', 'S36', 'BPW010288KEM36', 18),
('BT054', 'SP020', 'M09', 'S37', 'BPW010288KEM37', 22),
('BT055', 'SP020', 'M09', 'S38', 'BPW010288KEM38', 13),
('BT056', 'SP021', 'M05', 'S28', 'BEB007002XDG28', 30),
('BT057', 'SP021', 'M05', 'S30', 'BEB007002XDG30', 35),
('BT058', 'SP021', 'M05', 'S32', 'BEB007002XDG32', 25),
('BT059', 'SP022', 'M08', 'S30', 'BSG012800HOG30', 19),
('BT060', 'SP022', 'M08', 'S32', 'BSG012800HOG32', 24),
('BT061', 'SP022', 'M08', 'S34', 'BSG012800HOG34', 15),
('BT062', 'SP023', 'M08', 'S29', 'BSG012697HOG29', 15),
('BT063', 'SP023', 'M08', 'S31', 'BSG012697HOG31', 18),
('BT064', 'SP023', 'M01', 'S32', 'BSG012697DEN32', 14),
('BT065', 'SP023', 'M01', 'S33', 'BSG012697DEN33', 6),
('BT066', 'SP024', 'M07', 'S31', 'BSB009400XNH31', 16),
('BT067', 'SP024', 'M07', 'S32', 'BSB009400XNH32', 20),
('BT068', 'SP024', 'M07', 'S34', 'BSB009400XNH34', 12),
('BT069', 'SP025', 'M08', 'S36', 'HEW002400HOG36', 14),
('BT070', 'SP025', 'M08', 'S37', 'HEW002400HOG37', 19),
('BT071', 'SP025', 'M08', 'S38', 'HEW002400HOG38', 11),
('BT072', 'SP026', 'M01', 'S39', 'HSM009700DEN39', 9),
('BT073', 'SP026', 'M01', 'S40', 'HSM009700DEN40', 6),
('BT074', 'SP026', 'M01', 'S41', 'HSM009700DEN41', 4),
('BT075', 'SP027', 'M09', 'S39', 'HSM013101KEM39', 12),
('BT076', 'SP027', 'M09', 'S40', 'HSM013101KEM40', 8),
('BT077', 'SP027', 'M09', 'S41', 'HSM013101KEM41', 5),
('BT078', 'SP028', 'M01', 'S40', 'HSM009702DEN40', 11),
('BT079', 'SP028', 'M01', 'S41', 'HSM009702DEN41', 14),
('BT080', 'SP028', 'M01', 'S42', 'HSM009702DEN42', 7),
('BT081', 'SP029', 'M02', 'S39', 'HSM009701TRG39', 10),
('BT082', 'SP029', 'M02', 'S40', 'HSM009701TRG40', 13),
('BT083', 'SP029', 'M02', 'S42', 'HSM009701TRG42', 6),
('BT084', 'SP030', 'M02', 'S40', 'BEM004398TRG40', 25),
('BT085', 'SP030', 'M02', 'S41', 'BEM004398TRG41', 30),
('BT086', 'SP030', 'M02', 'S42', 'BEM004398TRG42', 18),
('BT087', 'SP031', 'M01', 'S39', 'BRM001700DEN39', 20),
('BT088', 'SP031', 'M01', 'S40', 'BRM001700DEN40', 24),
('BT089', 'SP031', 'M01', 'S41', 'BRM001700DEN41', 15),
('BT090', 'SP032', 'M10', 'S30', 'BEB001600XAM30', 18),
('BT091', 'SP032', 'M10', 'S32', 'BEB001600XAM32', 22),
('BT092', 'SP032', 'M10', 'S34', 'BEB001600XAM34', 14),
('BT093', 'SP033', 'M01', 'S40', 'BPM001200DEN40', 28),
('BT094', 'SP033', 'M01', 'S41', 'BPM001200DEN41', 32),
('BT095', 'SP033', 'M01', 'S42', 'BPM001200DEN42', 20),
('BT096', 'SP034', 'M10', 'S39', 'HSM007200XAM39', 21),
('BT097', 'SP034', 'M10', 'S40', 'HSM007200XAM40', 25),
('BT098', 'SP034', 'M10', 'S41', 'HSM007200XAM41', 17),
('BT099', 'SP035', 'M11', 'S36', 'HSW012900DOO36', 14),
('BT100', 'SP035', 'M11', 'S37', 'HSW012900DOO37', 18),
('BT101', 'SP035', 'M11', 'S38', 'HSW012900DOO38', 12),
('BT102', 'SP036', 'M02', 'S36', 'HSW009701TRG36', 19),
('BT103', 'SP036', 'M02', 'S37', 'HSW009701TRG37', 23),
('BT104', 'SP036', 'M02', 'S38', 'HSW009701TRG38', 15),
('BT105', 'SP037', 'M12', 'S40', 'HSM014900REU40', 13),
('BT106', 'SP037', 'M12', 'S41', 'HSM014900REU41', 16),
('BT107', 'SP037', 'M12', 'S42', 'HSM014900REU42', 9),
('BT108', 'SP038', 'M12', 'S36', 'HEW002700REU36', 22),
('BT109', 'SP038', 'M12', 'S37', 'HEW002700REU37', 26),
('BT110', 'SP038', 'M12', 'S38', 'HEW002700REU38', 18),
('BT111', 'SP039', 'M04', 'S40', 'BRM002900NAD40', 24),
('BT112', 'SP039', 'M04', 'S41', 'BRM002900NAD41', 20),
('BT113', 'SP039', 'M01', 'S42', 'BRM002900DEN42', 18),
('BT114', 'SP040', 'M09', 'S36', 'BEW001104KEM36', 25),
('BT115', 'SP040', 'M09', 'S37', 'BEW001104KEM37', 29),
('BT116', 'SP040', 'M09', 'S38', 'BEW001104KEM38', 20),
('BT117', 'SP041', 'M01', 'S30', 'BEG004000DEN30', 17),
('BT118', 'SP041', 'M01', 'S31', 'BEG004000DEN31', 21),
('BT119', 'SP041', 'M01', 'S32', 'BEG004000DEN32', 14),
('BT120', 'SP042', 'M01', 'S40', 'BEM002600DEN40', 28),
('BT121', 'SP042', 'M01', 'S41', 'BEM002600DEN41', 32),
('BT122', 'SP042', 'M01', 'S42', 'BEM002600DEN42', 20);

-- --------------------------------------------------------

--
-- Table structure for table `chitietdoitra`
--

DROP TABLE IF EXISTS `chitietdoitra`;
CREATE TABLE `chitietdoitra` (
  `MaCTDT` varchar(20) NOT NULL,
  `MaPDT` varchar(20) NOT NULL,
  `MaCTHD` varchar(20) NOT NULL,
  `SoLuongTra` int(11) NOT NULL,
  `TinhTrangSP` varchar(100) NOT NULL,
  `DuocNhapLaiKho` tinyint(1) NOT NULL DEFAULT 1
) ;

--
-- Dumping data for table `chitietdoitra`
--

INSERT INTO `chitietdoitra` (`MaCTDT`, `MaPDT`, `MaCTHD`, `SoLuongTra`, `TinhTrangSP`, `DuocNhapLaiKho`) VALUES
('CTDT001', 'PDT001', 'CTHD003', 1, 'Lỗi keo nhẹ nhà sản xuất', 0),
('CTDT002', 'PDT002', 'CTHD004', 1, 'Nguyên tem nhãn, còn hộp, chưa qua sử dụng', 1),
('CTDT003', 'PDT003', 'CTHD005', 1, 'Nguyên hộp, nguyên tem nhãn, chưa qua sử dụng', 1),
('CTDT004', 'PDT004', 'CTHD008', 1, 'Nguyên tem', 1),
('CTDT005', 'PDT005', 'CTHD016', 1, 'Nguyên tem', 1),
('CTDT006', 'PDT006', 'CTHD022', 1, 'Nguyên tem', 1);

-- --------------------------------------------------------

--
-- Table structure for table `chitiethoadon`
--

DROP TABLE IF EXISTS `chitiethoadon`;
CREATE TABLE `chitiethoadon` (
  `MaCTHD` varchar(20) NOT NULL,
  `MaHD` varchar(20) NOT NULL,
  `MaBienThe` varchar(20) NOT NULL,
  `SoLuong` int(11) NOT NULL,
  `DonGia` decimal(18,0) NOT NULL,
  `ChietKhau` decimal(18,0) NOT NULL DEFAULT 0
) ;

--
-- Dumping data for table `chitiethoadon`
--

INSERT INTO `chitiethoadon` (`MaCTHD`, `MaHD`, `MaBienThe`, `SoLuong`, `DonGia`, `ChietKhau`) VALUES
('CTHD001', 'HD001', 'BT001', 1, 475000, 25000),
('CTHD002', 'HD001', 'BT002', 1, 225000, 25000),
('CTHD003', 'HD002', 'BT003', 1, 640000, 0),
('CTHD004', 'HD003', 'BT004', 1, 360000, 0),
('CTHD005', 'DH001', 'BT005', 1, 765000, 76500),
('CTHD006', 'DH002', 'BT006', 2, 765000, 0),
('CTHD007', 'HD004', 'BT004', 1, 360000, 0),
('CTHD008', 'HD005', 'BT001', 1, 475000, 0),
('CTHD009', 'DH003', 'BT007', 1, 640000, 0),
('CTHD010', 'DH004', 'BT004', 1, 360000, 0),
('CTHD011', 'DH005', 'BT004', 1, 360000, 0),
('CTHD012', 'DH006', 'BT002', 1, 225000, 0),
('CTHD013', 'DH007', 'BT004', 1, 360000, 0),
('CTHD014', 'DH008', 'BT002', 1, 225000, 0),
('CTHD015', 'HD006', 'BT007', 1, 640000, 0),
('CTHD016', 'DH009', 'BT004', 1, 360000, 0),
('CTHD017', 'HD007', 'BT004', 1, 360000, 50000),
('CTHD018', 'HD008', 'BT002', 1, 225000, 50000),
('CTHD019', 'DH010', 'BT002', 1, 225000, 0),
('CTHD020', 'HD009', 'BT001', 1, 475000, 50000),
('CTHD021', 'DH011', 'BT002', 1, 225000, 0),
('CTHD022', 'DH012', 'BT006', 1, 765000, 0),
('CTHD023', 'HD010', 'BT001', 1, 475000, 0),
('CTHD024', 'DH013', 'BT006', 1, 765000, 0);

-- --------------------------------------------------------

--
-- Table structure for table `chitietphieukiemke`
--

DROP TABLE IF EXISTS `chitietphieukiemke`;
CREATE TABLE `chitietphieukiemke` (
  `MaCTKK` varchar(20) NOT NULL,
  `MaPKK` varchar(20) NOT NULL,
  `MaBienThe` varchar(20) NOT NULL,
  `TonHeThong` int(11) NOT NULL DEFAULT 0,
  `TonThucTe` int(11) NOT NULL DEFAULT 0,
  `LyDoChenhLech` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `chitietphieukiemke`
--

INSERT INTO `chitietphieukiemke` (`MaCTKK`, `MaPKK`, `MaBienThe`, `TonHeThong`, `TonThucTe`, `LyDoChenhLech`) VALUES
('CTKK001', 'PKK001', 'BT001', 49, 48, '1 đôi trưng bày bị trầy xước không đạt chuẩn bán'),
('CTKK002', 'PKK001', 'BT002', 39, 39, 'Khớp số liệu'),
('CTKK003', 'PKK001', 'BT003', 29, 29, 'Khớp số liệu'),
('CTKK004', 'PKK001', 'BT004', 30, 30, 'Khớp số liệu'),
('CTKK005', 'PKK001', 'BT005', 20, 20, 'Khớp số liệu'),
('CTKK006', 'PKK001', 'BT006', 20, 20, 'Khớp số liệu'),
('CTKK007', 'PKK001', 'BT007', 15, 15, 'Khớp số liệu'),
('CTKK008', 'PKK002', 'BT001', 47, 47, NULL),
('CTKK009', 'PKK002', 'BT002', 43, 43, NULL),
('CTKK010', 'PKK002', 'BT004', 27, 27, NULL),
('CTKK011', 'PKK002', 'BT003', 29, 29, NULL),
('CTKK012', 'PKK002', 'BT007', 15, 15, NULL),
('CTKK013', 'PKK002', 'BT006', 18, 18, NULL),
('CTKK014', 'PKK002', 'BT005', 20, 20, NULL),
('CTKK015', 'PKK003', 'BT001', 47, 47, NULL),
('CTKK016', 'PKK003', 'BT002', 43, 43, NULL),
('CTKK017', 'PKK003', 'BT004', 27, 27, NULL),
('CTKK018', 'PKK003', 'BT003', 29, 29, NULL),
('CTKK019', 'PKK003', 'BT007', 15, 15, NULL),
('CTKK020', 'PKK003', 'BT006', 18, 18, NULL),
('CTKK021', 'PKK003', 'BT005', 20, 20, NULL),
('CTKK022', 'PKK004', 'BT001', 48, 48, NULL),
('CTKK023', 'PKK004', 'BT002', 41, 41, NULL),
('CTKK024', 'PKK004', 'BT021', 30, 30, NULL),
('CTKK025', 'PKK004', 'BT019', 25, 25, NULL),
('CTKK026', 'PKK004', 'BT020', 5, 5, NULL),
('CTKK027', 'PKK004', 'BT030', 14, 14, NULL),
('CTKK028', 'PKK004', 'BT028', 11, 11, NULL),
('CTKK029', 'PKK004', 'BT029', 5, 5, NULL),
('CTKK030', 'PKK004', 'BT004', 26, 26, NULL),
('CTKK031', 'PKK004', 'BT003', 29, 29, NULL),
('CTKK032', 'PKK004', 'BT007', 15, 15, NULL),
('CTKK033', 'PKK004', 'BT008', 12, 12, NULL),
('CTKK034', 'PKK004', 'BT010', 18, 18, NULL),
('CTKK035', 'PKK004', 'BT009', 5, 5, NULL),
('CTKK036', 'PKK004', 'BT012', 4, 4, NULL),
('CTKK037', 'PKK004', 'BT013', 15, 15, NULL),
('CTKK038', 'PKK004', 'BT011', 9, 9, NULL),
('CTKK039', 'PKK004', 'BT006', 18, 18, NULL),
('CTKK040', 'PKK004', 'BT005', 20, 20, NULL),
('CTKK041', 'PKK004', 'BT025', 12, 12, NULL),
('CTKK042', 'PKK004', 'BT026', 6, 6, NULL),
('CTKK043', 'PKK004', 'BT027', 10, 10, NULL),
('CTKK044', 'PKK004', 'BT022', 8, 8, NULL),
('CTKK045', 'PKK004', 'BT023', 16, 16, NULL),
('CTKK046', 'PKK004', 'BT024', 4, 4, NULL),
('CTKK047', 'PKK004', 'BT017', 17, 17, NULL),
('CTKK048', 'PKK004', 'BT018', 3, 3, NULL),
('CTKK049', 'PKK004', 'BT014', 22, 22, NULL),
('CTKK050', 'PKK004', 'BT015', 6, 6, NULL),
('CTKK051', 'PKK004', 'BT016', 14, 14, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `chitietphieunhap`
--

DROP TABLE IF EXISTS `chitietphieunhap`;
CREATE TABLE `chitietphieunhap` (
  `MaCTPN` varchar(20) NOT NULL,
  `MaPN` varchar(20) NOT NULL,
  `MaBienThe` varchar(20) NOT NULL,
  `SoLuongNhap` int(11) NOT NULL,
  `DonGiaNhap` decimal(18,0) NOT NULL
) ;

--
-- Dumping data for table `chitietphieunhap`
--

INSERT INTO `chitietphieunhap` (`MaCTPN`, `MaPN`, `MaBienThe`, `SoLuongNhap`, `DonGiaNhap`) VALUES
('CTPN001', 'PN001', 'BT001', 50, 300000),
('CTPN002', 'PN001', 'BT002', 40, 140000),
('CTPN003', 'PN002', 'BT003', 30, 400000),
('CTPN004', 'PN002', 'BT004', 30, 220000),
('CTPN005', 'PN003', 'BT005', 20, 480000),
('CTPN006', 'PN003', 'BT006', 20, 480000),
('CTPN007', 'PN004', 'BT007', 15, 400000),
('CTPN008', 'PN005', 'BT002', 5, 1125000),
('CTPN009', 'PN006', 'BT002', 1, 225000);

-- --------------------------------------------------------

--
-- Table structure for table `chucvu`
--

DROP TABLE IF EXISTS `chucvu`;
CREATE TABLE `chucvu` (
  `MaCV` varchar(20) NOT NULL,
  `TenCV` varchar(100) NOT NULL,
  `MoTa` varchar(255) DEFAULT NULL,
  `LuongCoBan` decimal(18,0) NOT NULL DEFAULT 0,
  `TrangThai` varchar(50) NOT NULL DEFAULT 'Đang áp dụng'
) ;

--
-- Dumping data for table `chucvu`
--

INSERT INTO `chucvu` (`MaCV`, `TenCV`, `MoTa`, `LuongCoBan`, `TrangThai`) VALUES
('CV01', 'Quản lý cửa hàng', 'Toàn quyền quản trị cửa hàng, duyệt phiếu nhập, kiểm kê và xem báo cáo', 12000000, 'Đang áp dụng'),
('CV02', 'Nhân viên bán hàng kiêm thu ngân', 'Tư vấn bán hàng, lập hóa đơn tại quầy, thu tiền và xử lý đổi trả', 7500000, 'Đang áp dụng'),
('CV03', 'Nhân viên bán hàng', 'Tư vấn sản phẩm, tra cứu tồn kho và xác nhận đơn đặt hàng trực tuyến', 6500000, 'Đang áp dụng'),
('CV04', 'Nhân viên kho', 'Tiếp nhận hàng nhập từ nhà cung cấp và kiểm đếm tồn kho định kỳ', 6500000, 'Đang áp dụng');

-- --------------------------------------------------------

--
-- Table structure for table `danhmuc`
--

DROP TABLE IF EXISTS `danhmuc`;
CREATE TABLE `danhmuc` (
  `MaDM` varchar(20) NOT NULL,
  `TenDM` varchar(100) NOT NULL,
  `MoTa` varchar(255) DEFAULT NULL,
  `TrangThai` varchar(50) NOT NULL DEFAULT 'Đang hiển thị'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `danhmuc`
--

INSERT INTO `danhmuc` (`MaDM`, `TenDM`, `MoTa`, `TrangThai`) VALUES
('DM01', 'Giày Thể Thao Biti\'s Hunter', 'Dòng giày thể thao năng động, đế LiteFlex nhẹ êm', 'Đang hiển thị'),
('DM02', 'Giày Sandal', 'Sandal quai dán thoáng mát cho nam và nữ', 'Đang hiển thị'),
('DM03', 'Giày Chạy Bộ', 'Dòng giày chuyên dụng tập luyện và chạy bộ', 'Đang hiển thị'),
('DM04', 'Giày Dép Trẻ Em', 'Giày sandal và giày thể thao dành cho bé trai, bé gái', 'Đang hiển thị'),
('DM05', 'Dép Quai Ngang & Dép Kẹp', 'Dép EVA nhẹ, chống trượt đi hằng ngày', 'Đang hiển thị');

-- --------------------------------------------------------

--
-- Table structure for table `giohang`
--

DROP TABLE IF EXISTS `giohang`;
CREATE TABLE `giohang` (
  `MaKH` varchar(20) NOT NULL,
  `MaBienThe` varchar(20) NOT NULL,
  `SoLuong` int(11) NOT NULL DEFAULT 1
) ;

--
-- Dumping data for table `giohang`
--

INSERT INTO `giohang` (`MaKH`, `MaBienThe`, `SoLuong`) VALUES
('KH002', 'BT005', 1),
('KH003', 'BT001', 2);

-- --------------------------------------------------------

--
-- Table structure for table `hinhanh_sanpham`
--

DROP TABLE IF EXISTS `hinhanh_sanpham`;
CREATE TABLE `hinhanh_sanpham` (
  `MaHinhAnh` varchar(20) NOT NULL,
  `MaSP` varchar(20) NOT NULL,
  `MaMau` varchar(10) DEFAULT NULL,
  `DuongDanAnh` varchar(500) NOT NULL,
  `LaAnhDaiDien` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `hinhanh_sanpham`
--

INSERT INTO `hinhanh_sanpham` (`MaHinhAnh`, `MaSP`, `MaMau`, `DuongDanAnh`, `LaAnhDaiDien`) VALUES
('HA001', 'SP001', 'M02', 'assets/images/products/hsm008602_trang.webp', 1),
('HA002', 'SP001', 'M04', 'assets/images/products/hsm008602_naudam.webp', 0),
('HA003', 'SP002', 'M01', 'assets/images/products/bpw008988_den.webp', 1),
('HA004', 'SP003', 'M01', 'assets/images/products/bxw030300_den.webp', 1),
('HA005', 'SP004', 'M04', 'assets/images/products/bdm002777_naudam.webp', 1),
('HA006', 'SP005', 'M03', 'assets/images/products/beg007700_xanhlacay.webp', 1),
('HA007', 'SP006', 'M01', 'assets/images/products/hsm017600_xanhduong.webp', 1),
('HA008', 'SP007', 'M06', 'assets/images/products/hsm016800_den.webp', 1),
('HA009', 'SP008', 'M01', 'assets/images/products/bym000700_cam.webp', 1),
('HA010', 'SP009', 'M01', 'assets/images/products/hem001600_xanhduong.webp', 1),
('HA011', 'SP010', 'M02', 'assets/images/products/bxm002600_xanhduong.webp', 1),
('HA012', 'SP011', 'M06', 'assets/images/products/beb009598_xanhnhot.webp', 1),
('HA013', 'SP012', 'M08', 'assets/images/products/beg000797_hong.webp', 1),
('HA014', 'SP013', 'M05', 'assets/images/products/hsw011000_xanhduong.webp', 1),
('HA015', 'SP013', 'M02', 'assets/images/products/hsw011000_trang.webp', 0),
('HA016', 'SP014', 'M10', 'assets/images/products/hsm016300_xam.webp', 1),
('HA017', 'SP015', 'M09', 'assets/images/products/hsm017702_kem.webp', 1),
('HA018', 'SP016', 'M06', 'assets/images/products/hsm012001_cam.webp', 1),
('HA019', 'SP016', 'M05', 'assets/images/products/hsm012001_xanhduong.webp', 0),
('HA020', 'SP017', 'M10', 'assets/images/products/hsm010702_xam.webp', 1),
('HA021', 'SP018', 'M01', 'assets/images/products/bsw007200_den.webp', 1),
('HA022', 'SP018', 'M09', 'assets/images/products/bsw007200_kem.webp', 0),
('HA023', 'SP019', 'M03', 'assets/images/products/bfw011388_xanhlacay.webp', 1),
('HA024', 'SP020', 'M09', 'assets/images/products/bpw010288_kem.webp', 1),
('HA025', 'SP021', 'M05', 'assets/images/products/beb007002_xanhduong.webp', 1),
('HA026', 'SP022', 'M08', 'assets/images/products/bsg012800_hong.webp', 1),
('HA027', 'SP023', 'M08', 'assets/images/products/bsg012697_hong.webp', 1),
('HA028', 'SP023', 'M01', 'assets/images/products/bsg012697_den.webp', 0),
('HA029', 'SP024', 'M07', 'assets/images/products/bsb009400_xanhnhot.webp', 1),
('HA030', 'SP025', 'M08', 'assets/images/products/hew002400_hong.webp', 1),
('HA031', 'SP026', 'M01', 'assets/images/products/hsm009700_den.webp', 1),
('HA032', 'SP027', 'M09', 'assets/images/products/hsm013101_kem.webp', 1),
('HA033', 'SP028', 'M01', 'assets/images/products/hsm009702_den.webp', 1),
('HA034', 'SP029', 'M02', 'assets/images/products/hsm009701_trang.webp', 1),
('HA035', 'SP030', 'M02', 'assets/images/products/bem004398_trang.webp', 1),
('HA036', 'SP031', 'M01', 'assets/images/products/brm001700_den.webp', 1),
('HA037', 'SP032', 'M10', 'assets/images/products/beb001600_xam.webp', 1),
('HA038', 'SP033', 'M01', 'assets/images/products/bpm001200_den.webp', 1),
('HA039', 'SP034', 'M10', 'assets/images/products/hsm007200_xam.webp', 1),
('HA040', 'SP035', 'M11', 'assets/images/products/hsw012900_do.webp', 1),
('HA041', 'SP036', 'M02', 'assets/images/products/hsw009701_trang.webp', 1),
('HA042', 'SP037', 'M12', 'assets/images/products/hsm014900_reu.webp', 1),
('HA043', 'SP038', 'M12', 'assets/images/products/hew002700_reu.webp', 1),
('HA044', 'SP039', 'M04', 'assets/images/products/brm002900_naudam.webp', 1),
('HA045', 'SP039', 'M01', 'assets/images/products/brm002900_den.webp', 0),
('HA046', 'SP040', 'M09', 'assets/images/products/bew001104_kem.webp', 1),
('HA047', 'SP041', 'M01', 'assets/images/products/beg004000_den.webp', 1),
('HA048', 'SP042', 'M01', 'assets/images/products/bem002600_den.webp', 1);

-- --------------------------------------------------------

--
-- Table structure for table `hoadon`
--

DROP TABLE IF EXISTS `hoadon`;
CREATE TABLE `hoadon` (
  `MaHD` varchar(20) NOT NULL,
  `MaKH` varchar(20) DEFAULT NULL,
  `MaNV` varchar(20) DEFAULT NULL,
  `MaKM` varchar(20) DEFAULT NULL,
  `NgayLap` datetime NOT NULL DEFAULT current_timestamp(),
  `LoaiHoaDon` varchar(30) NOT NULL,
  `DiaChiGiaoHang` varchar(255) DEFAULT NULL,
  `TongTien` decimal(18,0) NOT NULL DEFAULT 0,
  `TienKhachTra` decimal(18,0) DEFAULT 0,
  `TrangThai` varchar(50) NOT NULL DEFAULT 'Hoàn thành'
) ;

--
-- Dumping data for table `hoadon`
--

INSERT INTO `hoadon` (`MaHD`, `MaKH`, `MaNV`, `MaKM`, `NgayLap`, `LoaiHoaDon`, `DiaChiGiaoHang`, `TongTien`, `TienKhachTra`, `TrangThai`) VALUES
('DH001', 'KH002', 'NV004', 'KM002', '2026-11-20 10:15:00', 'Trực tuyến', '24 Trần Hưng Đạo, P. Phú Hòa, TP. Huế', 688500, NULL, 'Hoàn thành'),
('DH002', 'KH003', NULL, NULL, '2026-11-28 09:00:00', 'Trực tuyến', '56 Bến Nghé, P. Phú Hội, TP. Huế', 1530000, NULL, 'Chờ xác nhận'),
('DH003', 'KH001', NULL, NULL, '2026-12-14 15:15:25', 'Trực tuyến', '88 Phan Bội Châu, P. Trường An, TP. Huế', 640000, NULL, 'Đã hủy'),
('DH004', 'KH001', NULL, NULL, '2026-12-14 15:18:34', 'Trực tuyến', '88 Phan Bội Châu, P. Trường An, TP. Huế', 360000, NULL, 'Đã hủy'),
('DH005', 'KH001', 'NV001', NULL, '2026-12-14 15:19:45', 'Trực tuyến', '88 Phan Bội Châu, P. Trường An, TP. Huế', 360000, NULL, 'Đã xác nhận'),
('DH006', 'KH001', 'NV001', NULL, '2026-12-14 15:21:18', 'Trực tuyến', '88 Phan Bội Châu, P. Trường An, TP. Huế', 225000, NULL, 'Đã xác nhận'),
('DH007', 'KH003', 'NV001', NULL, '2026-12-14 15:28:02', 'Trực tuyến', '56 Bến Nghé, P. Phú Hội, TP. Huế', 360000, NULL, 'Hoàn thành'),
('DH008', 'KH003', 'NV001', NULL, '2026-12-14 15:32:09', 'Trực tuyến', '56 Bến Nghé, P. Phú Hội, TP. Huế', 225000, NULL, 'Hoàn thành'),
('DH009', 'KH001', 'NV001', NULL, '2026-12-14 23:18:31', 'Trực tuyến', 'Dương Ánh - 0912800081 | 88 Phan Bội Châu, P. Trường An, TP. Huế', 360000, NULL, 'Hoàn thành'),
('DH010', 'KH001', 'NV001', NULL, '2026-12-20 16:41:21', 'Trực tuyến', 'Dương Ánh - 0912800081 | 88 Phan Bội Châu, P. Trường An, TP. Huế', 225000, NULL, 'Hoàn thành'),
('DH011', 'KH001', 'NV001', NULL, '2026-12-21 22:13:05', 'Trực tuyến', 'Dương Ánh - 0912800081 | 88 Phan Bội Châu, P. Trường An, TP. Huế', 225000, NULL, 'Hoàn thành'),
('DH012', 'KH001', 'NV001', NULL, '2026-12-21 22:15:58', 'Trực tuyến', 'Dương Ánh - 0912800081 | 88 Phan Bội Châu, P. Trường An, TP. Huế', 765000, NULL, 'Hoàn thành'),
('DH013', 'KH001', NULL, NULL, '2026-12-22 17:02:09', 'Trực tuyến', 'Dương Ánh - 0912800081 | 88 Phan Bội Châu, P. Trường An, TP. Huế', 765000, NULL, 'Chờ xác nhận'),
('HD001', NULL, 'NV002', 'KM001', '2026-10-29 20:30:00', 'Tại quầy', NULL, 650000, 700000, 'Hoàn thành'),
('HD002', NULL, 'NV002', NULL, '2026-11-10 14:23:00', 'Tại quầy', NULL, 640000, 640000, 'Hoàn thành'),
('HD003', 'KH001', 'NV002', NULL, '2026-11-17 12:45:00', 'Tại quầy', NULL, 360000, 400000, 'Hoàn thành'),
('HD004', NULL, 'NV001', NULL, '2026-12-13 12:26:20', 'Tại quầy', NULL, 360000, 360000, 'Hoàn thành'),
('HD005', 'KH001', 'NV001', NULL, '2026-12-14 14:51:29', 'Tại quầy', NULL, 475000, 475000, 'Hoàn thành'),
('HD006', NULL, 'NV001', NULL, '2026-12-14 17:02:43', 'Tại quầy', NULL, 640000, 640000, 'Hoàn thành'),
('HD007', 'KH001', 'NV001', 'KM001', '2026-12-14 23:21:35', 'Tại quầy', NULL, 310000, 310000, 'Hoàn thành'),
('HD008', NULL, 'NV001', 'KM001', '2026-12-20 16:28:49', 'Tại quầy', NULL, 175000, 500000, 'Hoàn thành'),
('HD009', NULL, 'NV001', 'KM001', '2026-12-21 22:09:25', 'Tại quầy', NULL, 425000, 500000, 'Hoàn thành'),
('HD010', NULL, 'NV001', NULL, '2026-12-22 16:58:37', 'Tại quầy', NULL, 475000, 500000, 'Hoàn thành');

-- --------------------------------------------------------

--
-- Table structure for table `khachhang`
--

DROP TABLE IF EXISTS `khachhang`;
CREATE TABLE `khachhang` (
  `MaKH` varchar(20) NOT NULL,
  `HoTen` varchar(100) NOT NULL,
  `SoDienThoai` varchar(15) NOT NULL,
  `Email` varchar(100) DEFAULT NULL,
  `DiaChi` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `khachhang`
--

INSERT INTO `khachhang` (`MaKH`, `HoTen`, `SoDienThoai`, `Email`, `DiaChi`) VALUES
('KH001', 'Dương Ánh', '0912800081', 'duonganh.hue@gmail.com', '88 Phan Bội Châu, P. Trường An, TP. Huế'),
('KH002', 'Nguyễn Văn An', '0987654321', 'an.nguyen@gmail.com', '24 Trần Hưng Đạo, P. Phú Hòa, TP. Huế'),
('KH003', 'Lê Hoàng Cường', '0965432109', 'cuong.le@gmail.com', '56 Bến Nghé, P. Phú Hội, TP. Huế'),
('KH004', 'Đỗ Thu Hà', '0954321098', 'ha.do@gmail.com', '112 Mai Thúc Loan, P. Thuận Lộc, TP. Huế');

-- --------------------------------------------------------

--
-- Table structure for table `khuyenmai`
--

DROP TABLE IF EXISTS `khuyenmai`;
CREATE TABLE `khuyenmai` (
  `MaKM` varchar(20) NOT NULL,
  `MaCode` varchar(50) NOT NULL,
  `TenChuongTrinh` varchar(150) NOT NULL,
  `LoaiGiam` varchar(20) NOT NULL,
  `GiaTriGiam` decimal(18,0) NOT NULL,
  `NgayBatDau` date NOT NULL,
  `NgayKetThuc` date NOT NULL,
  `TrangThai` varchar(50) NOT NULL DEFAULT 'Còn hiệu lực'
) ;

--
-- Dumping data for table `khuyenmai`
--

INSERT INTO `khuyenmai` (`MaKM`, `MaCode`, `TenChuongTrinh`, `LoaiGiam`, `GiaTriGiam`, `NgayBatDau`, `NgayKetThuc`, `TrangThai`) VALUES
('KM001', 'BITIS50K', 'Ưu đãi 50.000đ hóa đơn tại quầy', 'SoTien', 50000, '2026-10-20', '2026-12-31', 'Còn hiệu lực'),
('KM002', 'BITIS10', 'Giảm 10% Mua Sắm Trực Tuyến', 'PhanTram', 10, '2026-11-01', '2026-12-31', 'Còn hiệu lực'),
('KM003', 'SUMMER30', 'Giảm 30.000đ chào hè Biti\'s', 'SoTien', 30000, '2026-06-01', '2026-08-31', 'Hết hạn'),
('KM004', 'FLASHSALE50', 'Flash Sale Giảm 50% Dòng Hunter Litedash', 'PhanTram', 50, '2026-12-01', '2027-03-31', 'Còn hiệu lực'),
('KM005', 'FLASHSALE40', 'Flash Sale Giảm 40% Bộ Sưu Tập Hunter & Kids', 'PhanTram', 40, '2026-12-01', '2027-03-31', 'Còn hiệu lực'),
('KM006', 'FLASHSALE30', 'Flash Sale Giảm 30% Dép Marvel & Sandal Nam', 'PhanTram', 30, '2026-12-01', '2027-03-31', 'Còn hiệu lực'),
('KM007', 'HANGMOI15', 'Ưu Đãi 15% Bộ Sưu Tập Hàng Mới Về 2026', 'PhanTram', 15, '2026-12-01', '2027-03-31', 'Còn hiệu lực');

-- --------------------------------------------------------

--
-- Table structure for table `kichthuoc`
--

DROP TABLE IF EXISTS `kichthuoc`;
CREATE TABLE `kichthuoc` (
  `MaKT` varchar(10) NOT NULL,
  `TenKT` varchar(10) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `kichthuoc`
--

INSERT INTO `kichthuoc` (`MaKT`, `TenKT`) VALUES
('S28', '28'),
('S29', '29'),
('S30', '30'),
('S31', '31'),
('S32', '32'),
('S33', '33'),
('S34', '34'),
('S35', '35'),
('S36', '36'),
('S37', '37'),
('S38', '38'),
('S39', '39'),
('S40', '40'),
('S41', '41'),
('S42', '42'),
('S43', '43'),
('S44', '44');

-- --------------------------------------------------------

--
-- Table structure for table `mausac`
--

DROP TABLE IF EXISTS `mausac`;
CREATE TABLE `mausac` (
  `MaMau` varchar(10) NOT NULL,
  `TenMau` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `mausac`
--

INSERT INTO `mausac` (`MaMau`, `TenMau`) VALUES
('M01', 'Đen'),
('M02', 'Trắng'),
('M03', 'Xanh Lá Cây'),
('M04', 'Nâu Đậm'),
('M05', 'Xanh Dương'),
('M06', 'Cam'),
('M07', 'Xanh Nhớt'),
('M08', 'Hồng'),
('M09', 'Kem'),
('M10', 'Xám'),
('M11', 'Đỏ'),
('M12', 'Rêu'),
('M13', 'Nâu'),
('M14', 'Xanh Ngọc');

-- --------------------------------------------------------

--
-- Table structure for table `nhacungcap`
--

DROP TABLE IF EXISTS `nhacungcap`;
CREATE TABLE `nhacungcap` (
  `MaNCC` varchar(20) NOT NULL,
  `TenNCC` varchar(150) NOT NULL,
  `SoDienThoai` varchar(15) NOT NULL,
  `Email` varchar(100) DEFAULT NULL,
  `DiaChi` varchar(255) DEFAULT NULL,
  `TrangThai` varchar(50) NOT NULL DEFAULT 'Đang hợp tác'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `nhacungcap`
--

INSERT INTO `nhacungcap` (`MaNCC`, `TenNCC`, `SoDienThoai`, `Email`, `DiaChi`, `TrangThai`) VALUES
('NCC01', 'Công ty TNHH SX HTD Bình Tiên (Kho Tổng Biti\'s)', '02838753443', 'khotong@bitis.com.vn', '22 Lý Chiêu Hoàng, P.10, Q.6, TP.HCM', 'Đang hợp tác'),
('NCC02', 'Chi nhánh Phân phối Biti\'s Miền Trung', '02363821999', 'mientrung@bitis.com.vn', '185 Nguyễn Văn Linh, Q. Thanh Khê, TP. Đà Nẵng', 'Đang hợp tác');

-- --------------------------------------------------------

--
-- Table structure for table `nhanvien`
--

DROP TABLE IF EXISTS `nhanvien`;
CREATE TABLE `nhanvien` (
  `MaNV` varchar(20) NOT NULL,
  `MaCV` varchar(20) NOT NULL,
  `HoTen` varchar(100) NOT NULL,
  `SoDienThoai` varchar(15) NOT NULL,
  `Email` varchar(100) DEFAULT NULL,
  `NgaySinh` date DEFAULT NULL,
  `DiaChi` varchar(255) DEFAULT NULL,
  `NgayVaoLam` date NOT NULL,
  `TrangThai` varchar(50) NOT NULL DEFAULT 'Đang làm việc'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `nhanvien`
--

INSERT INTO `nhanvien` (`MaNV`, `MaCV`, `HoTen`, `SoDienThoai`, `Email`, `NgaySinh`, `DiaChi`, `NgayVaoLam`, `TrangThai`) VALUES
('NV001', 'CV01', 'Trần Văn Quản', '0905123456', 'quan.tran@bitishue.vn', '1990-05-15', '45 Hùng Vương, P. Phú Hội, TP. Huế', '2022-01-10', 'Đang làm việc'),
('NV002', 'CV02', 'Nguyễn Thị Thu', '0914234567', 'thu.nguyen@bitishue.vn', '1998-08-20', '120 Bà Triệu, P. Xuân Phú, TP. Huế', '2023-03-01', 'Đang làm việc'),
('NV003', 'CV04', 'Lê Văn Kho', '0935345678', 'kho.le@bitishue.vn', '1995-11-10', '78 Nguyễn Huệ, P. Vĩnh Ninh, TP. Huế', '2023-06-15', 'Đang làm việc'),
('NV004', 'CV03', 'Phạm Minh Anh', '0978456789', 'anh.pham@bitishue.vn', '2000-02-28', '15 Lê Lợi, P. Phú Nhuận, TP. Huế', '2024-09-01', 'Đang làm việc');

-- --------------------------------------------------------

--
-- Table structure for table `phieudoitra`
--

DROP TABLE IF EXISTS `phieudoitra`;
CREATE TABLE `phieudoitra` (
  `MaPDT` varchar(20) NOT NULL,
  `MaHD` varchar(20) NOT NULL,
  `MaNV` varchar(20) NOT NULL,
  `NgayTiepNhan` datetime NOT NULL DEFAULT current_timestamp(),
  `LyDoChung` varchar(255) DEFAULT NULL,
  `SoTienHoan` decimal(18,0) NOT NULL DEFAULT 0,
  `TrangThai` varchar(50) NOT NULL DEFAULT 'Đã hoàn tất'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `phieudoitra`
--

INSERT INTO `phieudoitra` (`MaPDT`, `MaHD`, `MaNV`, `NgayTiepNhan`, `LyDoChung`, `SoTienHoan`, `TrangThai`) VALUES
('PDT001', 'HD002', 'NV002', '2026-11-15 15:00:00', 'Lỗi keo nhẹ ở quai, khách trả hàng hoàn tiền', 640000, 'Đã hoàn tất'),
('PDT002', 'HD003', 'NV002', '2026-11-20 16:00:00', 'Bé mang rộng, trả hàng tại quầy để lập hóa đơn đổi size nhỏ hơn', 360000, 'Đã hoàn tất'),
('PDT003', 'DH001', 'NV002', '2026-11-24 10:15:00', 'Khách đặt nhầm size 40, mang trực tiếp ra quầy trả hàng hoàn tiền', 688500, 'Đã hoàn tất'),
('PDT004', 'HD005', 'NV002', '2026-12-14 16:27:50', 'Khách trả hoàn tiền', 475000, 'Đã hoàn tất'),
('PDT005', 'DH009', 'NV001', '2026-12-14 23:20:14', 'Khách trả hoàn tiền', 360000, 'Đã hoàn tất'),
('PDT006', 'DH012', 'NV001', '2026-12-21 22:25:32', 'Khách trả hoàn tiền', 765000, 'Đã hoàn tất');

-- --------------------------------------------------------

--
-- Table structure for table `phieukiemke`
--

DROP TABLE IF EXISTS `phieukiemke`;
CREATE TABLE `phieukiemke` (
  `MaPKK` varchar(20) NOT NULL,
  `MaNV` varchar(20) NOT NULL,
  `NgayKiemKe` datetime NOT NULL DEFAULT current_timestamp(),
  `GhiChu` varchar(255) DEFAULT NULL,
  `TrangThai` varchar(50) NOT NULL DEFAULT 'Đã hoàn tất'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `phieukiemke`
--

INSERT INTO `phieukiemke` (`MaPKK`, `MaNV`, `NgayKiemKe`, `GhiChu`, `TrangThai`) VALUES
('PKK001', 'NV001', '2026-11-30 17:30:00', 'Kiểm kê định kỳ cuối tháng 11 tại CHTT Huế 2', 'Đã hoàn tất'),
('PKK002', 'NV001', '2026-12-14 15:44:44', NULL, 'Đã hoàn tất'),
('PKK003', 'NV001', '2026-12-14 15:45:37', NULL, 'Đã hoàn tất'),
('PKK004', 'NV001', '2026-12-20 17:21:39', NULL, 'Đang kiểm');

-- --------------------------------------------------------

--
-- Table structure for table `phieunhap`
--

DROP TABLE IF EXISTS `phieunhap`;
CREATE TABLE `phieunhap` (
  `MaPN` varchar(20) NOT NULL,
  `MaNCC` varchar(20) NOT NULL,
  `MaNV` varchar(20) NOT NULL,
  `NgayNhap` datetime NOT NULL DEFAULT current_timestamp(),
  `TongTienNhap` decimal(18,0) NOT NULL DEFAULT 0,
  `GhiChu` varchar(255) DEFAULT NULL,
  `TrangThai` varchar(50) NOT NULL DEFAULT 'Đã nhập kho'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `phieunhap`
--

INSERT INTO `phieunhap` (`MaPN`, `MaNCC`, `MaNV`, `NgayNhap`, `TongTienNhap`, `GhiChu`, `TrangThai`) VALUES
('PN001', 'NCC01', 'NV001', '2026-10-15 08:30:00', 20600000, 'Nhập lô dép nam nữ đợt 1', 'Đã nhập kho'),
('PN002', 'NCC01', 'NV003', '2026-10-20 14:00:00', 18600000, 'Nhập lô sandal nữ Glowy và sandal bé gái Lovely', 'Đã nhập kho'),
('PN003', 'NCC02', 'NV003', '2026-11-01 09:00:00', 19200000, 'Nhập bổ sung dòng Hunter Street HSM008602', 'Đã nhập kho'),
('PN004', 'NCC02', 'NV003', '2026-11-05 10:00:00', 6000000, 'Nhập bổ sung Sandal Nữ Glowy size 38 màu Đen', 'Đã nhập kho'),
('PN005', 'NCC01', 'NV001', '2026-12-13 20:08:08', 5625000, NULL, 'Đã nhập kho'),
('PN006', 'NCC01', 'NV001', '2026-12-13 20:11:42', 225000, NULL, 'Đã nhập kho');

-- --------------------------------------------------------

--
-- Table structure for table `sanpham`
--

DROP TABLE IF EXISTS `sanpham`;
CREATE TABLE `sanpham` (
  `MaSP` varchar(20) NOT NULL,
  `MaDM` varchar(20) NOT NULL,
  `TenSP` varchar(150) NOT NULL,
  `ThuongHieu` varchar(100) NOT NULL DEFAULT 'Biti''s',
  `GiaBan` decimal(18,0) NOT NULL,
  `MoTa` text DEFAULT NULL,
  `TrangThai` varchar(50) NOT NULL DEFAULT 'Đang bán'
) ;

--
-- Dumping data for table `sanpham`
--

INSERT INTO `sanpham` (`MaSP`, `MaDM`, `TenSP`, `ThuongHieu`, `GiaBan`, `MoTa`, `TrangThai`) VALUES
('SP001', 'DM01', 'Giày Thể Thao Nam Biti\'s Hunter Street HSM008602', 'Biti\'s Hunter', 765000, 'Thiết kế đường phố trẻ trung, đế cao su bám tốt, phối màu hiện đại (đã gồm VAT)', 'Đang bán'),
('SP002', 'DM02', 'Giày Sandal Nữ Biti\'s Glowy BPW008988', 'Biti\'s', 640000, 'Sandal nữ đế bánh mì cá tính, quai dán chắc chắn, êm chân (đã gồm VAT)', 'Đang bán'),
('SP003', 'DM05', 'Dép Nữ Biti\'s Quai Vải Kim Tuyến BXW030300', 'Biti\'s', 225000, 'Quai vải kim tuyến ánh nhũ tinh tế, mặt dép ép hoa văn nổi, đế cao su bám tốt (đã gồm VAT)', 'Đang bán'),
('SP004', 'DM05', 'Dép Nam Biti\'s Quai Da BDM002777', 'Biti\'s', 475000, 'Quai da bền đẹp dễ vệ sinh, đế cao su có rãnh tạo ma sát chống trượt (đã gồm VAT)', 'Đang bán'),
('SP005', 'DM04', 'Giày Sandal Bé Gái Biti\'s Lovely BEG007700', 'Biti\'s Kids', 360000, 'Thiết kế đính hoa dễ thương, quai dán tiện lợi, đế êm nhẹ cho bé (đã gồm VAT)', 'Đang bán'),
('SP006', 'DM01', 'Giày Thể Thao Nam Biti\'s Hunter Baseline HSM017600', 'Biti\'s Hunter', 835000, 'Đế LiteFlex nhẹ êm, phong cách tối giản phù hợp đi lại hằng ngày (đã gồm VAT)', 'Đang bán'),
('SP007', 'DM01', 'Giày Thể Thao Nam Biti\'s Hunter Flash HSM016800', 'Biti\'s Hunter', 1295000, 'Thiết kế bắt sáng với lớp vỏ Flash, hỗ trợ chuyển động linh hoạt (đã gồm VAT)', 'Đang bán'),
('SP008', 'DM02', 'Sandal Nam Biti\'s Strip BYM000700', 'Biti\'s', 475000, 'Quai dán tiện lợi, đế nhẹ thoáng mát cho nam giới (đã gồm VAT)', 'Đang bán'),
('SP009', 'DM02', 'Sandal Biti\'s Hunter Nam HEM001600', 'Biti\'s Hunter', 495000, 'Sandal phong cách Hunter, quai vải thoáng, đế bám tốt (đã gồm VAT)', 'Đang bán'),
('SP010', 'DM05', 'Dép Xốp Biti\'s Nam BXM002600', 'Biti\'s', 275000, 'Dép xốp siêu nhẹ, chống trượt, tiện lợi đi lại hằng ngày (đã gồm VAT)', 'Đang bán'),
('SP011', 'DM04', 'Sandal Bé Trai Biti\'s Iron Man BEB009598', 'Biti\'s Kids', 470000, 'Nhân vật Iron Man yêu thích, quai dán tiện lợi, đế êm cho bé (đã gồm VAT)', 'Đang bán'),
('SP012', 'DM04', 'Sandal Bé Gái Biti\'s Mickey BEG000797', 'Biti\'s Kids', 470000, 'Họa tiết Mickey đáng yêu, quai dán tiện lợi, đế êm nhẹ cho bé (đã gồm VAT)', 'Đang bán'),
('SP013', 'DM03', 'Giày Chạy Bộ Biti\'s Hunter Running Nữ HSW011000', 'Biti\'s Hunter', 1335000, 'Đế LiteFlex hỗ trợ chạy bộ, thoáng khí, phù hợp nữ giới (đã gồm VAT)', 'Đang bán'),
('SP014', 'DM01', 'Giày Thể Thao Nam Biti\'s Hunter Jogging HSM016300', 'Biti\'s Hunter', 880000, '[Hàng Mới Về] Quai dệt Jacquard phối Si thoáng khí, đế IP kết hợp cao su nhẹ bám tốt (Size 39 - 44, đã gồm VAT)', 'Đang bán'),
('SP015', 'DM01', 'Giày Thể Thao Nam Biti\'s Hunter Heritage x Minh Long HSM017702', 'Biti\'s Hunter', 1295000, '[Hàng Mới Về] Phiên bản hợp tác đặc biệt Biti\'s Hunter Heritage x Minh Long, họa tiết gốm sứ tinh xảo, đế LiteFlex êm ái (đã gồm VAT)', 'Đang bán'),
('SP016', 'DM01', 'Giày Thể Thao Nam Biti\'s Hunter EZ Lift HSM012001', 'Biti\'s Hunter', 1355000, '[Hàng Mới Về] Dòng Biti\'s Hunter EZ Lift tôn dáng, quai lưới ép No-Sew thoáng khí, đế Phylon cao su đàn hồi (đã gồm VAT)', 'Đang bán'),
('SP017', 'DM01', 'Giày Thể Thao Nam Biti\'s Hunter Litebound 2.0 HSM010702', 'Biti\'s Hunter', 1275000, '[Hàng Mới Về] Quai Knit dệt thoáng khí ôm chân, đế Phylon cao su bám tốt cho vận động cả ngày (Size 40 - 44, đã gồm VAT)', 'Đang bán'),
('SP018', 'DM02', 'Giày Búp Bê Nữ Biti\'s Embrace Mary Jane 2.0 BSW007200', 'Biti\'s', 640000, '[Hàng Mới Về] Thiết kế Mary Jane thanh lịch, quai gài tiện lợi, lót êm ái nâng đỡ bàn chân nữ giới (đã gồm VAT)', 'Đang bán'),
('SP019', 'DM02', 'Sandal Thời Trang Nữ Biti\'s Gói Ghém BFW011388', 'Biti\'s', 495000, '[Hàng Mới Về] Bộ sưu tập Gói Ghém nữ tính, quai mềm mại ôm chân, đế nhẹ chống trượt (đã gồm VAT)', 'Đang bán'),
('SP020', 'DM02', 'Sandal Thời Trang Nữ Biti\'s Quai Mảnh BPW010288', 'Biti\'s', 495000, '[Hàng Mới Về] Thiết kế quai mảnh thanh thoát tôn dáng, phù hợp đi làm và dạo phố (đã gồm VAT)', 'Đang bán'),
('SP021', 'DM04', 'Dép Evaphun Trẻ Em Biti\'s Tết Việt Nam BEB007002', 'Biti\'s Kids', 270000, '[Hàng Mới Về] Chất liệu EVA phun nguyên khối siêu nhẹ, có quai hậu xoay linh hoạt, thoáng khí cho bé (đã gồm VAT)', 'Đang bán'),
('SP022', 'DM04', 'Giày Thể Thao Bé Gái Biti\'s Soul BSG012800', 'Biti\'s Kids', 495000, '[Hàng Mới Về] Quai lưới phối Si Nubuck khoét hồng thoáng mát, đế IP siêu nhẹ giúp bé vận động cả ngày (Size 30 - 35, đã gồm VAT)', 'Đang bán'),
('SP023', 'DM04', 'Giày Thể Thao Bé Gái Biti\'s Mickey Chunky BSG012697', 'Biti\'s Kids', 645000, '[Hàng Mới Về] Bản quyền Disney Mickey, quai lưới kim tuyến Hologram phối Si Nubuck, đế IP nhẹ form Chunky (Size 28 - 35, đã gồm VAT)', 'Đang bán'),
('SP024', 'DM04', 'Giày Thể Thao Bé Trai Biti\'s Khóa Xoay BSB009400', 'Biti\'s Kids', 630000, '[Hàng Mới Về] Hệ thống khóa xoay thông minh không cần buộc dây, đế Chunky êm ái chống trượt cho bé trai (đã gồm VAT)', 'Đang bán'),
('SP025', 'DM02', 'Giày Sandal Nữ Biti\'s Hunter Shift HEW002400', 'Biti\'s Hunter', 575000, '[Hàng Mới Về] Dòng Hunter Shift năng động cho nữ, quai dù chắc chắn phối đệm êm, đế IP bám đường tốt (đã gồm VAT)', 'Đang bán'),
('SP026', 'DM01', 'Giày Thể Thao Biti\'s Hunter Litedash Nam HSM009700 (Flash Sale -50%)', 'Biti\'s Hunter', 572500, '[Flash Sale -50% | Giá gốc 1.145.000đ] Thiết kế Retro Chunky tia chớp cá tính, đế Litedash siêu nhẹ tôn dáng (đã gồm VAT)', 'Đang bán'),
('SP027', 'DM01', 'Giày Thể Thao Biti\'s Hunter Street Nam HSM013101 (Flash Sale -40%)', 'Biti\'s Hunter', 501000, '[Flash Sale -40% | Giá gốc 835.000đ] Phối màu Kem thời thượng, quai da tổng hợp phối vải bền bỉ, đế cao su đúc bám tốt (đã gồm VAT)', 'Đang bán'),
('SP028', 'DM01', 'Giày Thể Thao Biti\'s Hunter Litedash Nam Đế Gum HSM009702 (Flash Sale -40%)', 'Biti\'s Hunter', 819000, '[Flash Sale -40% | Giá gốc 1.365.000đ] Phối màu Đen đế nâu Gum cổ điển, biểu tượng tia chớp trắng nổi bật (đã gồm VAT)', 'Đang bán'),
('SP029', 'DM01', 'Giày Thể Thao Biti\'s Hunter Litedash Nam Trắng HSM009701 (Flash Sale -40%)', 'Biti\'s Hunter', 687000, '[Flash Sale -40% | Giá gốc 1.145.000đ] Phiên bản All-White tinh khôi kết hợp chi tiết tia chớp ánh bạc, đế Litedash nhẹ êm (đã gồm VAT)', 'Đang bán'),
('SP030', 'DM05', 'Dép Biti\'s Marvel Nam BEM004398 (Flash Sale -30%)', 'Biti\'s', 150500, '[Flash Sale -30% | Giá gốc 215.000đ] Bản quyền Marvel chính hãng, đúc EVA nguyên khối chống nước, đế rãnh chống trượt (đã gồm VAT)', 'Đang bán'),
('SP031', 'DM02', 'Sandal Nam Biti\'s Quai Ngang BRM001700 (Flash Sale -30%)', 'Biti\'s', 273000, '[Flash Sale -30% | Giá gốc 390.000đ] Sandal thông dụng bền bỉ, quai dán chắc chắn, đế cao su rãnh sâu chống trượt (đã gồm VAT)', 'Đang bán'),
('SP032', 'DM04', 'Sandal Eva Phun Bé Trai Biti\'s BEB001600 (Flash Sale -40%)', 'Biti\'s Kids', 192000, '[Flash Sale -40% | Giá gốc 320.000đ] Sandal Eva phun siêu nhẹ chống nước cho bé trai từ 6-15 tuổi, thoáng mát cả ngày (đã gồm VAT)', 'Đang bán'),
('SP033', 'DM05', 'Dép Nam Biti\'s BPM001200 (Flash Sale -40%)', 'Biti\'s', 216000, '[Flash Sale -40% | Giá gốc 360.000đ] Dép nam màu đen thiết kế lịch sự, quai bền bỉ, đế êm chống trượt (Size 38 - 44, đã gồm VAT)', 'Đang bán'),
('SP034', 'DM03', 'Giày Chạy Bộ Biti\'s Hunter Jogging Nam HSM007200', 'Biti\'s Hunter', 940000, 'Giày đi bộ và chạy bộ Hunter Jogging, thân lưới thoáng khí, đế giảm chấn êm ái hỗ trợ vận động đường dài (đã gồm VAT)', 'Đang bán'),
('SP035', 'DM03', 'Giày Thể Thao Chạy Bộ Biti\'s Hunter Lunar Dash Nữ HSW012900', 'Biti\'s Hunter', 1035000, 'Thiết kế Hunter Lunar Dash nữ cá tính, phối họa tiết độc đáo, đế đệm nhẹ linh hoạt cho chạy bộ và dạo phố (đã gồm VAT)', 'Đang bán'),
('SP036', 'DM03', 'Giày Thể Thao Biti\'s Hunter Litedash Nữ Trắng HSW009701', 'Biti\'s Hunter', 1145000, 'Sneaker nữ đế độ tia chớp Litedash All-White, công nghệ đế siêu nhẹ nâng đỡ bước chạy êm ái (đã gồm VAT)', 'Đang bán'),
('SP037', 'DM03', 'Giày Chạy Bộ Nam Biti\'s Hunter Running HSM014900', 'Biti\'s Hunter', 1365000, 'Dòng giày chạy bộ chuyên dụng Biti\'s Hunter Running, đế hoàn trả năng lượng cao, độ bám sân vượt trội (đã gồm VAT)', 'Đang bán'),
('SP038', 'DM02', 'Giày Sandal Nữ Biti\'s Hunter 4All HEW002700', 'Biti\'s Hunter', 515000, 'Dòng Hunter 4All đa dụng đi học, đi làm, đi mưa lội nước, đế IP đúc siêu nhẹ cao 3cm tôn dáng tự nhiên (đã gồm VAT)', 'Đang bán'),
('SP039', 'DM05', 'Dép Kẹp Nam Biti\'s URBAN Collection BRM002900', 'Biti\'s', 350000, 'Dép xỏ ngón URBAN Collection lịch lãm, quai Si PVC mềm mại không đau kẽ ngón, đế cao su nguyên khối chống trượt (đã gồm VAT)', 'Đang bán'),
('SP040', 'DM05', 'Dép Eva Biti\'s Esoft Nữ BEW001104', 'Biti\'s', 315000, 'Dép Eva Esoft siêu êm nhẹ, chống thấm nước, kiểu dáng tối giản thanh lịch phù hợp đi trong nhà và dạo phố (đã gồm VAT)', 'Đang bán'),
('SP041', 'DM04', 'Sandal Bé Gái Biti\'s Thỏ 3D BEG004000', 'Biti\'s Kids', 335000, 'Sandal bé gái trang trí hình thỏ 3D và chuông dễ thương, quai dán Velcro tiện lợi, đế EVA siêu nhẹ chống trượt (đã gồm VAT)', 'Đang bán'),
('SP042', 'DM05', 'Dép Quai Ngang Nam Biti\'s BEM002600', 'Biti\'s', 192000, 'Dép quai ngang bản lớn phối sọc trắng trên nền đen, chất liệu chống nước, đế PVC nguyên sinh nhiều rãnh chống trượt (Size 39 - 43, đã gồm VAT)', 'Đang bán');

-- --------------------------------------------------------

--
-- Table structure for table `taikhoan`
--

DROP TABLE IF EXISTS `taikhoan`;
CREATE TABLE `taikhoan` (
  `MaTK` varchar(20) NOT NULL,
  `MaKH` varchar(20) DEFAULT NULL,
  `MaNV` varchar(20) DEFAULT NULL,
  `TenDangNhap` varchar(50) NOT NULL,
  `MatKhauHash` varchar(255) NOT NULL,
  `TrangThai` varchar(50) NOT NULL DEFAULT 'Hoạt động'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `taikhoan`
--

INSERT INTO `taikhoan` (`MaTK`, `MaKH`, `MaNV`, `TenDangNhap`, `MatKhauHash`, `TrangThai`) VALUES
('TK001', 'KH001', NULL, 'duonganh', '$2b$12$l7cnPd2/bJ8pYAUtIkydyu0o8DYl1zcenLfdcHUMeKWGdQPCMScTG', 'Hoạt động'),
('TK002', 'KH002', NULL, 'an.nguyen', '$2b$12$l7cnPd2/bJ8pYAUtIkydyu0o8DYl1zcenLfdcHUMeKWGdQPCMScTG', 'Hoạt động'),
('TK003', 'KH003', NULL, 'cuong.le', '$2b$12$l7cnPd2/bJ8pYAUtIkydyu0o8DYl1zcenLfdcHUMeKWGdQPCMScTG', 'Hoạt động'),
('TK004', NULL, 'NV001', 'admin_quan', '$2b$12$l7cnPd2/bJ8pYAUtIkydyu0o8DYl1zcenLfdcHUMeKWGdQPCMScTG', 'Hoạt động'),
('TK005', NULL, 'NV002', 'thungan_thu', '$2b$12$l7cnPd2/bJ8pYAUtIkydyu0o8DYl1zcenLfdcHUMeKWGdQPCMScTG', 'Hoạt động'),
('TK006', NULL, 'NV003', 'kho_le', '$2b$12$l7cnPd2/bJ8pYAUtIkydyu0o8DYl1zcenLfdcHUMeKWGdQPCMScTG', 'Hoạt động'),
('TK007', NULL, 'NV004', 'banhang_anh', '$2b$12$l7cnPd2/bJ8pYAUtIkydyu0o8DYl1zcenLfdcHUMeKWGdQPCMScTG', 'Hoạt động');

-- --------------------------------------------------------

--
-- Table structure for table `thanhtoan`
--

DROP TABLE IF EXISTS `thanhtoan`;
CREATE TABLE `thanhtoan` (
  `MaTT` varchar(20) NOT NULL,
  `MaHD` varchar(20) NOT NULL,
  `PhuongThucTT` varchar(50) NOT NULL,
  `SoTien` decimal(18,0) NOT NULL,
  `NgayThanhToan` datetime DEFAULT NULL,
  `TrangThai` varchar(50) NOT NULL DEFAULT 'Đã thanh toán'
) ;

--
-- Dumping data for table `thanhtoan`
--

INSERT INTO `thanhtoan` (`MaTT`, `MaHD`, `PhuongThucTT`, `SoTien`, `NgayThanhToan`, `TrangThai`) VALUES
('TT001', 'HD001', 'Tiền mặt', 650000, '2026-10-29 20:30:00', 'Đã thanh toán'),
('TT002', 'HD002', 'Chuyển khoản', 640000, '2026-11-10 14:23:00', 'Đã thanh toán'),
('TT003', 'HD003', 'Tiền mặt', 360000, '2026-11-17 12:45:00', 'Đã thanh toán'),
('TT004', 'DH001', 'COD', 688500, '2026-11-22 14:30:00', 'Đã thanh toán'),
('TT005', 'DH002', 'Chuyển khoản', 1530000, NULL, 'Chưa thanh toán'),
('TT006', 'HD004', 'Chuyển khoản', 360000, '2026-12-13 06:26:20', 'Đã thanh toán'),
('TT007', 'HD005', 'Tiền mặt', 475000, '2026-12-14 08:51:29', 'Đã thanh toán'),
('TT008', 'DH003', 'Chuyển khoản', 640000, NULL, 'Chưa thanh toán'),
('TT009', 'DH004', 'COD', 360000, NULL, 'Chưa thanh toán'),
('TT010', 'DH005', 'COD', 360000, NULL, 'Chưa thanh toán'),
('TT011', 'DH006', 'Chuyển khoản', 225000, '2026-12-14 20:53:25', 'Đã thanh toán'),
('TT012', 'DH007', 'Chuyển khoản', 360000, '2026-12-14 15:33:19', 'Đã thanh toán'),
('TT013', 'DH008', 'COD', 225000, '2026-12-14 15:32:20', 'Đã thanh toán'),
('TT014', 'HD006', 'Chuyển khoản', 640000, '2026-12-14 11:02:43', 'Đã thanh toán'),
('TT015', 'DH009', 'Chuyển khoản', 360000, '2026-12-14 23:19:33', 'Đã thanh toán'),
('TT016', 'HD007', 'Chuyển khoản', 310000, '2026-12-14 17:21:35', 'Đã thanh toán'),
('TT017', 'HD008', 'Tiền mặt', 175000, '2026-12-20 10:28:49', 'Đã thanh toán'),
('TT018', 'DH010', 'Chuyển khoản', 225000, '2026-12-20 16:47:34', 'Đã thanh toán'),
('TT019', 'HD009', 'Tiền mặt', 425000, '2026-12-21 16:09:25', 'Đã thanh toán'),
('TT020', 'DH011', 'COD', 225000, '2026-12-21 22:15:22', 'Đã thanh toán'),
('TT021', 'DH012', 'Chuyển khoản', 765000, '2026-12-21 22:16:56', 'Đã thanh toán'),
('TT022', 'HD010', 'Tiền mặt', 475000, '2026-12-22 10:58:37', 'Đã thanh toán'),
('TT023', 'DH013', 'Chuyển khoản', 765000, NULL, 'Chưa thanh toán');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `bienthe_sanpham`
--
ALTER TABLE `bienthe_sanpham`
  ADD PRIMARY KEY (`MaBienThe`),
  ADD UNIQUE KEY `UQ_BIENTHE_MaSKU` (`MaSKU`),
  ADD UNIQUE KEY `UQ_BIENTHE_SP_Mau_KT` (`MaSP`,`MaMau`,`MaKT`),
  ADD KEY `FK_BIENTHE_MAUSAC` (`MaMau`),
  ADD KEY `FK_BIENTHE_KICHTHUOC` (`MaKT`);

--
-- Indexes for table `chitietdoitra`
--
ALTER TABLE `chitietdoitra`
  ADD PRIMARY KEY (`MaCTDT`),
  ADD KEY `FK_CTDT_PHIEUDOITRA` (`MaPDT`),
  ADD KEY `FK_CTDT_CTHD` (`MaCTHD`);

--
-- Indexes for table `chitiethoadon`
--
ALTER TABLE `chitiethoadon`
  ADD PRIMARY KEY (`MaCTHD`),
  ADD KEY `FK_CTHD_HOADON` (`MaHD`),
  ADD KEY `FK_CTHD_BIENTHE` (`MaBienThe`);

--
-- Indexes for table `chitietphieukiemke`
--
ALTER TABLE `chitietphieukiemke`
  ADD PRIMARY KEY (`MaCTKK`),
  ADD KEY `FK_CTKK_PHIEUKIEMKE` (`MaPKK`),
  ADD KEY `FK_CTKK_BIENTHE` (`MaBienThe`);

--
-- Indexes for table `chitietphieunhap`
--
ALTER TABLE `chitietphieunhap`
  ADD PRIMARY KEY (`MaCTPN`),
  ADD KEY `FK_CTPN_PHIEUNHAP` (`MaPN`),
  ADD KEY `FK_CTPN_BIENTHE` (`MaBienThe`);

--
-- Indexes for table `chucvu`
--
ALTER TABLE `chucvu`
  ADD PRIMARY KEY (`MaCV`);

--
-- Indexes for table `danhmuc`
--
ALTER TABLE `danhmuc`
  ADD PRIMARY KEY (`MaDM`);

--
-- Indexes for table `giohang`
--
ALTER TABLE `giohang`
  ADD PRIMARY KEY (`MaKH`,`MaBienThe`),
  ADD KEY `FK_GIOHANG_BIENTHE` (`MaBienThe`);

--
-- Indexes for table `hinhanh_sanpham`
--
ALTER TABLE `hinhanh_sanpham`
  ADD PRIMARY KEY (`MaHinhAnh`),
  ADD KEY `FK_HINHANH_SANPHAM` (`MaSP`),
  ADD KEY `FK_HINHANH_MAUSAC` (`MaMau`);

--
-- Indexes for table `hoadon`
--
ALTER TABLE `hoadon`
  ADD PRIMARY KEY (`MaHD`),
  ADD KEY `FK_HOADON_KHACHHANG` (`MaKH`),
  ADD KEY `FK_HOADON_NHANVIEN` (`MaNV`),
  ADD KEY `FK_HOADON_KHUYENMAI` (`MaKM`);

--
-- Indexes for table `khachhang`
--
ALTER TABLE `khachhang`
  ADD PRIMARY KEY (`MaKH`),
  ADD UNIQUE KEY `UQ_KHACHHANG_SoDienThoai` (`SoDienThoai`);

--
-- Indexes for table `khuyenmai`
--
ALTER TABLE `khuyenmai`
  ADD PRIMARY KEY (`MaKM`),
  ADD UNIQUE KEY `UQ_KHUYENMAI_MaCode` (`MaCode`);

--
-- Indexes for table `kichthuoc`
--
ALTER TABLE `kichthuoc`
  ADD PRIMARY KEY (`MaKT`);

--
-- Indexes for table `mausac`
--
ALTER TABLE `mausac`
  ADD PRIMARY KEY (`MaMau`);

--
-- Indexes for table `nhacungcap`
--
ALTER TABLE `nhacungcap`
  ADD PRIMARY KEY (`MaNCC`);

--
-- Indexes for table `nhanvien`
--
ALTER TABLE `nhanvien`
  ADD PRIMARY KEY (`MaNV`),
  ADD KEY `FK_NHANVIEN_CHUCVU` (`MaCV`);

--
-- Indexes for table `phieudoitra`
--
ALTER TABLE `phieudoitra`
  ADD PRIMARY KEY (`MaPDT`),
  ADD KEY `FK_PHIEUDOITRA_HOADON` (`MaHD`),
  ADD KEY `FK_PHIEUDOITRA_NHANVIEN` (`MaNV`);

--
-- Indexes for table `phieukiemke`
--
ALTER TABLE `phieukiemke`
  ADD PRIMARY KEY (`MaPKK`),
  ADD KEY `FK_PHIEUKIEMKE_NV` (`MaNV`);

--
-- Indexes for table `phieunhap`
--
ALTER TABLE `phieunhap`
  ADD PRIMARY KEY (`MaPN`),
  ADD KEY `FK_PHIEUNHAP_NCC` (`MaNCC`),
  ADD KEY `FK_PHIEUNHAP_NV` (`MaNV`);

--
-- Indexes for table `sanpham`
--
ALTER TABLE `sanpham`
  ADD PRIMARY KEY (`MaSP`),
  ADD KEY `FK_SANPHAM_DANHMUC` (`MaDM`);

--
-- Indexes for table `taikhoan`
--
ALTER TABLE `taikhoan`
  ADD PRIMARY KEY (`MaTK`),
  ADD UNIQUE KEY `UQ_TAIKHOAN_TenDangNhap` (`TenDangNhap`),
  ADD UNIQUE KEY `UQ_TAIKHOAN_MaKH` (`MaKH`),
  ADD UNIQUE KEY `UQ_TAIKHOAN_MaNV` (`MaNV`);

--
-- Indexes for table `thanhtoan`
--
ALTER TABLE `thanhtoan`
  ADD PRIMARY KEY (`MaTT`),
  ADD KEY `FK_THANHTOAN_HOADON` (`MaHD`);

--
-- Constraints for dumped tables
--

--
-- Constraints for table `bienthe_sanpham`
--
ALTER TABLE `bienthe_sanpham`
  ADD CONSTRAINT `FK_BIENTHE_KICHTHUOC` FOREIGN KEY (`MaKT`) REFERENCES `kichthuoc` (`MaKT`) ON UPDATE CASCADE,
  ADD CONSTRAINT `FK_BIENTHE_MAUSAC` FOREIGN KEY (`MaMau`) REFERENCES `mausac` (`MaMau`) ON UPDATE CASCADE,
  ADD CONSTRAINT `FK_BIENTHE_SANPHAM` FOREIGN KEY (`MaSP`) REFERENCES `sanpham` (`MaSP`) ON UPDATE CASCADE;

--
-- Constraints for table `chitietdoitra`
--
ALTER TABLE `chitietdoitra`
  ADD CONSTRAINT `FK_CTDT_CTHD` FOREIGN KEY (`MaCTHD`) REFERENCES `chitiethoadon` (`MaCTHD`) ON UPDATE CASCADE,
  ADD CONSTRAINT `FK_CTDT_PHIEUDOITRA` FOREIGN KEY (`MaPDT`) REFERENCES `phieudoitra` (`MaPDT`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `chitiethoadon`
--
ALTER TABLE `chitiethoadon`
  ADD CONSTRAINT `FK_CTHD_BIENTHE` FOREIGN KEY (`MaBienThe`) REFERENCES `bienthe_sanpham` (`MaBienThe`) ON UPDATE CASCADE,
  ADD CONSTRAINT `FK_CTHD_HOADON` FOREIGN KEY (`MaHD`) REFERENCES `hoadon` (`MaHD`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `chitietphieukiemke`
--
ALTER TABLE `chitietphieukiemke`
  ADD CONSTRAINT `FK_CTKK_BIENTHE` FOREIGN KEY (`MaBienThe`) REFERENCES `bienthe_sanpham` (`MaBienThe`) ON UPDATE CASCADE,
  ADD CONSTRAINT `FK_CTKK_PHIEUKIEMKE` FOREIGN KEY (`MaPKK`) REFERENCES `phieukiemke` (`MaPKK`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `chitietphieunhap`
--
ALTER TABLE `chitietphieunhap`
  ADD CONSTRAINT `FK_CTPN_BIENTHE` FOREIGN KEY (`MaBienThe`) REFERENCES `bienthe_sanpham` (`MaBienThe`) ON UPDATE CASCADE,
  ADD CONSTRAINT `FK_CTPN_PHIEUNHAP` FOREIGN KEY (`MaPN`) REFERENCES `phieunhap` (`MaPN`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `giohang`
--
ALTER TABLE `giohang`
  ADD CONSTRAINT `FK_GIOHANG_BIENTHE` FOREIGN KEY (`MaBienThe`) REFERENCES `bienthe_sanpham` (`MaBienThe`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `FK_GIOHANG_KHACHHANG` FOREIGN KEY (`MaKH`) REFERENCES `khachhang` (`MaKH`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `hinhanh_sanpham`
--
ALTER TABLE `hinhanh_sanpham`
  ADD CONSTRAINT `FK_HINHANH_MAUSAC` FOREIGN KEY (`MaMau`) REFERENCES `mausac` (`MaMau`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `FK_HINHANH_SANPHAM` FOREIGN KEY (`MaSP`) REFERENCES `sanpham` (`MaSP`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `hoadon`
--
ALTER TABLE `hoadon`
  ADD CONSTRAINT `FK_HOADON_KHACHHANG` FOREIGN KEY (`MaKH`) REFERENCES `khachhang` (`MaKH`) ON UPDATE CASCADE,
  ADD CONSTRAINT `FK_HOADON_KHUYENMAI` FOREIGN KEY (`MaKM`) REFERENCES `khuyenmai` (`MaKM`) ON UPDATE CASCADE,
  ADD CONSTRAINT `FK_HOADON_NHANVIEN` FOREIGN KEY (`MaNV`) REFERENCES `nhanvien` (`MaNV`) ON UPDATE CASCADE;

--
-- Constraints for table `nhanvien`
--
ALTER TABLE `nhanvien`
  ADD CONSTRAINT `FK_NHANVIEN_CHUCVU` FOREIGN KEY (`MaCV`) REFERENCES `chucvu` (`MaCV`) ON UPDATE CASCADE;

--
-- Constraints for table `phieudoitra`
--
ALTER TABLE `phieudoitra`
  ADD CONSTRAINT `FK_PHIEUDOITRA_HOADON` FOREIGN KEY (`MaHD`) REFERENCES `hoadon` (`MaHD`) ON UPDATE CASCADE,
  ADD CONSTRAINT `FK_PHIEUDOITRA_NHANVIEN` FOREIGN KEY (`MaNV`) REFERENCES `nhanvien` (`MaNV`) ON UPDATE CASCADE;

--
-- Constraints for table `phieukiemke`
--
ALTER TABLE `phieukiemke`
  ADD CONSTRAINT `FK_PHIEUKIEMKE_NV` FOREIGN KEY (`MaNV`) REFERENCES `nhanvien` (`MaNV`) ON UPDATE CASCADE;

--
-- Constraints for table `phieunhap`
--
ALTER TABLE `phieunhap`
  ADD CONSTRAINT `FK_PHIEUNHAP_NCC` FOREIGN KEY (`MaNCC`) REFERENCES `nhacungcap` (`MaNCC`) ON UPDATE CASCADE,
  ADD CONSTRAINT `FK_PHIEUNHAP_NV` FOREIGN KEY (`MaNV`) REFERENCES `nhanvien` (`MaNV`) ON UPDATE CASCADE;

--
-- Constraints for table `sanpham`
--
ALTER TABLE `sanpham`
  ADD CONSTRAINT `FK_SANPHAM_DANHMUC` FOREIGN KEY (`MaDM`) REFERENCES `danhmuc` (`MaDM`) ON UPDATE CASCADE;

--
-- Constraints for table `taikhoan`
--
ALTER TABLE `taikhoan`
  ADD CONSTRAINT `FK_TAIKHOAN_KHACHHANG` FOREIGN KEY (`MaKH`) REFERENCES `khachhang` (`MaKH`) ON UPDATE CASCADE,
  ADD CONSTRAINT `FK_TAIKHOAN_NHANVIEN` FOREIGN KEY (`MaNV`) REFERENCES `nhanvien` (`MaNV`) ON UPDATE CASCADE;

--
-- Constraints for table `thanhtoan`
--
ALTER TABLE `thanhtoan`
  ADD CONSTRAINT `FK_THANHTOAN_HOADON` FOREIGN KEY (`MaHD`) REFERENCES `hoadon` (`MaHD`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

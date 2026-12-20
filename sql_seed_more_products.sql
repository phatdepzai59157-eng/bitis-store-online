-- ============================================================
-- sql_seed_more_products.sql – DỮ LIỆU BỔ SUNG CHO BỘ LỌC (Chặng 8)
-- Chạy thẳng trong phpMyAdmin trên database `bitis_store_online`.
-- Toàn bộ dùng INSERT IGNORE: mã đã có sẽ bị bỏ qua – KHÔNG đụng
-- SP001–SP005, hóa đơn, nhập kho, đổi trả hay giỏ hàng đang có.
-- Không thêm bảng / không thêm cột / không đổi cấu trúc 22 bảng.
-- ============================================================

-- 1. MAUSAC – 4 màu mới (giữ nguyên M01–M04)
INSERT IGNORE INTO `MAUSAC` (`MaMau`, `TenMau`) VALUES
('M05', 'Xanh Dương'),
('M06', 'Cam'),
('M07', 'Xanh Nhớt'),
('M08', 'Hồng');

-- 2. KICHTHUOC – 8 size mới (giữ nguyên S34, S37–S40)
INSERT IGNORE INTO `KICHTHUOC` (`MaKT`, `TenKT`) VALUES
('S30', '30'),
('S31', '31'),
('S32', '32'),
('S35', '35'),
('S36', '36'),
('S41', '41'),
('S42', '42'),
('S43', '43');

-- 3. SANPHAM – 8 mẫu mới SP006–SP013 (trạng thái 'Đang bán')
INSERT IGNORE INTO `SANPHAM` (`MaSP`, `MaDM`, `TenSP`, `ThuongHieu`, `GiaBan`, `MoTa`, `TrangThai`) VALUES
('SP006', 'DM01', 'Giày Thể Thao Nam Biti''s Hunter Baseline HSM017600', 'Biti''s Hunter', 835000, 'Đế LiteFlex nhẹ êm, phong cách tối giản phù hợp đi lại hằng ngày (đã gồm VAT)', 'Đang bán'),
('SP007', 'DM01', 'Giày Thể Thao Nam Biti''s Hunter Flash HSM016800', 'Biti''s Hunter', 1295000, 'Thiết kế bắt sáng với lớp vỏ Flash, hỗ trợ chuyển động linh hoạt (đã gồm VAT)', 'Đang bán'),
('SP008', 'DM02', 'Sandal Nam Biti''s Strip BYM000700', 'Biti''s', 475000, 'Quai dán tiện lợi, đế nhẹ thoáng mát cho nam giới (đã gồm VAT)', 'Đang bán'),
('SP009', 'DM02', 'Sandal Biti''s Hunter Nam HEM001600', 'Biti''s Hunter', 495000, 'Sandal phong cách Hunter, quai vải thoáng, đế bám tốt (đã gồm VAT)', 'Đang bán'),
('SP010', 'DM05', 'Dép Xốp Biti''s Nam BXM002600', 'Biti''s', 275000, 'Dép xốp siêu nhẹ, chống trượt, tiện lợi đi lại hằng ngày (đã gồm VAT)', 'Đang bán'),
('SP011', 'DM04', 'Sandal Bé Trai Biti''s Iron Man BEB009598', 'Biti''s Kids', 470000, 'Nhân vật Iron Man yêu thích, quai dán tiện lợi, đế êm cho bé (đã gồm VAT)', 'Đang bán'),
('SP012', 'DM04', 'Sandal Bé Gái Biti''s Mickey BEG000797', 'Biti''s Kids', 470000, 'Họa tiết Mickey đáng yêu, quai dán tiện lợi, đế êm nhẹ cho bé (đã gồm VAT)', 'Đang bán'),
('SP013', 'DM03', 'Giày Chạy Bộ Biti''s Hunter Running Nữ HSW011000', 'Biti''s Hunter', 1335000, 'Đế LiteFlex hỗ trợ chạy bộ, thoáng khí, phù hợp nữ giới (đã gồm VAT)', 'Đang bán');

-- 4. BIENTHE_SANPHAM – 23 biến thể mới (BT008–BT030)
--    Dải size thực tế: Nam 39–43, Nữ 35–38, Trẻ em 30–34.
--    Tồn kho 8 biến thể ở mức 3–6 đôi (< ngưỡng 10) để Dashboard
--    hiển thị thực tế mục "Cảnh báo tồn kho thấp".
INSERT IGNORE INTO `BIENTHE_SANPHAM` (`MaBienThe`, `MaSP`, `MaMau`, `MaKT`, `MaSKU`, `SoLuongTon`) VALUES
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

-- 5. HINHANH_SANPHAM – ảnh theo tên file chuẩn gợi ý
--    (6 file thật hiện có: hsm008602_*, bpw008988_den, bxw030300_den,
--     bdm002777_naudam, beg007700_xanhlacay – đã trỏ cho SP001–SP005;
--     các mẫu mới chưa có file thật → đặt đường dẫn chuẩn theo tên gợi ý,
--     trang sẽ tự hiển thị placeholder khi file chưa tồn tại).
INSERT IGNORE INTO `HINHANH_SANPHAM` (`MaHinhAnh`, `MaSP`, `MaMau`, `DuongDanAnh`, `LaAnhDaiDien`) VALUES
('HA007', 'SP006', 'M01', 'assets/images/products/hsm017600_xanhduong.webp', 1),
('HA008', 'SP007', 'M06', 'assets/images/products/hsm016800_den.webp', 1),
('HA009', 'SP008', 'M01', 'assets/images/products/bym000700_cam.webp', 1),
('HA010', 'SP009', 'M01', 'assets/images/products/hem001600_xanhduong.webp', 1),
('HA011', 'SP010', 'M02', 'assets/images/products/bxm002600_xanhduong.webp', 1),
('HA012', 'SP011', 'M06', 'assets/images/products/beb009598_xanhnhot.webp', 1),
('HA013', 'SP012', 'M08', 'assets/images/products/beg000797_hong.webp', 1),
('HA014', 'SP013', 'M05', 'assets/images/products/hsw011000_xanhduong.webp', 1),
('HA015', 'SP013', 'M02', 'assets/images/products/hsw011000_trang.webp', 0);

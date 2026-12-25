<?php
/**
 * admin/product_form.php (US12 – Lượt B)
 * Thêm / sửa thông tin sản phẩm gốc (SANPHAM).
 * Khi đang sửa sản phẩm đã có MaSP → mở thêm 2 khối:
 *   + Quản lý Biến thể SKU (thêm cặp Màu + Size + Mã SKU + Tồn kho ban đầu).
 *   + Hình ảnh sản phẩm (upload vào assets/images/products/).
 * Chỉ CV01 (Quản lý cửa hàng) truy cập.
 *
 * Áp dụng Post/Redirect/Get: thành công → flash + redirect, thất bại → render
 * lại kèm lỗi tiếng Việt và giữ giá trị đã nhập.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../models/product_model.php';

// US12: chỉ Quản lý cửa hàng (CV01) thêm/sửa sản phẩm và SKU.
requireRole([ROLE_ADMIN]);

$maSP = trim((string)($_GET['ma_sp'] ?? ''));

$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

// Nhãn hiển thị Storefront (Chặng A 2B) – chỉ gắn tiền tố chuẩn vào MoTa,
// KHÔNG thêm cột CSDL mới.
$badgeOptions = [
    'regular'    => 'Thường',
    'new_arrival' => 'Hàng Mới Về',
    'flash_sale' => 'Flash Sale',
    'clearance'  => 'Thanh Lý',
];

$error      = '';
$success    = '';
$old        = [];   // dữ liệu form sản phẩm khi lỗi (giữ form không bị trắng)
$oldVariant = [];   // dữ liệu form biến thể khi lỗi

/* ------------------------------------------------------------
 * Xử lý POST – 3 thao tác: save_product | add_variant | upload_image
 * ------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    // post_max_size bị vượt → $_POST và $_FILES đều rỗng.
    if ($_POST === [] && $_FILES === []) {
        $error = 'Dữ liệu gửi lên vượt quá giới hạn của server. Vui lòng thử lại với file nhỏ hơn.';
    } else {
        try {
            switch ($action) {
                /* ---------- 1. Thêm / sửa sản phẩm gốc ---------- */
                case 'save_product':
                    $maSPPost  = trim((string)($_POST['ma_sp'] ?? ''));
                    $moTaRaw   = trim((string)($_POST['mo_ta'] ?? ''));
                    $nhanNhap  = trim((string)($_POST['nhan_sp'] ?? 'regular'));
                    $giamNhap  = trim((string)($_POST['giam_gia_pt'] ?? ''));
                    $giaGocNhap = trim((string)($_POST['gia_goc'] ?? ''));

                    $data = [
                        'ma_sp'        => $maSPPost,
                        'ma_dm'        => trim((string)($_POST['ma_dm'] ?? '')),
                        'ten_sp'       => trim((string)($_POST['ten_sp'] ?? '')),
                        'thuong_hieu'  => trim((string)($_POST['thuong_hieu'] ?? '')),
                        'gia_ban'      => trim((string)($_POST['gia_ban'] ?? '')),
                        'mo_ta'        => $moTaRaw,
                        'trang_thai'   => trim((string)($_POST['trang_thai'] ?? '')),
                    ];
                    $old = $data + [
                        'nhan_sp'     => $nhanNhap,
                        'giam_gia_pt' => $giamNhap,
                        'gia_goc'     => $giaGocNhap,
                    ];

                    if (!array_key_exists($nhanNhap, $badgeOptions)) {
                        $error = 'Nhãn hiển thị sản phẩm không hợp lệ.';
                        break;
                    }

                    // Tách mô tả sạch khỏi mọi tiền tố [...] cũ để tránh nhân đôi nhãn.
                    $metaNhap  = parseProductBadgeMeta($moTaRaw);
                    $cleanDesc = trim((string)$metaNhap['clean_description']);
                    $moTaMoi   = $cleanDesc;

                    if ($nhanNhap === 'flash_sale' || $nhanNhap === 'clearance') {
                        // Nếu để trống, dùng lại % / giá gốc đã có trong MoTa cũ.
                        if ($giamNhap === '' && (int)$metaNhap['discount_pct'] > 0) {
                            $giamNhap = (string)(int)$metaNhap['discount_pct'];
                        }
                        $pct = filter_var(
                            $giamNhap,
                            FILTER_VALIDATE_INT,
                            ['options' => ['min_range' => 1, 'max_range' => 99]]
                        );
                        if ($pct === false) {
                            $error = 'Vui lòng nhập % giảm giá từ 1 đến 99 cho nhãn Flash Sale / Thanh Lý.';
                            break;
                        }

                        $digits = preg_replace('/[^0-9]/', '', $giaGocNhap);
                        if (($digits === null || $digits === '')
                            && $metaNhap['original_price'] !== null) {
                            $digits = (string)(int)$metaNhap['original_price'];
                        }
                        $giaGoc = (int)$digits;
                        if ($giaGoc <= 0) {
                            $error = 'Vui lòng nhập Giá gốc (VNĐ) lớn hơn 0 cho nhãn Flash Sale / Thanh Lý.';
                            break;
                        }

                        $nhanPrefix = $nhanNhap === 'flash_sale' ? 'Flash Sale' : 'Thanh Lý';
                        $prefix     = '[' . $nhanPrefix . ' -' . $pct . '% | Giá gốc '
                            . number_format($giaGoc, 0, ',', '.') . 'đ]';
                        $moTaMoi    = $prefix . ($cleanDesc !== '' ? ' ' . $cleanDesc : '');
                        $old['giam_gia_pt'] = (string)$pct;
                        $old['gia_goc']     = (string)$giaGoc;
                    } elseif ($nhanNhap === 'new_arrival') {
                        $moTaMoi = '[Hàng Mới Về]' . ($cleanDesc !== '' ? ' ' . $cleanDesc : '');
                    }

                    $data['mo_ta'] = $moTaMoi;

                    $result = saveProduct($pdo, $data);
                    $error  = $result['error'];
                    if ($error === '') {
                        $maSP = (string)$result['ma_sp'];
                        $success = $maSPPost === ''
                            ? 'Thêm sản phẩm thành công (mã ' . $maSP . '). Mời bạn thêm biến thể sản phẩm và ảnh.'
                            : 'Cập nhật thông tin sản phẩm thành công.';
                    }
                    break;

                /* ---------- 2. Thêm biến thể SKU ---------- */
                case 'add_variant':
                    $maSPPost   = trim((string)($_POST['ma_sp'] ?? ''));
                    $maMau      = trim((string)($_POST['ma_mau'] ?? ''));
                    $maKT       = trim((string)($_POST['ma_kt'] ?? ''));
                    $maSKU      = trim((string)($_POST['ma_sku'] ?? ''));
                    $soLuongTon = trim((string)($_POST['so_luong_ton'] ?? ''));
                    $oldVariant = [
                        'ma_mau'       => $maMau,
                        'ma_kt'        => $maKT,
                        'ma_sku'       => $maSKU,
                        'so_luong_ton' => $soLuongTon,
                    ];

                    $result = addVariant($pdo, $maSPPost, $maMau, $maKT, $maSKU, $soLuongTon);
                    $error  = $result['error'];
                    if ($error === '') {
                        $maSP    = $maSPPost;
                        $success = 'Thêm biến thể sản phẩm thành công (mã ' . $result['ma_bien_the'] . ').';
                    }
                    break;

                /* ---------- 3. Tải ảnh sản phẩm lên ---------- */
                case 'upload_image':
                    $maSPPost = trim((string)($_POST['ma_sp'] ?? ''));
                    $maMau    = trim((string)($_POST['ma_mau'] ?? ''));
                    $isCover  = isset($_POST['la_anh_dai_dien']) ? 1 : 0;

                    // Xác minh sản phẩm qua CSDL trước khi dùng MaSP đặt tên file.
                    $prodPost = getProductById($pdo, $maSPPost);
                    if ($prodPost === null) {
                        $error = 'Sản phẩm không tồn tại.';
                        break;
                    }
                    $maSPVer = (string)$prodPost['MaSP'];

                    // --- Kiểm tra file tải lên ---
                    $file = $_FILES['anh_moi'] ?? null;
                    if ($file === null || (int)$file['error'] === UPLOAD_ERR_NO_FILE) {
                        $error = 'Vui lòng chọn ảnh cần tải lên.';
                        break;
                    }
                    if ((int)$file['error'] === UPLOAD_ERR_INI_SIZE || (int)$file['error'] === UPLOAD_ERR_FORM_SIZE) {
                        $error = 'Dung lượng ảnh vượt quá giới hạn cho phép (tối đa 2 MB).';
                        break;
                    }
                    if ((int)$file['error'] !== UPLOAD_ERR_OK) {
                        $error = 'Tải ảnh lên thất bại (mã lỗi ' . (int)$file['error'] . '). Vui lòng thử lại.';
                        break;
                    }
                    if ((int)$file['size'] > 2 * 1024 * 1024) {
                        $error = 'Dung lượng ảnh tối đa 2 MB.';
                        break;
                    }

                    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
                    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                        $error = 'Chỉ chấp nhận file ảnh định dạng JPG, PNG hoặc WebP.';
                        break;
                    }

                    // Chặn file "giả" – tên .png nhưng không phải ảnh thật.
                    $imgInfo = @getimagesize($file['tmp_name']);
                    if ($imgInfo === false) {
                        $error = 'File bạn chọn không phải là ảnh hợp lệ.';
                        break;
                    }
                    if (!in_array($imgInfo['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
                        $error = 'Định dạng ảnh không được hỗ trợ. Vui lòng dùng JPG, PNG hoặc WebP.';
                        break;
                    }

                    // --- Lưu file vào assets/images/products/ ---
                    $safeMaSP = preg_replace('/[^A-Za-z0-9_-]/', '', $maSPVer);
                    $tenFile  = $safeMaSP . '_' . bin2hex(random_bytes(6))
                        . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
                    $duongDanAnh = 'assets/images/products/' . $tenFile;
                    $fullPath    = dirname(__DIR__) . '/' . $duongDanAnh;

                    if (!is_dir(dirname($fullPath))
                        && !mkdir(dirname($fullPath), 0755, true)
                        && !is_dir(dirname($fullPath))) {
                        $error = 'Không thể tạo thư mục lưu ảnh. Vui lòng kiểm tra quyền ghi.';
                        break;
                    }
                    if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
                        $error = 'Không thể lưu file ảnh. Vui lòng kiểm tra quyền ghi của thư mục '
                            . 'assets/images/products/.';
                        break;
                    }

                    $result = addProductImage($pdo, $maSPVer, $maMau, $duongDanAnh, $isCover);
                    if ($result['error'] !== '') {
                        @unlink($fullPath);   // CSDL từ chối → xóa file vừa tải lên.
                        $error = $result['error'];
                        break;
                    }

                    $maSP    = $maSPVer;
                    $success = $isCover
                        ? 'Tải ảnh lên thành công và đặt làm ảnh đại diện.'
                        : 'Tải ảnh lên thành công.';
                    break;

                default:
                    $error = 'Thao tác không hợp lệ.';
            }
        } catch (PDOException $ex) {
            error_log('US12 admin/product_form.php: ' . $ex->getMessage());
            $error = 'Thao tác thất bại do lỗi dữ liệu. Vui lòng thử lại.';
        } catch (Throwable $ex) {
            error_log('US12 admin/product_form.php: ' . $ex->getMessage());
            $error = 'Thao tác thất bại. Vui lòng thử lại.';
        }
    }

    // Thành công → Post/Redirect/Get.
    if ($error === '') {
        $_SESSION['flash_success'] = $success !== '' ? $success : 'Thao tác thành công.';
        header('Location: ' . BASE_URL . '/admin/product_form.php?ma_sp=' . rawurlencode($maSP));
        exit;
    }
}

/* ------------------------------------------------------------
 * Nạp dữ liệu cho giao diện
 * ------------------------------------------------------------ */
$prod = null;
if ($maSP !== '') {
    $prod = getProductById($pdo, $maSP);
    if ($prod === null) {
        $_SESSION['flash_error'] = $error !== ''
            ? $error
            : 'Không tìm thấy sản phẩm (mã ' . $maSP . ').';
        header('Location: ' . BASE_URL . '/admin/products.php');
        exit;
    }
}
$isEdit = ($prod !== null);

$categories = getCategories($pdo);
$colors     = getColors($pdo);
$sizes      = getSizes($pdo);
$variants   = $isEdit ? getVariantsByProduct($pdo, $maSP) : [];
$images     = $isEdit ? getImagesByProduct($pdo, $maSP) : [];

// Giá trị hiển thị trong form: giá trị đã nhập (khi lỗi) > dữ liệu trong CSDL.
$valMaDM        = $old['ma_dm']        ?? ($prod['MaDM']        ?? '');
$valTenSP       = $old['ten_sp']       ?? ($prod['TenSP']       ?? '');
$valThuongHieu  = $old['thuong_hieu']  ?? ($prod['ThuongHieu']  ?? '');
$valGiaBan      = $old['gia_ban']       ?? ($prod['GiaBan']       ?? '');
$valMoTa        = $old['mo_ta']        ?? ($prod['MoTa']        ?? '');
$valTrangThai   = $old['trang_thai']   ?? ($prod['TrangThai']   ?? PRODUCT_STATUS_SELLING);

// Nhãn hiển thị + thông tin giảm giá (Chặng A 2B) lấy từ MoTa hiện có.
$metaCurrent = parseProductBadgeMeta($valMoTa !== '' ? (string)$valMoTa : null);
$nhanTheoMeta = [
    'new_arrival' => 'new_arrival',
    'flash_sale'  => 'flash_sale',
    'clearance'   => 'clearance',
];
$valNhan     = $old['nhan_sp'] ?? ($nhanTheoMeta[$metaCurrent['type']] ?? 'regular');
if (!array_key_exists((string)$valNhan, $badgeOptions)) {
    $valNhan = 'regular';
}
$valGiamGia  = $old['giam_gia_pt']
    ?? ((int)$metaCurrent['discount_pct'] > 0 ? (string)(int)$metaCurrent['discount_pct'] : '');
$valGiaGoc   = $old['gia_goc']
    ?? ($metaCurrent['original_price'] !== null ? (string)(int)$metaCurrent['original_price'] : '');

$valVarMau = $oldVariant['ma_mau']       ?? '';
$valVarKT  = $oldVariant['ma_kt']        ?? '';
$valVarSKU = $oldVariant['ma_sku']       ?? '';
$valVarTon = $oldVariant['so_luong_ton'] ?? '';

$formAction = BASE_URL . '/admin/product_form.php'
    . ($maSP !== '' ? '?ma_sp=' . rawurlencode($maSP) : '');

$pageTitle = $isEdit ? 'Sửa sản phẩm ' . $maSP : 'Thêm sản phẩm mới';
require_once __DIR__ . '/../includes/header_admin.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <h1 class="admin-page-title mb-0">
        <i class="bi <?= $isEdit ? 'bi-pencil-square' : 'bi-plus-square' ?> me-2"></i>
        <?= $isEdit ? 'Sản phẩm: ' . e($prod['TenSP']) : 'Thêm sản phẩm mới' ?>
    </h1>
    <a class="btn btn-outline-secondary" href="<?= e(BASE_URL) ?>/admin/products.php">
        <i class="bi bi-arrow-left me-1"></i>Quay lại danh sách
    </a>
</div>

<?php if ($flashSuccess !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle-fill me-1"></i><?= e($flashSuccess) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
    </div>
<?php endif; ?>

<?php if ($flashError !== ''): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-1"></i><?= e($flashError) ?>
    </div>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-1"></i><?= e($error) ?>
    </div>
<?php endif; ?>

<!-- ========== KHỐI 1: THÔNG TIN SẢN PHẨM GỐC ========== -->
<div class="card border mb-4">
    <div class="card-header bg-white fw-semibold">
        <i class="bi bi-box-seam me-1"></i>
        <?= $isEdit ? 'Thông tin sản phẩm gốc (mã ' . e($maSP) . ')' : 'Thông tin sản phẩm mới' ?>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e($formAction) ?>">
            <input type="hidden" name="action" value="save_product">
            <input type="hidden" name="ma_sp" value="<?= e($maSP) ?>">

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="ten_sp">Tên sản phẩm <span class="text-danger">*</span></label>
                    <input class="form-control" type="text" id="ten_sp" name="ten_sp" maxlength="150"
                           value="<?= e($valTenSP) ?>" placeholder="VD: Giày Thể Thao Nam Biti's Hunter Street" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label" for="ma_dm">Danh mục <span class="text-danger">*</span></label>
                    <select class="form-select" id="ma_dm" name="ma_dm" required>
                        <option value="">-- Chọn danh mục --</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= e($cat['MaDM']) ?>"<?= $valMaDM === $cat['MaDM'] ? ' selected' : '' ?>>
                                <?= e($cat['TenDM']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label" for="thuong_hieu">Thương hiệu</label>
                    <input class="form-control" type="text" id="thuong_hieu" name="thuong_hieu" maxlength="100"
                           value="<?= e($valThuongHieu) ?>" placeholder="Mặc định: Biti's">
                </div>

                <div class="col-md-3">
                    <label class="form-label" for="gia_ban">Giá bán (VNĐ) <span class="text-danger">*</span></label>
                    <input class="form-control" type="number" id="gia_ban" name="gia_ban" min="0" step="1"
                           value="<?= e($valGiaBan) ?>" placeholder="VD: 899000" required>
                    <div class="form-text">Giá niêm yết đã bao gồm thuế GTGT 8%.</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label" for="trang_thai">Trạng thái</label>
                    <select class="form-select" id="trang_thai" name="trang_thai">
                        <option value="<?= e(PRODUCT_STATUS_SELLING) ?>"
                            <?= $valTrangThai === PRODUCT_STATUS_SELLING ? ' selected' : '' ?>>
                            <?= e(PRODUCT_STATUS_SELLING) ?>
                        </option>
                        <option value="<?= e(PRODUCT_STATUS_HIDDEN) ?>"
                            <?= $valTrangThai === PRODUCT_STATUS_HIDDEN ? ' selected' : '' ?>>
                            <?= e(PRODUCT_STATUS_HIDDEN) ?>
                        </option>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="mo_ta">Mô tả</label>
                    <textarea class="form-control" id="mo_ta" name="mo_ta" rows="3"
                              placeholder="Mô tả chi tiết sản phẩm (không bắt buộc)"><?= e($valMoTa) ?></textarea>
                    <div class="form-text">
                        Nhãn hiển thị được tự động gắn chuẩn vào đầu Mô tả khi lưu
                        (không tạo thêm cột CSDL).
                    </div>
                </div>

                <div class="col-md-3">
                    <label class="form-label" for="nhan_sp">Nhãn hiển thị (Storefront)</label>
                    <select class="form-select" id="nhan_sp" name="nhan_sp">
                        <?php foreach ($badgeOptions as $keyNhan => $labelNhan): ?>
                            <option value="<?= e($keyNhan) ?>"<?= $valNhan === $keyNhan ? ' selected' : '' ?>>
                                <?= e($labelNhan) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">
                        Flash Sale / Thanh Lý cần nhập % giảm và giá gốc bên dưới.
                    </div>
                </div>

                <div class="col-md-3" id="wrapGiamGia">
                    <label class="form-label" for="giam_gia_pt">Giảm giá (%)</label>
                    <input class="form-control" type="number" id="giam_gia_pt" name="giam_gia_pt"
                           min="1" max="99" step="1" value="<?= e($valGiamGia) ?>"
                           placeholder="VD: 30">
                    <div class="form-text">Áp dụng cho Flash Sale / Thanh Lý.</div>
                </div>

                <div class="col-md-3" id="wrapGiaGoc">
                    <label class="form-label" for="gia_goc">Giá gốc (VNĐ)</label>
                    <input class="form-control" type="number" id="gia_goc" name="gia_goc"
                           min="0" step="1" value="<?= e($valGiaGoc) ?>"
                           placeholder="VD: 1200000">
                    <div class="form-text">Giá gạch ngang hiển thị cạnh giá bán.</div>
                </div>

                <div class="col-12">
                    <div class="alert alert-light border small mb-0" role="note">
                        <i class="bi bi-info-circle me-1"></i>
                        <strong>Quy ước nhãn:</strong>
                        <code>[Flash Sale -XX% | Giá gốc ...đ]</code>
                        <code>[Hàng Mới Về]</code>
                        <code>[Thanh Lý -XX% | Giá gốc ...đ]</code>
                        – hệ thống tự thay tiền tố cũ, phần mô tả phía sau được giữ nguyên.
                    </div>
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-bitis">
                        <i class="bi bi-save me-1"></i><?= $isEdit ? 'Lưu thay đổi' : 'Thêm sản phẩm' ?>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php if ($isEdit): ?>

<!-- ========== KHỐI 2: QUẢN LÝ BIẾN THỂ SKU ========== -->
<div class="card border mb-4">
    <div class="card-header bg-white fw-semibold">
        <i class="bi bi-upc-scan me-1"></i>Quản lý biến thể sản phẩm
        <span class="badge text-bg-secondary ms-1"><?= count($variants) ?></span>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e($formAction) ?>" class="mb-3">
            <input type="hidden" name="action" value="add_variant">
            <input type="hidden" name="ma_sp" value="<?= e($maSP) ?>">

            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label" for="ma_mau">Màu sắc <span class="text-danger">*</span></label>
                    <select class="form-select" id="ma_mau" name="ma_mau" required>
                        <option value="">-- Chọn màu --</option>
                        <?php foreach ($colors as $color): ?>
                            <option value="<?= e($color['MaMau']) ?>"<?= $valVarMau === $color['MaMau'] ? ' selected' : '' ?>>
                                <?= e($color['TenMau']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label" for="ma_kt">Kích cỡ <span class="text-danger">*</span></label>
                    <select class="form-select" id="ma_kt" name="ma_kt" required>
                        <option value="">-- Chọn size --</option>
                        <?php foreach ($sizes as $size): ?>
                            <option value="<?= e($size['MaKT']) ?>"<?= $valVarKT === $size['MaKT'] ? ' selected' : '' ?>>
                                <?= e($size['TenKT']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label" for="ma_sku">Mã sản phẩm <span class="text-danger">*</span></label>
                    <input class="form-control" type="text" id="ma_sku" name="ma_sku" maxlength="50"
                           value="<?= e($valVarSKU) ?>" placeholder="VD: DSM075033DEN39" required>
                </div>

                <div class="col-md-2">
                    <label class="form-label" for="so_luong_ton">Tồn kho ban đầu <span class="text-danger">*</span></label>
                    <input class="form-control" type="number" id="so_luong_ton" name="so_luong_ton"
                           min="0" step="1" value="<?= e($valVarTon) ?>" placeholder="0" required>
                </div>

                <div class="col-md-2">
                    <button type="submit" class="btn btn-bitis w-100">
                        <i class="bi bi-plus-lg me-1"></i>Thêm biến thể
                    </button>
                </div>
            </div>

            <div class="form-text mt-2">
                Hệ thống tự chặn trùng <strong>mã sản phẩm</strong> và trùng cặp
                <strong>(Màu sắc + Kích cỡ)</strong> trong cùng sản phẩm.
                Tồn kho ban đầu chỉ áp dụng khi tạo biến thể mới; sau đó thay đổi qua
                <strong>Nhập kho</strong>, <strong>Kiểm kê</strong>, <strong>Bán hàng POS</strong>
                hoặc <strong>Xác nhận đơn Online</strong>.
            </div>
        </form>

        <div class="admin-table table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Mã biến thể</th>
                        <th>Màu sắc</th>
                        <th class="text-center">Kích cỡ</th>
                        <th>Mã sản phẩm</th>
                        <th class="text-center">Tồn kho</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($variants === []): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">
                                Chưa có biến thể nào. Hãy thêm cặp Màu + Size + mã sản phẩm ở trên.
                            </td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($variants as $v): ?>
                        <?php
                        $soLuong = (int)$v['SoLuongTon'];
                        if ($soLuong <= 0) {
                            $stockText = 'Hết hàng';
                            $stockClass = 'badge-status--danger';
                        } elseif ($soLuong <= LOW_STOCK_THRESHOLD) {
                            $stockText = 'Còn ' . $soLuong;
                            $stockClass = 'badge-status--warning';
                        } else {
                            $stockText = 'Còn ' . $soLuong;
                            $stockClass = 'badge-status--success';
                        }
                        ?>
                        <tr>
                            <td><span class="fw-semibold"><?= e($v['MaBienThe']) ?></span></td>
                            <td><?= e($v['TenMau']) ?></td>
                            <td class="text-center"><?= e($v['TenKT']) ?></td>
                            <td><code><?= e($v['MaSKU']) ?></code></td>
                            <td class="text-center">
                                <span class="badge-status <?= e($stockClass) ?>"><?= e($stockText) ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ========== KHỐI 3: HÌNH ẢNH SẢN PHẨM ========== -->
<div class="card border mb-4">
    <div class="card-header bg-white fw-semibold">
        <i class="bi bi-images me-1"></i>Hình ảnh sản phẩm
        <span class="badge text-bg-secondary ms-1"><?= count($images) ?></span>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e($formAction) ?>" enctype="multipart/form-data" class="mb-3">
            <input type="hidden" name="action" value="upload_image">
            <input type="hidden" name="ma_sp" value="<?= e($maSP) ?>">

            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label" for="anh_moi">Chọn ảnh <span class="text-danger">*</span></label>
                    <input class="form-control" type="file" id="anh_moi" name="anh_moi"
                           accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required>
                    <div class="form-text">Định dạng JPG, PNG hoặc WebP – tối đa 2 MB.</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label" for="ma_mau_anh">Gắn với màu sắc</label>
                    <select class="form-select" id="ma_mau_anh" name="ma_mau">
                        <option value="">Ảnh chung (không gắn màu)</option>
                        <?php foreach ($colors as $color): ?>
                            <option value="<?= e($color['MaMau']) ?>"><?= e($color['TenMau']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <div class="form-check mt-4">
                        <input class="form-check-input" type="checkbox" id="la_anh_dai_dien"
                               name="la_anh_dai_dien" value="1">
                        <label class="form-check-label" for="la_anh_dai_dien">
                            Đặt làm <strong>ảnh đại diện</strong>
                        </label>
                        <div class="form-text">Ảnh đại diện cũ của sản phẩm sẽ tự động bỏ dấu.</div>
                    </div>
                </div>

                <div class="col-md-2">
                    <button type="submit" class="btn btn-bitis w-100">
                        <i class="bi bi-upload me-1"></i>Tải ảnh lên
                    </button>
                </div>
            </div>
        </form>

        <div class="row g-3">
            <?php if ($images === []): ?>
                <div class="col-12 text-center text-muted py-4">
                    Chưa có ảnh nào cho sản phẩm này.
                </div>
            <?php endif; ?>

            <?php foreach ($images as $img): ?>
                <?php
                $isCover   = (int)$img['LaAnhDaiDien'] === 1;
                // Chỉ hiển thị ảnh nằm trong thư mục assets/images/ của dự án.
                $insideSite = is_string($img['DuongDanAnh'])
                    && strpos($img['DuongDanAnh'], 'assets/images/') === 0;
                $fileExists = $insideSite && is_file(dirname(__DIR__) . '/' . $img['DuongDanAnh']);
                ?>
                <div class="col-6 col-md-3 col-xl-2">
                    <div class="border rounded p-2 h-100 bg-white">
                        <?php if ($fileExists): ?>
                            <img src="<?= e(BASE_URL . '/' . $img['DuongDanAnh']) ?>" alt="Ảnh sản phẩm"
                                 class="rounded w-100 mb-2 product-form-img">
                        <?php else: ?>
                            <div class="rounded bg-light text-muted d-flex align-items-center justify-content-center mb-2"
                                 style="height: 130px;">
                                <div class="text-center small">
                                    <i class="bi bi-file-earmark-x fs-4 d-block"></i>Thiếu file ảnh
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="small text-truncate" title="<?= e($img['DuongDanAnh']) ?>">
                            <?= e(basename((string)$img['DuongDanAnh'])) ?>
                        </div>
                        <div class="small text-muted mb-1">
                            <?= $img['MaMau'] !== null ? 'Màu: ' . e($img['TenMau'] ?? $img['MaMau']) : 'Ảnh chung' ?>
                        </div>
                        <?php if ($isCover): ?>
                            <span class="badge-status badge-status--success">Ảnh đại diện</span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php endif; ?>

<script>
// Hiện / ẩn & bắt buộc nhập % giảm, giá gốc theo nhãn Flash Sale / Thanh Lý.
(function () {
    var selNhan = document.getElementById('nhan_sp');
    var inpGiam = document.getElementById('giam_gia_pt');
    var inpGoc = document.getElementById('gia_goc');
    var wrapGiam = document.getElementById('wrapGiamGia');
    var wrapGoc = document.getElementById('wrapGiaGoc');
    if (!selNhan || !inpGiam || !inpGoc) {
        return;
    }

    function syncNhan() {
        var sale = selNhan.value === 'flash_sale' || selNhan.value === 'clearance';
        inpGiam.required = sale;
        inpGoc.required = sale;
        if (wrapGiam) {
            wrapGiam.classList.toggle('d-none', !sale);
        }
        if (wrapGoc) {
            wrapGoc.classList.toggle('d-none', !sale);
        }
        if (!sale) {
            inpGiam.value = '';
            inpGoc.value = '';
        }
    }

    selNhan.addEventListener('change', syncNhan);
    syncNhan();
})();
</script>

<?php require_once __DIR__ . '/../includes/footer_admin.php'; ?>

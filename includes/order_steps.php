<?php
/**
 * includes/order_steps.php (US09 – Sprint 2)
 * Thanh tiến trình 4 bước cho đơn hàng trực tuyến, dùng chung cho
 * client/orders.php và client/order_detail.php.
 *
 * 4 bước chuẩn (AGENTS §11):
 *   Chờ xác nhận → Đã xác nhận → Đang giao → Hoàn thành
 * Đơn 'Đã hủy' hiển thị badge riêng thay cho thanh tiến trình.
 *
 * Cách dùng:
 *   require_once __DIR__ . '/../includes/order_steps.php';
 *   renderOrderSteps($trangThai);            // bản đầy đủ (trang chi tiết)
 *   renderOrderSteps($trangThai, true);      // bản rút gọn (trang danh sách)
 *
 * File này chỉ chứa hàm xuất HTML (thành phần giao diện dùng chung),
 * không truy vấn CSDL.
 */

require_once __DIR__ . '/helpers.php';                       // e()
require_once __DIR__ . '/../models/order_model.php';        // ORDER_STATUS_CANCELLED

/**
 * Xuất badge trạng thái đơn hàng (màu theo trạng thái) – dùng chung
 * client/orders.php và client/order_detail.php.
 *
 * @param string $trangThai HOADON.TrangThai.
 * @param bool   $fs6       true → cỡ chữ fs-6 (trang chi tiết).
 */
function renderOrderStatusBadge(string $trangThai, bool $fs6 = false): void
{
    $colors = [
        ORDER_STATUS_PENDING   => 'bg-warning text-dark',
        ORDER_STATUS_CONFIRMED => 'bg-primary',
        ORDER_STATUS_SHIPPING  => 'bg-info text-dark',
        ORDER_STATUS_COMPLETED => 'bg-success',
        ORDER_STATUS_CANCELLED => 'bg-danger',
    ];
    $icons = [
        ORDER_STATUS_PENDING   => 'bi-hourglass-split',
        ORDER_STATUS_CONFIRMED => 'bi-check2-circle',
        ORDER_STATUS_SHIPPING  => 'bi-truck',
        ORDER_STATUS_COMPLETED => 'bi-trophy',
        ORDER_STATUS_CANCELLED => 'bi-x-circle',
    ];

    $class = $colors[$trangThai] ?? 'bg-secondary';
    $icon  = $icons[$trangThai] ?? 'bi-question-circle';

    echo '<span class="badge rounded-pill ' . $class . ($fs6 ? ' fs-6' : '') . '">'
        . '<i class="bi ' . $icon . ' me-1"></i>' . e($trangThai) . '</span>';
}

/**
 * Xuất thanh tiến trình 4 bước theo trạng thái đơn hàng.
 *
 * @param string $trangThai HOADON.TrangThai.
 * @param bool   $compact   true → chỉ hiện vòng tròn + biểu tượng (danh sách).
 */
function renderOrderSteps(string $trangThai, bool $compact = false): void
{
    $steps = [
        ['label' => 'Chờ xác nhận', 'icon' => 'bi-hourglass-split'],
        ['label' => 'Đã xác nhận',  'icon' => 'bi-check2-circle'],
        ['label' => 'Đang giao',    'icon' => 'bi-truck'],
        ['label' => 'Hoàn thành',   'icon' => 'bi-trophy'],
    ];

    // Đơn đã hủy → badge riêng, không hiện tiến trình.
    if ($trangThai === ORDER_STATUS_CANCELLED) {
        echo '<div class="d-flex align-items-center gap-2' . ($compact ? '' : ' my-3') . '">'
            . '<span class="badge rounded-pill bg-danger fs-6">'
            . '<i class="bi bi-x-circle me-1"></i>Đã hủy</span>'
            . ($compact ? '' : '<span class="text-muted small">Đơn hàng đã bị hủy.</span>')
            . '</div>';
        return;
    }

    $current = array_search($trangThai, array_column($steps, 'label'), true);
    if ($current === false) {
        $current = -1;   // trạng thái lạ → coi như chưa bước nào hoàn tất
    }

    echo '<ol class="order-steps d-flex list-unstyled align-items-start mb-0'
        . ($compact ? ' order-steps-compact' : '') . '">';
    foreach ($steps as $i => $step) {
        if ($i > 0) {
            // Đường nối giữa 2 bước: xanh khi bước trước đã hoàn tất.
            echo '<li class="order-step-connector flex-grow-1'
                . ($i <= $current ? ' is-done' : '') . '" aria-hidden="true"></li>';
        }

        $state = ($i < $current) ? 'is-done' : (($i === $current) ? 'is-current' : 'is-pending');
        $label = $compact ? '' : '<span class="order-step-label small ' . ($i <= $current ? 'fw-semibold' : 'text-muted') . '">'
            . e($step['label']) . '</span>';

        echo '<li class="order-step text-center ' . $state . '" title="' . e($step['label']) . '">'
            . '<span class="order-step-circle d-inline-flex align-items-center justify-content-center rounded-circle">'
            . '<i class="bi ' . ($state === 'is-done' ? 'bi-check-lg' : $step['icon']) . '"></i>'
            . '</span>'
            . $label
            . '</li>';
    }
    echo '</ol>';
}

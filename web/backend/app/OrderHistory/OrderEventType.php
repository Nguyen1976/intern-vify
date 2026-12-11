<?php

namespace App\OrderHistory;

/**
 * US5 · BE-1: danh mục DUY NHẤT các loại sự kiện lịch sử đơn hàng.
 *
 * Mọi nơi đều đọc từ enum này, không gõ chuỗi rời rạc:
 *   - migration order_events: cột `type` có CHECK đúng các giá trị dưới đây
 *   - API GET /api/order-events/types (BE-7): FE dựng bộ lọc từ đây
 *   → tên loại trên Dashboard luôn khớp DB (TC3).
 *
 * Phân nhóm:
 *   - SỰ KIỆN TỔNG (isSummary): đứng đầu một đợt, mang tổng đơn + chênh lệch (delta).
 *   - SỰ KIỆN CHI TIẾT: con của sự kiện tổng, mang before/after, delta = null.
 *
 * ⚠ Thêm loại mới = thêm case ở đây + viết migration mới cập nhật CHECK của cột `type`
 *   (migration cũ đã chạy trên prod sẽ không chạy lại).
 */
enum OrderEventType: string
{
    // --- Sự kiện tổng ---
    case OrderEdited = 'order_edited';              // sửa đơn qua Order Editing (orders/edited)
    case OrderUpdated = 'order_updated';            // thay đổi khác (địa chỉ, email, ghi chú…) qua orders/updated
    case OrderCancelled = 'order_cancelled';        // huỷ đơn — KHÔNG được ghi thành order_updated (TC1)
    case RefundCreated = 'refund_created';          // hoàn tiền
    case FulfillmentHeld = 'fulfillment_held';      // giữ giao hàng
    case FulfillmentReleased = 'fulfillment_released'; // nhả giao hàng

    // --- Sự kiện chi tiết ---
    case LineItemAdded = 'line_item_added';
    case LineItemRemoved = 'line_item_removed';
    case LineItemChanged = 'line_item_changed';     // đổi số lượng / giá của cùng một dòng
    case VariantChanged = 'variant_changed';        // đổi biến thể (size, màu…)
    case ShippingAddressChanged = 'shipping_address_changed';
    case EmailChanged = 'email_changed';
    case NoteChanged = 'note_changed';

    /** Tên tiếng Việt hiển thị trên Dashboard — khớp JSON mẫu /types trong diagram/us5/04-dashboard-api. */
    public function label(): string
    {
        return match ($this) {
            self::OrderEdited => 'Chỉnh sửa đơn',
            self::OrderUpdated => 'Cập nhật đơn',
            self::OrderCancelled => 'Huỷ đơn',
            self::RefundCreated => 'Hoàn tiền',
            self::FulfillmentHeld => 'Giữ giao hàng',
            self::FulfillmentReleased => 'Nhả giao hàng',
            self::LineItemAdded => 'Thêm sản phẩm',
            self::LineItemRemoved => 'Xoá sản phẩm',
            self::LineItemChanged => 'Sửa số lượng / giá',
            self::VariantChanged => 'Đổi biến thể',
            self::ShippingAddressChanged => 'Đổi địa chỉ giao hàng',
            self::EmailChanged => 'Đổi email',
            self::NoteChanged => 'Sửa ghi chú',
        };
    }

    /** true = sự kiện tổng của một đợt (mang delta); false = sự kiện chi tiết (con). */
    public function isSummary(): bool
    {
        return in_array($this, [
            self::OrderEdited, self::OrderUpdated, self::OrderCancelled,
            self::RefundCreated, self::FulfillmentHeld, self::FulfillmentReleased,
        ], true);
    }

    /**
     * true = sự kiện TRẠNG THÁI có webhook riêng (huỷ / hoàn / giữ / nhả): luôn được ghi, kể cả khi
     * không trường nào được theo dõi thay đổi, và không bị bỏ qua vì "webhook cũ" (BE-6).
     */
    public function isStatusEvent(): bool
    {
        return in_array($this, [
            self::OrderCancelled, self::RefundCreated, self::FulfillmentHeld, self::FulfillmentReleased,
        ], true);
    }

    /** @return list<string> các giá trị lưu DB — dùng cho CHECK trong migration và cho validate. */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

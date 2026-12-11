<?php

/*
| US5 — lịch sử thay đổi đơn hàng.
*/

return [
    /*
    | Khi sửa đơn qua Order Editing, Shopify bắn CẢ orders/edited lẫn orders/updated gần như cùng lúc.
    | Job của orders/updated chờ chừng này giây trước khi chạy, để orders/edited (mang người sửa)
    | thường được xử lý trước → đợt sự kiện được ghi đúng loại order_edited (BE-4).
    */
    'updated_delay_seconds' => (int) env('ORDER_HISTORY_UPDATED_DELAY', 30),

    /*
    | Nếu orders/updated lỡ chạy TRƯỚC webhook riêng của cùng thao tác (orders/edited, orders/cancelled,
    | refunds/create — queue dồn, job phải thử lại…), đợt sự kiện đã bị ghi là order_updated. Webhook riêng tới sau
    | sẽ đổi đợt order_updated gần nhất của đơn sang đúng loại — chỉ khi đợt đó được ghi trong chừng này giây.
    */
    /*
    | Giữ sự kiện bao nhiêu ngày (BE-9 dọn phần cũ hơn). Trả về cho FE ở GET /api/settings/order-history.
    */
    'retention_days' => (int) env('ORDER_HISTORY_RETENTION_DAYS', 90),

    'relabel_window_seconds' => (int) env('ORDER_HISTORY_RELABEL_WINDOW', 120),
];

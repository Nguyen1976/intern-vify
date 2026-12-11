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
];

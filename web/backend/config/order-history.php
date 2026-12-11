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
    | Nếu orders/updated lỡ chạy TRƯỚC orders/edited (queue dồn, job edited phải thử lại…), đợt sự kiện đã bị
    | ghi là order_updated. orders/edited tới sau (diff rỗng) sẽ đổi đợt order_updated gần nhất của đơn
    | — chỉ khi đợt đó được ghi trong chừng này giây — thành order_edited + gắn người sửa.
    */
    'edited_merge_window_seconds' => (int) env('ORDER_HISTORY_EDITED_MERGE_WINDOW', 120),
];

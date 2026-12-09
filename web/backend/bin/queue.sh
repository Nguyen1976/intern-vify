#!/bin/sh
# Worker xử lý job trong hàng đợi (webhook...). Chạy bởi `shopify app dev` qua web/worker/shopify.web.toml.
#
# Dev dùng `queue:listen` (không phải `queue:work`): listen khởi động lại PHP cho MỖI job,
# nên sửa code job là có hiệu lực ngay, khỏi phải restart worker. Đổi lại chậm hơn → chỉ dùng khi dev.
# Production dùng `queue:work` (nạp code 1 lần, nhanh) + supervisor — xem README mục Production.
#
# Số lần thử / backoff / timeout KHÔNG đặt ở đây mà đặt trong từng job (trait RetriesWebhookJob),
# để dev và production dùng chung một chính sách.
cd "$(dirname "$0")/.." || exit 1
exec php artisan queue:listen --queue=default

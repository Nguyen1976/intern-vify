#!/bin/sh
# Scheduler cho dev: chạy các lệnh định kỳ trong routes/console.php. Chạy bởi `shopify app dev`
# qua web/scheduler/shopify.web.toml. Production KHÔNG dùng file này mà dùng cron `schedule:run` mỗi phút.
cd "$(dirname "$0")/.." || exit 1
exec php artisan schedule:work

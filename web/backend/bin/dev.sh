#!/bin/sh
# Chạy bởi `shopify app dev`. CLI không chạy lệnh qua shell nên $PORT được đọc ở đây.
exec php artisan serve --host=127.0.0.1 --port="${PORT:-8000}"

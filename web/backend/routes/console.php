<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Lịch chạy định kỳ. Cần scheduler đang chạy:
|   dev:        npm run dev (process "scheduler" — web/scheduler/shopify.web.toml → schedule:work)
|   production: cron mỗi phút `php artisan schedule:run` (xem README)
*/

// GDPR — lưới an toàn: shop đã gỡ app quá 30 ngày mà dữ liệu chưa bị xoá (shop/redact không tới / lỗi)
Schedule::command('gdpr:purge-uninstalled --days=30')->dailyAt('02:00')->withoutOverlapping();

// GDPR — canh hạn 30 ngày của yêu cầu chưa hoàn thành
Schedule::command('gdpr:check-overdue')->dailyAt('08:00');

// Job lỗi (failed_jobs) giữ payload — kể cả dữ liệu khách trong webhook GDPR (đã mã hoá) — không giữ quá 30 ngày
Schedule::command('queue:prune-failed --hours=720')->daily();

// US5 — lịch sử sửa đơn chỉ giữ config('order-history.retention_days') ngày (mặc định 90)
Schedule::command('order-events:prune')->dailyAt('02:30')->withoutOverlapping();

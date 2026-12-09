<?php

namespace App\Console\Commands;

use App\Models\GdprRequest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Canh hạn 30 ngày của yêu cầu GDPR: ghi log ERROR cho yêu cầu chưa xong đã quá hạn,
 * WARNING cho yêu cầu chưa xong sắp tới hạn (≤ 7 ngày). Chạy hằng ngày bằng scheduler.
 * (Production: nối log ERROR vào kênh cảnh báo — Slack, email, Sentry...)
 */
class CheckOverdueGdprRequests extends Command
{
    protected $signature = 'gdpr:check-overdue {--warn-days=7}';

    protected $description = 'Cảnh báo yêu cầu GDPR chưa hoàn thành sắp/đã quá hạn 30 ngày';

    public function handle(): int
    {
        $pending = GdprRequest::where('status', '!=', GdprRequest::STATUS_COMPLETED)
            ->where('due_at', '<', now()->addDays((int) $this->option('warn-days')))
            ->orderBy('due_at')
            ->get(['id', 'topic', 'shop_domain', 'status', 'due_at', 'error']);

        foreach ($pending as $r) {
            $overdue = $r->due_at->isPast();
            $context = ['id' => $r->id, 'topic' => $r->topic, 'shop' => $r->shop_domain, 'status' => $r->status, 'due_at' => $r->due_at->toIso8601String(), 'error' => $r->error];

            $overdue ? Log::error('gdpr.request.overdue', $context) : Log::warning('gdpr.request.due_soon', $context);
            $this->line(($overdue ? 'QUÁ HẠN ' : 'SẮP HẠN ')."#{$r->id} {$r->topic} {$r->shop_domain} ({$r->status}) hạn {$r->due_at}");
        }

        $this->info($pending->isEmpty() ? 'Không có yêu cầu GDPR nào sắp/đã quá hạn.' : "{$pending->count()} yêu cầu cần xử lý.");

        return $pending->contains(fn ($r) => $r->due_at->isPast()) ? self::FAILURE : self::SUCCESS;
    }
}

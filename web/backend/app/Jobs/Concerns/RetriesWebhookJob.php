<?php

namespace App\Jobs\Concerns;

use App\Exceptions\ShopifyThrottledException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Chính sách thử lại dùng chung cho mọi job xử lý webhook (gắn vào job bằng `use RetriesWebhookJob;`).
 *
 * Shopify đã nhận 200 từ controller nên SẼ KHÔNG gửi lại nữa → từ lúc này, thử lại là việc của mình.
 *
 *   lần 1 lỗi → chờ 10s → lần 2 lỗi → chờ 1 phút → lần 3 lỗi → chờ 5 phút → lần 4 lỗi → chờ 15 phút → lần 5
 *   lần 5 vẫn lỗi → job vào bảng `failed_jobs` + log error (xem/chạy lại: queue:failed, queue:retry <id>)
 *
 * Backoff tăng dần: lỗi tạm thời (Shopify 429/5xx, mạng chập chờn) thường tự hết sau vài phút;
 * thử dồn dập chỉ làm 429 nặng hơn.
 *
 * Riêng khi bị Shopify THROTTLED: không coi là lỗi mà release() đúng số giây Shopify tính sẵn
 * (xem releaseIfThrottled). Laravel vẫn đếm mỗi lần chạy lại là 1 "attempt", nên tách 2 giới hạn:
 *   $tries         = tổng số lần chạy (kể cả các lần chạy lại vì throttle)
 *   $maxExceptions = số lần LỖI THẬT tối đa → lỗi thật vẫn chỉ được 5 lần như trên
 */
trait RetriesWebhookJob
{
    /** Tổng số lần chạy tối đa (kể cả lần đầu và các lần release vì throttle). */
    public int $tries = 10;

    /** Số lần ném exception tối đa; tới ngưỡng này job vào failed_jobs dù $tries còn. */
    public int $maxExceptions = 5;

    /**
     * Giây tối đa cho 1 lần chạy; quá thì worker giết job và tính là 1 lần lỗi.
     * PHẢI nhỏ hơn `retry_after` của queue connection (config/queue.php, mặc định 90s),
     * nếu không job đang chạy dở có thể bị worker khác nhặt chạy song song.
     */
    public int $timeout = 60;

    /** Số giây chờ trước lần thử thứ 2, 3, 4, 5. */
    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    /**
     * Chạy $work; nếu Shopify báo THROTTLED thì release job để chạy lại sau đúng số giây cần chờ
     * (+ 0–3s ngẫu nhiên — "jitter" — để nhiều job bị throttle cùng lúc không quay lại cùng một giây).
     *
     * @return mixed kết quả của $work, hoặc null nếu đã release
     */
    protected function releaseIfThrottled(\Closure $work): mixed
    {
        try {
            return $work();
        } catch (ShopifyThrottledException $e) {
            Log::notice('shopify.webhook.throttled', [
                'job' => static::class,
                'shop' => $this->domain ?? null,
                'retry_after' => $e->retryAfter,
            ]);
            $this->release($e->retryAfter + random_int(0, 3));

            return null;
        }
    }

    /** Laravel gọi khi đã hết số lần thử. */
    public function failed(?Throwable $e): void
    {
        Log::error('shopify.webhook.job_failed', [
            'job' => static::class,
            'shop' => $this->domain ?? null,
            'error' => $e?->getMessage(),
        ]);
    }
}

<?php

namespace App\Jobs\Webhooks;

use App\Jobs\Concerns\RetriesWebhookJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use stdClass;

/**
 * Lớp cha cho mọi job webhook do ShopifyWebhookController dispatch.
 *
 * Constructor giống job của package (string $domain, stdClass $data) để controller
 * gọi được mọi job theo cùng một kiểu: $jobClass::dispatch($shopDomain, $payload).
 *
 * Lớp con chỉ cần viết handle().
 */
abstract class WebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, RetriesWebhookJob;

    /**
     * @param  string  $domain  shop gửi webhook (header X-Shopify-Shop-Domain, đã đối chiếu với body)
     * @param  stdClass  $data  body JSON của webhook (đã được HMAC xác thực)
     * @param  string|null  $webhookId  header X-Shopify-Webhook-Id (định danh duy nhất của lần gửi)
     */
    public function __construct(
        public string $domain,
        public stdClass $data,
        public ?string $webhookId = null,
    ) {}

    /**
     * Dùng cho job khung: ghi nhận đã nhận webhook nhưng nghiệp vụ chưa làm.
     * Mức warning để dễ thấy trong log, nhắc rằng còn việc phải làm.
     */
    protected function logNotImplemented(string $plannedStep): void
    {
        Log::warning('shopify.webhook.not_implemented', [
            'job' => static::class,
            'shop' => $this->domain,
            'planned' => $plannedStep,
        ]);
    }
}

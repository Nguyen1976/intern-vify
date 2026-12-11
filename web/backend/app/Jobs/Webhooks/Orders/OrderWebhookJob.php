<?php

namespace App\Jobs\Webhooks\Orders;

use App\Jobs\Webhooks\WebhookJob;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * US5 · BE-2: lớp cha cho 7 job webhook đơn hàng.
 *
 * Webhook chỉ là TÍN HIỆU "đơn X vừa đổi": job không tin dữ liệu trong payload (có thể tới trễ,
 * sai thứ tự, thiếu trường — orders/edited không có tổng tiền), mà sẽ hỏi lại GraphQL rồi so snapshot (BE-3).
 * Vì vậy lớp con chỉ cần nói "payload này chỉ tới đơn nào" (signal()).
 *
 * Lớp con override process() khi đã có nghiệp vụ (BE-3: orders/create + orders/updated; BE-4 → BE-6: phần còn lại).
 */
abstract class OrderWebhookJob extends WebhookJob
{
    /**
     * Định danh rút ra từ payload — chỉ id, KHÔNG lấy dữ liệu khách (payload có tên/email/địa chỉ).
     *
     * @return array{order_id: int|null}&array<string, int|string|null>
     */
    abstract protected function signal(): array;

    /** Bước sẽ xử lý tín hiệu này (để log nhắc việc còn phải làm). */
    abstract protected function plannedStep(): string;

    public function handle(): void
    {
        $shop = User::where('name', $this->domain)->first();
        if ($shop === null) {
            // Shop đã gỡ app / chưa cài: không có token để hỏi lại Shopify → bỏ qua
            Log::info('order_history.signal.ignored', ['shop' => $this->domain, 'reason' => 'shop not installed']);

            return;
        }

        Log::info('order_history.signal', ['job' => class_basename(static::class), 'shop' => $this->domain] + $this->signal());
        $this->process($shop);
    }

    /**
     * Xử lý tín hiệu. Mặc định: chưa làm (log nhắc việc). Lớp con đã có nghiệp vụ thì override.
     */
    protected function process(User $shop): void
    {
        $this->logNotImplemented($this->plannedStep());
    }

    /** id số của đơn trong payload REST (orders/*: `id`; refunds/create: `order_id`). */
    protected function intOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}

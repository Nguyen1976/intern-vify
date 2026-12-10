<?php

namespace App\Gdpr\Sources;

use App\Gdpr\CustomerDataSource;
use App\Gdpr\GdprSubject;
use App\Jobs\Webhooks\WebhookJob;
use Osiset\ShopifyApp\Messaging\Jobs\AppUninstalledJob as BaseAppUninstalledJob;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * failed_jobs: job webhook lỗi hết lượt thử nằm lại đây VĨNH VIỄN cùng nguyên payload —
 * với webhook GDPR, payload chứa email + số điện thoại của khách.
 *
 * Chỉ đụng tới failed_jobs, KHÔNG đụng bảng `jobs`: job đang chờ/đang chạy (kể cả chính job GDPR
 * đang gọi nguồn này) sẽ tự bị xoá khỏi `jobs` khi chạy xong.
 *
 * Cách nhận ra job của khách/shop: giải tuần tự hoá (unserialize) lệnh trong payload rồi đọc
 * thuộc tính domain/data của WebhookJob — chính xác hơn tìm chuỗi (LIKE) trong payload.
 */
class QueuePayloadSource implements CustomerDataSource
{
    public function name(): string
    {
        return 'queue_payloads';
    }

    public function exportCustomer(GdprSubject $subject): array
    {
        // Payload chỉ là bản sao của chính yêu cầu Shopify gửi tới, không phải dữ liệu app thu thập.
        return [];
    }

    public function redactCustomer(GdprSubject $subject): int
    {
        if ($subject->customerId === null) {
            return 0;
        }

        return $this->deleteFailedJobsWhere(fn (string $domain, ?object $data) => $domain === $subject->shopDomain
            && (string) ($data->customer->id ?? '') === $subject->customerId);
    }

    public function redactShop(GdprSubject $subject): int
    {
        return $this->deleteFailedJobsWhere(fn (string $domain) => $domain === $subject->shopDomain);
    }

    /** Xoá các dòng failed_jobs chứa job webhook thoả điều kiện $matches(domain, data). Trả về số dòng đã xoá. */
    private function deleteFailedJobsWhere(callable $matches): int
    {
        $ids = [];

        DB::table('failed_jobs')->orderBy('id')->chunk(200, function ($rows) use ($matches, &$ids) {
            foreach ($rows as $row) {
                $job = $this->commandOf($row->payload);
                [$domain, $data] = $job ? $this->webhookFieldsOf($job) : [null, null];
                if ($domain !== null && $matches($domain, $data)) {
                    $ids[] = $row->id;
                }
            }
        });

        return $ids === [] ? 0 : DB::table('failed_jobs')->whereIn('id', $ids)->delete();
    }

    /**
     * [domain, data] của một job webhook, hoặc [null, null] nếu không phải job webhook.
     * Đọc được cả thuộc tính protected (AppUninstalledJob kế thừa job của package, không phải WebhookJob)
     * bằng cách chạy closure trong phạm vi của chính object đó.
     */
    private function webhookFieldsOf(object $job): array
    {
        if (! $job instanceof WebhookJob && ! $job instanceof BaseAppUninstalledJob) {
            return [null, null];
        }

        return (fn () => [(string) $this->domain, is_object($this->data) ? $this->data : null])->call($job);
    }

    /**
     * Lấy object job từ payload hàng đợi; payload hỏng/không đọc được thì null.
     * Giống cách Laravel đọc (CallQueuedHandler::getCommand): chuỗi bắt đầu "O:" là bản thường,
     * còn lại là bản mã hoá (job ShouldBeEncrypted) → giải mã bằng APP_KEY rồi mới unserialize.
     */
    private function commandOf(string $payload): ?object
    {
        try {
            $command = json_decode($payload, true)['data']['command'] ?? null;

            if (! is_string($command)) {
                return null;
            }

            $serialized = str_starts_with($command, 'O:') ? $command : app('encrypter')->decrypt($command);

            return unserialize($serialized, ['allowed_classes' => true]);
        } catch (Throwable) {
            return null;
        }
    }
}

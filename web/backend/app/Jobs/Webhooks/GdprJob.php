<?php

namespace App\Jobs\Webhooks;

use App\Gdpr\DataSourceRegistry;
use App\Gdpr\GdprSubject;
use App\Models\GdprRequest;
use App\Models\User;
use Throwable;

/**
 * Lớp cha cho 3 job GDPR. Lo phần chung:
 *  - ghi sổ gdpr_requests (nhận lúc nào, hạn 30 ngày, trạng thái, kết quả) — bằng chứng đã xử lý;
 *  - dựng GdprSubject từ payload;
 *  - bỏ qua nếu yêu cầu đã hoàn thành (job chạy lại / Shopify gửi lại) → không gửi email 2 lần, không xoá 2 lần.
 *
 * Lớp con chỉ viết process(): làm việc chính, trả về tóm tắt kết quả để lưu vào sổ.
 */
abstract class GdprJob extends WebhookJob
{
    /** Tên topic, vd "customers/data_request". */
    abstract protected function topic(): string;

    /** Việc chính. Trả về tóm tắt kết quả (lưu vào gdpr_requests.result). */
    abstract protected function process(GdprRequest $request, GdprSubject $subject, DataSourceRegistry $registry): array;

    public function handle(DataSourceRegistry $registry): void
    {
        $request = $this->recordRequest();

        if ($request->status === GdprRequest::STATUS_COMPLETED) {
            return; // đã xử lý xong trước đó
        }

        $request->markProcessing();

        try {
            $result = $this->process($request, $this->subject(), $registry);
        } catch (Throwable $e) {
            // Ghi lỗi vào sổ (để thấy trong danh sách quá hạn) rồi ném tiếp cho queue thử lại
            $request->markFailed($e->getMessage());

            throw $e;
        }

        $request->markCompleted($result);
    }

    /** Một webhook = một dòng; chạy lại thì lấy đúng dòng cũ. */
    private function recordRequest(): GdprRequest
    {
        $key = $this->webhookId ?? $this->topic().':'.md5(json_encode($this->data));

        return GdprRequest::firstOrCreate(['webhook_id' => $key], [
            'topic' => $this->topic(),
            'shop_domain' => $this->domain,
            'shopify_shop_id' => isset($this->data->shop_id) ? (string) $this->data->shop_id : null,
            'shopify_customer_id' => isset($this->data->customer->id) ? (string) $this->data->customer->id : null,
            'data_request_id' => isset($this->data->data_request->id) ? (string) $this->data->data_request->id : null,
            'status' => GdprRequest::STATUS_RECEIVED,
            'received_at' => now(),
            'due_at' => now()->addDays(GdprRequest::DEADLINE_DAYS),
        ]);
    }

    private function subject(): GdprSubject
    {
        $customer = $this->data->customer ?? null;
        $orders = $this->data->orders_requested ?? $this->data->orders_to_redact ?? [];

        return new GdprSubject(
            shopDomain: $this->domain,
            shopUserId: User::withTrashed()->where('name', $this->domain)->value('id'),
            customerId: isset($customer->id) ? (string) $customer->id : null,
            customerEmail: $customer->email ?? null,
            customerPhone: $customer->phone ?? null,
            orderIds: array_map('strval', (array) $orders),
        );
    }
}

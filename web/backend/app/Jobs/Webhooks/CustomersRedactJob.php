<?php

namespace App\Jobs\Webhooks;

use App\Gdpr\DataSourceRegistry;
use App\Gdpr\GdprSubject;
use App\Models\GdprRequest;
use Illuminate\Support\Facades\Log;

/**
 * Webhook customers/redact — chủ shop yêu cầu xoá dữ liệu của MỘT khách.
 * Payload: shop_id, shop_domain, customer{id,email,phone}, orders_to_redact[].
 * (Shopify gửi ~10 ngày sau yêu cầu; nếu khách có đơn trong 6 tháng gần nhất thì đợi tới khi hết hạn đó.)
 *
 * Việc: gọi redactCustomer() trên MỌI nguồn dữ liệu (DataSourceRegistry), lưu số bản ghi bị xoá
 * theo từng nguồn vào gdpr_requests.result làm bằng chứng. Hạn 30 ngày.
 *
 * Chỉ xoá dữ liệu CỦA KHÁCH ĐÓ, trong ĐÚNG SHOP ĐÓ — cùng một người có thể là khách của nhiều shop
 * cài app; shop khác không yêu cầu thì không được xoá.
 */
class CustomersRedactJob extends GdprJob
{
    protected function topic(): string
    {
        return 'customers/redact';
    }

    protected function process(GdprRequest $request, GdprSubject $subject, DataSourceRegistry $registry): array
    {
        $deleted = [];
        foreach ($registry->all() as $source) {
            $deleted[$source->name()] = $source->redactCustomer($subject);
        }

        Log::info('shopify.gdpr.customer_redacted', [
            'shop' => $this->domain,
            'customer_id' => $subject->customerId,
            'deleted' => array_filter($deleted), // chỉ nguồn có xoá
        ]);

        return ['deleted' => $deleted, 'orders_to_redact' => count($subject->orderIds)];
    }
}

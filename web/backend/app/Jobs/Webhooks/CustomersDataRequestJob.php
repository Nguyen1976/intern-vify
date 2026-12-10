<?php

namespace App\Jobs\Webhooks;

use App\Gdpr\DataSourceRegistry;
use App\Gdpr\GdprSubject;
use App\Mail\CustomerDataExportMail;
use App\Models\GdprRequest;
use App\Models\ShopProfile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Webhook customers/data_request — một khách hỏi chủ shop "các bạn lưu gì về tôi?".
 * Payload: shop_id, shop_domain, customer{id,email,phone}, orders_requested[], data_request{id}.
 *
 * Việc: gom dữ liệu của khách từ MỌI nguồn (DataSourceRegistry) → file JSON → email cho chủ shop
 * (quyết định đã chốt: gửi tới email liên hệ của shop). Hạn 30 ngày.
 * App không lưu gì về khách thì VẪN gửi — câu trả lời "không có dữ liệu" cũng là một câu trả lời bắt buộc.
 */
class CustomersDataRequestJob extends GdprJob
{
    protected function topic(): string
    {
        return 'customers/data_request';
    }

    protected function process(GdprRequest $request, GdprSubject $subject, DataSourceRegistry $registry): array
    {
        $recipient = $this->recipient();

        // Gom dữ liệu: chỉ giữ nguồn có dữ liệu
        $data = [];
        foreach ($registry->all() as $source) {
            $rows = $source->exportCustomer($subject);
            if ($rows !== []) {
                $data[$source->name()] = $rows;
            }
        }

        $json = json_encode([
            'request' => [
                'type' => 'customers/data_request',
                'data_request_id' => $request->data_request_id,
                'shop_domain' => $subject->shopDomain,
                'customer_id' => $subject->customerId,
                'orders_requested' => $subject->orderIds,
                'generated_at' => now()->toIso8601String(),
                'app' => config('app.name'),
            ],
            'has_data' => $data !== [],
            'data' => $data === [] ? new \stdClass : $data,
            'note' => $data === [] ? 'Ứng dụng không lưu dữ liệu cá nhân nào của khách hàng này.' : null,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        Mail::to($recipient['email'])->send(new CustomerDataExportMail(
            shopName: $recipient['name'],
            customerId: (string) $subject->customerId,
            dataRequestId: $request->data_request_id,
            hasData: $data !== [],
            json: $json,
        ));

        Log::info('shopify.gdpr.data_request.sent', [
            'shop' => $this->domain,
            'customer_id' => $subject->customerId,
            'sources_with_data' => array_keys($data),
        ]);

        // Lưu tóm tắt — KHÔNG lưu nội dung dữ liệu hay email đầy đủ vào sổ
        return [
            'sources_with_data' => array_keys($data),
            'emailed_to' => self::mask($recipient['email']),
        ];
    }

    /** Email liên hệ của shop (ưu tiên contact_email, rồi email chủ shop). */
    private function recipient(): array
    {
        $profile = ShopProfile::where('myshopify_domain', $this->domain)->first(['name', 'contact_email', 'email']);
        $email = $profile?->contact_email ?: $profile?->email;

        if (! $email) {
            // Không có địa chỉ gửi: thử lại vô ích nếu hồ sơ không tồn tại → vẫn ném lỗi để ghi "failed"
            // vào sổ và hiện trong danh sách quá hạn → người vận hành xử lý tay trước hạn 30 ngày.
            throw new RuntimeException('Không có email liên hệ của shop để gửi dữ liệu GDPR');
        }

        return ['email' => $email, 'name' => $profile->name ?: $this->domain];
    }

    /** "owner@shop.com" → "o***@shop.com" */
    private static function mask(string $email): string
    {
        [$user, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($user, 0, 1).'***@'.$domain;
    }
}

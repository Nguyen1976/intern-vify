<?php

namespace Tests\Feature;

use App\Gdpr\CustomerDataSource;
use App\Gdpr\GdprSubject;
use App\Jobs\Webhooks\CustomersDataRequestJob;
use App\Mail\CustomerDataExportMail;
use App\Models\GdprRequest;
use App\Models\ShopProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * customers/data_request: gom dữ liệu khách từ mọi nguồn → JSON → email chủ shop; ghi sổ gdpr_requests;
 * chạy lại không gửi 2 lần; không có email thì ghi failed.
 */
class CustomersDataRequestTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private const SHOP = 'shop-a.myshopify.com';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        Mail::fake();

        $shop = $this->makeShop(self::SHOP);
        ShopProfile::create([
            'user_id' => $shop->id, 'shopify_shop_id' => 'gid://shopify/Shop/1', 'name' => 'Cửa hàng A',
            'email' => 'owner@shop-a.test', 'contact_email' => 'support@shop-a.test',
            'myshopify_domain' => self::SHOP, 'currency_code' => 'VND', 'iana_timezone' => 'UTC',
        ]);
    }

    /** Payload đúng dạng Shopify gửi cho customers/data_request. */
    private function payload(): array
    {
        return [
            'shop_id' => 1,
            'shop_domain' => self::SHOP,
            'orders_requested' => [299938, 280263],
            'customer' => ['id' => 191167, 'email' => 'john@example.com', 'phone' => '555-625-1199'],
            'data_request' => ['id' => 9999],
        ];
    }

    private function sendWebhook(string $webhookId = 'wh-dr-1')
    {
        $raw = json_encode($this->payload());

        return $this->call('POST', '/webhooks/customers/data_request', [], [], [], [
            'HTTP_X_SHOPIFY_TOPIC' => 'customers/data_request',
            'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $raw, $this->apiSecret, true)),
            'HTTP_X_SHOPIFY_SHOP_DOMAIN' => self::SHOP,
            'HTTP_X_SHOPIFY_WEBHOOK_ID' => $webhookId,
            'CONTENT_TYPE' => 'application/json',
        ], $raw);
    }

    /** Đọc nội dung file JSON đính kèm trong email. */
    private function readAttachment(CustomerDataExportMail $mail): string
    {
        $content = null;
        $mail->attachments()[0]->attachWith(fn () => null, function ($data) use (&$content) {
            $content = $data();
        });

        return $content;
    }

    public function test_emails_json_export_to_shop_contact_email_and_logs_request(): void
    {
        $this->sendWebhook()->assertOk();

        Mail::assertSent(CustomerDataExportMail::class, function (CustomerDataExportMail $mail) {
            $json = json_decode($this->readAttachment($mail), true);

            return $mail->hasTo('support@shop-a.test')   // email LIÊN HỆ, không phải email chủ shop
                && $mail->customerId === '191167'
                && $json['request']['data_request_id'] === '9999'
                && $json['request']['orders_requested'] === ['299938', '280263']
                && $json['has_data'] === false;          // app chưa lưu dữ liệu khách
        });

        $request = GdprRequest::firstWhere('webhook_id', 'wh-dr-1');
        $this->assertSame(GdprRequest::STATUS_COMPLETED, $request->status);
        $this->assertSame('191167', $request->shopify_customer_id);
        $this->assertSame('s***@shop-a.test', $request->result['emailed_to']);
        $this->assertTrue($request->due_at->equalTo($request->received_at->copy()->addDays(30)));
    }

    public function test_request_log_never_stores_customer_email_or_phone(): void
    {
        $this->sendWebhook()->assertOk();

        $row = json_encode(GdprRequest::first()->getAttributes());
        $this->assertStringNotContainsString('john@example.com', $row);
        $this->assertStringNotContainsString('555-625-1199', $row);
    }

    public function test_rerun_does_not_send_twice(): void
    {
        $this->sendWebhook()->assertOk();
        // Queue retry chạy lại cùng job (cổng chặn trùng nên gọi thẳng job)
        CustomersDataRequestJob::dispatchSync(self::SHOP, json_decode(json_encode($this->payload())), 'wh-dr-1');

        Mail::assertSentCount(1);
        $this->assertSame(1, GdprRequest::count());
    }

    public function test_includes_data_from_sources_that_hold_customer_data(): void
    {
        // Giả lập tương lai: app có thêm bảng lưu ghi chú của khách
        $this->app->bind('test.notes_source', fn () => new class implements CustomerDataSource
        {
            public function name(): string
            {
                return 'customer_notes';
            }

            public function exportCustomer(GdprSubject $s): array
            {
                return $s->customerId === '191167' ? [['note' => 'Khách VIP']] : [];
            }

            public function redactCustomer(GdprSubject $s): int
            {
                return 0;
            }

            public function redactShop(GdprSubject $s): int
            {
                return 0;
            }
        });
        config(['gdpr.sources' => [...config('gdpr.sources'), 'test.notes_source']]);

        $this->sendWebhook()->assertOk();

        Mail::assertSent(CustomerDataExportMail::class, function (CustomerDataExportMail $mail) {
            $json = json_decode($this->readAttachment($mail), true);

            return $mail->hasData && $json['data']['customer_notes'] === [['note' => 'Khách VIP']];
        });
        $this->assertSame(['customer_notes'], GdprRequest::first()->result['sources_with_data']);
    }

    public function test_missing_contact_email_marks_request_failed(): void
    {
        ShopProfile::query()->update(['contact_email' => null, 'email' => null]);

        try {
            CustomersDataRequestJob::dispatchSync(self::SHOP, json_decode(json_encode($this->payload())), 'wh-dr-2');
            $this->fail('phải ném lỗi để queue thử lại');
        } catch (RuntimeException) {
        }

        Mail::assertNothingSent();
        $request = GdprRequest::firstWhere('webhook_id', 'wh-dr-2');
        $this->assertSame(GdprRequest::STATUS_FAILED, $request->status);
        $this->assertStringContainsString('email', $request->error);
    }
}

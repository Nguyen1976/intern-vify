<?php

namespace Tests\Feature;

use App\Jobs\AppUninstalledJob;
use App\Jobs\Concerns\RetriesWebhookJob;
use App\Webhooks\WebhookTopics;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use RuntimeException;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * Cổng webhook POST /webhooks/{topic}:
 * HMAC sai → 401; topic lạ → 404; URL ≠ header → 400; shop trong body ≠ header → 400;
 * hợp lệ → 200 + đúng 1 job; gửi lại cùng webhook_id → 200 nhưng không chạy lại;
 * dispatch lỗi → 500 và rollback (Shopify retry sẽ xử lý được).
 */
class WebhookGatewayTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private const SHOP = 'shop-a.myshopify.com';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        Bus::fake(); // không chạy job thật, chỉ ghi nhận job nào được dispatch
    }

    /**
     * Gửi webhook giống Shopify: body JSON + chữ ký HMAC-SHA256 (base64) của body bằng api_secret.
     * $headers ghi đè từng header để tạo các tình huống sai.
     */
    private function sendWebhook(string $uriTopic, array $body = [], array $headers = [], ?string $secret = null)
    {
        $raw = json_encode($body ?: ['myshopify_domain' => self::SHOP]);

        $headers = array_merge([
            'X-Shopify-Topic' => $uriTopic,
            'X-Shopify-Hmac-Sha256' => base64_encode(hash_hmac('sha256', $raw, $secret ?? $this->apiSecret, true)),
            'X-Shopify-Shop-Domain' => self::SHOP,
            'X-Shopify-Webhook-Id' => 'wh-1',
            'Content-Type' => 'application/json',
        ], $headers);

        // call() với body thô: HMAC phải tính trên đúng chuỗi byte Shopify gửi
        $server = [];
        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }
        $server['CONTENT_TYPE'] = $headers['Content-Type'];

        return $this->call('POST', "/webhooks/{$uriTopic}", [], [], [], $server, $raw);
    }

    public function test_valid_webhook_is_recorded_and_queued(): void
    {
        $this->sendWebhook('app/uninstalled')->assertOk();

        $this->assertDatabaseHas('webhook_receipts', [
            'webhook_id' => 'wh-1',
            'topic' => 'app/uninstalled',
            'shop_domain' => self::SHOP,
        ]);
        Bus::assertDispatchedTimes(AppUninstalledJob::class, 1);
    }

    public function test_invalid_hmac_is_rejected_with_401(): void
    {
        $this->sendWebhook('app/uninstalled', secret: 'wrong-secret')->assertStatus(401);

        $this->assertDatabaseCount('webhook_receipts', 0);
        Bus::assertNothingDispatched();
    }

    public function test_unknown_topic_is_rejected_with_404(): void
    {
        // products/create: app không đăng ký (orders/* đã có từ US5 nên không dùng làm ví dụ được nữa)
        $this->sendWebhook('products/create')->assertNotFound();

        Bus::assertNothingDispatched();
    }

    public function test_malformed_topic_path_is_rejected_with_404(): void
    {
        // dạng cũ của package: không khớp regex [a-z_]+/[a-z_]+
        $this->call('POST', '/webhook/app-uninstalled')->assertNotFound();
        $this->call('POST', '/webhooks/app-uninstalled')->assertNotFound();
    }

    public function test_topic_mismatch_between_url_and_header_is_rejected_with_400(): void
    {
        $this->sendWebhook('app/uninstalled', headers: ['X-Shopify-Topic' => 'shop/update'])
            ->assertStatus(400);

        Bus::assertNothingDispatched();
    }

    public function test_missing_webhook_id_is_rejected_with_400(): void
    {
        $this->sendWebhook('app/uninstalled', headers: ['X-Shopify-Webhook-Id' => ''])
            ->assertStatus(400);
    }

    public function test_shop_in_signed_body_must_match_shop_header(): void
    {
        // Webhook thật của shop A nhưng header bị đổi sang shop B → HMAC vẫn đúng, phải chặn bằng body.
        // Trả 200 (đã nhận) nhưng KHÔNG xử lý gì — không phải 4xx (xem controller bước 3b).
        $this->sendWebhook(
            'app/uninstalled',
            body: ['myshopify_domain' => self::SHOP],
            headers: ['X-Shopify-Shop-Domain' => 'victim.myshopify.com'],
        )->assertOk()->assertSee('Ignored');

        $this->assertDatabaseCount('webhook_receipts', 0);
        Bus::assertNothingDispatched();
    }

    public function test_shopify_sample_gdpr_payload_with_placeholder_shop_is_acknowledged(): void
    {
        // `shopify app webhook trigger` / bài kiểm tra review App Store: shop_domain là chuỗi mẫu
        $this->sendWebhook(
            'shop/redact',
            body: ['shop_id' => 954889, 'shop_domain' => '{shop}.myshopify.com'],
            headers: ['X-Shopify-Shop-Domain' => 'shop.myshopify.com'],
        )->assertOk();

        Bus::assertNothingDispatched();
        $this->assertDatabaseCount('webhook_receipts', 0);
    }

    public function test_redelivered_webhook_returns_200_without_dispatching_again(): void
    {
        $this->sendWebhook('app/uninstalled')->assertOk()->assertSee('Queued.');
        $this->sendWebhook('app/uninstalled')->assertOk()->assertSee('Duplicate, ignored.');

        $this->assertDatabaseCount('webhook_receipts', 1);
        Bus::assertDispatchedTimes(AppUninstalledJob::class, 1);
    }

    public function test_dispatch_failure_rolls_back_receipt_and_returns_500(): void
    {
        // Giả lập queue sập: dispatch ném lỗi bên trong transaction
        Bus::shouldReceive('dispatch')->andThrow(new RuntimeException('queue down'));

        $this->sendWebhook('app/uninstalled')->assertStatus(500);

        // Rollback: không còn receipt → lần Shopify gửi lại sẽ KHÔNG bị coi là trùng
        $this->assertDatabaseCount('webhook_receipts', 0);
    }

    public function test_toml_subscriptions_match_allowlist(): void
    {
        // shopify.app.toml (gốc repo) và WebhookTopics::MAP phải khớp 1-1:
        // - topic có trong toml mà thiếu trong MAP → Shopify gửi tới, mình trả 404 → retry, có thể bị xoá subscription
        // - topic có trong MAP mà thiếu trong toml → Shopify không bao giờ gửi, code chết
        $toml = file_get_contents(base_path('../../shopify.app.toml'));

        preg_match_all(
            '/(?:compliance_topics|topics)\s*=\s*\[\s*"([^"]+)"\s*\]\s*\n\s*uri\s*=\s*"([^"]+)"/',
            $toml,
            $matches,
            PREG_SET_ORDER,
        );

        $declared = [];
        foreach ($matches as [, $topic, $uri]) {
            $this->assertSame("/webhooks/{$topic}", $uri, "uri của {$topic} phải là /webhooks/{$topic}");
            $declared[] = $topic;
        }

        $this->assertEqualsCanonicalizing(array_keys(WebhookTopics::MAP), $declared);
    }

    public function test_every_allowlisted_topic_maps_to_an_existing_queued_job(): void
    {
        // Bắt lỗi "thêm topic vào MAP nhưng quên tạo class" ngay khi chạy test, không đợi webhook thật tới
        foreach (WebhookTopics::MAP as $topic => $job) {
            $this->assertMatchesRegularExpression('#^[a-z_]+/[a-z_]+$#', $topic, "Topic sai định dạng: {$topic}");
            $this->assertTrue(class_exists($job), "Thiếu class job cho {$topic}: {$job}");
            $this->assertTrue(is_subclass_of($job, ShouldQueue::class), "{$job} phải implements ShouldQueue");
            // Sau khi trả 200, Shopify không gửi lại nữa → job bắt buộc phải tự retry
            $this->assertContains(RetriesWebhookJob::class, class_uses_recursive($job), "{$job} phải use RetriesWebhookJob");
        }
    }
}

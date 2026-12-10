<?php

namespace Tests\Feature;

use App\Billing\Plan;
use App\Billing\PlanSource;
use App\Billing\ShopifyBilling;
use App\Billing\ShopifyPlanSync;
use App\Billing\ShopPlans;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\Concerns\InteractsWithShopify;
use Tests\TestCase;

/**
 * US2 · BE-6: POST /api/billing/subscribe — tạo charge (Billing API) / về Free.
 * Shopify được giả lập ở ShopifyBilling::request(): ghi lại mọi mutation đã gửi.
 */
class BillingSubscribeTest extends TestCase
{
    use InteractsWithShopify, RefreshDatabase;

    private const SHOP = 'shop-a.myshopify.com';

    private User $shop;

    /** @var list<array{query: string, variables: array}> */
    private array $sent = [];

    private array $nextResponse = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShopifyConfig();
        $this->shop = $this->makeShop(self::SHOP);
        config([
            'plans.allow_manual_override' => false,
            'plans.test_charges' => true,
            'plans.billing.app_handle' => 'my-app',
        ]);
        $this->fakeShopifySubscriptions([]); // sync sau khi huỷ → Shopify báo không còn subscription

        $billing = Mockery::mock(ShopifyBilling::class, [app(ShopPlans::class), app(ShopifyPlanSync::class)])
            ->makePartial()->shouldAllowMockingProtectedMethods();
        $billing->shouldReceive('request')->andReturnUsing(function ($shop, $query, $variables = []) {
            $this->sent[] = ['query' => $query, 'variables' => $variables];

            return $this->nextResponse;
        });
        $this->app->instance(ShopifyBilling::class, $billing);
    }

    private function subscribe(array $body)
    {
        return $this->withHeaders([
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$this->sessionToken(self::SHOP),
        ])->post('/api/billing/subscribe', $body);
    }

    private function created(string $url = 'https://shop-a.myshopify.com/admin/charges/1/confirm'): array
    {
        return ['data' => ['appSubscriptionCreate' => [
            'userErrors' => [],
            'confirmationUrl' => $url,
            'appSubscription' => ['id' => 'gid://shopify/AppSubscription/5', 'status' => 'PENDING'],
        ]]];
    }

    public function test_paid_plan_creates_charge_from_config_and_returns_confirmation_url(): void
    {
        $this->nextResponse = $this->created('https://shop-a.myshopify.com/admin/charges/1/confirm');

        $this->subscribe(['plan' => 'pro'])
            ->assertOk()
            ->assertExactJson(['data' => ['confirmation_url' => 'https://shop-a.myshopify.com/admin/charges/1/confirm']]);

        $vars = $this->sent[0]['variables'];
        $this->assertStringContainsString('appSubscriptionCreate', $this->sent[0]['query']);
        $this->assertSame('Pro', $vars['name']);
        $this->assertTrue($vars['test']);
        $this->assertSame('https://admin.shopify.com/store/shop-a/apps/my-app/billing', $vars['returnUrl']);
        $this->assertSame(
            ['price' => ['amount' => 29.99, 'currencyCode' => 'USD'], 'interval' => 'EVERY_30_DAYS'],
            $vars['lineItems'][0]['plan']['appRecurringPricingDetails'],
        );
    }

    public function test_charge_is_not_marked_test_in_production(): void
    {
        config(['plans.test_charges' => false]);
        $this->nextResponse = $this->created();

        $this->subscribe(['plan' => 'starter'])->assertOk();

        $this->assertFalse($this->sent[0]['variables']['test']);
    }

    public function test_creating_charge_does_not_change_plan_until_approved(): void
    {
        $this->nextResponse = $this->created();

        $this->subscribe(['plan' => 'enterprise'])->assertOk();

        $this->assertSame(Plan::Free, app(ShopPlans::class)->current($this->shop));
    }

    public function test_choosing_free_cancels_current_subscription(): void
    {
        app(ShopPlans::class)->set($this->shop, Plan::Starter, PlanSource::Shopify, ['shopify_subscription_id' => 'gid://shopify/AppSubscription/9']);
        $this->nextResponse = ['data' => ['appSubscriptionCancel' => [
            'userErrors' => [], 'appSubscription' => ['id' => 'gid://shopify/AppSubscription/9', 'status' => 'CANCELLED'],
        ]]];

        $this->subscribe(['plan' => 'free'])->assertOk()->assertExactJson(['data' => ['plan' => 'free']]);

        $this->assertStringContainsString('appSubscriptionCancel', $this->sent[0]['query']);
        $this->assertSame(['id' => 'gid://shopify/AppSubscription/9'], $this->sent[0]['variables']);
        $this->assertSame(Plan::Free, app(ShopPlans::class)->current($this->shop));
    }

    public function test_same_plan_is_rejected(): void
    {
        $this->subscribe(['plan' => 'free'])->assertStatus(422)->assertJsonPath('code', 'already_on_plan');
        $this->assertSame([], $this->sent);
    }

    public function test_unknown_plan_is_a_validation_error(): void
    {
        $this->subscribe(['plan' => 'gold'])->assertStatus(422)->assertJsonValidationErrors('plan');
        $this->assertSame([], $this->sent);
    }

    public function test_shopify_user_errors_become_502(): void
    {
        $this->nextResponse = ['data' => ['appSubscriptionCreate' => [
            'userErrors' => [['field' => ['returnUrl'], 'message' => 'Return url is invalid']],
            'confirmationUrl' => null, 'appSubscription' => null,
        ]]];

        $this->subscribe(['plan' => 'pro'])->assertStatus(502)->assertJsonPath('code', 'shopify_billing_failed');
    }

    public function test_requires_admin_session_token(): void
    {
        $this->postJson('/api/billing/subscribe', ['plan' => 'pro'])->assertUnauthorized();
    }

    public function test_app_handle_is_looked_up_once_when_not_configured(): void
    {
        config(['plans.billing.app_handle' => null]);
        $this->nextResponse = ['data' => ['currentAppInstallation' => ['app' => ['handle' => 'looked-up']]]];
        $billing = app(ShopifyBilling::class);

        $this->assertSame('https://admin.shopify.com/store/shop-a/apps/looked-up/billing', $billing->returnUrl($this->shop));
        $billing->returnUrl($this->shop);

        $this->assertCount(1, $this->sent, 'Handle đã cache → không hỏi lại');
    }

    /** US2 · BE-9: duyệt xong quay về đúng trang /billing của app (FE bắt charge_id để làm mới gói). */
    public function test_return_url_points_to_billing_page_and_normalizes_path(): void
    {
        $billing = app(ShopifyBilling::class);

        $this->assertSame('https://admin.shopify.com/store/shop-a/apps/my-app/billing', $billing->returnUrl($this->shop));

        config(['plans.billing.return_path' => 'billing']);
        $this->assertSame('https://admin.shopify.com/store/shop-a/apps/my-app/billing', $billing->returnUrl($this->shop));

        config(['plans.billing.return_path' => '']);
        $this->assertSame('https://admin.shopify.com/store/shop-a/apps/my-app', $billing->returnUrl($this->shop));
    }
}

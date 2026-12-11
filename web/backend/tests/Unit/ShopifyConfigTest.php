<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Tiêu chí: thống nhất một phiên bản Shopify API; scopes tối thiểu, không có quyền đọc mở rộng.
 */
class ShopifyConfigTest extends TestCase
{
    private const REQUIRED_SCOPES = [
        'read_orders', 'write_orders', 'write_order_edits', 'read_products', 'read_customers', 'read_inventory',
        // US5 BE-2: bắt buộc để nhận webhook fulfillment_orders/placed_on_hold + hold_released (giữ/nhả giao hàng)
        'read_merchant_managed_fulfillment_orders',
    ];

    private function appToml(): string
    {
        return (string) file_get_contents(base_path('../../shopify.app.toml'));
    }

    private function scopes(string $csv): array
    {
        $list = array_filter(array_map('trim', explode(',', $csv)));
        sort($list);

        return array_values($list);
    }

    public function test_single_api_version_across_config_env_and_app_toml(): void
    {
        preg_match('/^\s*api_version\s*=\s*"([^"]+)"/m', $this->appToml(), $m);
        $tomlVersion = $m[1] ?? null;

        $this->assertNotNull($tomlVersion, 'shopify.app.toml thiếu webhooks.api_version');
        $this->assertSame($tomlVersion, config('shopify-app.api_version'));

        $defaultInConfig = preg_match("/'api_version' => env\('SHOPIFY_API_VERSION', '([^']+)'\)/", file_get_contents(config_path('shopify-app.php')), $d) ? $d[1] : null;
        $this->assertSame($tomlVersion, $defaultInConfig, 'Giá trị mặc định trong config phải trùng app.toml');

        preg_match('/^SHOPIFY_API_VERSION=(.+)$/m', file_get_contents(base_path('.env.example')), $e);
        $this->assertSame($tomlVersion, trim($e[1] ?? ''), '.env.example phải trùng app.toml');
    }

    public function test_no_other_api_version_is_hardcoded_in_app_code(): void
    {
        $files = array_merge(
            glob(app_path('{,*/,*/*/,*/*/*/}*.php'), GLOB_BRACE),
            glob(base_path('routes/*.php')),
        );

        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression('/\b20\d\d-(01|04|07|10)\b/', file_get_contents($file), "{$file} hardcode phiên bản API");
        }
    }

    public function test_scopes_are_exactly_the_minimal_set(): void
    {
        $expected = self::REQUIRED_SCOPES;
        sort($expected);

        preg_match('/^\s*scopes\s*=\s*"([^"]*)"/m', $this->appToml(), $m);
        $this->assertSame($expected, $this->scopes($m[1] ?? ''), 'shopify.app.toml');

        $this->assertSame($expected, $this->scopes(config('shopify-app.api_scopes')), 'config/shopify-app.php');

        preg_match('/^SHOPIFY_API_SCOPES=(.+)$/m', file_get_contents(base_path('.env.example')), $e);
        $this->assertSame($expected, $this->scopes($e[1] ?? ''), '.env.example');
    }

    public function test_no_extended_read_scopes(): void
    {
        $this->assertStringNotContainsString('read_all_orders', $this->appToml());
        $this->assertStringNotContainsString('read_all_orders', (string) config('shopify-app.api_scopes'));
    }
}

<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\ShopCache;
use Tests\TestCase;

/**
 * ShopCache: cache tách riêng từng shop, flush() một shop không đụng shop khác.
 */
class ShopCacheTest extends TestCase
{
    private const A = 'shop-a.myshopify.com';

    private const B = 'shop-b.myshopify.com';

    public function test_remember_calls_callback_once_then_serves_from_cache(): void
    {
        $calls = 0;
        $fetch = function () use (&$calls) {
            $calls++;

            return ['title' => 'Áo'];
        };

        $this->assertSame(['title' => 'Áo'], ShopCache::remember(self::A, 'products:first', 60, $fetch));
        $this->assertSame(['title' => 'Áo'], ShopCache::remember(self::A, 'products:first', 60, $fetch));
        $this->assertSame(1, $calls);
    }

    public function test_same_key_is_isolated_between_shops(): void
    {
        ShopCache::put(self::A, 'plan', 'pro', 60);
        ShopCache::put(self::B, 'plan', 'free', 60);

        $this->assertSame('pro', ShopCache::get(self::A, 'plan'));
        $this->assertSame('free', ShopCache::get(self::B, 'plan'));
    }

    public function test_flush_clears_only_that_shop(): void
    {
        ShopCache::put(self::A, 'plan', 'pro', 60);
        ShopCache::put(self::A, 'products:first', ['x'], 60);
        ShopCache::put(self::B, 'plan', 'free', 60);

        ShopCache::flush(self::A);

        $this->assertNull(ShopCache::get(self::A, 'plan'));
        $this->assertNull(ShopCache::get(self::A, 'products:first'));
        $this->assertSame('free', ShopCache::get(self::B, 'plan'));
    }

    public function test_flush_twice_and_new_writes_after_flush_work(): void
    {
        ShopCache::put(self::A, 'plan', 'pro', 60);
        ShopCache::flush(self::A);
        ShopCache::flush(self::A);

        ShopCache::put(self::A, 'plan', 'basic', 60); // cài lại app → cache mới dùng bình thường
        $this->assertSame('basic', ShopCache::get(self::A, 'plan'));
    }

    public function test_shop_domain_is_case_insensitive(): void
    {
        ShopCache::put('SHOP-A.myshopify.com', 'plan', 'pro', 60);

        $this->assertSame('pro', ShopCache::get(self::A, 'plan'));
    }

    // ---- US1: chỉ cache dữ liệu thuần, không cache object kết nối ----------------------------

    public function test_plain_data_is_accepted(): void
    {
        $value = ['nodes' => [['id' => 'gid://shopify/Product/1', 'price' => 1.5, 'active' => true, 'tag' => null]], 'count' => 1];
        ShopCache::put(self::A, 'plain', $value, 60);

        $this->assertSame($value, ShopCache::get(self::A, 'plain'));
    }

    public function test_put_rejects_objects(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('stdClass');

        ShopCache::put(self::A, 'shop', new \stdClass, 60);
    }

    public function test_put_rejects_objects_nested_in_arrays(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"shop[data][user]"');

        ShopCache::put(self::A, 'shop', ['data' => ['user' => new User]], 60);
    }

    public function test_remember_rejects_objects_and_caches_nothing(): void
    {
        try {
            ShopCache::remember(self::A, 'client', 60, fn () => new \ArrayObject(['token' => 'x']));
            $this->fail('Phải ném InvalidArgumentException');
        } catch (\InvalidArgumentException) {
            // ok
        }

        $this->assertNull(ShopCache::get(self::A, 'client'));
    }

    public function test_closures_are_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ShopCache::put(self::A, 'fn', ['cb' => fn () => 1], 60);
    }
}

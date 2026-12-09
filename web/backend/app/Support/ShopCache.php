<?php

namespace App\Support;

use Closure;
use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Cache theo từng shop — MỌI dữ liệu cache gắn với một shop phải đi qua đây,
 * để khi shop gỡ app (app/uninstalled) chỉ cần flush($shop) là xoá sạch.
 *
 * Vấn đề: CACHE_STORE=database không có "cache tags" (chỉ redis/memcached/array có),
 * nên không thể ra lệnh "xoá mọi key bắt đầu bằng shop A".
 *
 * Cách giải: namespace có số phiên bản.
 *   key thật = "shop:{domain}:v{version}:{key}"
 *   flush()  = tăng version lên 1  → mọi key cũ không bao giờ được đọc lại nữa
 *              (chúng nằm trong store cho tới khi hết TTL rồi tự bị dọn).
 * Ưu điểm: flush là O(1), chạy được với mọi cache store, không cần biết có những key nào.
 *
 * Shop định danh bằng domain (vd "abc.myshopify.com"), không dùng id: job webhook chỉ có domain,
 * và lúc uninstall bản ghi shop có thể đã bị soft-delete.
 */
final class ShopCache
{
    public static function remember(string $shop, string $key, DateTimeInterface|DateInterval|int $ttl, Closure $callback): mixed
    {
        return Cache::remember(self::key($shop, $key), $ttl, $callback);
    }

    public static function get(string $shop, string $key, mixed $default = null): mixed
    {
        return Cache::get(self::key($shop, $key), $default);
    }

    public static function put(string $shop, string $key, mixed $value, DateTimeInterface|DateInterval|int $ttl): void
    {
        Cache::put(self::key($shop, $key), $value, $ttl);
    }

    public static function forget(string $shop, string $key): void
    {
        Cache::forget(self::key($shop, $key));
    }

    /** Vô hiệu hoá TOÀN BỘ cache của một shop (dùng khi uninstall, shop/redact...). */
    public static function flush(string $shop): void
    {
        $versionKey = self::versionKey($shop);

        // add() chỉ ghi khi key chưa có → đảm bảo có giá trị để increment (một số store
        // không increment được key chưa tồn tại). Lần đầu: 1 → increment → 2.
        Cache::add($versionKey, 1);
        Cache::increment($versionKey);
    }

    private static function key(string $shop, string $key): string
    {
        return 'shop:'.self::normalize($shop).':v'.self::version($shop).':'.$key;
    }

    private static function version(string $shop): int
    {
        // forever: số phiên bản không được hết hạn, nếu không key cũ có thể "sống lại" (quay về v1).
        return (int) Cache::rememberForever(self::versionKey($shop), fn () => 1);
    }

    private static function versionKey(string $shop): string
    {
        return 'shop:'.self::normalize($shop).':cache_version';
    }

    private static function normalize(string $shop): string
    {
        return strtolower(trim($shop));
    }
}

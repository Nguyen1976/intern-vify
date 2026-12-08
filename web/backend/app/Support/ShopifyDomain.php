<?php

namespace App\Support;

/**
 * Chuẩn hoá + kiểm tra tên miền shop. Chỉ chấp nhận đúng dạng <handle>.myshopify.com.
 */
final class ShopifyDomain
{
    private const PATTERN = '/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/';

    /** Trả về tên miền đã chuẩn hoá, hoặc null nếu không hợp lệ. */
    public static function normalize(mixed $input): ?string
    {
        if (! is_string($input)) {
            return null;
        }

        $shop = strtolower(trim($input));
        $shop = preg_replace('#^https?://#', '', $shop);
        $shop = rtrim($shop, '/');

        // Cho phép người dùng chỉ nhập phần handle: "my-store" -> "my-store.myshopify.com"
        if (preg_match('/^[a-z0-9][a-z0-9-]*$/', $shop)) {
            $shop .= '.myshopify.com';
        }

        return preg_match(self::PATTERN, $shop) ? $shop : null;
    }
}

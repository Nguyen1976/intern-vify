<?php

namespace App\Http\Middleware\Concerns;

use App\Models\User;
use Illuminate\Http\Request;
use LogicException;

/**
 * Lấy shop của request cho cả 2 loại API:
 *   Storefront (/api/storefront/*): verify.storefront đặt sẵn attribute 'storefront.shop' (từ claim dest)
 *   Admin (/api/*):                 verify.shopify đăng nhập shop → $request->user()
 * Không bao giờ lấy shop từ tham số request.
 */
trait ResolvesCurrentShop
{
    protected function currentShop(Request $request): User
    {
        $shop = $request->attributes->get('storefront.shop') ?? $request->user();

        if (! $shop instanceof User) {
            // Lỗi cấu hình route (middleware gói đặt trước middleware xác thực) — báo to, không cho qua.
            throw new LogicException('Middleware hạn mức gói phải chạy SAU verify.shopify / verify.storefront.');
        }

        return $shop;
    }
}

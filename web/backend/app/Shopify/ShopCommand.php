<?php

namespace App\Shopify;

use LogicException;
use Osiset\ShopifyApp\Contracts\Objects\Values\PlanId as PlanIdValue;
use Osiset\ShopifyApp\Contracts\Objects\Values\ShopId as ShopIdValue;
use Osiset\ShopifyApp\Storage\Commands\Shop as PackageShopCommand;

/**
 * Lệnh ghi bản ghi shop (users) của package, BỎ phần billing cũ của package (US2 · BE-8).
 *
 * App không còn bảng plans/charges/cột users.plan_id: gói duy nhất là shop_plans + config/plans.php
 * (US2: "loại bỏ bảng định nghĩa gói trùng lặp"). Các hàm của package còn đụng tới chúng:
 *   clean()       — gỡ app: bản gốc ghi plan_id = null      → lỗi SQL vì cột không còn
 *   softDelete()  — gỡ app: bản gốc xoá $shop->charges()     → lỗi SQL vì bảng không còn
 *   restore()     — cài lại: bản gốc khôi phục charges       → lỗi SQL vì bảng không còn
 *   setToPlan()   — chỉ billing của package dùng (đã tắt)    → báo lỗi rõ ràng nếu ai đó lỡ gọi
 * Đăng ký thay bản của package trong AppServiceProvider.
 */
class ShopCommand extends PackageShopCommand
{
    /** Như bản của package (xoá token khi gỡ app) nhưng không đụng cột plan_id. */
    public function clean(ShopIdValue $shopId): bool
    {
        $shop = $this->getShop($shopId);
        $shop->password = '';
        $shop->shopify_offline_refresh_token = null;
        $shop->shopify_offline_access_token_expires_at = null;
        $shop->shopify_offline_refresh_token_expires_at = null;

        return $shop->save();
    }

    /** Gỡ app: soft delete shop (bản gốc xoá charges trước). */
    public function softDelete(ShopIdValue $shopId): bool
    {
        return $this->getShop($shopId)->delete();
    }

    /** Cài lại: khôi phục shop đã soft delete (bản gốc khôi phục charges trước). */
    public function restore(ShopIdValue $shopId): bool
    {
        return $this->getShop($shopId, true)->restore();
    }

    public function setToPlan(ShopIdValue $shopId, PlanIdValue $planId): bool
    {
        throw new LogicException('Billing của package đã bỏ (US2) — gói của shop nằm ở shop_plans (App\Billing\ShopPlans).');
    }
}

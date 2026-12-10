<?php

namespace App\Gdpr\Sources;

use App\Gdpr\CustomerDataSource;
use App\Gdpr\GdprSubject;
use App\Models\ShopProfile;

/** shop_profiles: dữ liệu của CHỦ SHOP (email, địa chỉ thanh toán) — không có dữ liệu khách. */
class ShopProfileSource implements CustomerDataSource
{
    public function name(): string
    {
        return 'shop_profiles';
    }

    public function exportCustomer(GdprSubject $subject): array
    {
        return [];
    }

    public function redactCustomer(GdprSubject $subject): int
    {
        return 0;
    }

    public function redactShop(GdprSubject $subject): int
    {
        return ShopProfile::where('myshopify_domain', $subject->shopDomain)
            ->when($subject->shopUserId, fn ($q) => $q->orWhere('user_id', $subject->shopUserId))
            ->delete();
    }
}

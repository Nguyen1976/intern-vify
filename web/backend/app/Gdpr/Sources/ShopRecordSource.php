<?php

namespace App\Gdpr\Sources;

use App\Gdpr\CustomerDataSource;
use App\Gdpr\GdprSubject;
use App\Models\User;

/**
 * users (bản ghi shop của package: domain, token, charges...) — xoá CỨNG (forceDelete), không phải soft delete.
 * Đăng ký CUỐI CÙNG trong config: các nguồn khác cần shopUserId trước khi bản ghi này biến mất.
 */
class ShopRecordSource implements CustomerDataSource
{
    public function name(): string
    {
        return 'shop_record';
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
        $shop = User::withTrashed()->where('name', $subject->shopDomain)->first();

        if ($shop === null) {
            return 0;
        }

        $shop->charges()->withTrashed()->forceDelete(); // bảng charges của package (billing)
        $shop->forceDelete();

        return 1;
    }
}

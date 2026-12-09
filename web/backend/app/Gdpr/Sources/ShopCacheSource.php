<?php

namespace App\Gdpr\Sources;

use App\Gdpr\CustomerDataSource;
use App\Gdpr\GdprSubject;
use App\Support\ShopCache;

/** Cache theo shop (ShopCache): hiện chỉ có danh sách sản phẩm — không có dữ liệu khách. */
class ShopCacheSource implements CustomerDataSource
{
    public function name(): string
    {
        return 'cache';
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
        ShopCache::flush($subject->shopDomain);

        return 1;
    }
}

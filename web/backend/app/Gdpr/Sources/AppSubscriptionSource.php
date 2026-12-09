<?php

namespace App\Gdpr\Sources;

use App\Gdpr\CustomerDataSource;
use App\Gdpr\GdprSubject;
use App\Models\AppSubscription;

/** app_subscriptions: gói thu phí của shop — không có dữ liệu khách. */
class AppSubscriptionSource implements CustomerDataSource
{
    public function name(): string
    {
        return 'app_subscriptions';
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
        return $subject->shopUserId ? AppSubscription::where('user_id', $subject->shopUserId)->delete() : 0;
    }
}

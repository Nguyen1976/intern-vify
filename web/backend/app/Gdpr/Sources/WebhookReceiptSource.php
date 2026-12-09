<?php

namespace App\Gdpr\Sources;

use App\Gdpr\CustomerDataSource;
use App\Gdpr\GdprSubject;
use Illuminate\Support\Facades\DB;

/** webhook_receipts: sổ chống trùng webhook — chỉ có domain shop, không có dữ liệu khách. */
class WebhookReceiptSource implements CustomerDataSource
{
    public function name(): string
    {
        return 'webhook_receipts';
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
        return DB::table('webhook_receipts')->where('shop_domain', $subject->shopDomain)->delete();
    }
}

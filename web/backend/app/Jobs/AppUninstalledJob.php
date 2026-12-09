<?php

namespace App\Jobs;

use Osiset\ShopifyApp\Messaging\Jobs\AppUninstalledJob as BaseAppUninstalledJob;

/**
 * Xử lý webhook app/uninstalled — được ShopifyWebhookController dispatch từ POST /webhooks/app/uninstalled
 * (map trong App\Webhooks\WebhookTopics).
 */
class AppUninstalledJob extends BaseAppUninstalledJob
{
}

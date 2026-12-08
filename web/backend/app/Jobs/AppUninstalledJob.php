<?php

namespace App\Jobs;

use Osiset\ShopifyApp\Messaging\Jobs\AppUninstalledJob as BaseAppUninstalledJob;

/**
 * Nhận webhook app/uninstalled (route /webhook/app-uninstalled của package).
 */
class AppUninstalledJob extends BaseAppUninstalledJob
{
}

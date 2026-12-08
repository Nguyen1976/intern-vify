<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\ShopProfileSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Osiset\ShopifyApp\Contracts\ShopModel as IShopModel;

class SyncShopProfileJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public IShopModel $shop) {}

    public function handle(ShopProfileSyncService $service): void
    {
        /** @var User $shop */
        $shop = $this->shop;
        $service->sync($shop);
    }
}
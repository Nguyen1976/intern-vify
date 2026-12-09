<?php

namespace App\Jobs\Webhooks;

/**
 * Webhook app/scopes_update
 *
 * Merchant thay đổi quyền của app (payload: previous[], current[]) → lưu access_scopes hiện tại.
 *
 * TODO(bước 6): hiện mới là job KHUNG — nhận webhook, trả 200 cho Shopify, ghi log warning.
 */
class AppScopesUpdateJob extends WebhookJob
{
    public function handle(): void
    {
        $this->logNotImplemented('bước 6');
    }
}

<?php

namespace App\Jobs\Webhooks;

use App\Models\AppSubscription;
use App\Models\ShopProfile;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Webhook app_subscriptions/update — gói đăng ký của app đổi trạng thái
 * (merchant chấp nhận / từ chối / huỷ, hết hạn, bị đóng băng do không thanh toán...).
 *
 * Khác scopes_update / shop/update: ở đây LƯU THẲNG TỪ PAYLOAD (không hỏi lại GraphQL), vì
 *  - payload có admin_graphql_api_shop_id nằm trong body ĐÃ KÝ → đối chiếu được đúng shop (lớp 1);
 *  - payload có updated_at phía Shopify → bỏ được webhook tới trễ/sai thứ tự (lớp 2);
 *  - shop có thể đã gỡ app (gói chuyển CANCELLED khi gỡ) → không còn token để hỏi GraphQL.
 */
class AppSubscriptionsUpdateJob extends WebhookJob
{
    public function handle(): void
    {
        $sub = $this->data->app_subscription ?? null;

        if (! is_object($sub) || empty($sub->admin_graphql_api_id)) {
            // Payload sai cấu trúc: thử lại cũng vô ích → ghi log rồi thôi (không ném lỗi)
            Log::warning('shopify.subscription.invalid_payload', ['shop' => $this->domain, 'fields' => array_keys((array) $this->data)]);

            return;
        }

        // withTrashed: khi gỡ app Shopify huỷ gói → webhook có thể tới SAU app/uninstalled, vẫn phải ghi nhận
        $shop = User::withTrashed()->where('name', $this->domain)->first();

        if ($shop === null) {
            Log::info('shopify.subscription.ignored', ['shop' => $this->domain, 'reason' => 'unknown shop']);

            return;
        }

        // Lớp 1 — header shop không được ký, id shop trong body thì có → phải khớp hồ sơ shop
        $knownShopId = ShopProfile::where('user_id', $shop->id)->value('shopify_shop_id');
        if ($knownShopId !== null && $knownShopId !== ($sub->admin_graphql_api_shop_id ?? null)) {
            Log::warning('shopify.subscription.shop_mismatch', [
                'shop' => $this->domain,
                'expected' => $knownShopId,
                'got' => $sub->admin_graphql_api_shop_id ?? null,
            ]);

            return;
        }

        $updatedAt = self::toAppTime($sub->updated_at ?? null);

        DB::transaction(function () use ($shop, $sub, $updatedAt) {
            // lockForUpdate: 2 job cùng gói chạy song song thì job sau phải chờ job trước ghi xong
            $existing = AppSubscription::where('shopify_subscription_id', $sub->admin_graphql_api_id)
                ->lockForUpdate()
                ->first();

            // Lớp 2 — đã có bản MỚI HƠN hoặc bằng → webhook này là sự kiện cũ, bỏ qua
            if ($existing?->shopify_updated_at && $updatedAt && $existing->shopify_updated_at->gte($updatedAt)) {
                Log::info('shopify.subscription.stale_ignored', [
                    'shop' => $this->domain,
                    'subscription' => $sub->admin_graphql_api_id,
                    'stored_status' => $existing->status,
                    'incoming_status' => $sub->status ?? null,
                ]);

                return;
            }

            AppSubscription::updateOrCreate(
                ['shopify_subscription_id' => $sub->admin_graphql_api_id],
                [
                    'user_id' => $shop->id,
                    'name' => $sub->name ?? '',
                    'status' => strtoupper((string) ($sub->status ?? '')),
                    'currency' => $sub->currency ?? null,
                    'capped_amount' => $sub->capped_amount ?? null,
                    'shopify_created_at' => self::toAppTime($sub->created_at ?? null),
                    'shopify_updated_at' => $updatedAt,
                ],
            );

            Log::info('shopify.subscription.updated', [
                'shop' => $this->domain,
                'subscription' => $sub->admin_graphql_api_id,
                'status' => $sub->status ?? null,
            ]);
        });
    }

    /**
     * Shopify gửi thời gian kèm múi giờ của shop, vd "2026-12-09T10:00:00+07:00".
     * Cột timestamp lưu "Y-m-d H:i:s" KHÔNG kèm múi giờ → phải đổi về múi giờ app (UTC) trước khi lưu,
     * nếu không 10:00+07:00 bị lưu thành 10:00 rồi đọc lại thành 10:00 UTC (lệch 7 giờ)
     * và phép so sánh "bản nào mới hơn" ở trên sẽ sai.
     */
    private static function toAppTime(?string $value): ?Carbon
    {
        return $value ? Carbon::parse($value)->setTimezone(config('app.timezone')) : null;
    }
}

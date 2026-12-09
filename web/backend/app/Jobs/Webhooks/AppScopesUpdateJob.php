<?php

namespace App\Jobs\Webhooks;

use App\Models\User;
use App\Services\ShopProfileSyncService;
use Illuminate\Support\Facades\Log;

/**
 * Webhook app/scopes_update — merchant vừa thay đổi quyền cấp cho app
 * (chấp nhận thêm quyền mới khi app yêu cầu, hoặc bớt quyền tuỳ chọn).
 *
 * Payload có previous[] và current[], nhưng KHÔNG dùng `current` để lưu:
 *  - payload này không có tên shop để đối chiếu với header (bước 3b của cổng không áp dụng được),
 *    nên không tin tuyệt đối dữ liệu trong body;
 *  - webhook có thể tới trễ / sai thứ tự → `current` có thể đã cũ.
 * Thay vào đó HỎI LẠI SHOPIFY (nguồn sự thật) bằng token của shop rồi lưu kết quả.
 * Kẻ giả mạo header nhiều nhất chỉ khiến app đồng bộ lại một shop — vô hại.
 */
class AppScopesUpdateJob extends WebhookJob
{
    public function handle(ShopProfileSyncService $service): void
    {
        // Chỉ shop đang cài (không lấy shop đã soft-delete): đã gỡ thì không còn token để hỏi.
        $shop = User::where('name', $this->domain)->first();

        if ($shop === null) {
            Log::info('shopify.scopes_update.ignored', ['shop' => $this->domain, 'reason' => 'shop not installed']);

            return;
        }

        $profile = $this->releaseIfThrottled(fn () => $service->sync($shop));
        if ($profile === null) {
            return; // bị throttle → đã release, chạy lại sau
        }

        $granted = $profile->access_scopes ?? [];
        $missing = self::missingScopes($granted, self::requiredScopes());

        Log::info('shopify.scopes_update', [
            'shop' => $this->domain,
            'previous' => $this->data->previous ?? null,
            'granted' => $granted,
        ]);

        if ($missing !== []) {
            // App cần các quyền này để chạy đủ chức năng — cần merchant cấp lại (managed install sẽ hỏi khi mở app).
            Log::warning('shopify.scopes_update.missing_required', ['shop' => $this->domain, 'missing' => $missing]);
        }
    }

    /** Quyền app khai báo cần có (config shopify-app.api_scopes = SCOPES trong toml). */
    private static function requiredScopes(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) config('shopify-app.api_scopes')))));
    }

    /**
     * Quyền bắt buộc mà merchant chưa cấp.
     * write_X bao hàm read_X (Shopify cho phép đọc khi đã có quyền ghi).
     */
    public static function missingScopes(array $granted, array $required): array
    {
        $effective = $granted;
        foreach ($granted as $scope) {
            if (str_starts_with($scope, 'write_')) {
                $effective[] = 'read_'.substr($scope, 6);
            }
        }

        return array_values(array_diff($required, $effective));
    }
}

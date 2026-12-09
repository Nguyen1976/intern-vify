<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Webhooks\WebhookTopics;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cổng nhận MỌI webhook Shopify: POST /webhooks/{topic}  (vd /webhooks/app/uninstalled)
 *
 * Trước khi vào đây, middleware `auth.webhook` đã kiểm HMAC (sai → 401),
 * nên tới được hàm này nghĩa là request chắc chắn do Shopify gửi.
 *
 * Nhiệm vụ của controller CHỈ là: kiểm tra → ghi sổ chống trùng → đẩy job vào queue → trả 200.
 * Không xử lý nghiệp vụ ở đây, vì Shopify chỉ chờ tối đa 5 giây.
 *
 *   topic không có trong allowlist        → 404
 *   topic trên URL ≠ header X-Shopify-Topic → 400
 *   thiếu X-Shopify-Webhook-Id / body hỏng → 400
 *   shop trong body ≠ header shop          → 200 nhưng KHÔNG xử lý (bỏ qua, ghi log)
 *   webhook_id đã nhận rồi (Shopify gửi lại) → 200, không dispatch lại
 *   ghi sổ hoặc dispatch lỗi               → 500 (rollback cả hai → Shopify gửi lại sau)
 *   bình thường                            → 200
 */
class ShopifyWebhookController extends Controller
{
    public function __invoke(Request $request, string $topic): Response
    {
        // 1) Allowlist: chỉ topic mình khai báo mới có job xử lý.
        $jobClass = WebhookTopics::jobFor($topic);
        if ($jobClass === null) {
            return $this->reject($request, $topic, 404, 'Unknown webhook topic.');
        }

        // 2) URL và header phải nói cùng một topic. Chống việc dùng route của topic này
        //    để gửi payload của topic khác (HMAC chỉ ký phần body, KHÔNG ký URL).
        if ($request->header('X-Shopify-Topic') !== $topic) {
            return $this->reject($request, $topic, 400, 'Topic mismatch.');
        }

        // 3) Header + body bắt buộc.
        $webhookId = $request->header('X-Shopify-Webhook-Id');
        $shopDomain = $request->header('X-Shopify-Shop-Domain'); // auth.webhook đã đảm bảo có
        // Job của package nhận stdClass (object), nên decode KHÔNG truyền true.
        $payload = json_decode($request->getContent());

        if (! $webhookId || ! $payload instanceof \stdClass) {
            return $this->reject($request, $topic, 400, 'Missing webhook id or invalid payload.');
        }

        // 3b) Header shop KHÔNG được HMAC ký (app dùng 1 secret chung cho mọi shop),
        //     nên có thể bị đổi để "chĩa" 1 webhook thật sang shop khác.
        //     Body thì đã được ký → nếu body có tên shop, bắt buộc phải khớp header.
        //     (uninstalled/shop update: myshopify_domain; GDPR: shop_domain.
        //      Topic nào không có trường này thì bỏ qua bước kiểm tra.)
        //     Lệch → trả 200 nhưng KHÔNG dispatch job (không phải 4xx): HMAC đúng nghĩa là chính Shopify gửi,
        //     nên đây là payload mẫu/kiểm tra (CLI `webhook trigger` và bài kiểm tra tự động khi review
        //     App Store dùng shop mẫu như "{shop}.myshopify.com") hoặc header bị đổi. Cả hai trường hợp:
        //     không đụng dữ liệu nào, và trả 4xx chỉ khiến Shopify gửi lại vô ích / trượt review.
        $bodyShop = $payload->shop_domain ?? $payload->myshopify_domain ?? null;
        if ($bodyShop !== null && strcasecmp((string) $bodyShop, (string) $shopDomain) !== 0) {
            Log::warning('shopify.webhook.ignored', [
                'reason' => 'Shop domain mismatch.',
                'topic' => $topic,
                'shop' => $shopDomain,
                'body_shop' => $bodyShop,
                'webhook_id' => $webhookId,
            ]);

            return response('Ignored: shop mismatch.', 200);
        }

        // 4) Ghi sổ + dispatch trong CÙNG một transaction.
        //    QUEUE_CONNECTION=database → dispatch = INSERT vào bảng `jobs` của cùng Postgres,
        //    nên cả hai cùng commit hoặc cùng rollback (bảng `jobs` đóng vai outbox).
        //    Lưu ý: điều này chỉ đúng khi queue connection có after_commit=false.
        try {
            $isDuplicate = DB::transaction(function () use ($webhookId, $topic, $shopDomain, $jobClass, $payload) {
                $inserted = DB::table('webhook_receipts')->insertOrIgnore([
                    'webhook_id' => $webhookId,
                    'topic' => $topic,
                    'shop_domain' => $shopDomain,
                ]);

                if ($inserted === 0) {
                    return true; // UNIQUE(webhook_id) chặn → đã nhận trước đó
                }

                // Tham số thứ 3 (webhook id) dùng cho sổ gdpr_requests; job không khai báo thì PHP bỏ qua
                $jobClass::dispatch($shopDomain, $payload, $webhookId);

                return false;
            });
        } catch (Throwable $e) {
            // Rollback rồi: không có receipt, không có job → lần Shopify retry sẽ xử lý lại bình thường.
            report($e);

            return response('Webhook could not be queued.', 500);
        }

        Log::info('shopify.webhook', [
            'topic' => $topic,
            'shop' => $shopDomain,
            'webhook_id' => $webhookId,
            'duplicate' => $isDuplicate,
        ]);

        // Trả 200 cả khi trùng: Shopify chỉ cần biết "đã nhận", nếu trả lỗi nó sẽ gửi lại mãi.
        return response($isDuplicate ? 'Duplicate, ignored.' : 'Queued.', 200);
    }

    /**
     * Từ chối webhook + ghi log warning. Không có log thì một webhook bị 4xx biến mất không dấu vết:
     * Shopify retry rồi bỏ cuộc, phía mình không ai biết vì sao.
     * Chỉ log header định danh, KHÔNG log body (có thể chứa dữ liệu cá nhân của khách — GDPR).
     */
    private function reject(Request $request, string $topic, int $status, string $reason, array $extra = []): Response
    {
        Log::warning('shopify.webhook.rejected', [
            'status' => $status,
            'reason' => $reason,
            'topic' => $topic,
            'header_topic' => $request->header('X-Shopify-Topic'),
            'shop' => $request->header('X-Shopify-Shop-Domain'),
            'webhook_id' => $request->header('X-Shopify-Webhook-Id'),
        ] + $extra);

        return response($reason, $status);
    }
}

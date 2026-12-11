<?php

namespace App\OrderHistory;

use App\Models\OrderEvent;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * US5 · BE-8: ghi tóm tắt lịch sử vào METAFIELD của đơn trên Shopify.
 *
 * Vì sao metafield: Shopify không có API cho app ghi vào Timeline của đơn (chỉ đọc), và ghi đè ghi chú
 * của chủ shop là xâm phạm. Metafield app-owned ($app:…) chỉ app này ghi được; chủ shop xem (và ghim)
 * trong mục Metafields của trang đơn hàng.
 *
 * Nội dung: tối đa ENTRIES đợt gần nhất (mới trước) — thời gian, loại, tên loại, tóm tắt, chênh lệch,
 * người thao tác. KHÔNG có dữ liệu khách (summary vốn không chứa email/địa chỉ; before/after không đưa lên).
 */
class OrderHistoryMetafield
{
    public const NAMESPACE = '$app:order_history';

    public const KEY = 'log';

    private const ENTRIES = 20;

    /** Giới hạn mềm cho giá trị JSON (Shopify cho json tới ~2MB — giữ nhỏ để trang đơn tải nhanh). */
    private const MAX_BYTES = 16_000;

    public function __construct(private readonly AdminGraph $graph) {}

    /**
     * Định nghĩa metafield cho Order: có tên hiển thị, chủ shop chỉ ĐỌC (không sửa tay được), ghim sẵn.
     * Đã tồn tại (TAKEN) coi như thành công — gọi lại an toàn.
     */
    public function createDefinition(User $shop): void
    {
        $data = $this->graph->query($shop, <<<'GRAPHQL'
            mutation CreateOrderHistoryDefinition($definition: MetafieldDefinitionInput!) {
              metafieldDefinitionCreate(definition: $definition) {
                createdDefinition { id }
                userErrors { field message code }
              }
            }
            GRAPHQL, ['definition' => [
            'name' => 'Lịch sử thay đổi đơn',
            'description' => 'Tóm tắt các lần đơn được sửa, huỷ, hoàn tiền… do ứng dụng ghi lại.',
            'namespace' => self::NAMESPACE,
            'key' => self::KEY,
            'type' => 'json',
            'ownerType' => 'ORDER',
            'pin' => true,
            'access' => ['admin' => 'MERCHANT_READ'],
        ]]);

        $errors = array_filter($data['metafieldDefinitionCreate']['userErrors'] ?? [], fn ($e) => ($e['code'] ?? null) !== 'TAKEN');
        if ($errors !== []) {
            throw new \RuntimeException('Không tạo được metafield definition: '.implode('; ', array_column($errors, 'message')));
        }
    }

    /**
     * Ghi các đợt gần nhất của đơn lên Shopify. userErrors (vd đơn đã bị xoá) → log, trả false; không ném lỗi:
     * việc ghi lên Shopify là phụ, không được làm hỏng lịch sử trong app.
     */
    public function write(User $shop, int $orderId): bool
    {
        $data = $this->graph->query($shop, <<<'GRAPHQL'
            mutation WriteOrderHistory($metafields: [MetafieldsSetInput!]!) {
              metafieldsSet(metafields: $metafields) {
                metafields { id }
                userErrors { field message code }
              }
            }
            GRAPHQL, ['metafields' => [[
            'ownerId' => "gid://shopify/Order/{$orderId}",
            'namespace' => self::NAMESPACE,
            'key' => self::KEY,
            'type' => 'json',
            'value' => json_encode($this->payload($shop, $orderId), JSON_UNESCAPED_UNICODE),
        ]]]);

        $errors = $data['metafieldsSet']['userErrors'] ?? [];
        if ($errors !== []) {
            Log::warning('order_history.metafield_rejected', [
                'shop' => $shop->name, 'order_id' => $orderId, 'errors' => array_column($errors, 'message'),
            ]);

            return false;
        }

        return true;
    }

    /** @return array{updated_at: string, entries: list<array<string, mixed>>} */
    public function payload(User $shop, int $orderId): array
    {
        $entries = OrderEvent::where('user_id', $shop->id)
            ->where('order_id', $orderId)
            ->whereNull('parent_id')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(self::ENTRIES)
            ->get()
            ->map(fn (OrderEvent $e) => [
                'at' => $e->occurred_at->utc()->toIso8601String(),
                'type' => $e->type->value,
                'label' => $e->type->label(),
                'summary' => $e->summary,
                'delta' => $e->delta,
                'currency' => $e->currency,
                'actor' => $e->actor_type->value,
            ])
            ->all();

        // Phòng xa: vượt giới hạn thì bỏ bớt đợt cũ nhất
        while (count($entries) > 1 && strlen(json_encode($entries, JSON_UNESCAPED_UNICODE)) > self::MAX_BYTES) {
            array_pop($entries);
        }

        return ['updated_at' => now()->utc()->toIso8601String(), 'entries' => $entries];
    }
}

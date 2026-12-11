<?php

namespace App\OrderHistory;

use Brick\Math\BigDecimal;

/**
 * US5 · BE-3: so trạng thái đơn CŨ (snapshot) với MỚI (OrderFetcher) → danh sách thay đổi chi tiết.
 *
 * Chỉ so các TRƯỜNG ĐƯỢC THEO DÕI: dòng sản phẩm, địa chỉ giao hàng, email, ghi chú.
 * Cố ý KHÔNG so: trạng thái huỷ / thanh toán / giao hàng (có webhook riêng → BE-6, tránh ghi đôi — TC1),
 * metafield (BE-8 ghi metafield → không được tự sinh sự kiện, tránh vòng lặp), updated_at.
 * Tổng tiền không sinh sự kiện chi tiết: nó nằm ở sự kiện TỔNG (order_total + delta).
 *
 * before/after luôn là object (hoặc null) — đúng hợp đồng JSON của diagram 04 để FE hiển thị bảng Trước → Sau.
 * Hàm thuần (không DB, không HTTP) → test bằng mảng là đủ.
 */
class OrderDiff
{
    /**
     * @param  array<string, mixed>  $old  state trong snapshot
     * @param  array<string, mixed>  $new  state vừa hỏi Shopify
     * @return list<array{type: OrderEventType, before: array|null, after: array|null, summary: string}>
     */
    public function changes(array $old, array $new): array
    {
        $changes = $this->lineItemChanges($old['line_items'] ?? [], $new['line_items'] ?? []);

        // Không đưa địa chỉ / email / nội dung ghi chú vào summary: summary hiện rộng rãi trên Dashboard
        // và metafield, còn before/after là chỗ BE-10 xoá khi GDPR redact.
        if (($old['shipping_address'] ?? null) != ($new['shipping_address'] ?? null)) {
            $changes[] = $this->change(OrderEventType::ShippingAddressChanged,
                $old['shipping_address'] ?? null, $new['shipping_address'] ?? null, 'Đổi địa chỉ giao hàng');
        }
        foreach (['email' => [OrderEventType::EmailChanged, 'Đổi email'], 'note' => [OrderEventType::NoteChanged, 'Đổi ghi chú']] as $field => [$type, $summary]) {
            $before = $old[$field] ?? null;
            $after = $new[$field] ?? null;
            if ($before !== $after) {
                $changes[] = $this->change($type,
                    $before === null ? null : [$field => $before],
                    $after === null ? null : [$field => $after], $summary);
            }
        }

        return $changes;
    }

    /** Hai số tiền (chuỗi) có bằng nhau không — "60.0" == "60.00"; null chỉ bằng null. */
    public static function sameMoney(?string $a, ?string $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }

        return BigDecimal::of($a)->isEqualTo(BigDecimal::of($b));
    }

    /**
     * Số tiền để hiện trong câu summary: bỏ số 0 thừa → "25.000" (DB) và "25.0" (Shopify) đều thành "25".
     * Chỉ để đọc; giá trị dùng để tính luôn là cột decimal / before-after.
     */
    public static function displayMoney(?string $amount): string
    {
        return $amount === null ? '—' : (string) BigDecimal::of($amount)->strippedOfTrailingZeros();
    }

    /**
     * Dòng sản phẩm, khoá theo id LineItem. Khi sửa đơn, Shopify giữ dòng bị xoá với quantity = 0
     * → coi quantity 0 như "không có".
     *
     * @param  array<string, array<string, mixed>>  $old
     * @param  array<string, array<string, mixed>>  $new
     */
    private function lineItemChanges(array $old, array $new): array
    {
        $old = array_filter($old, fn ($i) => ($i['quantity'] ?? 0) > 0);
        $new = array_filter($new, fn ($i) => ($i['quantity'] ?? 0) > 0);
        $changes = [];

        foreach ($new as $id => $item) {
            if (! isset($old[$id])) {
                $changes[] = $this->change(OrderEventType::LineItemAdded, null, $item, "Thêm {$item['quantity']} × {$this->name($item)}");
            }
        }

        foreach ($old as $id => $before) {
            if (! isset($new[$id])) {
                $changes[] = $this->change(OrderEventType::LineItemRemoved, $before, null, "Xoá {$before['quantity']} × {$this->name($before)}");

                continue;
            }

            $after = $new[$id];
            if (($before['variant_id'] ?? null) !== ($after['variant_id'] ?? null)) {
                $changes[] = $this->change(OrderEventType::VariantChanged, $before, $after,
                    "{$after['title']}: biến thể ".($before['variant'] ?? '—').' → '.($after['variant'] ?? '—'));

                continue;
            }

            $parts = [];
            if ($before['quantity'] !== $after['quantity']) {
                $parts[] = "số lượng {$before['quantity']} → {$after['quantity']}";
            }
            if (! self::sameMoney($before['price'] ?? null, $after['price'] ?? null)) {
                $parts[] = 'đơn giá '.self::displayMoney($before['price'] ?? null).' → '.self::displayMoney($after['price'] ?? null);
            }
            if ($parts !== []) {
                $changes[] = $this->change(OrderEventType::LineItemChanged, $before, $after, "{$this->name($after)}: ".implode(', ', $parts));
            }
        }

        return $changes;
    }

    private function change(OrderEventType $type, ?array $before, ?array $after, string $summary): array
    {
        return ['type' => $type, 'before' => $before, 'after' => $after, 'summary' => $summary];
    }

    /** "Áo thun (M)" — biến thể mặc định của Shopify tên "Default Title" thì bỏ. */
    private function name(array $item): string
    {
        $variant = $item['variant'] ?? null;

        return $variant && $variant !== 'Default Title' ? "{$item['title']} ({$variant})" : $item['title'];
    }
}

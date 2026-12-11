<?php

namespace App\OrderHistory;

use App\Exceptions\ShopifyThrottledException;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * US5 · BE-3: hỏi Shopify trạng thái HIỆN TẠI của một đơn (GraphQL), trả về mảng đã chuẩn hoá.
 *
 * Vì sao không tin payload webhook: webhook có thể tới trễ / sai thứ tự / thiếu trường
 * (orders/edited không có tổng tiền). Hỏi lại luôn được trạng thái mới nhất, một kiểu dữ liệu duy nhất.
 *
 * Tiền: currentTotalPriceSet = tổng HIỆN TẠI sau sửa/huỷ/hoàn (không phải totalPriceSet = tổng lúc đặt),
 * shopMoney = theo tiền tệ của shop (TC2). Số lượng: currentQuantity (dòng bị xoá khi sửa đơn → 0).
 *
 * Không lấy số điện thoại: ngoài phạm vi Protected customer data đã khai báo.
 */
class OrderFetcher
{
    private const QUERY = <<<'GRAPHQL'
    query OrderForHistory($id: ID!) {
      order(id: $id) {
        id
        name
        updatedAt
        email
        note
        shippingAddress { name company address1 address2 city provinceCode zip countryCodeV2 }
        currentTotalPriceSet {
          shopMoney { amount currencyCode }
          presentmentMoney { amount currencyCode }
        }
        customer { id displayName defaultEmailAddress { emailAddress } }
        lineItems(first: 250) {
          pageInfo { hasNextPage }
          nodes {
            id
            title
            currentQuantity
            variant { id title }
            originalUnitPriceSet { shopMoney { amount } }
          }
        }
      }
    }
    GRAPHQL;

    /**
     * @return array<string, mixed>|null null = đơn không còn (bị xoá) hoặc app không xem được
     *
     * @throws ShopifyThrottledException hết điểm rate limit → job release đúng số giây
     */
    public function fetch(User $shop, int $orderId): ?array
    {
        $response = $shop->api()->graph(self::QUERY, ['id' => "gid://shopify/Order/{$orderId}"]);
        $body = $this->toArray($response['body'] ?? null);

        if ($throttled = ShopifyThrottledException::fromGraphBody($body)) {
            throw $throttled;
        }

        if (! empty($response['errors']) || ! empty($body['errors'])) {
            // Không log body: có thể chứa dữ liệu khách
            Log::error('order_history.fetch_failed', [
                'shop' => $shop->name,
                'order_id' => $orderId,
                'status' => $response['status'] ?? null,
                'errors' => array_column($body['errors'] ?? [], 'message'),
            ]);
            throw new RuntimeException("Không lấy được đơn {$orderId} từ Shopify");
        }

        $order = $body['data']['order'] ?? null;

        return is_array($order) ? $this->normalize($order) : null;
    }

    /**
     * Node `order` của GraphQL → mảng phẳng, ổn định để lưu snapshot và so sánh.
     *
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>
     */
    public function normalize(array $order): array
    {
        if ($order['lineItems']['pageInfo']['hasNextPage'] ?? false) {
            // > 250 dòng: cực hiếm; các dòng sau không được theo dõi
            Log::warning('order_history.line_items_truncated', ['order' => $order['id'] ?? null]);
        }

        $lineItems = [];
        foreach ($order['lineItems']['nodes'] ?? [] as $item) {
            $lineItems[(string) self::numericId($item['id'])] = [
                // Khoá khớp JSON before/after trong hợp đồng API của diagram 04
                'title' => $item['title'] ?? '',
                'variant' => $item['variant']['title'] ?? null,
                'variant_id' => isset($item['variant']['id']) ? self::numericId($item['variant']['id']) : null,
                'quantity' => (int) ($item['currentQuantity'] ?? 0),
                'price' => $item['originalUnitPriceSet']['shopMoney']['amount'] ?? null, // đơn giá, tiền shop
            ];
        }
        ksort($lineItems);

        $address = $order['shippingAddress'] ?? null;

        return [
            'order_id' => self::numericId($order['id']),
            'name' => $order['name'] ?? null,
            'updated_at' => $order['updatedAt'] ?? null,
            'email' => $order['email'] ?? null,
            'note' => $order['note'] ?? null,
            'shipping_address' => is_array($address) ? [
                'name' => $address['name'] ?? null,
                'company' => $address['company'] ?? null,
                'address1' => $address['address1'] ?? null,
                'address2' => $address['address2'] ?? null,
                'city' => $address['city'] ?? null,
                'province' => $address['provinceCode'] ?? null,
                'zip' => $address['zip'] ?? null,
                'country' => $address['countryCodeV2'] ?? null,
            ] : null,
            'line_items' => $lineItems,
            'total' => $order['currentTotalPriceSet']['shopMoney']['amount'] ?? null,
            'currency' => $order['currentTotalPriceSet']['shopMoney']['currencyCode'] ?? null,
            'presentment_total' => $order['currentTotalPriceSet']['presentmentMoney']['amount'] ?? null,
            'presentment_currency' => $order['currentTotalPriceSet']['presentmentMoney']['currencyCode'] ?? null,
            // Dùng ở BE-5 (hồ sơ khách); KHÔNG nằm trong snapshot/diff
            'customer' => isset($order['customer']['id']) ? [
                'id' => self::numericId($order['customer']['id']),
                'name' => $order['customer']['displayName'] ?? null,
                'email' => $order['customer']['defaultEmailAddress']['emailAddress'] ?? null,
            ] : null,
        ];
    }

    /** "gid://shopify/LineItem/123" → 123 */
    public static function numericId(string $gid): int
    {
        return (int) substr($gid, strrpos($gid, '/') + 1);
    }

    /** Body của package có thể là ResponseAccess / mảng / chuỗi JSON → mảng thuần. */
    private function toArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_object($value) && method_exists($value, 'toArray')) {
            return $value->toArray();
        }
        $decoded = json_decode(is_string($value) ? $value : (string) json_encode($value), true);

        return is_array($decoded) ? $decoded : [];
    }
}

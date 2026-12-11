<?php

namespace App\OrderHistory;

use App\Models\Customer;
use App\Models\User;

/**
 * US5 · BE-5: hồ sơ khách hàng theo shop — tạo hoặc cập nhật mỗi khi đơn của khách có đợt sự kiện.
 *
 * Dữ liệu lấy từ OrderFetcher (GraphQL `order.customer`), tức là bản MỚI NHẤT bên Shopify:
 * khách đổi email / tên → lần có sự kiện kế tiếp hồ sơ được cập nhật theo.
 *
 * Chỉ ghi khi có sự kiện (không ghi lúc chụp snapshot mốc): app chỉ giữ dữ liệu khách khi thật sự cần
 * để hiển thị lịch sử — ít dữ liệu cá nhân hơn, ít phải xoá hơn khi GDPR redact.
 */
class CustomerProfiles
{
    /**
     * @param  array{id: int, name: string|null, email: string|null}|null  $customer  state['customer']
     * @return int|null id dòng `customers`; null nếu đơn không có khách (vd đơn POS khách vãng lai)
     */
    public function sync(User $shop, ?array $customer): ?int
    {
        if ($customer === null || empty($customer['id'])) {
            return null;
        }

        // upsert = INSERT … ON CONFLICT (user_id, shopify_customer_id) DO UPDATE — một câu lệnh nguyên tử.
        // updateOrCreate (SELECT rồi INSERT) có thể vỡ UNIQUE khi 2 đơn của cùng khách được xử lý song song.
        Customer::upsert(
            [[
                'user_id' => $shop->id,
                'shopify_customer_id' => $customer['id'],
                'name' => $customer['name'] ?? null,
                'email' => $customer['email'] ?? null,
            ]],
            ['user_id', 'shopify_customer_id'],
            ['name', 'email', 'updated_at'],
        );

        return Customer::where('user_id', $shop->id)
            ->where('shopify_customer_id', $customer['id'])
            ->value('id');
    }
}

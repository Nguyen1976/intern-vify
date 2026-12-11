<?php

namespace Tests\Unit;

use App\OrderHistory\OrderDiff;
use App\OrderHistory\OrderEventType;
use PHPUnit\Framework\TestCase;

/**
 * US5 · BE-3: OrderDiff là hàm thuần — so state cũ/mới → danh sách thay đổi chi tiết.
 */
class OrderDiffTest extends TestCase
{
    private function state(array $overrides = []): array
    {
        return array_replace([
            'email' => 'an@example.com',
            'note' => null,
            'shipping_address' => ['address1' => '1 Lê Lợi', 'city' => 'Hà Nội'],
            'line_items' => [
                '11' => ['title' => 'Áo thun', 'variant' => 'M', 'variant_id' => 101, 'quantity' => 1, 'price' => '20.00'],
                '12' => ['title' => 'Mũ', 'variant' => 'Default Title', 'variant_id' => 201, 'quantity' => 1, 'price' => '10.00'],
            ],
        ], $overrides);
    }

    private function types(array $changes): array
    {
        return array_map(fn ($c) => $c['type'], $changes);
    }

    public function test_identical_states_have_no_changes(): void
    {
        $this->assertSame([], (new OrderDiff)->changes($this->state(), $this->state()));
    }

    public function test_status_fields_outside_the_tracked_list_are_ignored(): void
    {
        // huỷ / thanh toán / metafield không phải trường được theo dõi (TC1, chống vòng lặp BE-8)
        $new = $this->state() + ['cancelled_at' => '2026-12-11', 'financial_status' => 'refunded', 'metafields' => ['x']];

        $this->assertSame([], (new OrderDiff)->changes($this->state(), $new));
    }

    public function test_line_item_added_removed_and_quantity_changed(): void
    {
        $new = $this->state(['line_items' => [
            '11' => ['title' => 'Áo thun', 'variant' => 'M', 'variant_id' => 101, 'quantity' => 3, 'price' => '20.00'],
            '12' => ['title' => 'Mũ', 'variant' => 'Default Title', 'variant_id' => 201, 'quantity' => 0, 'price' => '10.00'], // bị xoá khi sửa đơn
            '13' => ['title' => 'Tất', 'variant' => 'L', 'variant_id' => 301, 'quantity' => 2, 'price' => '5.00'],
        ]]);

        $changes = (new OrderDiff)->changes($this->state(), $new);
        $bySummary = array_column($changes, null, 'summary');

        $this->assertEqualsCanonicalizing(
            [OrderEventType::LineItemAdded, OrderEventType::LineItemRemoved, OrderEventType::LineItemChanged],
            $this->types($changes));
        $this->assertArrayHasKey('Thêm 2 × Tất (L)', $bySummary);
        $this->assertArrayHasKey('Xoá 1 × Mũ', $bySummary); // "Default Title" không hiện
        $this->assertSame(1, $bySummary['Áo thun (M): số lượng 1 → 3']['before']['quantity']);
        $this->assertSame(3, $bySummary['Áo thun (M): số lượng 1 → 3']['after']['quantity']);
        $this->assertNull($bySummary['Thêm 2 × Tất (L)']['before']);
    }

    public function test_variant_change_is_its_own_type(): void
    {
        $new = $this->state();
        $new['line_items']['11']['variant'] = 'L';
        $new['line_items']['11']['variant_id'] = 102;

        $changes = (new OrderDiff)->changes($this->state(), $new);

        $this->assertSame([OrderEventType::VariantChanged], $this->types($changes));
        $this->assertSame('Áo thun: biến thể M → L', $changes[0]['summary']);
    }

    public function test_price_compared_as_money_not_as_string(): void
    {
        $new = $this->state();
        $new['line_items']['11']['price'] = '20.0'; // cùng giá trị, khác cách viết

        $this->assertSame([], (new OrderDiff)->changes($this->state(), $new));

        $new['line_items']['11']['price'] = '18.00';
        $this->assertSame('Áo thun (M): đơn giá 20 → 18', (new OrderDiff)->changes($this->state(), $new)[0]['summary']);
    }

    public function test_address_email_note_changes_keep_personal_data_out_of_summary(): void
    {
        $new = $this->state([
            'email' => 'moi@example.com',
            'note' => 'Giao giờ hành chính',
            'shipping_address' => ['address1' => '9 Trần Phú', 'city' => 'Hà Nội'],
        ]);

        $changes = (new OrderDiff)->changes($this->state(), $new);
        $byType = array_column(array_map(fn ($c) => $c + ['t' => $c['type']->value], $changes), null, 't');

        $this->assertSame(['email' => 'an@example.com'], $byType['email_changed']['before']);
        $this->assertSame(['email' => 'moi@example.com'], $byType['email_changed']['after']);
        $this->assertNull($byType['note_changed']['before']);
        $this->assertSame('9 Trần Phú', $byType['shipping_address_changed']['after']['address1']);

        foreach ($changes as $change) {
            $this->assertStringNotContainsString('@', $change['summary']);
            $this->assertStringNotContainsString('Trần Phú', $change['summary']);
        }
    }
}

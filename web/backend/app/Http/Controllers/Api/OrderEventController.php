<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderEventResource;
use App\Models\OrderEvent;
use App\OrderHistory\OrderEventType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * US5 · BE-7: API lịch sử đơn cho Dashboard. Hợp đồng JSON = diagram/us5/04-dashboard-api.
 *
 *   GET /api/order-events/types          → {"data": [{"value", "label"}, …]}  (từ enum — TC3)
 *   GET /api/order-events?type[]=…&order=…&customer=…&from=…&to=…&page=…
 *                                        → {"data": [đợt + children], "meta": {page, per_page, total}}
 *   GET /api/orders/{id}/events          → như trên, cố định một đơn (id số của Shopify)
 *
 * Shop luôn lấy từ session token ($request->user()) — không có tham số nào chọn được shop khác.
 * Phân trang theo ĐỢT (sự kiện tổng), mỗi đợt kèm children; mới nhất trước.
 */
class OrderEventController extends Controller
{
    private const PER_PAGE = 50;

    public function types(): JsonResponse
    {
        return response()->json(['data' => array_map(
            fn (OrderEventType $type) => ['value' => $type->value, 'label' => $type->label()],
            OrderEventType::cases(),
        )]);
    }

    public function index(Request $request): JsonResponse
    {
        return $this->list($request, $this->filters($request));
    }

    public function forOrder(Request $request, string $orderId): JsonResponse
    {
        abort_unless(ctype_digit($orderId), 404);

        return $this->list($request, ['order_id' => (int) $orderId] + $this->filters($request, withOrder: false));
    }

    /**
     * Kiểm tra + chuẩn hoá bộ lọc. `type` nhận cả `type=x` lẫn `type[]=x&type[]=y`.
     * Loại không thuộc enum → 422 (không bao giờ âm thầm trả danh sách rỗng) với lỗi dưới khoá "type".
     */
    private function filters(Request $request, bool $withOrder = true): array
    {
        if (is_string($request->query('type'))) {
            $request->merge(['type' => [$request->query('type')]]);
        }

        $valid = $request->validate([
            'type' => ['sometimes', 'array', function (string $attribute, mixed $value, \Closure $fail) {
                foreach ($value as $type) {
                    if (! is_string($type) || OrderEventType::tryFrom($type) === null) {
                        $fail('Loại sự kiện không hợp lệ.');

                        return;
                    }
                }
            }],
            'order' => [$withOrder ? 'sometimes' : 'prohibited', 'string', 'max:100'],
            'customer' => ['sometimes', 'integer', 'min:1'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        return array_filter([
            'types' => $valid['type'] ?? null,
            'order' => $valid['order'] ?? null,
            'customer' => isset($valid['customer']) ? (int) $valid['customer'] : null,
            'from' => isset($valid['from']) ? CarbonImmutable::parse($valid['from']) : null,
            'to' => isset($valid['to']) ? $this->endOf($valid['to']) : null,
        ], fn ($v) => $v !== null);
    }

    private function list(Request $request, array $filters): JsonResponse
    {
        $page = OrderEvent::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('parent_id')
            ->tap(fn (Builder $q) => $this->applyFilters($q, $filters))
            ->with(['children' => fn ($q) => $q->orderBy('id'), 'customer'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return response()->json([
            'data' => OrderEventResource::collection($page->getCollection())->resolve($request),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        if (isset($filters['types'])) {
            // Đợt khớp nếu chính sự kiện tổng là loại đó HOẶC có sự kiện chi tiết loại đó (vd email_changed)
            $query->where(fn (Builder $q) => $q
                ->whereIn('type', $filters['types'])
                ->orWhereHas('children', fn (Builder $c) => $c->whereIn('type', $filters['types'])));
        }

        if (isset($filters['order_id'])) {
            $query->where('order_id', $filters['order_id']);
        } elseif (isset($filters['order'])) {
            $this->whereOrder($query, $filters['order']);
        }

        if (isset($filters['customer'])) {
            $query->where('customer_id', $filters['customer']);
        }
        if (isset($filters['from'])) {
            $query->where('occurred_at', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query->where('occurred_at', '<=', $filters['to']);
        }
    }

    /**
     * Ô tìm đơn nhận: "#1042", "1042" (tên đơn hoặc id), hoặc GID "gid://shopify/Order/5550001".
     * So khớp chính xác — đây là ô tìm MỘT đơn, không phải tìm kiếm mờ.
     */
    private function whereOrder(Builder $query, string $order): void
    {
        $order = trim($order);

        if (preg_match('~^gid://shopify/Order/(\d+)$~', $order, $m)) {
            $query->where('order_id', (int) $m[1]);
        } elseif (ctype_digit($order)) {
            $query->where(fn (Builder $q) => $q->where('order_id', (int) $order)->orWhere('order_name', "#{$order}"));
        } else {
            $query->where('order_name', $order);
        }
    }

    /** `to=2026-12-10` (chỉ ngày) nghĩa là hết ngày đó; có giờ thì giữ nguyên. */
    private function endOf(string $to): CarbonImmutable
    {
        $at = CarbonImmutable::parse($to);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? $at->endOfDay() : $at;
    }
}

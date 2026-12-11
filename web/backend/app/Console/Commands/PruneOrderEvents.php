<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\OrderEvent;
use App\Models\OrderSnapshot;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * US5 · BE-9: xoá lịch sử đơn cũ hơn N ngày (mặc định config('order-history.retention_days') = 90).
 * Chạy hằng ngày 02:30 bằng scheduler (routes/console.php).
 *
 *   1. Sự kiện: chọn theo ĐỢT (sự kiện tổng có occurred_at < mốc), mỗi lô 1.000 đợt → xoá con rồi xoá đợt.
 *      Xoá theo lô: mỗi câu DELETE ngắn, không khoá bảng lâu khi webhook vẫn đang ghi sự kiện mới.
 *      Xoá cả đợt một lúc → không bao giờ còn sự kiện con mồ côi hay đợt thiếu con.
 *   2. Snapshot của đơn KHÔNG còn sự kiện nào và không đổi từ trước mốc → xoá (diagram 06).
 *      Snapshot chứa email / địa chỉ; đơn im lặng 90 ngày thì không giữ nữa. Đánh đổi: nếu sau đó đơn cũ ấy
 *      được sửa, lần đó chỉ được lưu làm mốc mới (không có "trước" để so); huỷ / hoàn vẫn được ghi (delta null).
 *   3. Hồ sơ khách không còn sự kiện nào và không cập nhật từ trước mốc → xoá (dữ liệu cá nhân hết mục đích dùng).
 */
class PruneOrderEvents extends Command
{
    protected $signature = 'order-events:prune
        {--days= : Giữ bao nhiêu ngày (mặc định config order-history.retention_days)}
        {--dry-run : Chỉ đếm, không xoá}';

    protected $description = 'Xoá lịch sử thay đổi đơn hàng cũ hơn N ngày (US5)';

    private const CHUNK = 1000;

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('order-history.retention_days'));
        if ($days < 1) {
            $this->error('--days phải ≥ 1');

            return self::INVALID;
        }

        $cutoff = now()->subDays($days);
        $old = OrderEvent::whereNull('parent_id')->where('occurred_at', '<', $cutoff);

        if ($this->option('dry-run')) {
            $this->line("[dry-run] sẽ xoá {$old->count()} đợt sự kiện cũ hơn {$days} ngày (trước {$cutoff->toIso8601String()}).");

            return self::SUCCESS;
        }

        $batches = 0;
        $rows = 0;
        do {
            $ids = (clone $old)->orderBy('id')->limit(self::CHUNK)->pluck('id');
            if ($ids->isEmpty()) {
                break;
            }

            $rows += DB::transaction(fn () => OrderEvent::whereIn('parent_id', $ids)->delete()
                + OrderEvent::whereIn('id', $ids)->delete());
            $batches += $ids->count();
        } while ($ids->count() === self::CHUNK);

        $snapshots = OrderSnapshot::where('updated_at', '<', $cutoff)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('order_events')
                ->whereColumn('order_events.user_id', 'order_snapshots.user_id')
                ->whereColumn('order_events.order_id', 'order_snapshots.order_id'))
            ->delete();

        $customers = Customer::where('updated_at', '<', $cutoff)->whereDoesntHave('orderEvents')->delete();

        $this->info("Đã xoá {$batches} đợt ({$rows} sự kiện), {$snapshots} snapshot và {$customers} hồ sơ khách không còn sự kiện — giữ {$days} ngày.");

        return self::SUCCESS;
    }
}

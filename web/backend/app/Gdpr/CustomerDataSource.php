<?php

namespace App\Gdpr;

/**
 * Một NƠI app lưu dữ liệu (một bảng, cache, file...). Mỗi nơi tự biết cách
 * xuất / xoá dữ liệu của chính nó → các job GDPR chỉ việc gọi lần lượt từng nguồn.
 *
 * QUY TẮC: thêm tính năng lưu dữ liệu MỚI (đơn hàng, khách hàng, ghi chú...) thì PHẢI viết một
 * nguồn cho nó và đăng ký trong config/gdpr.php. Không đăng ký = dữ liệu đó không bao giờ được
 * xuất / xoá khi có yêu cầu GDPR = vi phạm.
 *
 * Mọi phương thức phải idempotent (chạy lại an toàn) vì job có thể chạy lại.
 */
interface CustomerDataSource
{
    /** Tên ngắn, dùng làm khoá trong file xuất và trong gdpr_requests.result. */
    public function name(): string;

    /** Dữ liệu của MỘT khách (customers/data_request). Không có thì trả []. */
    public function exportCustomer(GdprSubject $subject): array;

    /** Xoá/ẩn danh dữ liệu của MỘT khách (customers/redact). Trả về số bản ghi bị ảnh hưởng. */
    public function redactCustomer(GdprSubject $subject): int;

    /** Xoá TOÀN BỘ dữ liệu của shop (shop/redact). Trả về số bản ghi bị ảnh hưởng. */
    public function redactShop(GdprSubject $subject): int;
}

<?php

namespace App\Gdpr;

use InvalidArgumentException;

/**
 * Danh sách mọi nguồn dữ liệu của app (đọc từ config/gdpr.php).
 * Job GDPR lặp qua all() — không job nào tự biết bảng cụ thể.
 */
class DataSourceRegistry
{
    /** @return list<CustomerDataSource> */
    public function all(): array
    {
        return array_map(function (string $class) {
            $source = app($class);

            if (! $source instanceof CustomerDataSource) {
                throw new InvalidArgumentException("{$class} phải implements ".CustomerDataSource::class);
            }

            return $source;
        }, config('gdpr.sources', []));
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ShopCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ProductController extends Controller
{
    private const CACHE_TTL = 60; // giây

    private const QUERY = <<<'GQL'
    query Products($first: Int!, $after: String) {
      products(first: $first, after: $after, sortKey: UPDATED_AT, reverse: true) {
        nodes {
          id
          title
          handle
          status
          totalInventory
          featuredMedia { preview { image { url altText } } }
          priceRangeV2 { minVariantPrice { amount currencyCode } }
        }
        pageInfo { hasNextPage endCursor }
      }
    }
    GQL;

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'after' => ['nullable', 'string', 'max:255'],
        ]);

        $shop = $request->user();
        $after = $validated['after'] ?? null;

        // Cache 60s theo shop + trang: mở lại trang liên tục không tốn thêm điểm rate limit GraphQL.
        // Đi qua ShopCache để khi shop gỡ app, ShopCache::flush() xoá luôn các trang này.
        // Lỗi thì ném exception → remember() KHÔNG lưu, lần sau gọi lại Shopify.
        try {
            $products = ShopCache::remember(
                $shop->getDomain()->toNative(),
                'products:'.($after === null ? 'first' : sha1($after)),
                self::CACHE_TTL,
                fn () => $this->fetchProducts($shop, $after),
            );
        } catch (RuntimeException) {
            return response()->json(['message' => 'Không lấy được sản phẩm từ Shopify'], 502);
        }

        return response()->json([
            'data' => $products['nodes'],
            'pageInfo' => $products['pageInfo'],
        ]);
    }

    /** Gọi GraphQL lấy 1 trang sản phẩm; lỗi thì ném RuntimeException (để không bị cache). */
    private function fetchProducts($shop, ?string $after): array
    {
        $response = $shop->api()->graph(self::QUERY, [
            'first' => 20,
            'after' => $after,
        ]);

        if (! empty($response['errors'])) {
            throw new RuntimeException('Shopify GraphQL error');
        }

        // Package trả body dạng ResponseAccess, chuyển về mảng thuần
        $body = json_decode(json_encode($response['body']), true) ?? [];

        return $body['data']['products'] ?? ['nodes' => [], 'pageInfo' => ['hasNextPage' => false, 'endCursor' => null]];
    }
}

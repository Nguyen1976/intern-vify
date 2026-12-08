<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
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

        $response = $request->user()->api()->graph(self::QUERY, [
            'first' => 20,
            'after' => $validated['after'] ?? null,
        ]);

        if (! empty($response['errors'])) {
            return response()->json(['message' => 'Không lấy được sản phẩm từ Shopify'], 502);
        }

        // Package trả body dạng ResponseAccess, chuyển về mảng thuần
        $body = json_decode(json_encode($response['body']), true) ?? [];
        $products = $body['data']['products'] ?? ['nodes' => [], 'pageInfo' => ['hasNextPage' => false, 'endCursor' => null]];

        return response()->json([
            'data' => $products['nodes'],
            'pageInfo' => $products['pageInfo'],
        ]);
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ShopProfile;
use App\Services\ShopProfileSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    public function show(Request $request, ShopProfileSyncService $service): JsonResponse
    {
        $shop = $request->user();

        // Lần đầu chưa có dữ liệu thì đồng bộ luôn từ Shopify
        $profile = ShopProfile::where('user_id', $shop->id)->first() ?? $service->sync($shop);

        return response()->json(['data' => $profile]);
    }

    public function sync(Request $request, ShopProfileSyncService $service): JsonResponse
    {
        return response()->json(['data' => $service->sync($request->user())]);
    }
}

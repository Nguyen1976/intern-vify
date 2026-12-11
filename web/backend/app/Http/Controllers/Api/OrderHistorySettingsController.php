<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OrderHistorySetting;
use App\OrderHistory\OrderHistorySettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * US5 · BE-8: cài đặt lịch sử đơn (diagram/us5/05-sync-to-shopify).
 *
 *   GET /api/settings/order-history → {"data": {"sync_to_shopify": false, "retention_days": 90}}
 *   PUT /api/settings/order-history {"sync_to_shopify": true} → 200 như trên · 422 khi sai kiểu (vd "yes")
 *
 * retention_days chỉ đọc (cấu hình của app, không theo shop).
 */
class OrderHistorySettingsController extends Controller
{
    public function show(Request $request, OrderHistorySettings $settings): JsonResponse
    {
        return $this->respond($settings->for($request->user()), $settings);
    }

    public function update(Request $request, OrderHistorySettings $settings): JsonResponse
    {
        $valid = $request->validate(['sync_to_shopify' => ['required', 'boolean']]);

        return $this->respond($settings->setSync($request->user(), (bool) $valid['sync_to_shopify']), $settings);
    }

    private function respond(OrderHistorySetting $setting, OrderHistorySettings $settings): JsonResponse
    {
        return response()->json(['data' => [
            'sync_to_shopify' => (bool) $setting->sync_to_shopify,
            'retention_days' => $settings->retentionDays(),
        ]]);
    }
}

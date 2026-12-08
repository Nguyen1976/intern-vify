<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Frontend dùng để kiểm tra đã có ngữ cảnh shop hợp lệ (session token đúng) hay chưa. */
class SessionController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json([
            'data' => ['shop' => $request->user()->getDomain()->toNative()],
        ]);
    }
}

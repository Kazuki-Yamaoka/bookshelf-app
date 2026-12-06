<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse; 
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    /**
     * API経由でのユーザーログイン認証およびSanctumアクセストークンを発行する
     *
     * @param  Request  $request  HTTPリクエストインスタンス
     * @return JsonResponse アクセストークンを含むJSONレスポンス、または認証失敗時のエラーレスポンス
     */
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        // 認証チェック
        if (! Auth::attempt($credentials)) {
            return response()->json([
                'message' => 'メールアドレスまたはパスワードが正しくありません。',
            ], 401);
        }

        $user = Auth::user();

        // Sanctumのトークン発行
        $token = $user->createToken('attendance-api-token')->plainTextToken;

        return response()->json([
            'access_token' => $token,
            'token_type' => 'Bearer',
        ], 200);
    }
}

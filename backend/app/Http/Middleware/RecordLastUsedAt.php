<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordLastUsedAt
{
    /**
     * ログイン中のユーザーの最終利用日時を記録する。
     *
     * ログインと新規登録は処理の中で認証が済むため、後続の処理を終えてからユーザーを取得する。
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $request->user()?->recordLastUsedAt();

        return $response;
    }
}

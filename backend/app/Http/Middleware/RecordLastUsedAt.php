<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RecordLastUsedAt
{
    /**
     * ログイン中のユーザーの最終利用日時を記録する。
     *
     * ログインと新規登録は処理の中で認証が済むため、後続の処理を終えてからユーザーを取得する。
     * この時点で本来の処理は完了しているため、記録に失敗してもログに残すだけにして、元のレスポンスを返す。
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            $request->user()?->recordLastUsedAt();
        } catch (Throwable $e) {
            report($e);
        }

        return $response;
    }
}

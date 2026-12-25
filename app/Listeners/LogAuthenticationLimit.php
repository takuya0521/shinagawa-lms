<?php

namespace App\Listeners;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Log;

/** ログインとパスワード変更の回数制限を監査ログへ記録する。 */
final class LogAuthenticationLimit
{
    /**
     * 認証関連のリクエストが制限に達した場合に警告を記録する。
     *
     * @param  RequestHandled  $event  処理を完了したリクエストと応答
     */
    public function handle(RequestHandled $event): void
    {
        $request = $event->request;
        if ($event->response->getStatusCode() !== 429
            || ! $request->routeIs('login.store', 'account.password.update')) {
            return;
        }

        // 入力値や認証情報はログに渡さない。
        Log::warning('auth.rate_limit_exceeded', [
            'route' => $request->route()->getName(),
            'user_id' => $request->user()?->getAuthIdentifier(),
        ]);
    }
}

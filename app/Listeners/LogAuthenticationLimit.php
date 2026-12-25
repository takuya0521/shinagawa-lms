<?php

namespace App\Listeners;

use App\Services\Security\AuthenticationAlert;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Log;

use function Illuminate\Support\defer;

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
            || ! $request->routeIs('login.store', 'account.password.update', 'admin-mfa.verify')) {
            return;
        }

        // 入力値や認証情報はログに渡さない。
        Log::warning('auth.rate_limit_exceeded', [
            'route' => $request->route()->getName(),
            'user_id' => $request->user()?->getAuthIdentifier(),
        ]);

        $route = (string) $request->route()->getName();
        $time = now('Asia/Tokyo')->format('Y年m月d日 H:i:s').' JST';
        // 429応答でも終了処理で実行し、メール配送を認証判定から切り離す。
        defer(static fn () => app(AuthenticationAlert::class)->send($route, $time), always: true);
    }
}

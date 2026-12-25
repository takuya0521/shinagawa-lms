<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Log;
use Throwable;

/** 利用者の入力値は受け取らず、操作名と内部IDを記録する。 */
final class Audit
{
    /**
     * ログの障害が認証や連携処理の結果に影響しないようにする。
     *
     * @param  string  $action  イベント名
     * @param  int|null  $userId  利用者の内部ID
     */
    public static function record(string $action, ?int $userId = null): void
    {
        try {
            Log::channel('security')->info('security.event', ['action' => $action, 'user_id' => $userId]);
        } catch (Throwable) {
            error_log('security.audit_unavailable');
        }
    }
}

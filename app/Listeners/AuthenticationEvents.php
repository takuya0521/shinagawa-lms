<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Security\Audit;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

/** 認証イベントを日別の監査ログへ記録する。 */
final class AuthenticationEvents
{
    /**
     * 認証開始時に利用時刻を初期化する。
     *
     * @param  Login  $event  認証イベント
     */
    public function handleLogin(Login $event): void
    {
        if ($event->guard === 'web' && $event->user instanceof User) {
            session()->put('lms_last_request', now()->getTimestamp());
            Audit::record('login', $event->user->id);
        }
    }

    /**
     * ログアウトの事実を記録する。
     *
     * @param  Logout  $event  認証イベント
     */
    public function handleLogout(Logout $event): void
    {
        if ($event->guard === 'web' && $event->user instanceof User) {
            Audit::record('logout', $event->user->id);
        }
    }

    /**
     * 認証失敗時に資格情報を参照しない。
     *
     * @param  Failed  $event  認証イベント
     */
    public function handleFailed(Failed $event): void
    {
        if ($event->guard === 'web') {
            Audit::record('login_failed');
        }
    }
}

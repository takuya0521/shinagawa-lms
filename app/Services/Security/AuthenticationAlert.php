<?php

namespace App\Services\Security;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** 認証制限の発生を利用中の管理者へ個別に通知する。 */
final class AuthenticationAlert
{
    /**
     * 同じ種類の通知を全体で10分に1回に制限する。
     *
     * @param  string  $route  認証処理のルート名
     * @param  string  $time  発生日時
     */
    public function send(string $route, string $time): void
    {
        try {
            if (! Cache::add('auth-alert:'.$route, true, 600)) {
                return;
            }

            if (in_array(config('mail.default'), ['log', 'array'], true) && ! app()->runningUnitTests()) {
                Log::error('auth.alert_delivery_unconfigured');

                return;
            }

            $admins = User::query()->where('role', UserRole::Admin->value)
                ->where('status', UserStatus::Active->value)->get(['id', 'email']);

            if ($admins->isEmpty()) {
                Log::error('auth.alert_no_admin');

                return;
            }

            $action = match ($route) {
                'login.store' => 'ログイン',
                'admin-mfa.verify' => '管理者の多要素認証',
                default => 'パスワード変更',
            };
            $body = "品川高等学院 LMS 管理者各位\n\n{$time} に{$action}の回数制限に達しました。"
                ."\nアプリケーションログの auth.rate_limit_exceeded を確認してください。"
                ."\n同じ種類の通知は10分間抑制されます。";

            foreach ($admins as $admin) {
                try {
                    $sent = Mail::raw($body, static function (Message $message) use ($admin, $action): void {
                        $message->to($admin->email)->subject("【品川高等学院 LMS】{$action}の回数制限に到達");
                    });
                    if ($sent === null) {
                        Log::error('auth.alert_not_sent', ['admin_id' => $admin->id]);
                    }
                } catch (Throwable $error) {
                    Log::error('auth.alert_delivery_failed', ['admin_id' => $admin->id, 'type' => $error::class]);
                }
            }
        } catch (Throwable $error) {
            Log::error('auth.alert_failed', ['type' => $error::class]);
        }
    }
}

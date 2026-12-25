<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Security\Audit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class EnsureUserIsActive
{
    /**
     * 利用中のユーザーだけ後続処理へ進める。
     *
     * @param  Request  $request  HTTPリクエスト
     * @param  Closure  $next  後続処理
     * @return Response 処理結果
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->isActive()) {
            // ログイン後に利用停止へ変更された場合も、現在のセッションを無効化する。
            Auth::logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->withErrors([
                    'email' => 'このアカウントは現在利用できません。',
                ]);
        }

        // 保管期間より短い権限別の無操作時間を、画面描画と更新の両方で判定する。
        $now = now()->getTimestamp();
        $session = $request->session();
        if (config('fortify.admin_mfa') && $user->role === UserRole::Admin) {
            if (Auth::viaRemember() || $session->get('mfa_verified') !== $user->mfaStamp()) {
                Auth::logout();
                $session->invalidate();
                $session->regenerateToken();

                return $request->expectsJson()
                    ? response()->json(['message' => '多要素認証が必要です。'], 401)
                    : redirect()->route('login')->withErrors(['email' => '管理者は多要素認証のため再ログインしてください。']);
            }
        } else {
            $session->forget('mfa_verified');
        }
        $limit = max(1, min(
            (int) config('session.lifetime'),
            (int) config('session.idle_minutes.'.$user->role->value, 60),
        )) * 60;
        if ($now - (int) $session->get('lms_last_request', $now) >= $limit) {
            Audit::record('session_expired', $user->id);
            Auth::logout();
            $session->invalidate();
            $session->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => '再ログインしてください。'], 401)
                : redirect()->route('login')->withErrors(['email' => '操作時間を過ぎました。再ログインしてください。']);
        }

        $session->put('lms_last_request', $now);
        $request->attributes->set('lms_idle_seconds', $limit);

        return $next($request);
    }
}

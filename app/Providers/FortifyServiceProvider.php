<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\AdminMfaController;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Responses\LoginResponse;
use App\Models\User;
use App\Services\Security\Audit;
use App\Support\Auth\LoginCredentialRules;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\LoginRequest as FortifyLoginRequest;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * アプリケーションサービスを登録する。
     *
     * @return void 戻り値なし
     */
    public function register(): void
    {
        // Fortify標準の入力検証をLMSの項目定義に合わせた規則へ差し替える。
        $this->app->bind(
            FortifyLoginRequest::class,
            LoginRequest::class,
        );

        // Fortify標準のintended遷移を使わず、LMSのロール別トップへ統一する。
        $this->app->singleton(
            LoginResponseContract::class,
            LoginResponse::class,
        );
    }

    /**
     * 認証機能を初期化する。
     *
     * @return void 戻り値なし
     */
    public function boot(): void
    {
        Fortify::loginView(
            fn () => view('auth.login')
        );

        // 利用停止状態とパスワード文字種を確認したうえで認証する。
        Fortify::authenticateUsing(function (Request $request): ?User {
            // ログイン画面の入力仕様をサーバー側でも保証する。
            // Fortify標準の必須チェックに加え、詳細設計で定義したメール形式・最大文字数を検証する。
            $request->validate(LoginCredentialRules::rules($request->input('email')));

            $email = Str::lower(
                trim((string) $request->input('email'))
            );
            $password = (string) $request->input('password');

            $user = User::query()
                ->where('email', $email)
                ->first();

            if ($user === null) {
                return null;
            }

            if ($user->status !== UserStatus::Active) {
                Audit::record('login_suspended', $user->id);
                throw ValidationException::withMessages([
                    Fortify::username() => 'このアカウントは現在利用できません',
                ]);
            }

            if (! Hash::check($password, $user->password)) {
                return null;
            }

            $request->session()->forget(['admin_mfa', 'mfa_verified']);
            if (config('fortify.admin_mfa') && $user->role === UserRole::Admin) {
                app(AdminMfaController::class)->begin($request, $user);
            }

            return $user;
        });

        RateLimiter::for('admin-mfa', fn (Request $request) => Limit::perMinute(5)
            ->by('admin-mfa:'.$request->session()->get('admin_mfa.id', $request->ip())));

        RateLimiter::for('login', function (Request $request): Limit {
            $email = Str::transliterate(
                Str::lower((string) $request->input(Fortify::username()))
            );

            return Limit::perMinute(5)
                ->by($email.'|'.$request->ip());
        });
    }
}

<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Responses\LoginResponse;
use App\Models\User;
use App\Services\Security\Audit;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\RecoveryCode;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Response;

final class AdminMfaController
{
    public function __construct(private TwoFactorAuthenticationProvider $provider, private Google2FA $generator) {}

    /** パスワード確認後もゲストのままにし、登録中の鍵は暗号化して短時間だけ保持する。 */
    public function begin(Request $request, User $user): never
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('admin_mfa', [
            'id' => $user->id,
            'until' => now()->addMinutes(10)->timestamp,
            'state' => $this->state($user),
            'setup' => $user->two_factor_secret === null && $user->two_factor_confirmed_at === null
                ? Crypt::encrypt($this->generator->generateSecretKey(32)) : null,
        ]);
        throw new HttpResponseException($request->wantsJson()
            ? response()->json(['two_factor' => true, 'url' => route('admin-mfa.show')])
            : redirect()->route('admin-mfa.show'));
    }

    private function state(User $user): string
    {
        return hash('sha256', serialize([$user->mfaStamp(), $user->password, $user->email, $user->two_factor_recovery_codes]));
    }

    private function pending(Request $request, bool $lock = false): ?User
    {
        abort_unless(config('fortify.admin_mfa'), 404);
        $pending = $request->session()->get('admin_mfa');
        if (! $pending || $pending['until'] <= now()->timestamp) {
            return null;
        }
        $query = User::query()->whereKey($pending['id']);
        if ($lock) {
            $query->lockForUpdate();
        }
        $user = $query->first();

        return $user && $user->role === UserRole::Admin && $user->isActive() && $pending['state'] === $this->state($user)
            ? $user : null;
    }

    public function cancel(Request $request): Response
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function show(Request $request): Response
    {
        $user = $this->pending($request);
        if (! $user) {
            return $this->cancel($request);
        }
        $setup = $request->session()->get('admin_mfa.setup');
        $user->two_factor_secret = $setup;

        return response()->view('auth.admin-mfa', [
            'key' => $setup ? Crypt::decrypt($setup) : null,
            'qr' => $setup ? $user->twoFactorQrCodeSvg() : null,
        ])->header('Cache-Control', 'no-store, private');
    }

    /** 登録・復旧時は利用者行をロックし、確認済みの鍵だけを保存する。 */
    public function verify(Request $request): Response
    {
        return DB::transaction(function () use ($request): Response {
            $user = $this->pending($request, true);
            if (! $user) {
                return $this->cancel($request);
            }
            $session = $request->session();
            $setup = $session->get('admin_mfa.setup');
            $code = $request->post('code');
            $code = is_string($code) ? trim($code) : '';
            if (! $setup && strlen($code) === 21) {
                $remaining = $user->recoveryCodes();
                foreach ($remaining as $index => $value) {
                    if (hash_equals($value, $code)) {
                        unset($remaining[$index]);
                        $user->two_factor_recovery_codes = Crypt::encrypt(json_encode(array_values($remaining), JSON_THROW_ON_ERROR));
                        $user->saveOrFail();
                        $session->regenerate(true);
                        $session->put('admin_mfa.state', $this->state($user));
                        $session->put('admin_mfa.setup', Crypt::encrypt($this->generator->generateSecretKey(32)));
                        Audit::record('mfa_recovery', $user->id);

                        return redirect()->route('admin-mfa.show');
                    }
                }
            }
            $encrypted = $setup ?? $user->two_factor_secret;
            if (! $encrypted || ! preg_match('/^[0-9]{6}$/D', $code) || ! $this->provider->verify(Crypt::decrypt($encrypted), $code)) {
                Audit::record('mfa_failed', $user->id);

                return redirect()->route('admin-mfa.show')->withErrors(['code' => 'コードを確認できません。最新のコードを入力してください。']);
            }
            if ($setup) {
                $codes = array_map(fn () => RecoveryCode::generate(), range(1, 8));
                $user->two_factor_secret = $setup;
                $user->two_factor_recovery_codes = Crypt::encrypt(json_encode($codes, JSON_THROW_ON_ERROR));
                $user->two_factor_confirmed_at = now();
                $user->saveOrFail();
                Audit::record('mfa_registered', $user->id);
            }
            $session->forget('admin_mfa');
            Auth::login($user, false);
            $session->regenerate(true);
            $session->put('mfa_verified', $user->mfaStamp());
            $session->put('lms_last_request', now()->timestamp);
            Audit::record('mfa_verified', $user->id);
            if (isset($codes)) {
                return response()->view('auth.admin-mfa', compact('codes'))->header('Cache-Control', 'no-store, private');
            }

            return (new LoginResponse)->toResponse($request);
        });
    }
}

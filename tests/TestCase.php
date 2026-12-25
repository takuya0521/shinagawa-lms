<?php

namespace Tests;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use PragmaRX\Google2FA\Google2FA;

/**
 * Featureテストで共通利用するLaravel基底テストケース。
 *
 * アプリケーション起動やHTTPテストの共通機能をLaravelの基底クラスから継承する。
 */
abstract class TestCase extends BaseTestCase
{
    /** 認証済み利用者の操作試験では管理者の本人確認も完了した状態にする。 */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        if ($user instanceof User && $user->role === UserRole::Admin) {
            $this->withSession(['mfa_verified' => $user->mfaStamp()]);
        }

        return parent::actingAs($user, $guard);
    }

    protected function enrollAdmin(): void
    {
        $this->assertGuest();
        $key = $this->get('/admin-mfa')->assertOk()->viewData('key');
        $this->post('/admin-mfa', ['code' => (new Google2FA)->getCurrentOtp($key)])
            ->assertOk()->assertSee('復旧コードの保存');
    }
}

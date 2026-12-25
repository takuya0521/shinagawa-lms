<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\OperationLogWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** ブラウザの保護、セッション期限、監査の回帰試験。 */
final class SecurityMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    /** 権限ごとの無操作期限を返す。 */
    public static function roles(): iterable
    {
        yield [UserRole::Admin, 30];
        yield [UserRole::Teacher, 60];
        yield [UserRole::Student, 60];
    }

    /**
     * 前提: 各権限の利用者でログインする。
     * 処理: 期限直前に延長し、再び期限まで待つ。
     * 期待結果: 延長後は利用でき、失効後は更新できない。
     */
    #[DataProvider('roles')]
    public function test_idle_limit(UserRole $role, int $minutes): void
    {
        $user = User::factory()->create(['role' => $role, 'status' => UserStatus::Active]);
        $this->actingAs($user)->get(route('account.password.edit'))
            ->assertOk()->assertSee('data-seconds="'.($minutes * 60).'"', false);
        $this->travel($minutes * 60 - 1)->seconds();
        $this->postJson(route('account.session.extend'))->assertNoContent();
        $this->travel(2)->seconds();
        $this->get('/dashboard')->assertRedirect();
        $this->travel($minutes)->minutes();
        $this->postJson(route('account.session.extend'))->assertUnauthorized();
        $this->assertGuest();
    }

    /**
     * 前提: 未ログインでログイン画面を取得する。
     * 処理: 同種のブラウザ報告を二度送る。
     * 期待結果: 報告専用ポリシーが設定され、記録は種類だけで一回になる。
     */
    public function test_browser_reports_are_minimal(): void
    {
        $this->get('/login')->assertOk()
            ->assertHeader('Permissions-Policy', 'geolocation=(), usb=(), payment=()')
            ->assertHeader('Content-Security-Policy-Report-Only');
        Log::spy();
        $body = json_encode(['csp-report' => ['effective-directive' => 'script-src-elem',
            'document-uri' => 'https://example.test/?code=private']]);
        for ($i = 0; $i < 2; $i++) {
            $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], $body)
                ->assertNoContent()->assertHeaderMissing('Set-Cookie');
        }
        Log::shouldHaveReceived('info')->once()->with('security.csp_report', ['directive' => 'script-src-elem']);
    }

    /**
     * 前提: 管理者と操作詳細が存在する。
     * 処理: 操作ログを保存する。
     * 期待結果: 認証情報だけを伏せ、変更の事実は保持する。
     */
    public function test_redaction_preserves_flags(): void
    {
        $user = User::factory()->create();
        $log = app(OperationLogWriter::class)->write($user, 'update_user', $user, [
            'password_changed' => true, 'before' => ['access_token' => 'private', 'password' => 'private'],
        ])->fresh();
        $this->assertTrue($log->detail['password_changed']);
        $this->assertSame('[REDACTED]', $log->detail['before']['access_token']);
        $this->assertStringNotContainsString('private', json_encode($log->detail));
    }

    /**
     * 前提: 有効な管理者が存在する。
     * 処理: 認証失敗、成功、ログアウトを順に実行する。
     * 期待結果: 認証情報を含めずに監査記録を出力する。
     */
    public function test_authentication_audit(): void
    {
        config(['fortify.admin_mfa' => true]);
        $user = User::factory()->create(['role' => UserRole::Admin, 'status' => UserStatus::Active,
            'password' => 'ExamplePass123']);
        $sink = \Mockery::spy();
        Log::shouldReceive('channel')->with('security')->andReturn($sink);
        foreach (['OtherPass123', 'ExamplePass123'] as $password) {
            $this->post(route('login.store'), ['email' => $user->email, 'password' => $password]);
        }
        $this->enrollAdmin();
        $this->assertAuthenticatedAs($user);
        $this->post(route('logout'));
        $this->assertGuest();
        foreach (['login_failed' => null, 'login' => $user->id, 'logout' => $user->id] as $action => $id) {
            $sink->shouldHaveReceived('info')->with('security.event', ['action' => $action, 'user_id' => $id])->once();
        }
    }
}

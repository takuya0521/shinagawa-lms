<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Security\AuthenticationAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/** 認証制限のメール通知を外部配送なしで確認する。 */
final class AuthenticationAlertTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 有効な管理者だけに個別に通知する。
     *
     * 前提: 管理者2名、停止中の管理者、教員、生徒がいる。
     * 処理: ログインとパスワード変更で制限に達し、時間を進める。
     * 期待結果: 制限時だけ個別に通知され、同じ通知は10分間抑制される。
     */
    public function test_alert_delivery_and_cooldown(): void
    {
        config(['mail.default' => 'array']);
        $messages = Mail::mailer()->getSymfonyTransport()->messages();
        $admins = User::factory()->count(2)->create(['role' => UserRole::Admin, 'status' => UserStatus::Active]);
        User::factory()->create(['role' => UserRole::Admin, 'status' => UserStatus::Suspended]);
        User::factory()->create(['role' => UserRole::Teacher, 'status' => UserStatus::Active]);
        $student = User::factory()->create(['role' => UserRole::Student, 'status' => UserStatus::Active]);
        $data = ['email' => 'sample@example.test', 'password' => 'NotReal123'];
        for ($n = 0; $n < 5; $n++) {
            $this->post(route('login.store'), $data)->assertSessionHasErrors('email');
        }
        $this->assertCount(0, $messages);
        $this->post(route('login.store'), $data)->assertStatus(429);
        $this->post(route('login.store'), $data)->assertStatus(429);
        $this->assertCount(2, $messages);
        $addresses = [];
        foreach ($messages as $sent) {
            $email = $sent->getOriginalMessage();
            $this->assertCount(1, $email->getTo());
            $addresses[] = $email->getTo()[0]->getAddress();
            $this->assertStringContainsString('ログイン', $email->getSubject());
            $this->assertStringNotContainsString($data['email'], $email->getTextBody());
            $this->assertStringNotContainsString($data['password'], $email->getTextBody());
        }
        $this->assertEqualsCanonicalizing($admins->pluck('email')->all(), $addresses);
        $this->actingAs($student);
        for ($n = 0; $n < 5; $n++) {
            $this->put(route('account.password.update'), [])->assertSessionHasErrors('current_password');
        }
        $this->put(route('account.password.update'), [])->assertStatus(429);
        $this->assertCount(4, $messages);
        $this->assertStringContainsString('パスワード変更', $messages->last()->getOriginalMessage()->getSubject());
        $this->travel(9)->minutes();
        app(AuthenticationAlert::class)->send('login.store', 'JST');
        $this->assertCount(4, $messages);
        $this->travel(2)->minutes();
        app(AuthenticationAlert::class)->send('login.store', 'JST');
        $this->assertCount(6, $messages);
    }

    /**
     * 配送失敗時も他の管理者への処理を続ける。
     *
     * 前提: 管理者2名がいる。
     * 処理: 配送時に例外を発生させる。
     * 期待結果: 例外本文を含めず2件の失敗を記録する。
     */
    public function test_transport_failure_is_isolated(): void
    {
        User::factory()->count(2)->create(['role' => UserRole::Admin, 'status' => UserStatus::Active]);
        Log::spy();
        Mail::shouldReceive('raw')->twice()->andThrow(new RuntimeException('private'));
        app(AuthenticationAlert::class)->send('login.store', 'JST');
        Log::shouldHaveReceived('error')->twice()->with('auth.alert_delivery_failed',
            \Mockery::on(fn ($context) => array_keys($context) === ['admin_id', 'type']));
    }
}

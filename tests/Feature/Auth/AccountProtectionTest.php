<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\FinalEvaluation;
use App\Models\GoogleDriveConnection;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** 認証、権限、機密項目の出力制御を確認する。 */
final class AccountProtectionTest extends TestCase
{
    use RefreshDatabase;

    /** 指定した権限の有効な利用者を作成する。 */
    private function account(UserRole $role = UserRole::Admin): User
    {
        return User::factory()->create([
            'role' => $role, 'status' => UserStatus::Active, 'password' => 'CurrentPass123',
        ]);
    }

    /** 権限の異なる全組合せを返す。 */
    public static function otherRoles(): iterable
    {
        foreach (UserRole::cases() as $actor) {
            foreach (UserRole::cases() as $owner) {
                if ($actor !== $owner) {
                    yield $actor->value.' to '.$owner->value => [$actor, $owner];
                }
            }
        }
    }

    /**
     * 全組合せでアクセスが拒否されることを確認する。
     *
     * 前提: 利用中の各権限のアカウント。
     * 処理: 別権限の成績一覧を開く。
     * 期待結果: 全組合せでアクセスが拒否される。
     */
    #[DataProvider('otherRoles')]
    public function test_evaluation_pages_are_role_specific(UserRole $actor, UserRole $owner): void
    {
        $this->actingAs($this->account($actor))
            ->get(route($owner->value.'.evaluations.index'))->assertForbidden();
    }

    /**
     * セッションIDとCSRFトークンが更新され、旧セッションは失効することを確認する。
     *
     * 前提: ログイン中の利用者。
     * 処理: パスワードを変更して旧セッションを再現する。
     * 期待結果: セッションIDとCSRFトークンが更新され、旧セッションは失効する。
     */
    public function test_password_change_rotates_session_and_rejects_old_session(): void
    {
        $user = $this->account();
        $this->actingAs($user)->get(route('account.password.edit'))->assertOk();
        $oldId = session()->getId();
        $oldToken = session()->token();
        $previous = session('password_hash_web');
        $this->assertNotEmpty($previous);
        $this->put(route('account.password.update'), [
            'current_password' => 'CurrentPass123',
            'password' => 'ChangedPass123', 'password_confirmation' => 'ChangedPass123',
        ])->assertSessionHasNoErrors();
        $this->assertNotSame($oldId, session()->getId());
        $this->assertNotSame($oldToken, session()->token());
        $this->get(route('account.password.edit'))->assertOk();
        $this->withSession(['password_hash_web' => $previous])
            ->get(route('account.password.edit'))->assertRedirectToRoute('login');
        $this->assertGuest();
    }

    /**
     * 再利用が拒否され、制限時に入力値を含まない警告が残ることを確認する。
     *
     * 前提: 現在のパスワードを新しい値に指定。
     * 処理: 変更を繰り返す。
     * 期待結果: 再利用が拒否され、制限時に入力値を含まない警告が残る。
     */
    public function test_reuse_is_rejected_and_repeated_requests_are_logged_without_input(): void
    {
        Log::spy();
        $user = $this->account();
        $this->actingAs($user);
        $data = array_fill_keys(['current_password', 'password', 'password_confirmation'], 'CurrentPass123');
        for ($n = 0; $n < 5; $n++) {
            $this->put(route('account.password.update'), $data)->assertSessionHasErrors('password');
        }
        $this->put(route('account.password.update'), $data)->assertStatus(429);
        Log::shouldHaveReceived('warning')->once()->with('auth.rate_limit_exceeded', [
            'route' => 'account.password.update', 'user_id' => $user->id,
        ]);
        $this->assertSame($user->password, $user->fresh()->password);
    }

    /**
     * 認証情報を含めずに警告が記録されることを確認する。
     *
     * 前提: 未ログインの状態。
     * 処理: ログインの回数上限を超える。
     * 期待結果: 認証情報を含めずに警告が記録される。
     */
    public function test_login_limit_is_logged_without_credentials(): void
    {
        Log::spy();
        $data = ['email' => 'test@example.test', 'password' => 'SamplePass123'];
        for ($n = 0; $n < 5; $n++) {
            $this->post(route('login.store'), $data)->assertSessionHasErrors('email');
        }
        $this->post(route('login.store'), $data)->assertStatus(429);
        Log::shouldHaveReceived('warning')->once()->with('auth.rate_limit_exceeded', [
            'route' => 'login.store', 'user_id' => null,
        ]);
    }

    /**
     * 機密項目が除外されることを確認する。
     *
     * 前提: 架空の個人情報、成績、連携情報。
     * 処理: モデルを配列に変換する。
     * 期待結果: 機密項目が除外される。
     */
    public function test_serialization_omits_personal_fields_scores_and_google_credentials(): void
    {
        $connection = new GoogleDriveConnection(['access_token' => 'sampleA', 'refresh_token' => 'sampleB']);
        $this->assertSame('sampleA', $connection->access_token);
        $this->assertSame('sampleB', $connection->refresh_token);
        $this->assertNotSame('sampleA', $connection->getAttributes()['access_token']);
        $this->assertNotSame('sampleB', $connection->getAttributes()['refresh_token']);
        $user = new User(['name' => 'Example', 'email' => 'test@example.test']);
        $user->setRelation('googleDriveConnection', $connection);
        $this->assertSame(['google_drive_connection' => []], $user->toArray());
        $student = new Student([
            'student_name' => 'Example', 'student_no' => '001',
            'affiliation' => 'A', 'partner_school' => 'B',
        ]);
        $this->assertSame([], $student->toArray());
        $scores = array_fill_keys([
            'submission_score', 'attendance_score', 'attitude_score', 'total_score', 'grade_level',
        ], 1);
        $this->assertSame([], (new FinalEvaluation($scores))->toArray());
    }

    /**
     * 長いログインIDにもメール形式の検証を適用する。
     *
     * 前提: 形式が不正な255バイトのログインID。
     * 処理: ログイン画面のフォームを送信する。
     * 期待結果: メール形式のエラーが表示される。
     */
    public function test_long_login_identifier_still_requires_email_format(): void
    {
        $this->post(route('login.store'), [
            'email' => str_repeat('a', 255), 'password' => 'SamplePass123',
        ])->assertSessionHasErrors(['email' => 'メールアドレスは正しいメールアドレス形式で入力してください。']);
    }
}

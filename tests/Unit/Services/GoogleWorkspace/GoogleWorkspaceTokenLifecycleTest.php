<?php

namespace Tests\Unit\Services\GoogleWorkspace;

use App\Exceptions\GoogleWorkspace\GoogleWorkspaceReauthenticationRequiredException;
use App\Http\Controllers\GoogleWorkspace\GoogleWorkspaceController;
use App\Models\GoogleDriveConnection;
use App\Models\User;
use App\Services\GoogleWorkspace\GoogleWorkspaceService;
use App\Services\GoogleWorkspace\Support\GoogleApiClient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 実Google・本番DBを使わず、期限経過後の連携維持と再認証の条件を確認する。
 */
final class GoogleWorkspaceTokenLifecycleTest extends TestCase
{
    private const SCOPE = 'https://www.googleapis.com/auth/drive';

    /**
     * この試験専用のメモリDBとGoogleの偽応答を準備する。
     */
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('database.connections.sqlite.url', null);
        config()->set('cache.default', 'array');
        config()->set('services.google_workspace.client_id', 'test-client');
        config()->set('services.google_workspace.client_secret', 'test-secret');
        config()->set('services.google_workspace.scopes', [self::SCOPE]);
        DB::purge('sqlite');
        Schema::create('google_drive_connections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->text('access_token');
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->text('scope');
            $table->timestamp('last_connected_at')->nullable();
            $table->timestamps();
        });
        Http::preventStrayRequests();
    }

    /**
     * 前提: 更新可能な期限切れトークンがある。
     * 処理: 一時間後・八日後にも利用する。
     * 期待結果: 再認証なしで更新し、更新用トークンを暗号化保持する。
     */
    public function test_refresh_continues_across_hours_and_days(): void
    {
        Http::fake(['oauth2.googleapis.com/token' => Http::sequence()
            ->push(['access_token' => 'first', 'expires_in' => 3600])
            ->push(['access_token' => 'second', 'expires_in' => 3600])]);
        $user = $this->connectedUser();
        $service = app(GoogleWorkspaceService::class);

        $this->assertSame('first', $service->accessToken($user, [self::SCOPE]));
        $this->assertSame('first', $service->accessToken($user, [self::SCOPE]));
        $this->travel(8)->days();
        $this->assertSame('second', $service->accessToken($user, [self::SCOPE]));
        $this->assertSame('persistent-refresh', $user->googleDriveConnection->fresh()->refresh_token);
        $this->assertNotSame('persistent-refresh', DB::table('google_drive_connections')->value('refresh_token'));
        Http::assertSentCount(2);
    }

    /**
     * 前提: 更新応答が新しい更新用トークンを返す。
     * 処理: 有効期限を再度経過して利用する。
     * 期待結果: 次の更新には新しい更新用トークンを使う。
     */
    public function test_rotated_refresh_token_is_used_for_the_next_refresh(): void
    {
        Http::fake(['oauth2.googleapis.com/token' => Http::sequence()
            ->push(['access_token' => 'first', 'refresh_token' => 'rotated-refresh', 'expires_in' => 3600])
            ->push(['access_token' => 'second', 'expires_in' => 3600])]);
        $user = $this->connectedUser();
        $service = app(GoogleWorkspaceService::class);
        $service->accessToken($user, [self::SCOPE]);
        $this->travel(2)->hours();
        $service->accessToken($user, [self::SCOPE]);

        Http::assertSent(fn (Request $request): bool => $request['refresh_token'] === 'rotated-refresh');
        $this->assertSame('rotated-refresh', $user->googleDriveConnection->fresh()->refresh_token);
    }

    /**
     * 前提: Googleが更新権限の失効を通知する。
     * 処理: 期限切れトークンを更新する。
     * 期待結果: 連携情報を削除せず、再認証専用の例外で通知する。
     */
    public function test_invalid_grant_requests_reauthentication_without_deleting_connection(): void
    {
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);
        $user = $this->connectedUser();

        try {
            app(GoogleWorkspaceService::class)->accessToken($user, [self::SCOPE]);
            $this->fail('更新権限の失効を通知する必要があります。');
        } catch (GoogleWorkspaceReauthenticationRequiredException $exception) {
            $this->assertStringContainsString('再承認', $exception->getMessage());
            $this->assertSame(1, GoogleDriveConnection::query()->count());
            $this->assertSame('persistent-refresh', $user->googleDriveConnection->fresh()->refresh_token);
        }
    }

    /**
     * 前提: GoogleトークンAPIで一時的な障害が起きる。
     * 処理: 失敗後に再試行する。
     * 期待結果: 連携情報を維持し、Googleが回復すれば自動更新できる。
     */
    public function test_temporary_failure_keeps_refresh_credentials_for_retry(): void
    {
        Http::fake(['oauth2.googleapis.com/token' => Http::sequence()
            ->push(['error' => 'temporarily_unavailable'], 503)
            ->push(['access_token' => 'recovered', 'expires_in' => 3600])]);
        $user = $this->connectedUser();
        $service = app(GoogleWorkspaceService::class);

        try {
            $service->accessToken($user, [self::SCOPE]);
            $this->fail('一時障害は握りつぶさないこと。');
        } catch (RequestException) {
            $this->assertSame('persistent-refresh', $user->googleDriveConnection->fresh()->refresh_token);
        }

        $this->assertSame('recovered', $service->accessToken($user, [self::SCOPE]));
    }

    /**
     * 前提: 初回連携の応答に更新用トークンがない。
     * 処理: 連携を保存する。
     * 期待結果: 一時間だけ使える不完全な連携を成功扱いにしない。
     */
    public function test_first_connection_requires_a_refresh_token(): void
    {
        Http::fake(['oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'short-lived', 'expires_in' => 3600,
        ])]);
        $user = new User;
        $user->id = 1;
        $user->setRelation('googleDriveConnection', null);

        $this->expectException(GoogleWorkspaceReauthenticationRequiredException::class);
        app(GoogleWorkspaceService::class)->connect($user, 'code', 'https://example.test/callback');
    }

    /**
     * 前提: 再承認でGoogleが更新用トークンを省略する。
     * 処理: 保存済み連携を更新する。
     * 期待結果: 既存の更新権限を失わず接続を維持する。
     */
    public function test_reconnection_keeps_existing_refresh_token_when_omitted(): void
    {
        Http::fake(['oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'reconnected', 'expires_in' => 3600,
        ])]);
        $user = $this->connectedUser();
        $connection = app(GoogleWorkspaceService::class)->connect($user, 'code', 'https://example.test/callback');

        $this->assertSame('persistent-refresh', $connection->refresh_token);
        $this->assertSame('reconnected', $connection->access_token);
    }

    /**
     * 前提: 期限内のトークンをGoogle APIが拒否する。
     * 処理: APIを呼び出す。
     * 期待結果: 更新後一度だけ再送し、再認証なしで成功する。
     */
    public function test_api_unauthorized_response_refreshes_and_retries_once(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'renewed', 'expires_in' => 3600]),
            'www.googleapis.com/drive/v3/files' => Http::sequence()
                ->push(['error' => 'expired'], 401)->push(['files' => []]),
        ]);
        $user = $this->connectedUser();
        $user->googleDriveConnection->forceFill(['token_expires_at' => now()->addHour()])->save();

        $response = app(GoogleApiClient::class)->send(
            $user, [self::SCOPE], 'GET', 'https://www.googleapis.com/drive/v3/files',
        );

        $this->assertSame(200, $response->status());
        Http::assertSentCount(3);
    }

    /**
     * 前提: 有効な保存済み連携がある。
     * 処理: 利用者が明示的に切断する。
     * 期待結果: Googleへ取り消しを要求し、保存済み情報を削除する。
     */
    public function test_explicit_disconnect_removes_connection(): void
    {
        Http::fake(['oauth2.googleapis.com/revoke' => Http::response([])]);
        $user = $this->connectedUser();
        app(GoogleWorkspaceService::class)->disconnect($user);

        $this->assertSame(0, GoogleDriveConnection::query()->count());
        $this->assertNull($user->googleDriveConnection);
        Http::assertSent(fn (Request $request): bool => $request['token'] === 'persistent-refresh');
    }

    /**
     * 前提: Googleが更新権限の失効を通知した。
     * 処理: 非同期のエラー表示を生成する。
     * 期待結果: 単なる一時障害の案内ではなく再承認の導線を表示する。
     */
    public function test_reauthentication_response_contains_reconnect_link(): void
    {
        $user = $this->connectedUser();
        $controller = new GoogleWorkspaceFailureController;

        $response = $controller->renderFailure($user);
        $this->assertStringContainsString('Google連携を再承認', $response->getContent());
        $this->assertStringContainsString(route('google-workspace.connect'), $response->getContent());
        $this->assertStringNotContainsString('時間をおいてください。', $response->getContent());
    }

    /**
     * メモリDBに期限切れの連携を保存し、認証ユーザーへ関連づける。
     *
     * @return User この試験だけで使用する仮ユーザー
     */
    private function connectedUser(): User
    {
        $user = new User;
        $user->id = 1;
        $connection = GoogleDriveConnection::query()->create([
            'user_id' => 1, 'access_token' => 'expired', 'refresh_token' => 'persistent-refresh',
            'token_expires_at' => now()->subMinute(), 'scope' => self::SCOPE,
        ]);
        $user->setRelation('googleDriveConnection', $connection);

        return $user;
    }
}

/**
 * 再認証エラーの共通表示をHTTPルートや実DBなしで検証するアダプター。
 */
final class GoogleWorkspaceFailureController extends GoogleWorkspaceController
{
    /**
     * 再承認専用の例外を表示処理へ渡す。
     *
     * @param  User  $user  仮ユーザー
     * @return Response 再承認リンクを含む応答
     */
    public function renderFailure(User $user): Response
    {
        return $this->asyncOperationFailure(
            new GoogleWorkspaceReauthenticationRequiredException('Google連携を再承認してください。'),
            $user, 'test_google_token_failure', '時間をおいてください。',
        );
    }
}

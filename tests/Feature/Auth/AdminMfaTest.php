<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

final class AdminMfaTest extends TestCase
{
    use RefreshDatabase;

    private function start(?User $user = null): User
    {
        $user ??= User::factory()->create(['remember_token' => null, 'role' => 'admin', 'status' => 'active', 'password' => 'ExamplePass123']);
        $this->post('/login', ['email' => $user->email, 'password' => 'ExamplePass123', 'remember' => '1'])->assertRedirectToRoute('admin-mfa.show');
        $this->assertGuest();

        return $user;
    }

    public function test_enrollment_and_replay(): void
    {
        $user = $this->start();
        $this->get('/dashboard')->assertRedirectToRoute('login');
        $screen = $this->get('/admin-mfa')->assertOk()->assertSee('<svg', false);
        $this->assertTrue($screen->headers->hasCacheControlDirective('no-store'));
        $key = $screen->viewData('key');
        $this->assertNull($user->fresh()->two_factor_secret);
        $engine = new Google2FA;
        $code = $engine->getCurrentOtp($key);
        $result = $this->post('/admin-mfa', compact('code'))->assertOk();
        $this->assertCount(8, $result->viewData('codes'));
        $this->assertTrue($result->headers->hasCacheControlDirective('no-store'));
        $user->refresh();
        $this->assertNotSame($key, $user->two_factor_secret);
        $this->assertArrayNotHasKey('two_factor_secret', $user->toArray());
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $user->toArray());
        $this->assertNull($user->remember_token);
        $this->post('/logout');
        $this->start($user);
        $this->get('/admin-mfa')->assertDontSee($key)->assertDontSee('setup-key');
        $this->post('/admin-mfa', compact('code'))->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/admin-mfa', ['code' => $engine->oathTotp($key, $engine->getTimestamp() + 1)])->assertRedirectToRoute('dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_recovery_requires_new_device_and_rotates_codes(): void
    {
        $user = $this->start();
        $this->enrollAdmin();
        $user->refresh();
        $codes = $user->recoveryCodes();
        $stamp = $user->mfaStamp();
        $this->post('/logout');
        $this->start($user);
        $this->post('/admin-mfa', ['code' => $codes[0]])->assertRedirectToRoute('admin-mfa.show');
        $this->assertGuest();
        $this->assertNotContains($codes[0], $user->fresh()->recoveryCodes());
        $this->post('/admin-mfa/cancel')->assertRedirectToRoute('login');
        $this->start($user);
        $this->post('/admin-mfa', ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->post('/admin-mfa', ['code' => $codes[1]])->assertRedirectToRoute('admin-mfa.show');
        $this->enrollAdmin();
        $this->assertNotSame($stamp, $user->fresh()->mfaStamp());
        $this->assertEmpty(array_intersect($codes, $user->fresh()->recoveryCodes()));
    }

    public function test_expiry_and_changed_accounts(): void
    {
        foreach ([['status' => 'suspended'], ['role' => 'teacher'], ['password' => 'NewPassword123'], []] as $change) {
            $user = $this->start();
            $key = $this->get('/admin-mfa')->viewData('key');
            if ($change) {
                $user->update($change);
            } else {
                $this->travel(11)->minutes();
            }
            $this->post('/admin-mfa', ['code' => (new Google2FA)->getCurrentOtp($key)])->assertRedirectToRoute('login');
            $this->assertGuest();
        }
    }

    public function test_rate_limit_and_guest_session(): void
    {
        $this->get('/admin-mfa')->assertRedirectToRoute('login');
        $user = $this->start();
        foreach (range(1, 5) as $attempt) {
            $this->post('/admin-mfa', ['code' => 'invalid'])->assertSessionHasErrors('code');
        }
        $this->post('/admin-mfa', ['code' => 'invalid'])->assertStatus(429);
        $this->assertGuest();
        $this->be($user);
        $this->get('/dashboard')->assertRedirectToRoute('login');
        $this->assertGuest();
    }
}

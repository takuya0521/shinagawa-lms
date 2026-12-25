<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

final class ResponseHeadersTest extends TestCase
{
    public function test_browser_policy_applies_to_pages_redirects_and_errors(): void
    {
        $this->withoutVite();

        foreach (['/login' => 200, '/dashboard' => 302, '/missing-test-page' => 404] as $uri => $status) {
            $this->get($uri)
                ->assertStatus($status)
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('Referrer-Policy', 'no-referrer')
                ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
        }
    }

    public function test_session_responses_are_private_and_not_stored(): void
    {
        $this->withoutVite();

        foreach (['/login', '/dashboard'] as $uri) {
            $headers = $this->get($uri)->headers;
            $this->assertTrue($headers->hasCacheControlDirective('no-store'));
            $this->assertTrue($headers->hasCacheControlDirective('private'));
        }
    }
}

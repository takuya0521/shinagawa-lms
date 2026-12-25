<?php

namespace App\Listeners;

use Illuminate\Foundation\Http\Events\RequestHandled;

final class SetResponseHeaders
{
    public function handle(RequestHandled $event): void
    {
        $headers = $event->response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'no-referrer');

        // 個別の画面で指定した、より厳しい制限を維持する。
        if (! $headers->has('X-Frame-Options')) {
            $headers->set('X-Frame-Options', 'SAMEORIGIN');
        }

        $headers->set('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; object-src 'none'", false);

        if ($event->request->hasSession()) {
            $headers->set('Cache-Control', 'private, no-store');
        }
    }
}

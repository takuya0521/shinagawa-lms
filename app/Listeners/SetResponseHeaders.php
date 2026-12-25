<?php

namespace App\Listeners;

use Illuminate\Foundation\Http\Events\RequestHandled;

final class SetResponseHeaders
{
    /**
     * ブラウザ保護とキャッシュ制御を応答に追加する。
     *
     * @param  RequestHandled  $event  リクエストと応答
     */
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

        if (str_starts_with((string) $headers->get('Content-Type'), 'text/html')) {
            if (! $headers->has('Permissions-Policy')) {
                $headers->set('Permissions-Policy', 'geolocation=(), usb=(), payment=()');
            }
            // 外部サービスや既存の埋め込みスクリプトは観測のみとする。
            $headers->set('Content-Security-Policy-Report-Only',
                "script-src 'self'; style-src 'self' 'unsafe-inline'; report-uri /csp-report", false);
        }

        if ($event->request->hasSession()) {
            $headers->set('Cache-Control', 'private, no-store');
        }
    }
}

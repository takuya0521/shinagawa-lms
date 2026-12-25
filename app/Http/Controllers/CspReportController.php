<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/** ブラウザが報告した違反の種類だけを集計対象にする。 */
final class CspReportController
{
    /**
     * 入力されたURLやスクリプト本文を記録せず、種類ごとに通知を抑制する。
     *
     * @param  Request  $request  ブラウザからの報告
     * @return Response 空の応答
     */
    public function __invoke(Request $request): Response
    {
        if ($request->header('Content-Type') !== 'application/csp-report'
            || strlen($request->getContent()) > 16384) {
            return response()->noContent();
        }
        $data = json_decode($request->getContent(), true, 8);
        $type = $data['csp-report']['effective-directive'] ?? null;
        if (in_array($type, ['script-src', 'script-src-elem', 'script-src-attr', 'style-src', 'style-src-elem'], true)
            && Cache::add('csp-notice:'.$type, true, 3600)) {
            Log::info('security.csp_report', ['directive' => $type]);
        }

        return response()->noContent();
    }
}

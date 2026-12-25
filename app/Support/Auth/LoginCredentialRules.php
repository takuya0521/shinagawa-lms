<?php

namespace App\Support\Auth;

use App\Rules\PrintableAsciiPassword;
use Closure;
use Egulias\EmailValidator\EmailValidator;
use Egulias\EmailValidator\Validation\RFCValidation;

/**
 * ログイン画面で使用する入力検証規則を一元管理する。
 */
final class LoginCredentialRules
{
    /**
     * ログイン画面の入力検証規則を返す。
     *
     * @param  mixed  $email  検証対象のログインID
     * @return array<string, list<mixed>>
     */
    public static function rules(mixed $email = null): array
    {
        // 既存の255バイトのログインIDには従来のRFC形式検証を適用する。
        $emailRule = 'email';
        if (is_string($email) && strlen($email) === 255) {
            $emailRule = static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || preg_match('/[\x00-\x1F\x7F]/', $value)
                    || ! (new EmailValidator)->isValid($value, new RFCValidation)) {
                    $fail('validation.email')->translate();
                }
            };
        }

        return [
            'email' => [
                'required',
                'string',
                $emailRule,
                'max:255',
            ],
            'password' => [
                'required',
                'string',
                new PrintableAsciiPassword,
            ],
            'remember' => [
                'sometimes',
                'boolean',
            ],
        ];
    }
}

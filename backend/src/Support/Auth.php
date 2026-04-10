<?php

declare(strict_types=1);

namespace App\Support;

use App\Config\Settings;

final class Auth
{
    public static function issueToken(array $user): string
    {
        $payload = [
            'sub' => $user['id'],
            'name' => $user['name'],
            'role' => $user['role'],
            'exp' => time() + 60 * 60 * 8,
        ];

        $encodedPayload = self::base64UrlEncode(json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '{}');
        $signature = hash_hmac('sha256', $encodedPayload, (string) Settings::get('app.key', 'salaoflow-secret'));

        return $encodedPayload . '.' . $signature;
    }

    public static function userFromToken(?string $token): ?array
    {
        if ($token === null || !str_contains($token, '.')) {
            return null;
        }

        [$encodedPayload, $signature] = explode('.', $token, 2);
        $expected = hash_hmac('sha256', $encodedPayload, (string) Settings::get('app.key', 'salaoflow-secret'));

        if (!hash_equals($expected, $signature)) {
            return null;
        }

        $payload = json_decode(self::base64UrlDecode($encodedPayload), true);
        if (!is_array($payload) || ($payload['exp'] ?? 0) < time()) {
            return null;
        }

        return $payload;
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): string
    {
        return base64_decode(strtr($value, '-_', '+/')) ?: '{}';
    }
}

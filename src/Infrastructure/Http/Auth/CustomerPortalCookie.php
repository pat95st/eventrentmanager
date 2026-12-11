<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Auth;

use App\Application\CustomerPortal\CustomerPortalLogin;

/**
 * Cookie of the customer portal session (Migration 206), independent of the
 * PHP session of the staff login: random token, HttpOnly, SameSite=Lax,
 * valid for CustomerPortalLogin::SESSION_DAYS.
 */
final class CustomerPortalCookie
{
    public const NAME = 'erm_portal';

    public static function read(): ?string
    {
        $value = $_COOKIE[self::NAME] ?? null;

        return is_string($value) && preg_match('/^[0-9a-f]{64}$/', $value) === 1 ? $value : null;
    }

    public static function write(string $token): void
    {
        self::send($token, time() + CustomerPortalLogin::SESSION_DAYS * 86400);
        $_COOKIE[self::NAME] = $token;
    }

    public static function clear(): void
    {
        self::send('', time() - 3600);
        unset($_COOKIE[self::NAME]);
    }

    private static function send(string $value, int $expires): void
    {
        if (headers_sent()) {
            return;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['SERVER_PORT'] ?? null) === '443'
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        setcookie(self::NAME, $value, [
            'expires' => $expires,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}

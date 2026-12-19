<?php

declare(strict_types=1);

final class Session
{
    private const COOKIE_NAME = 'vor_recruiter_session';

    public static function start(Config $config): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = self::isHttpsRequest();
        $secure = $config->secureCookies || $isHttps;

        session_name(self::COOKIE_NAME);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'secure' => $secure,
            'samesite' => 'Lax',
        ]);

        session_start();

        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public static function login(string $accessToken, array $recruiter): void
    {
        session_regenerate_id(true);
        $_SESSION['access_token'] = $accessToken;
        self::updateRecruiter($recruiter);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    public static function logout(Config $config): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'] ?? '/',
                    'domain' => $params['domain'] ?? '',
                    'secure' => (bool) ($params['secure'] ?? $config->secureCookies),
                    'httponly' => true,
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public static function isAuthenticated(): bool
    {
        return isset($_SESSION['access_token'])
            && is_string($_SESSION['access_token'])
            && $_SESSION['access_token'] !== '';
    }

    public static function accessToken(): ?string
    {
        return self::isAuthenticated() ? $_SESSION['access_token'] : null;
    }

    public static function recruiter(): ?array
    {
        return isset($_SESSION['recruiter']) && is_array($_SESSION['recruiter'])
            ? $_SESSION['recruiter']
            : null;
    }

    public static function updateRecruiter(array $profile): void
    {
        $_SESSION['recruiter'] = $profile;
    }

    public static function csrfToken(): string
    {
        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function verifyCsrf(?string $submittedToken): bool
    {
        if ($submittedToken === null || $submittedToken === '') {
            return false;
        }
        $expected = $_SESSION['csrf_token'] ?? null;
        if (!is_string($expected) || $expected === '') {
            return false;
        }
        return hash_equals($expected, $submittedToken);
    }

    public static function flash(string $type, string $message): void
    {
        if (!isset($_SESSION['flashes']) || !is_array($_SESSION['flashes'])) {
            $_SESSION['flashes'] = [];
        }
        $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
    }

    public static function consumeFlashes(): array
    {
        $flashes = isset($_SESSION['flashes']) && is_array($_SESSION['flashes'])
            ? $_SESSION['flashes']
            : [];
        unset($_SESSION['flashes']);
        return $flashes;
    }

    private static function isHttpsRequest(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        $forwardedProto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        return $forwardedProto === 'https';
    }
}

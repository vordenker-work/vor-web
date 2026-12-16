<?php

declare(strict_types=1);

final class Config
{
    public readonly string $apiBaseUrl;
    public readonly int $apiTimeoutSeconds;
    public readonly int $apiConnectTimeoutSeconds;
    public readonly bool $secureCookies;

    public function __construct()
    {
        $baseUrl = getenv('API_BASE_URL');
        $this->apiBaseUrl = rtrim($baseUrl !== false && $baseUrl !== '' ? $baseUrl : 'http://backend:8000', '/');

        $timeout = getenv('API_TIMEOUT_SECONDS');
        $this->apiTimeoutSeconds = ($timeout !== false && ctype_digit($timeout) && (int) $timeout > 0)
            ? (int) $timeout
            : 15;

        $connectTimeout = getenv('API_CONNECT_TIMEOUT_SECONDS');
        $this->apiConnectTimeoutSeconds = ($connectTimeout !== false && ctype_digit($connectTimeout) && (int) $connectTimeout > 0)
            ? (int) $connectTimeout
            : 5;

        // Secure cookies default to enabled; override explicitly only for local plain-HTTP dev.
        $secureEnv = getenv('APP_SECURE_COOKIES');
        $this->secureCookies = $secureEnv === false
            ? true
            : !in_array(strtolower(trim($secureEnv)), ['0', 'false', 'no', 'off'], true);
    }
}

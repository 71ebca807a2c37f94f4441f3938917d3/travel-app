<?php
declare(strict_types=1);

namespace app\config;

function load(): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }

    $path = dirname(__DIR__) . '/config/config.php';
    if (!is_file($path)) {
        throw new \RuntimeException('CONFIG_MISSING');
    }

    $config = require $path;
    if (!is_array($config)) {
        throw new \RuntimeException('CONFIG_TIDAK_VALID');
    }

    foreach (['app', 'db', 'session', 'security', 'log'] as $section) {
        if (!isset($config[$section]) || !is_array($config[$section])) {
            throw new \RuntimeException('CONFIG_SECTION_' . strtoupper($section));
        }
    }

    foreach (['auth', 'sopir', 'maint', 'tiket', 'admin', 'super'] as $role) {
        $entry = $config['db']['roles'][$role] ?? null;
        if (!is_array($entry) || !is_string($entry['user'] ?? null) || !is_string($entry['password'] ?? null)) {
            throw new \RuntimeException('CONFIG_DB_ROLE_' . strtoupper($role));
        }
        if ($entry['user'] === '' || $entry['password'] === '') {
            throw new \RuntimeException('CONFIG_DB_ROLE_KOSONG_' . strtoupper($role));
        }
    }

    $dummy = $config['security']['dummy_hash'] ?? null;
    if (!is_string($dummy) || (str_starts_with($dummy, '$argon2id$') === false && str_starts_with($dummy, '$2y$') === false)) {
        throw new \RuntimeException('CONFIG_DUMMY_HASH');
    }

    $secret = $config['security']['app_secret'] ?? null;
    if (!is_string($secret) || strlen($secret) < 32) {
        throw new \RuntimeException('CONFIG_APP_SECRET');
    }

    $baseUrl = $config['app']['base_url'] ?? null;
    if (!is_string($baseUrl) || filter_var($baseUrl, FILTER_VALIDATE_URL) === false) {
        throw new \RuntimeException('CONFIG_BASE_URL');
    }

    // Fail closed on the production contract from arch-plan.md: HTTPS in front
    // of the application, a __Host- cookie, a TLS database connection when the
    // database is reached over TCP, and an explicit proxy allowlist.
    // Read the section directly: $GLOBALS['app_config'] is not set yet here.
    $envName = $config['app']['env'] ?? 'production';
    if (is_string($envName) && $envName === 'production') {
        if (str_starts_with($baseUrl, 'https://') === false) {
            throw new \RuntimeException('CONFIG_PRODUCTION_HTTPS');
        }

        $sessionName = $config['session']['name'] ?? null;
        if (!is_string($sessionName) || str_starts_with($sessionName, '__Host-') === false) {
            throw new \RuntimeException('CONFIG_SESSION_NAME');
        }

        if (!is_array($config['security']['trusted_proxies'] ?? null)) {
            throw new \RuntimeException('CONFIG_TRUSTED_PROXIES');
        }

        $dbHost = $config['db']['host'] ?? '';
        if (is_string($dbHost) && $dbHost !== '' && $dbHost[0] !== '/') {
            $sslMode = $config['db']['sslmode'] ?? '';
            if (!in_array($sslMode, ['require', 'verify-ca', 'verify-full'], true)) {
                throw new \RuntimeException('CONFIG_DB_SSL');
            }
        }
    }

    $GLOBALS['app_config'] = $config;
    $loaded = true;
}

function get(string $key, mixed $default = null): mixed
{
    $config = $GLOBALS['app_config'] ?? null;
    if (!is_array($config)) {
        return $default;
    }

    $cursor = $config;
    foreach (explode('.', $key) as $part) {
        if (!is_array($cursor) || !array_key_exists($part, $cursor)) {
            return $default;
        }
        $cursor = $cursor[$part];
    }
    return $cursor;
}

function env(): string
{
    $env = get('app.env', 'production');
    return is_string($env) ? $env : 'production';
}

function is_production(): bool
{
    return env() === 'production';
}

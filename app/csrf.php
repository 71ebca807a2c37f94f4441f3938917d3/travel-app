<?php
declare(strict_types=1);

namespace app\csrf;

use app\audit;
use app\config;
use app\security;
use app\session;

const LIFETIME = 7200;

function token(string $action): string
{
    $expiry = time() + LIFETIME;
    $mac = hash_hmac('sha256', $action . '|' . $expiry, session\csrf_secret());
    return $expiry . '.' . $mac;
}

function verify(string $action, ?string $token, bool $json = false): void
{
    if (origin_valid() !== true) {
        fail($action, $json);
    }

    if ($token === null || strlen($token) > 300 || !str_contains($token, '.')) {
        fail($action, $json);
    }

    [$expiry, $mac] = explode('.', $token, 2);

    if ($expiry === '' || !ctype_digit($expiry) || (int) $expiry < time()) {
        fail($action, $json);
    }

    $expected = hash_hmac('sha256', $action . '|' . $expiry, session\csrf_secret());
    if (!hash_equals($expected, $mac)) {
        fail($action, $json);
    }
}

function origin_valid(): bool
{
    $base = (string) config\get('app.base_url', '');
    $baseParts = parse_url($base);
    if (!is_array($baseParts) || !isset($baseParts['scheme'], $baseParts['host'])) {
        return false;
    }

    $baseOrigin = strtolower($baseParts['scheme'] . '://' . $baseParts['host'])
        . (isset($baseParts['port']) ? ':' . (int) $baseParts['port'] : '');

    $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
    if (is_string($origin) && $origin !== '') {
        return rtrim(strtolower($origin), '/') === $baseOrigin;
    }

    $referer = $_SERVER['HTTP_REFERER'] ?? null;
    if (is_string($referer) && $referer !== '') {
        $parts = parse_url($referer);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return false;
        }
        $refererOrigin = strtolower($parts['scheme'] . '://' . $parts['host'])
            . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
        return $refererOrigin === $baseOrigin;
    }

    return true;
}

function fail(string $action, bool $json = false): never
{
    audit\record('CSRF_GAGAL', [
        'route'  => security\current_path(),
        'method' => (string) ($_SERVER['REQUEST_METHOD'] ?? ''),
        'aksi'   => $action,
    ]);

    if ($json) {
        security\json_out(['ok' => false, 'error' => 'Permintaan ditolak karena token keamanan tidak valid.'], 403);
    }

    security\abort(403, 'Permintaan ditolak karena token keamanan tidak valid.');
}

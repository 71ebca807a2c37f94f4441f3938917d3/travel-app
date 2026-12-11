<?php
declare(strict_types=1);

namespace app\session;

use app\config;
use app\security;

const IDLE_SECONDS = 1200;
const ABSOLUTE_SECONDS = 28800;

function start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $name = (string) config\get('session.name', '__Host-travel_session');
    $https = security\is_https();

    if (!config\is_production()) {
        if ($https) {
            $name = '__Host-travel_session';
        } else {
            $name = 'travel_session_dev';
        }
    }

    $savePath = (string) config\get('session.save_path');
    if (!is_dir($savePath)) {
        if (!config\is_production()) {
            $savePath = rtrim(sys_get_temp_dir(), '/') . '/travel-sessions-dev';
            if (!is_dir($savePath) && !mkdir($savePath, 0700, true) && !is_dir($savePath)) {
                throw new \RuntimeException('SESSION_PATH_TIDAK_DAPAT_DIBUAT');
            }
        } else {
            throw new \RuntimeException('SESSION_PATH_TIDAK_ADA');
        }
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.sid_length', '48');
    ini_set('session.sid_bits_per_character', '6');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_secure', $https ? '1' : '0');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.save_path', $savePath);

    session_name($name);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    if (session_start() !== true) {
        throw new \RuntimeException('SESSION_TIDAK_DAPAT_DIMULAI');
    }

    $now = time();

    if (!isset($_SESSION['created_at'], $_SESSION['last_activity'], $_SESSION['csrf_secret'])) {
        $_SESSION['created_at'] = $now;
        $_SESSION['last_activity'] = $now;
        $_SESSION['csrf_secret'] = bin2hex(random_bytes(32));
    }

    if (!isset($_SESSION['akun_id'])) {
        return;
    }

    $idle = $now - (int) $_SESSION['last_activity'];
    $absolute = $now - (int) $_SESSION['created_at'];

    if ($idle > IDLE_SECONDS || $absolute > ABSOLUTE_SECONDS) {
        destroy();
        if (security\current_path() !== '/login') {
            security\redirect('/login');
        }
    }
}

function touch(): void
{
    if (isset($_SESSION['akun_id'])) {
        $_SESSION['last_activity'] = time();
    }
}

function regenerate(): void
{
    session_regenerate_id(true);
    $_SESSION['created_at'] = time();
    $_SESSION['last_activity'] = time();
}

function destroy(): void
{
    $_SESSION = [];

    if (session_status() === PHP_SESSION_ACTIVE) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 3600,
            'path'     => $params['path'] !== '' ? $params['path'] : '/',
            'domain'   => $params['domain'] ?? '',
            'secure'   => (bool) ($params['secure'] ?? false),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_destroy();
    }
}

function csrf_secret(): string
{
    $secret = $_SESSION['csrf_secret'] ?? null;
    if (!is_string($secret) || strlen($secret) < 32) {
        throw new \RuntimeException('CSRF_SECRET_TIDAK_ADA');
    }
    return $secret;
}

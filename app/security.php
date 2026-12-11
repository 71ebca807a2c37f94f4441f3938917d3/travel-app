<?php
declare(strict_types=1);

namespace app\security;

use Throwable;

function boot(): void
{
    $GLOBALS['app_request_id'] = bin2hex(random_bytes(8));

    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');

    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        if (!(error_reporting() & $severity)) {
            return false;
        }
        if (in_array($severity, [E_WARNING, E_USER_WARNING, E_RECOVERABLE_ERROR], true)) {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        }
        return false;
    });

    set_exception_handler(static function (Throwable $e): void {
        log_internal(sprintf(
            '%s: %s in %s:%d',
            $e::class,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        ));

        if (function_exists('app\\view\\render_error')) {
            \app\view\render_error(500, request_id());
            return;
        }

        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo '<!doctype html><html lang="id"><meta charset="utf-8"><title>Kesalahan</title>';
        echo '<body><h1>Terjadi kesalahan</h1><p>Permintaan tidak dapat diproses.</p>';
        echo '<p>ID permintaan: ' . e(request_id()) . '</p></body></html>';
    });

    register_shutdown_function(static function (): void {
        $error = error_get_last();
        if ($error === null) {
            return;
        }
        if (!in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            return;
        }
        log_internal(sprintf(
            'FATAL: %s in %s:%d',
            $error['message'],
            $error['file'],
            $error['line']
        ));
    });
}

function request_id(): string
{
    return (string) ($GLOBALS['app_request_id'] ?? 'unknown');
}

function e(mixed $value): string
{
    if ($value === null) {
        return '';
    }
    if (!is_scalar($value)) {
        return '';
    }
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function log_internal(string $message): void
{
    $path = null;
    if (function_exists('app\\config\\get')) {
        $path = \app\config\get('log.path');
    }

    $line = sprintf(
        '[%s] [%s] %s',
        date('c'),
        request_id(),
        str_replace(["\r", "\n"], ' ', $message)
    ) . PHP_EOL;

    if (is_string($path) && $path !== '') {
        error_log($line, 3, $path);
        return;
    }
    error_log($line);
}

function send_headers(): void
{
    if (headers_sent()) {
        return;
    }

    $https = is_https();
    $csp = "default-src 'self'; base-uri 'none'; object-src 'none'; "
        . "frame-ancestors 'none'; form-action 'self'; script-src 'self'; "
        . "style-src 'self'; img-src 'self' data:; font-src 'self'; "
        . "connect-src 'self'; manifest-src 'self'; worker-src 'none'";

    if ($https) {
        $csp .= '; upgrade-insecure-requests';
    }

    header('Content-Security-Policy: ' . $csp);
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-Request-Id: ' . request_id());

    if ($https) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function is_https(): bool
{
    if (($_SERVER['HTTPS'] ?? '') !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (str_starts_with((string) \app\config\get('app.base_url', ''), 'https://')) {
        return true;
    }
    return false;
}

function client_ip(): string
{
    $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if (filter_var($remote, FILTER_VALIDATE_IP) === false) {
        return '0.0.0.0';
    }

    // VM1 is the only host allowed to reach VM2. Trusting its forwarding
    // headers is therefore safe, but only when REMOTE_ADDR is explicitly
    // listed in config. Without this the login throttle and audit log would
    // see every user as VM1's IP.
    $trusted = \app\config\get('security.trusted_proxies', []);
    if (!is_array($trusted) || $trusted === [] || !ip_matches_any($remote, $trusted)) {
        return $remote;
    }

    $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if (!is_string($forwarded) || $forwarded === '') {
        return $remote;
    }

    // Walk from the right (closest hop) and return the first address that is
    // not itself a trusted proxy. This ignores client-supplied leftmost values.
    $hops = array_reverse(array_map('trim', explode(',', $forwarded)));
    foreach ($hops as $hop) {
        if (filter_var($hop, FILTER_VALIDATE_IP) === false) {
            continue;
        }
        if (!ip_matches_any($hop, $trusted)) {
            return $hop;
        }
    }

    return $remote;
}

/**
 * @param array<int, mixed> $ranges
 */
function ip_matches_any(string $ip, array $ranges): bool
{
    foreach ($ranges as $range) {
        if (!is_string($range) || $range === '') {
            continue;
        }
        if (ip_matches($ip, $range)) {
            return true;
        }
    }
    return false;
}

function ip_matches(string $ip, string $range): bool
{
    $parts = explode('/', $range, 2);
    if (isset($parts[1]) && preg_match('/^[0-9]{1,3}$/', $parts[1]) !== 1) {
        return false;
    }
    $network = @inet_pton($parts[0]);
    $address = @inet_pton($ip);
    if ($network === false || $address === false || strlen($network) !== strlen($address)) {
        return false;
    }

    $maxBits = strlen($network) * 8;
    $bits = isset($parts[1]) ? (int) $parts[1] : $maxBits;
    if ($bits < 0 || $bits > $maxBits) {
        return false;
    }

    $wholeBytes = intdiv($bits, 8);
    if ($wholeBytes > 0 && substr($address, 0, $wholeBytes) !== substr($network, 0, $wholeBytes)) {
        return false;
    }

    $remainder = $bits % 8;
    if ($remainder > 0) {
        $mask = (0xFF << (8 - $remainder)) & 0xFF;
        if ((ord($address[$wholeBytes]) & $mask) !== (ord($network[$wholeBytes]) & $mask)) {
            return false;
        }
    }

    return true;
}

function current_path(): string
{
    $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    return is_string($path) && $path !== '' ? $path : '/';
}

function redirect(string $path): never
{
    if (
        $path === ''
        || $path[0] !== '/'
        || str_starts_with($path, '//')
        || preg_match('#^/[A-Za-z0-9/_.?=&%-]*$#', $path) !== 1
        || str_contains($path, "\r")
        || str_contains($path, "\n")
    ) {
        throw new \RuntimeException('REDIRECT_TIDAK_VALID');
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    header('Location: ' . $path, true, 303);
    exit;
}

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');

    echo json_encode(
        $data,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
    );
    exit;
}

function abort(int $status, string $message = ''): never
{
    if (function_exists('app\\view\\render_error')) {
        \app\view\render_error($status, $status === 500 ? request_id() : '', $message);
    }

    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo '<!doctype html><html lang="id"><meta charset="utf-8"><title>Kesalahan</title>';
    echo '<body><h1>Permintaan tidak dapat diproses</h1></body></html>';
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function pull_flash(): ?array
{
    if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    if (!isset($flash['type'], $flash['message'])) {
        return null;
    }

    $allowed = ['success', 'error', 'notice'];
    $type = in_array($flash['type'], $allowed, true) ? (string) $flash['type'] : 'notice';

    return ['type' => $type, 'message' => (string) $flash['message']];
}

function post_scalar(string $key): ?string
{
    $value = $_POST[$key] ?? null;
    return is_string($value) ? $value : null;
}

function query_scalar(string $key): ?string
{
    $value = $_GET[$key] ?? null;
    return is_string($value) ? $value : null;
}

function positive_int(?string $value): ?int
{
    if ($value === null || preg_match('/^[1-9][0-9]{0,9}$/', $value) !== 1) {
        return null;
    }
    $int = (int) $value;
    return $int >= 1 && $int <= 2147483647 ? $int : null;
}

function strict_date(?string $value): ?string
{
    if ($value === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
        return null;
    }
    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('Asia/Jakarta'));
    if ($date === false) {
        return null;
    }
    $errors = \DateTimeImmutable::getLastErrors();
    if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
        return null;
    }
    return $date->format('Y-m-d') === $value ? $value : null;
}

function clean_text(?string $value, int $max = 2000, bool $allowNewlines = true): string
{
    $text = $value ?? '';
    if (preg_match('//u', $text) !== 1) {
        return '';
    }
    $pattern = $allowNewlines
        ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/'
        : '/[\x00-\x1F\x7F]/';
    if (preg_match($pattern, $text) === 1) {
        return '';
    }
    $length = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    if ($length > $max) {
        return '';
    }
    return $text;
}

function text_valid(?string $value, int $max = 2000, bool $allowNewlines = true): bool
{
    $text = $value ?? '';
    if (preg_match('//u', $text) !== 1) {
        return false;
    }
    $pattern = $allowNewlines
        ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/'
        : '/[\x00-\x1F\x7F]/';
    if (preg_match($pattern, $text) === 1) {
        return false;
    }
    $length = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    return $length <= $max;
}

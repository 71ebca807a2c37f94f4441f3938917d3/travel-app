<?php
declare(strict_types=1);

namespace app\audit;

use app\db;
use app\security;
use PDO;
use Throwable;

function json(array $detail): string
{
    $encoded = json_encode(
        $detail,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
    return is_string($encoded) ? $encoded : '{}';
}

/**
 * Record a security event for the current request. Failures are logged and do
 * not replace the primary response.
 */
function record(string $jenis, array $detail = []): void
{
    try {
        $pdo = \app\auth\pdo();

        if ($pdo === null) {
            $pdo = db\connect('auth');
            db\set_ip($pdo, security\client_ip());
        }

        db\call($pdo, 'app.fn_catat_event', [$jenis, json($detail)]);
    } catch (Throwable $e) {
        security\log_internal('AUDIT_EVENT_GAGAL: ' . $e->getMessage());
    }
}

/**
 * Record authentication events. The caller supplies the ag_auth connection.
 * Unlike record(), this is allowed to fail the request: an unlogged login must
 * not be treated as success.
 */
function auth_event(
    PDO $pdo,
    string $jenis,
    string $username,
    ?int $akunId,
    string $hasil,
    string $ip,
    string $userAgent,
    array $detail = []
): void {
    db\call($pdo, 'app.fn_catat_auth', [
        $jenis,
        $username,
        $akunId,
        $hasil,
        $ip,
        $userAgent,
        json($detail),
    ]);
}

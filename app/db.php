<?php
declare(strict_types=1);

namespace app\db;

use PDO;
use PDOException;
use Throwable;

const ROLE_KEYS = ['auth', 'sopir', 'maint', 'tiket', 'admin', 'super'];

/** @var array<string, PDO> */
$GLOBALS['app_db'] = [];

function connect(string $roleKey): PDO
{
    if (!in_array($roleKey, ROLE_KEYS, true)) {
        throw new \InvalidArgumentException('ROLE_KEY_TIDAK_VALID');
    }

    $existing = $GLOBALS['app_db'][$roleKey] ?? null;
    if ($existing instanceof PDO) {
        return $existing;
    }

    $role = \app\config\get('db.roles.' . $roleKey);
    if (!is_array($role)) {
        throw new \RuntimeException('KONFIGURASI_DB_TIDAK_VALID');
    }

    $pdo = new PDO(dsn(), (string) $role['user'], (string) $role['password'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_PERSISTENT         => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $pdo->exec("SET application_name = 'travel-app'");
    $pdo->exec("SET statement_timeout = '5s'");
    $pdo->exec("SET lock_timeout = '2s'");
    $pdo->exec("SET idle_in_transaction_session_timeout = '5s'");

    $GLOBALS['app_db'][$roleKey] = $pdo;
    return $pdo;
}

/**
 * Build the PDO PostgreSQL DSN from config.
 *
 * Production lives on a separate VM (VM2 app -> VM3 database), so TLS is part
 * of the deployment contract. `db.sslmode` is optional for local development
 * and must be `require`, `verify-ca`, or `verify-full` for a production TCP
 * connection. Unix-socket hosts (`/var/run/postgresql`) do not use TLS.
 *
 * Values are validated before they reach the DSN string so a malformed config
 * cannot inject extra libpq parameters.
 */
function dsn(): string
{
    $host = (string) \app\config\get('db.host', '');
    $port = (int) \app\config\get('db.port', 6969);
    $name = (string) \app\config\get('db.name', '');

    if ($host === '' || preg_match('#[\s;]#', $host) === 1) {
        throw new \RuntimeException('KONFIGURASI_DB_TIDAK_VALID');
    }
    if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
        throw new \RuntimeException('KONFIGURASI_DB_TIDAK_VALID');
    }
    if ($port < 1 || $port > 65535) {
        throw new \RuntimeException('KONFIGURASI_DB_TIDAK_VALID');
    }

    $parts = [
        'host=' . $host,
        'port=' . $port,
        'dbname=' . $name,
    ];

    $sslMode = (string) \app\config\get('db.sslmode', '');
    if ($sslMode !== '') {
        $allowed = ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'];
        if (!in_array($sslMode, $allowed, true)) {
            throw new \RuntimeException('KONFIGURASI_DB_SSL_TIDAK_VALID');
        }
        $parts[] = 'sslmode=' . $sslMode;
    }

    foreach (['sslrootcert', 'sslcert', 'sslkey'] as $key) {
        $path = (string) \app\config\get('db.' . $key, '');
        if ($path === '') {
            continue;
        }
        if (preg_match('#[\s;]#', $path) === 1) {
            throw new \RuntimeException('KONFIGURASI_DB_SSL_TIDAK_VALID');
        }
        $parts[] = $key . '=' . $path;
    }

    return 'pgsql:' . implode(';', $parts);
}

function close(string $roleKey): void
{
    unset($GLOBALS['app_db'][$roleKey]);
}

function set_identity(PDO $pdo, int $akunId, string $ip): void
{
    $stmt = $pdo->prepare(
        "SELECT set_config('app.akun_id', :akun, false), set_config('app.ip', :ip, false)"
    );
    $stmt->bindValue(':akun', (string) $akunId, PDO::PARAM_STR);
    $stmt->bindValue(':ip', $ip, PDO::PARAM_STR);
    $stmt->execute();
}

function set_ip(PDO $pdo, string $ip): void
{
    $stmt = $pdo->prepare("SELECT set_config('app.ip', :ip, false)");
    $stmt->bindValue(':ip', $ip, PDO::PARAM_STR);
    $stmt->execute();
}

function transaction(PDO $pdo, callable $callback): mixed
{
    if ($pdo->inTransaction()) {
        throw new \LogicException('TRANSAKSI_BERSARANG');
    }

    $pdo->beginTransaction();
    try {
        $result = $callback();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Call an app function with unique named parameters. Arguments are never
 * interpolated into the SQL text.
 *
 * @param array<int, int|string|null> $args
 * @return array<int, array<string, mixed>>
 */
function call(PDO $pdo, string $function, array $args = []): array
{
    if (preg_match('/^app\.[a-z_]+$/', $function) !== 1) {
        throw new \InvalidArgumentException('FUNCTION_TIDAK_VALID');
    }

    $placeholders = [];
    foreach ($args as $index => $_) {
        $placeholders[] = ':p' . $index;
    }

    $sql = sprintf('SELECT * FROM %s(%s)', $function, implode(', ', $placeholders));
    $stmt = $pdo->prepare($sql);

    foreach ($args as $index => $value) {
        $name = ':p' . $index;
        if ($value === null) {
            $stmt->bindValue($name, null, PDO::PARAM_NULL);
        } elseif (is_int($value)) {
            $stmt->bindValue($name, $value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($name, (string) $value, PDO::PARAM_STR);
        }
    }

    $stmt->execute();
    return $stmt->fetchAll();
}

function error_token(Throwable $e): ?string
{
    $known = [
        'SESSION_TIDAK_VALID',
        'ROLE_TIDAK_VALID',
        'AKSES_DITOLAK',
        'AKSI_TIDAK_VALID',
        'ARMADA_TIDAK_TERSEDIA',
        'TANGGAL_TIDAK_VALID',
        'JADWAL_TIDAK_VALID',
        'SOPIR_TIDAK_VALID',
        'OVERLAP_JADWAL',
        'KAPASITAS_TIDAK_CUKUP',
        'LAPORAN_TIDAK_VALID',
        'KELAYAKAN_TIDAK_VALID',
        'KURSI_TIDAK_VALID',
        'TARIF_TIDAK_VALID',
        'TIKET_SUDAH_ADA',
        'HASH_TIDAK_VALID',
        'AUDIT_LOG_APPEND_ONLY',
    ];

    $message = $e->getMessage();
    foreach ($known as $token) {
        if (str_contains($message, $token)) {
            return $token;
        }
    }
    return null;
}

function is_session_error(Throwable $e): bool
{
    if (!$e instanceof PDOException) {
        return false;
    }
    return error_token($e) === 'SESSION_TIDAK_VALID';
}

function is_access_denied(Throwable $e): bool
{
    return error_token($e) === 'AKSES_DITOLAK';
}

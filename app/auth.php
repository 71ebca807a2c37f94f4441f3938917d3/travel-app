<?php
declare(strict_types=1);

namespace app\auth;

use app\audit;
use app\config;
use app\db;
use app\security;
use app\session;
use PDO;
use PDOException;

function role_db_key(string $role): ?string
{
    return [
        'sopir'             => 'sopir',
        'staff_maintenance' => 'maint',
        'staff_tiket'       => 'tiket',
        'admin_operasional' => 'admin',
        'superadmin'        => 'super',
    ][$role] ?? null;
}

function default_path(string $role): string
{
    return [
        'sopir'             => '/sopir',
        'staff_maintenance' => '/maintenance',
        'staff_tiket'       => '/tiket',
        'admin_operasional' => '/operasional',
        'superadmin'        => '/operasional',
    ][$role] ?? '/login';
}

function user(): ?array
{
    $state = $GLOBALS['app_auth_state'] ?? null;
    if (is_array($state) && ($state['checked'] ?? false) === true) {
        $user = $state['user'] ?? null;
        return is_array($user) ? $user : null;
    }
    return validate_session();
}

function pdo(): ?PDO
{
    $state = $GLOBALS['app_auth_state'] ?? null;
    if (is_array($state) && isset($state['pdo']) && $state['pdo'] instanceof \PDO) {
        return $state['pdo'];
    }
    return null;
}

function validate_session(): ?array
{
    $GLOBALS['app_auth_state'] = ['checked' => true, 'user' => null, 'pdo' => null];

    $akunId = $_SESSION['akun_id'] ?? null;
    $namaRole = $_SESSION['nama_role'] ?? null;

    if (!is_int($akunId) || !is_string($namaRole) || $namaRole === '') {
        return null;
    }

    $roleKey = role_db_key($namaRole);
    if ($roleKey === null) {
        session\destroy();
        return null;
    }

    try {
        $pdo = db\connect($roleKey);
        db\set_identity($pdo, $akunId, security\client_ip());

        $stmt = $pdo->query('SELECT akun_id, nama_role, nama_karyawan FROM app.fn_assert_session()');
        $row = $stmt->fetch();
    } catch (PDOException $e) {
        $code = (string) $e->getCode();
        if ($code === '42501' || db\error_token($e) === 'SESSION_TIDAK_VALID') {
            session\destroy();
            return null;
        }
        throw $e;
    }

    if (!is_array($row)) {
        session\destroy();
        return null;
    }

    if ((int) $row['akun_id'] !== $akunId || (string) $row['nama_role'] !== $namaRole) {
        session\destroy();
        return null;
    }

    $user = [
        'akun_id'       => (int) $row['akun_id'],
        'nama_role'     => (string) $row['nama_role'],
        'nama_karyawan' => (string) $row['nama_karyawan'],
        'username'      => (string) ($_SESSION['username'] ?? ''),
    ];

    $GLOBALS['app_auth_state'] = ['checked' => true, 'user' => $user, 'pdo' => $pdo];
    return $user;
}

function require_roles(array $roles): array
{
    $user = user();

    if ($user === null) {
        security\redirect('/login');
    }

    if (!in_array($user['nama_role'], $roles, true)) {
        audit\record('AKSES_DITOLAK', [
            'route'  => security\current_path(),
            'role'   => $user['nama_role'],
            'method' => (string) ($_SERVER['REQUEST_METHOD'] ?? ''),
        ]);
        security\abort(403, 'Anda tidak memiliki akses ke halaman ini.');
    }

    return $user;
}

function establish(array $row): void
{
    session\regenerate();

    $_SESSION['akun_id'] = (int) $row['akun_id'];
    $_SESSION['nama_role'] = (string) $row['nama_role'];
    $_SESSION['nama_karyawan'] = (string) $row['nama_karyawan'];
    $_SESSION['username'] = (string) $row['username'];
    $_SESSION['created_at'] = time();
    $_SESSION['last_activity'] = time();
    $_SESSION['csrf_secret'] = bin2hex(random_bytes(32));

    $GLOBALS['app_auth_state'] = ['checked' => true, 'user' => null, 'pdo' => null];
}

function argon_options(): array
{
    $options = config\get('security.argon', []);
    if (!is_array($options)) {
        return ['memory_cost' => 65536, 'time_cost' => 3, 'threads' => 2];
    }

    return [
        'memory_cost' => (int) ($options['memory_cost'] ?? 65536),
        'time_cost'   => (int) ($options['time_cost'] ?? 3),
        'threads'     => (int) ($options['threads'] ?? 2),
    ];
}

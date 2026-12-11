<?php
declare(strict_types=1);

namespace app\controllers;

use app\audit;
use app\auth;
use app\config;
use app\csrf;
use app\db;
use app\security;
use app\session;
use app\view;

class AuthController
{
    public function showLogin(): void
    {
        $this->renderLogin();
    }

    public function login(): void
    {
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 1048576) {
            security\abort(413, 'Ukuran permintaan melebihi batas.');
        }

        $contentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
        if ($contentType !== 'application/x-www-form-urlencoded') {
            $this->renderLogin('Permintaan tidak valid.', '', 400);
        }

        $pdo = db\connect('auth');
        $ip = security\client_ip();
        db\set_ip($pdo, $ip);

        csrf\verify('login', security\post_scalar('_csrf'));

        $rawUsername = $_POST['username'] ?? null;
        $rawPassword = $_POST['password'] ?? null;

        if (!is_string($rawUsername) || !is_string($rawPassword)) {
            $this->verifyDummy('');
            audit\auth_event($pdo, 'LOGIN_GAGAL', '', null, 'GAGAL', $ip, $this->userAgent(), [
                'alasan' => 'input_tidak_valid',
            ]);
            db\close('auth');
            $this->renderLogin('Username atau password salah.', '', 401);
        }

        $username = strtolower(trim($rawUsername));
        $validUsername = preg_match('/^[a-z0-9_.-]{3,50}$/', $username) === 1;
        $passwordLength = strlen($rawPassword);
        $validPassword = $passwordLength >= 12 && $passwordLength <= 128;

        $dummy = (string) config\get('security.dummy_hash', '');

        if (!$validUsername || !$validPassword) {
            password_verify($rawPassword, $dummy);
            audit\auth_event($pdo, 'LOGIN_GAGAL', $username, null, 'GAGAL', $ip, $this->userAgent(), [
                'alasan' => 'input_tidak_valid',
            ]);
            db\close('auth');
            $this->renderLogin('Username atau password salah.', $validUsername ? $username : '', 401);
        }

        $blockedStmt = $pdo->prepare(
            'SELECT app.fn_login_terblokir(CAST(:username AS text), CAST(:ip AS inet))'
        );
        $blockedStmt->bindValue(':username', $username, \PDO::PARAM_STR);
        $blockedStmt->bindValue(':ip', $ip, \PDO::PARAM_STR);
        $blockedStmt->execute();
        $blocked = $blockedStmt->fetchColumn() === true;

        if ($blocked) {
            password_verify($rawPassword, $dummy);
            audit\auth_event($pdo, 'LOGIN_DIBLOKIR', $username, null, 'GAGAL', $ip, $this->userAgent(), [
                'alasan' => 'rate_limit',
            ]);
            db\close('auth');
            $this->renderLogin('Terlalu banyak percobaan. Coba lagi nanti.', $username, 429);
        }

        $lookup = $pdo->prepare('SELECT * FROM app.fn_login_lookup(CAST(:username AS text))');
        $lookup->bindValue(':username', $username, \PDO::PARAM_STR);
        $lookup->execute();
        $row = $lookup->fetch();

        $hash = is_array($row) && is_string($row['password_hash'] ?? null)
            ? $row['password_hash']
            : $dummy;

        $passwordOk = password_verify($rawPassword, $hash);

        $reason = null;
        if (!is_array($row)) {
            $reason = 'tidak_ditemukan';
        } elseif (!$passwordOk) {
            $reason = 'password_salah';
        } elseif ((string) ($row['status_akun'] ?? '') !== 'AKTIF') {
            $reason = 'akun_nonaktif';
        } elseif ((string) ($row['status_karyawan'] ?? '') !== 'AKTIF') {
            $reason = 'karyawan_nonaktif';
        }

        if ($reason !== null) {
            $akunId = is_array($row) ? (int) $row['akun_id'] : null;
            audit\auth_event($pdo, 'LOGIN_GAGAL', $username, $akunId, 'GAGAL', $ip, $this->userAgent(), [
                'alasan' => $reason,
            ]);
            db\close('auth');
            $this->renderLogin('Username atau password salah.', $username, 401);
        }

        $akunId = (int) $row['akun_id'];
        $namaRole = (string) $row['nama_role'];

        // fn_catat_auth() updates terakhir_login as a side effect. Set the
        // actor first so the audit trigger attributes that UPDATE to this
        // account instead of recording akun_id NULL.
        db\set_identity($pdo, $akunId, $ip);

        audit\auth_event($pdo, 'LOGIN', $username, $akunId, 'SUKSES', $ip, $this->userAgent(), [
            'role' => $namaRole,
        ]);

        $this->rehashIfNeeded($pdo, $akunId, $hash, $rawPassword);

        $sessionRow = [
            'akun_id'       => $akunId,
            'nama_role'     => $namaRole,
            'nama_karyawan' => '',
            'username'      => $username,
        ];

        db\close('auth');
        auth\establish($sessionRow);

        security\redirect(auth\default_path($namaRole));
    }

    public function logout(): void
    {
        csrf\verify('logout', security\post_scalar('_csrf'));
        session\touch();

        $user = auth\user();
        $pdo = auth\pdo();
        $username = (string) ($_SESSION['username'] ?? '');

        if ($user !== null && $pdo !== null) {
            try {
                audit\auth_event(
                    $pdo,
                    'LOGOUT',
                    $username,
                    $user['akun_id'],
                    'SUKSES',
                    security\client_ip(),
                    $this->userAgent(),
                    []
                );
            } catch (\Throwable $e) {
                security\log_internal('AUDIT_LOGOUT_GAGAL: ' . $e->getMessage());
            }
        }

        session\destroy();
        security\redirect('/login');
    }

    private function renderLogin(string $error = '', string $oldUsername = '', int $status = 200): never
    {
        view\render('login', [
            'title'        => 'Masuk',
            'error'        => $error,
            'old_username' => $oldUsername,
        ], $status);
    }

    private function verifyDummy(string $password): void
    {
        password_verify($password, (string) config\get('security.dummy_hash', ''));
    }

    private function userAgent(): string
    {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        return is_string($ua) ? $ua : '';
    }

    private function rehashIfNeeded(\PDO $pdo, int $akunId, string $hash, string $password): void
    {
        $argon = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $options = $argon === PASSWORD_ARGON2ID ? auth\argon_options() : ['cost' => 12];

        if (!password_needs_rehash($hash, $argon, $options)) {
            return;
        }

        $newHash = password_hash($password, $argon, $options);
        if (!is_string($newHash)) {
            return;
        }

        db\call($pdo, 'app.fn_auth_rehash_password', [$akunId, $newHash]);
    }
}

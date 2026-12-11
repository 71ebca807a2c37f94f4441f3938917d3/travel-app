<?php
declare(strict_types=1);

namespace app\router;

use app\auth;
use app\controllers\AkunController;
use app\controllers\AuditController;
use app\controllers\AuthController;
use app\controllers\BackupController;
use app\controllers\MaintenanceController;
use app\controllers\OperasionalController;
use app\controllers\SopirController;
use app\controllers\TiketController;
use app\security;
use app\session;

const ROUTES = [
    ['GET',  '/login', ['public' => true], AuthController::class, 'showLogin'],
    ['POST', '/login', ['public' => true], AuthController::class, 'login'],
    ['POST', '/logout', ['roles' => ['sopir', 'staff_maintenance', 'staff_tiket', 'admin_operasional', 'superadmin']], AuthController::class, 'logout'],

    ['GET',  '/sopir', ['roles' => ['sopir']], SopirController::class, 'index'],
    ['POST', '/sopir/mulai', ['roles' => ['sopir']], SopirController::class, 'mulai'],
    ['POST', '/sopir/selesai', ['roles' => ['sopir']], SopirController::class, 'selesai'],
    ['POST', '/sopir/inactive', ['roles' => ['sopir']], SopirController::class, 'inactive'],
    ['POST', '/sopir/ping', ['roles' => ['sopir']], SopirController::class, 'ping'],

    ['GET',  '/maintenance', ['roles' => ['staff_maintenance']], MaintenanceController::class, 'index'],
    ['POST', '/maintenance/proses', ['roles' => ['staff_maintenance']], MaintenanceController::class, 'proses'],
    ['POST', '/maintenance/selesai', ['roles' => ['staff_maintenance']], MaintenanceController::class, 'selesai'],

    ['GET',  '/tiket', ['roles' => ['staff_tiket']], TiketController::class, 'index'],
    ['GET',  '/tiket/daftar', ['roles' => ['staff_tiket']], TiketController::class, 'daftar'],
    ['GET',  '/tiket/terbitkan', ['roles' => ['staff_tiket']], TiketController::class, 'form'],
    ['POST', '/tiket/terbitkan', ['roles' => ['staff_tiket']], TiketController::class, 'terbitkan'],

    ['GET',  '/operasional', ['roles' => ['admin_operasional', 'superadmin']], OperasionalController::class, 'index'],
    ['GET',  '/operasional/penugasan', ['roles' => ['admin_operasional', 'superadmin']], OperasionalController::class, 'penugasan'],
    ['POST', '/operasional/penugasan/buat', ['roles' => ['admin_operasional']], OperasionalController::class, 'buat'],
    ['POST', '/operasional/penugasan/ubah', ['roles' => ['admin_operasional']], OperasionalController::class, 'ubah'],
    ['POST', '/operasional/penugasan/batal', ['roles' => ['admin_operasional', 'superadmin']], OperasionalController::class, 'batal'],
    ['GET',  '/operasional/rute', ['roles' => ['admin_operasional', 'superadmin']], OperasionalController::class, 'rute'],
    ['GET',  '/operasional/armada', ['roles' => ['admin_operasional', 'superadmin']], OperasionalController::class, 'armada'],

    ['GET',  '/audit', ['roles' => ['superadmin']], AuditController::class, 'index'],
    ['GET',  '/akun', ['roles' => ['superadmin']], AkunController::class, 'index'],
    ['GET',  '/backup', ['roles' => ['superadmin']], BackupController::class, 'index'],
];

function dispatch(string $method, string $uri): never
{
    $method = strtoupper($method);
    $path = normalize_path($uri);

    $pathMethods = [];
    $match = null;

    foreach (ROUTES as $route) {
        [$routeMethod, $routePath, $options, $class, $action] = $route;
        if ($routePath !== $path) {
            continue;
        }
        $pathMethods[] = $routeMethod;
        if ($routeMethod === $method) {
            $match = [$options, $class, $action];
        }
    }

    if ($match === null) {
        if ($pathMethods !== []) {
            $allow = implode(', ', array_unique($pathMethods));
            if (!headers_sent()) {
                header('Allow: ' . $allow);
            }
            security\abort(405, 'Metode ' . $method . ' tidak diizinkan untuk alamat ini.');
        }
        security\abort(404, 'Alamat yang Anda buka tidak tersedia.');
    }

    [$options, $class, $action] = $match;

    if (($options['public'] ?? false) === true) {
        if ($path === '/login') {
            $user = auth\validate_session();
            if ($user !== null) {
                security\redirect(auth\default_path($user['nama_role']));
            }
        }
        $controller = new $class();
        $controller->{$action}();
        exit;
    }

    $user = auth\validate_session();
    if ($user === null) {
        security\redirect('/login');
    }

    auth\require_roles($options['roles'] ?? []);

    if ($method === 'GET') {
        session\touch();
    }

    $controller = new $class();
    $controller->{$action}();
}

function normalize_path(string $uri): string
{
    $path = parse_url($uri, PHP_URL_PATH);
    if (!is_string($path) || $path === '') {
        security\abort(404, 'Alamat yang Anda buka tidak tersedia.');
    }

    if (preg_match('/[\x00-\x1F\x7F\\\\]/', $path) === 1) {
        security\abort(400, 'Alamat permintaan tidak valid.');
    }

    if (preg_match('/%(2f|5c)/i', $path) === 1) {
        security\abort(400, 'Alamat permintaan tidak valid.');
    }

    $decoded = rawurldecode($path);
    if (str_contains($decoded, '%')) {
        security\abort(400, 'Alamat permintaan tidak valid.');
    }

    if (preg_match('#^/[A-Za-z0-9/_-]*$#', $decoded) !== 1) {
        security\abort(400, 'Alamat permintaan tidak valid.');
    }

    if ($decoded !== '/') {
        $decoded = rtrim($decoded, '/');
    }

    return $decoded === '' ? '/' : $decoded;
}

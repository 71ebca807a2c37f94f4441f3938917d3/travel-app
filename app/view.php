<?php
declare(strict_types=1);

namespace app\view;

use app\auth;
use app\config;
use app\security;

const PAGES = [
    'login'                 => 'pages/login.php',
    'sopir'                 => 'pages/sopir.php',
    'maintenance'           => 'pages/maintenance.php',
    'tiket-index'           => 'pages/tiket-index.php',
    'tiket-pilih'           => 'pages/tiket-pilih.php',
    'tiket-form'            => 'pages/tiket-form.php',
    'tiket-daftar'          => 'pages/tiket-daftar.php',
    'operasional-index'     => 'pages/operasional-index.php',
    'operasional-penugasan' => 'pages/operasional-penugasan.php',
    'operasional-rute'      => 'pages/operasional-rute.php',
    'operasional-armada'    => 'pages/operasional-armada.php',
    'audit'                 => 'pages/audit.php',
    'akun'                  => 'pages/akun.php',
    'backup'                => 'pages/backup.php',
];

function render(string $page, array $data = [], int $status = 200): never
{
    if (!isset(PAGES[$page])) {
        throw new \InvalidArgumentException('VIEW_TIDAK_VALID');
    }

    $data['title'] = isset($data['title']) && is_string($data['title'])
        ? $data['title']
        : 'Ces Mangkati';

    $content = partial(PAGES[$page], $data);
    $user = auth\user();
    $flash = security\pull_flash();

    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');

    require __DIR__ . ($page === 'login' ? '/views/layout-auth.php' : '/views/layout.php');
    exit;
}

function partial(string $relative, array $data): string
{
    $path = __DIR__ . '/views/' . $relative;
    if (!is_file($path)) {
        throw new \RuntimeException('VIEW_FILE_TIDAK_ADA');
    }

    ob_start();
    require $path;
    $content = ob_get_clean();

    return is_string($content) ? $content : '';
}

function render_error(int $status, string $requestId = '', string $message = ''): never
{
    $allowed = [400, 403, 404, 405, 413, 429, 500];
    if (!in_array($status, $allowed, true)) {
        $status = 500;
    }

    $defaults = [
        400 => ['Permintaan tidak valid', 'Data yang dikirim tidak dapat diproses.'],
        403 => ['Akses ditolak', 'Anda tidak memiliki akses ke halaman ini.'],
        404 => ['Halaman tidak ditemukan', 'Alamat yang Anda buka tidak tersedia.'],
        405 => ['Metode tidak diizinkan', 'Halaman ini tidak menerima metode permintaan tersebut.'],
        413 => ['Permintaan terlalu besar', 'Ukuran permintaan melebihi batas yang diizinkan.'],
        429 => ['Terlalu banyak percobaan', 'Tunggu beberapa saat lalu coba lagi.'],
        500 => ['Terjadi kesalahan', 'Permintaan tidak dapat diproses saat ini.'],
    ];

    [$title, $defaultMessage] = $defaults[$status];

    $data = [
        'title'       => $title,
        'status'      => $status,
        'message'     => $message !== '' ? $message : $defaultMessage,
        'request_id'  => $status === 500 ? $requestId : '',
        'app_name'    => (string) config\get('app.name', 'Ces Mangkati'),
        'version'     => (string) config\get('app.version', '1.0.0'),
    ];

    $file = __DIR__ . '/views/errors/' . $status . '.php';
    if (!is_file($file)) {
        $file = __DIR__ . '/views/errors/500.php';
    }

    ob_start();
    require $file;
    $errorContent = (string) ob_get_clean();

    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');

    require __DIR__ . '/views/errors/shell.php';
    exit;
}

function tanggal_id(?string $date): string
{
    if ($date === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
        return (string) $date;
    }
    $value = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('Asia/Jakarta'));
    if ($value === false) {
        return $date;
    }

    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    return (int) $value->format('j') . ' ' . $bulan[(int) $value->format('n')] . ' ' . $value->format('Y');
}

function tanggal_waktu_id(?string $value): string
{
    if ($value === null || $value === '') {
        return '';
    }
    try {
        $date = new \DateTimeImmutable($value, new \DateTimeZone('Asia/Jakarta'));
    } catch (\Exception) {
        return $value;
    }

    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    return (int) $date->format('j') . ' ' . $bulan[(int) $date->format('n')] . ' ' . $date->format('Y')
        . ', ' . $date->format('H.i');
}

function jam(?string $value): string
{
    if ($value === null) {
        return '';
    }
    return str_replace(':', '.', substr($value, 0, 5));
}

function rupiah(mixed $value): string
{
    $number = is_numeric($value) ? (float) $value : 0.0;
    return 'Rp ' . number_format($number, 0, ',', '.');
}

function hari_operasi(int|string $value): string
{
    return [
        1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis',
        5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu',
    ][(int) $value] ?? '-';
}

function role_label(string $role): string
{
    return [
        'sopir'             => 'Sopir',
        'staff_maintenance' => 'Staff maintenance',
        'staff_tiket'       => 'Staff tiket',
        'admin_operasional' => 'Admin operasional',
        'superadmin'        => 'Superadmin',
    ][$role] ?? ucfirst(str_replace('_', ' ', $role));
}

function status_label(string $status): string
{
    return [
        'DIJADWALKAN'      => 'Dijadwalkan',
        'BERANGKAT'        => 'Berangkat',
        'SELESAI'          => 'Selesai',
        'BATAL'            => 'Batal',
        'IDLE'             => 'Siaga',
        'ACTIVE'           => 'Bertugas',
        'INACTIVE'         => 'Tidak aktif',
        'BARU'             => 'Baru',
        'DIPROSES'         => 'Diproses',
        'LAYAK'            => 'Layak',
        'TIDAK_LAYAK'      => 'Tidak layak',
        'AKTIF'            => 'Aktif',
        'NONAKTIF'         => 'Tidak aktif',
        'TERBIT'           => 'Terbit',
        'BELUM_DIPERIKSA'  => 'Belum diperiksa',
        'SUKSES'           => 'Sukses',
        'GAGAL'            => 'Gagal',
    ][strtoupper($status)] ?? ucfirst(strtolower(str_replace('_', ' ', $status)));
}

function status_tone(string $status): string
{
    $normalized = strtoupper($status);

    if (in_array($normalized, ['SELESAI', 'LAYAK', 'SUKSES', 'TERBIT', 'AKTIF', 'IDLE'], true)) {
        return 'success';
    }
    if (in_array($normalized, ['BATAL', 'TIDAK_LAYAK', 'GAGAL', 'INACTIVE', 'NONAKTIF'], true)) {
        return 'danger';
    }
    if (in_array($normalized, ['DIJADWALKAN', 'BERANGKAT', 'BARU', 'DIPROSES', 'ACTIVE', 'BELUM_DIPERIKSA'], true)) {
        return 'warning';
    }

    return 'neutral';
}

function status_mark(string $status): string
{
    return '<span class="status status-' . status_tone($status) . '">'
        . '<span class="status-mark" aria-hidden="true"></span>'
        . security\e(status_label($status)) . '</span>';
}

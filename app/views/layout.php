<?php
declare(strict_types=1);

use function app\auth\default_path;
use function app\csrf\token;
use function app\security\current_path;
use function app\security\e;
use function app\view\role_label;

$current = current_path();
$brandHref = $user !== null ? default_path((string) $user['nama_role']) : '/login';
$role = $user !== null ? (string) $user['nama_role'] : '';

$navGroups = match ($role) {
    'sopir' => [
        'Operasional' => [
            ['/sopir', 'Penugasan saya'],
        ],
    ],
    'staff_maintenance' => [
        'Operasional' => [
            ['/maintenance', 'Ping aktif'],
        ],
    ],
    'staff_tiket' => [
        'Operasional' => [
            ['/tiket', 'Ringkasan'],
            ['/tiket/terbitkan', 'Terbitkan tiket'],
        ],
        'Data' => [
            ['/tiket/daftar', 'Tiket saya'],
        ],
    ],
    'admin_operasional' => [
        'Operasional' => [
            ['/operasional', 'Ringkasan'],
            ['/operasional/penugasan', 'Penugasan'],
        ],
        'Data' => [
            ['/operasional/rute', 'Rute'],
            ['/operasional/armada', 'Armada'],
        ],
    ],
    'superadmin' => [
        'Operasional' => [
            ['/operasional', 'Ringkasan'],
            ['/operasional/penugasan', 'Penugasan'],
        ],
        'Data' => [
            ['/operasional/rute', 'Rute'],
            ['/operasional/armada', 'Armada'],
        ],
        'Sistem' => [
            ['/akun', 'Akun'],
            ['/audit', 'Log aktivitas'],
            ['/backup', 'Backup'],
        ],
    ],
    default => [],
};

$isActive = static function (string $href) use ($current): bool {
    $path = parse_url($href, PHP_URL_PATH);
    if (!is_string($path)) {
        return false;
    }
    return $path === $current;
};

$csrfMeta = isset($data['csrf_token']) && is_string($data['csrf_token']) ? $data['csrf_token'] : null;
$bodyClass = isset($data['body_class']) && is_string($data['body_class']) ? $data['body_class'] : '';
$appName = 'Ces Mangkati';
$appSub = 'Simulasi Manajemen';
$version = (string) \app\config\get('app.version', '1.0.0');

$flashType = $flash !== null ? (string) $flash['type'] : '';
$flashRole = $flashType === 'error' ? 'alert' : 'status';
$flashTitle = match ($flashType) {
    'success' => 'Tersimpan',
    'error'   => 'Gagal menyimpan',
    'notice'  => 'Perhatian',
    default   => 'Pemberitahuan',
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($data['title']) ?> - <?= e($appName) ?></title>
<link rel="stylesheet" href="/assets/app.css">
<?php if ($csrfMeta !== null): ?>
<meta name="csrf-token" content="<?= e($csrfMeta) ?>">
<?php endif; ?>
</head>
<body<?= $bodyClass !== '' ? ' class="' . e($bodyClass) . '"' : '' ?>>
<a class="skip-link" href="#main">Lewati ke konten</a>

<header class="mobile-bar">
  <button type="button" class="mobile-menu" data-drawer-open aria-controls="sidebar" aria-expanded="false">Menu</button>
  <a class="mobile-brand" href="<?= e($brandHref) ?>"><?= e($appName) ?></a>
</header>

<div class="drawer-scrim" data-drawer-close hidden></div>

<aside id="sidebar" class="sidebar" aria-label="Navigasi utama">
  <div class="sidebar-inner">
    <a class="brand" href="<?= e($brandHref) ?>">
      <span class="brand-name"><?= e($appName) ?></span>
      <span class="brand-sub"><?= e($appSub) ?></span>
    </a>

    <button type="button" class="drawer-close" data-drawer-close>Tutup</button>

    <?php if ($user !== null): ?>
      <nav class="nav" aria-label="Navigasi peran">
        <?php foreach ($navGroups as $groupLabel => $items): ?>
          <div class="nav-group">
            <p class="nav-label"><?= e($groupLabel) ?></p>
            <?php foreach ($items as [$href, $label]): ?>
              <a class="nav-item" href="<?= e($href) ?>"<?= $isActive($href) ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
      </nav>

      <div class="account">
        <p class="account-name"><?= e($user['nama_karyawan']) ?></p>
        <p class="account-role"><?= e(role_label((string) $user['nama_role'])) ?></p>
        <form method="post" action="/logout" class="logout-form">
          <input type="hidden" name="_csrf" value="<?= e(token('logout')) ?>">
          <button type="submit" class="button button-secondary button-block">Keluar</button>
        </form>
      </div>
    <?php endif; ?>

    <p class="sidebar-foot">Versi <?= e($version) ?></p>
  </div>
</aside>

<div class="main-column">
  <main id="main" class="content">
    <?php if ($flash !== null): ?>
      <div class="alert alert-<?= e($flashType) ?>" role="<?= e($flashRole) ?>">
        <span class="alert-mark" aria-hidden="true"></span>
        <div class="alert-body">
          <p class="alert-title"><?= e($flashTitle) ?></p>
          <p><?= e($flash['message']) ?></p>
        </div>
      </div>
    <?php endif; ?>

    <?= $content ?>
  </main>

  <footer class="site-foot">
    <span><?= e($appName) ?>. Aplikasi internal, data dummy.</span>
    <span>Versi <?= e($version) ?></span>
  </footer>
</div>

<script src="/assets/app.js" defer></script>
</body>
</html>

<?php
declare(strict_types=1);

use function app\security\e;
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($data['title']) ?> - <?= e($data['app_name']) ?></title>
<link rel="stylesheet" href="/assets/app.css">
</head>
<body class="error-page">
<a class="skip-link" href="#main">Lewati ke konten</a>
<header class="error-brand">
  <span class="brand-name"><?= e($data['app_name']) ?></span>
  <span class="brand-sub">Simulasi Manajemen</span>
</header>
<main id="main" class="error-shell">
  <?= $errorContent ?>
  <p class="error-actions">
    <a class="button button-secondary" href="/login">Kembali ke halaman masuk</a>
  </p>
</main>
<footer class="site-foot error-foot">
  <span><?= e($data['app_name']) ?>. Aplikasi internal, data dummy.</span>
  <span>Versi <?= e($data['version']) ?></span>
</footer>
</body>
</html>

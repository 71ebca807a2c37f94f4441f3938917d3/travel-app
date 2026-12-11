<?php
declare(strict_types=1);

use function app\security\e;
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($data['title']) ?> - Ces Mangkati</title>
<link rel="stylesheet" href="/assets/app.css">
</head>
<body class="auth-page">
<a class="skip-link" href="#main">Lewati ke konten</a>
<main id="main" class="auth-main">
  <?= $content ?>
</main>
<footer class="auth-foot">
  <p>Aplikasi internal, data dummy.</p>
</footer>
</body>
</html>

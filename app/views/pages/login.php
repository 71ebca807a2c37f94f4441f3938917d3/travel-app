<?php
declare(strict_types=1);

use function app\csrf\token;
use function app\security\e;
?>
<section class="auth-card" aria-labelledby="login-title">
  <h1 id="login-title" class="auth-title">
    <span class="auth-name">Ces Mangkati:</span><span class="auth-sub">Simulasi Manajemen</span>
  </h1>
  <p class="auth-intro">Masuk dengan akun kantor yang sudah disiapkan.</p>

  <?php if ($data['error'] !== ''): ?>
    <div class="alert alert-error" role="alert">
      <span class="alert-mark" aria-hidden="true"></span>
      <div class="alert-body">
        <p class="alert-title">Gagal masuk</p>
        <p><?= e($data['error']) ?></p>
      </div>
    </div>
  <?php endif; ?>

  <form method="post" action="/login" autocomplete="on" class="stack-form">
    <input type="hidden" name="_csrf" value="<?= e(token('login')) ?>">

    <div class="field">
      <label for="username">Username <span class="field-note">Wajib</span></label>
      <input id="username" name="username" type="text"
             autocomplete="username" maxlength="50" required
             value="<?= e($data['old_username']) ?>">
    </div>

    <div class="field">
      <label for="password">Password <span class="field-note">Wajib</span></label>
      <input id="password" name="password" type="password"
             autocomplete="current-password" maxlength="128" required>
    </div>

    <button type="submit" class="button button-primary button-block">Masuk</button>
  </form>
</section>

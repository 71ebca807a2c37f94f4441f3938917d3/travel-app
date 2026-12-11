<?php
declare(strict_types=1);

use function app\security\e;
?>
<h1 class="error-title">Halaman tidak ditemukan</h1>
<p class="error-text"><?= e($data['message']) ?></p>
<p class="error-text">Periksa kembali alamat, atau kembali ke halaman utama peran Anda.</p>

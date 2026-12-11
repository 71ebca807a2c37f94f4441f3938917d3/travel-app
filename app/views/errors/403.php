<?php
declare(strict_types=1);

use function app\security\e;
?>
<h1 class="error-title">Akses ditolak</h1>
<p class="error-text"><?= e($data['message']) ?></p>
<p class="error-text">Halaman ini hanya tersedia untuk peran yang berwenang.</p>

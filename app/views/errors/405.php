<?php
declare(strict_types=1);

use function app\security\e;
?>
<h1 class="error-title">Metode tidak diizinkan</h1>
<p class="error-text"><?= e($data['message']) ?></p>
<p class="error-text">Gunakan navigasi aplikasi untuk melanjutkan.</p>

<?php
declare(strict_types=1);

use function app\security\e;
?>
<h1 class="error-title">Permintaan tidak valid</h1>
<p class="error-text"><?= e($data['message']) ?></p>
<p class="error-text">Periksa kembali data yang dikirim lalu coba lagi.</p>

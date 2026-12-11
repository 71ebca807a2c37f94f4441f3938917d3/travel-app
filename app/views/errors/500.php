<?php
declare(strict_types=1);

use function app\security\e;
?>
<h1 class="error-title">Terjadi kesalahan</h1>
<p class="error-text"><?= e($data['message']) ?></p>
<p class="error-text">Catat ID permintaan berikut jika masalah berulang.</p>
<p class="request-id">ID permintaan: <code><?= e($data['request_id']) ?></code></p>

<?php
declare(strict_types=1);

use function app\security\e;
?>
<h1 class="error-title">Permintaan terlalu besar</h1>
<p class="error-text"><?= e($data['message']) ?></p>
<p class="error-text">Kurangi ukuran data lalu coba lagi.</p>

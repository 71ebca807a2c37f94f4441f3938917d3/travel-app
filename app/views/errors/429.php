<?php
declare(strict_types=1);

use function app\security\e;
?>
<h1 class="error-title">Terlalu banyak percobaan</h1>
<p class="error-text"><?= e($data['message']) ?></p>
<p class="error-text">Tunggu beberapa menit sebelum mencoba lagi.</p>

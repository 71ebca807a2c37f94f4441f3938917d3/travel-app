<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

require __DIR__ . '/security.php';
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';

\app\security\boot();
\app\config\load();
\app\security\send_headers();

require __DIR__ . '/session.php';
require __DIR__ . '/csrf.php';
require __DIR__ . '/audit.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/view.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'app\\controllers\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $name = substr($class, strlen($prefix));
    if ($name === '' || preg_match('/^[A-Za-z]+$/', $name) !== 1) {
        return;
    }

    $file = __DIR__ . '/controllers/' . $name . '.php';
    if (is_file($file)) {
        require $file;
    }
});

\app\session\start();

require __DIR__ . '/router.php';

<?php
declare(strict_types=1);

/*
 * Router for PHP's built-in server (quick-deploy only).
 *
 * Existing files under public/ are served directly; every other request goes
 * through public/index.php so the application router sees it. This is only for
 * test/dev deployments; production uses the Nginx/PHP-FPM setup in part 14.
 */

$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
if (!is_string($path) || $path === '' || $path === '/') {
    require __DIR__ . '/../public/index.php';
    return;
}

$publicRoot = realpath(__DIR__ . '/../public');
$candidate = realpath($publicRoot . $path);

if (
    $publicRoot !== false
    && $candidate !== false
    && str_starts_with($candidate, $publicRoot . DIRECTORY_SEPARATOR)
    && is_file($candidate)
) {
    return false;
}

require __DIR__ . '/../public/index.php';

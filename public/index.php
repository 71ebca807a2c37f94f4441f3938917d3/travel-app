<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

\app\router\dispatch(
    (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
    (string) ($_SERVER['REQUEST_URI'] ?? '/')
);

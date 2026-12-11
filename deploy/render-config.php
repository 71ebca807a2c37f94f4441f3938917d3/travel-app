<?php
declare(strict_types=1);

/*
 * Generate config/config.php for a quick-deploy test environment.
 *
 * All values come from QD_* environment variables so the shell script never
 * has to interpolate secrets into a PHP template by hand. The output is written
 * with mode 0600 and is never inside the web root.
 */

function qd_env(string $key): string
{
    $value = getenv($key);
    if ($value === false || $value === '') {
        fwrite(STDERR, "RENDER_CONFIG_ENV_KOSONG: {$key}" . PHP_EOL);
        exit(1);
    }
    return $value;
}

function qd_opt(string $key): string
{
    $value = getenv($key);
    return $value === false ? '' : $value;
}

$port = qd_env('QD_DB_PORT');
if (preg_match('/^[0-9]{1,5}$/', $port) !== 1) {
    fwrite(STDERR, "RENDER_CONFIG_DB_PORT_TIDAK_VALID" . PHP_EOL);
    exit(1);
}

$dbPort = (int) $port;
if ($dbPort < 1 || $dbPort > 65535) {
    fwrite(STDERR, "RENDER_CONFIG_DB_PORT_TIDAK_VALID" . PHP_EOL);
    exit(1);
}

$config = [
    'app' => [
        'name'     => 'Ces Mangkati',
        'env'      => qd_env('QD_APP_ENV'),
        'base_url' => qd_env('QD_BASE_URL'),
        'version'  => '1.0.0',
    ],

    'db' => [
        'host' => qd_env('QD_DB_HOST'),
        'port' => $dbPort,
        'name' => qd_env('QD_DB_NAME'),
        'roles' => [
            'auth'  => ['user' => 'ag_auth',  'password' => qd_env('QD_DB_AUTH_PASSWORD')],
            'sopir' => ['user' => 'ag_sopir', 'password' => qd_env('QD_DB_SOPIR_PASSWORD')],
            'maint' => ['user' => 'ag_maint', 'password' => qd_env('QD_DB_MAINT_PASSWORD')],
            'tiket' => ['user' => 'ag_tiket', 'password' => qd_env('QD_DB_TIKET_PASSWORD')],
            'admin' => ['user' => 'ag_admin', 'password' => qd_env('QD_DB_ADMIN_PASSWORD')],
            'super' => ['user' => 'ag_super', 'password' => qd_env('QD_DB_SUPER_PASSWORD')],
        ],
    ],

    'session' => [
        'name'      => '__Host-travel_session',
        'save_path' => qd_env('QD_SESSION_PATH'),
    ],

    'security' => [
        'app_secret' => qd_env('QD_APP_SECRET'),
        'dummy_hash' => qd_env('QD_DUMMY_HASH'),
        'argon'      => [
            'memory_cost' => 65536,
            'time_cost'   => 3,
            'threads'     => 2,
        ],
    ],

    'log' => [
        'path' => qd_env('QD_LOG_PATH'),
    ],
];

$sslMode = qd_opt('QD_DB_SSLMODE');
if ($sslMode !== '') {
    $config['db']['sslmode'] = $sslMode;
}
$sslRootCert = qd_opt('QD_DB_SSLROOTCERT');
if ($sslRootCert !== '') {
    $config['db']['sslrootcert'] = $sslRootCert;
}

$trustedProxies = array_values(array_filter(array_map(
    'trim',
    explode(',', qd_opt('QD_TRUSTED_PROXIES'))
), static fn (string $item): bool => $item !== ''));
$config['security']['trusted_proxies'] = $trustedProxies;

$out = qd_env('QD_CONFIG_OUT');
$code = "<?php\ndeclare(strict_types=1);\n\nreturn " . var_export($config, true) . ";\n";

if (file_put_contents($out, $code, LOCK_EX) === false) {
    fwrite(STDERR, "RENDER_CONFIG_GAGAL_MENULIS: {$out}" . PHP_EOL);
    exit(1);
}

chmod($out, 0600);

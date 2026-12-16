<?php
declare(strict_types=1);

/*
 * Copy this file to config/config.php on VM2, replace every placeholder, then
 * set the owner and permission so PHP-FPM (www-data) can read it but nobody
 * else can:
 *
 *   chown root:www-data config/config.php
 *   chmod 0640 config/config.php
 *
 * Do not use 0600 with owner root (www-data could not read it) and never use
 * 0644 (every local user could read the secrets).
 *
 * config/config.php is never served by Nginx and never committed.
 * The application reads it only from app/config.php.
 */

return [
    'app' => [
        'name'     => 'Ces Mangkati',
        'env'      => 'production',
        // Lab ini tidak memakai DNS dan diakses lewat IP eksternal VM1
        // (192.168.18.24). Nilai ini harus sama dengan SERVER_NAME di
        // /etc/travel-app/vm1.env.
        'base_url' => 'https://192.168.18.24',
        'version'  => '1.0.0',
    ],

    'db' => [
        // VM3 is on SEG-DB. The app only accepts TLS and verifies VM3's
        // certificate against the private CA copied by deploy-vm/vm2-app.
        'host' => '10.10.22.13',
        'port' => 6969,
        'name' => 'travel_agensi',
        'sslmode' => 'verify-full',
        'sslrootcert' => '/etc/ssl/travel-app/ca.crt',
        // Optional client certificate. Only needed when VM3 requires mTLS.
        // 'sslcert' => '/etc/ssl/travel-app/vm2-client.crt',
        // 'sslkey'  => '/etc/ssl/travel-app/vm2-client.key',
        'roles' => [
            'auth'  => ['user' => 'ag_auth',  'password' => '__DB_AUTH_PASSWORD__'],
            'sopir' => ['user' => 'ag_sopir', 'password' => '__DB_SOPIR_PASSWORD__'],
            'maint' => ['user' => 'ag_maint', 'password' => '__DB_MAINT_PASSWORD__'],
            'tiket' => ['user' => 'ag_tiket', 'password' => '__DB_TIKET_PASSWORD__'],
            'admin' => ['user' => 'ag_admin', 'password' => '__DB_ADMIN_PASSWORD__'],
            'super' => ['user' => 'ag_super', 'password' => '__DB_SUPER_PASSWORD__'],
        ],
    ],

    'session' => [
        // Production name. The loader switches to a plain name only when
        // app.env is "development" and base_url is plain HTTP.
        'name'      => '__Host-travel_session',
        'save_path' => dirname(__DIR__) . '/var/sessions',
    ],

    'security' => [
        // 32 random bytes, for example: php -r 'echo bin2hex(random_bytes(32));'
        'app_secret' => '__APP_SECRET__',
        // Argon2id hash of a throwaway string. deploy-vm/vm2-app/40-config.sh creates it.
        'dummy_hash' => '__DUMMY_HASH__',
        // Only these proxies may supply X-Forwarded-For. VM2 is firewalled to
        // accept traffic from VM1 only, so this is a second layer of defence.
        'trusted_proxies' => ['10.10.11.11'],
        // Argon2id tuning used by the login flow.
        'argon' => [
            'memory_cost' => 65536,
            'time_cost'   => 3,
            'threads'     => 2,
        ],
    ],

    'log' => [
        'path' => dirname(__DIR__) . '/var/logs/app.log',
    ],
];

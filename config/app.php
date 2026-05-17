<?php
declare(strict_types=1);

return [
    'app' => [
        'name' => Env::get('APP_NAME', 'Gestor Economico Hogar'),
        'env' => Env::get('APP_ENV', 'production'),
        'debug' => filter_var(Env::get('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN),
        'url' => rtrim(Env::get('APP_URL', 'http://localhost'), '/'),
        'timezone' => Env::get('APP_TIMEZONE', 'UTC'),
    ],
    'db' => [
        'host' => Env::get('DB_HOST', '127.0.0.1'),
        'port' => (int) Env::get('DB_PORT', '3306'),
        'database' => Env::get('DB_DATABASE', ''),
        'username' => Env::get('DB_USER', ''),
        'password' => Env::get('DB_PASSWORD', ''),
        'charset' => 'utf8mb4',
    ],
    'security' => [
        'session_name' => Env::get('SESSION_NAME', 'hogar_sid'),
        'encryption_key' => Env::get('ENCRYPTION_KEY', ''),
        'password_algo' => PASSWORD_ARGON2ID,
        'password_options' => [
            'memory_cost' => 1 << 16,
            'time_cost' => 4,
            'threads' => 2,
        ],
    ],
];

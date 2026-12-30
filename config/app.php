<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

// Simple PSR-4 autoloader (works with or without Composer vendor/autoload.php)
if (file_exists(BASE_PATH . '/vendor/autoload.php')) {
    require_once BASE_PATH . '/vendor/autoload.php';
} else {
    spl_autoload_register(function (string $class): void {
        $prefix = 'App\\';
        if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
            return;
        }
        $relative = substr($class, strlen($prefix));
        $file = BASE_PATH . '/app/' . str_replace('\\', '/', $relative) . '.php';
        if (file_exists($file)) {
            require_once $file;
        }
    });
}

// Load .env file
$envFile = BASE_PATH . '/.env';
if (!file_exists($envFile)) {
    $envFile = BASE_PATH . '/.env.example';
}
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key);
        $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $val;
            putenv("$key=$val");
        }
    }
}

$timezone = $_ENV['APP_TIMEZONE'] ?? 'Asia/Kolkata';
date_default_timezone_set($timezone);

$debug = filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN);
if ($debug) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', BASE_PATH . '/storage/logs/php_errors.log');
}

// Secure session configuration
if (session_status() === PHP_SESSION_NONE && php_sapi_name() !== 'cli') {
    $sessionName = $_ENV['SESSION_NAME'] ?? 'msme_pos_session';
    session_name($sessionName);
    session_set_cookie_params([
        'lifetime' => (int) ($_ENV['SESSION_LIFETIME'] ?? 7200),
        'path' => '/',
        'domain' => '',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

return [
    'app_name' => $_ENV['APP_NAME'] ?? 'MSME Shop POS',
    'app_env' => $_ENV['APP_ENV'] ?? 'production',
    'app_debug' => $debug,
    'app_url' => rtrim($_ENV['APP_URL'] ?? 'http://localhost:8000', '/'),
    'timezone' => $timezone,
    'db' => [
        'host' => $_ENV['DB_HOST'] ?? '127.0.0.1',
        'port' => (int) ($_ENV['DB_PORT'] ?? 3306),
        'database' => $_ENV['DB_DATABASE'] ?? 'msme_pos',
        'username' => $_ENV['DB_USERNAME'] ?? 'root',
        'password' => $_ENV['DB_PASSWORD'] ?? '',
        'charset' => 'utf8mb4',
    ],
    'api_token_ttl' => (int) ($_ENV['API_TOKEN_TTL'] ?? 86400),
    'rate_limit_max' => (int) ($_ENV['RATE_LIMIT_MAX_ATTEMPTS'] ?? 10),
    'rate_limit_decay' => (int) ($_ENV['RATE_LIMIT_DECAY_SECONDS'] ?? 300),
];

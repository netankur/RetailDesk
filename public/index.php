<?php

declare(strict_types=1);

$config = require dirname(__DIR__) . '/config/app.php';

use App\Helpers\Database;
use App\Helpers\Request;
use App\Helpers\Response;
use App\Helpers\Router;

Database::init($config['db']);

// Serve static assets when using PHP built-in server
if (php_sapi_name() === 'cli-server') {
    $filePath = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_file($filePath)) {
        return false;
    }
}

$router = new Router();
$method = Request::method();
$path = Request::path();

// Load routes
require BASE_PATH . '/routes/api.php';
require BASE_PATH . '/routes/web.php';

try {
    $matched = $router->dispatch($method, $path);
    if (!$matched) {
        if (str_starts_with($path, '/api/')) {
            Response::error('API endpoint not found.', 404);
        }
        http_response_code(404);
        echo '<div style="font-family:sans-serif;padding:60px;text-align:center;"><h1>404</h1><p>Page not found.</p><a href="/">Go to Dashboard</a></div>';
    }
} catch (\Throwable $e) {
    $status = ($e->getCode() >= 400 && $e->getCode() < 600) ? (int) $e->getCode() : 500;
    error_log(sprintf('[%s] %s in %s:%d', get_class($e), $e->getMessage(), $e->getFile(), $e->getLine()));
    if (str_starts_with($path, '/api/')) {
        $msg = ($status < 500 || $config['app_debug']) ? $e->getMessage() : 'Internal server error.';
        Response::error($msg, $status);
    }
    http_response_code($status);
    echo '<div style="font-family:sans-serif;padding:40px;"><h2>Error ' . $status . '</h2><p>' . htmlspecialchars($config['app_debug'] ? $e->getMessage() : 'An unexpected error occurred.') . '</p></div>';
}

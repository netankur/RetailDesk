<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Helpers\Request;
use App\Helpers\Response;
use App\Services\AuthService;

class AuthMiddleware
{
    public static function requireApi(): array
    {
        $token = Request::bearerToken();
        $user = $token ? AuthService::userFromToken($token) : AuthService::userFromSession();
        if (!$user) {
            Response::error('Authentication required.', 401);
        }
        AuthService::setCurrentUser($user);
        return $user;
    }

    public static function requireWeb(): array
    {
        $user = AuthService::userFromSession();
        if (!$user) {
            Response::redirect('/login');
        }
        return $user;
    }

    public static function requirePermission(string $permission, bool $isApi = true): void
    {
        $user = AuthService::currentUser();
        if (!AuthService::hasPermission($permission, $user)) {
            if ($isApi) {
                Response::error('You do not have permission to perform this action.', 403);
            }
            http_response_code(403);
            echo '<div style="font-family:sans-serif;padding:40px;text-align:center;"><h2>403 Forbidden</h2><p>You do not have permission to access this page.</p><a href="/">Back to Dashboard</a></div>';
            exit;
        }
    }
}

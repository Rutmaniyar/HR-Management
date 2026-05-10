<?php

namespace App\Middleware;

use App\Core\Auth;

final class AuthMiddleware
{
    public static function require(string $permission): void
    {
        if (!Auth::check()) {
            redirect('login');
        }
        if (!Auth::can($permission)) {
            http_response_code(403);
            exit('Forbidden');
        }
    }
}

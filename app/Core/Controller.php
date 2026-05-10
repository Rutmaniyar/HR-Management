<?php

namespace App\Core;

abstract class Controller
{
    protected function render(string $view, array $data = []): void
    {
        View::render($view, $data);
    }

    protected function requireLogin(): void
    {
        if (!Auth::check()) {
            redirect('login');
        }
    }

    protected function requirePermission(string $permission): void
    {
        $this->requireLogin();
        if (!Auth::can($permission)) {
            http_response_code(403);
            View::render('errors/403', ['permission' => $permission]);
            exit;
        }
    }
}

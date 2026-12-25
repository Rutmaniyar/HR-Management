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

    protected function abort(int $status, string $message = ''): never
    {
        if (!in_array($status, [403, 404], true)) {
            throw new \InvalidArgumentException('Unsupported error status.');
        }
        http_response_code($status);
        View::render('errors/' . $status, [
            'message' => $message,
            'title' => $status === 403 ? 'Access Denied' : 'Page Not Found',
        ]);
        exit;
    }
}

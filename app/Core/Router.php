<?php

namespace App\Core;

use App\Support\FeatureRegistry;

final class Router
{
    private array $routes = [];

    public function get(string $path, array $handler, array $options = []): void
    {
        $this->add('GET', $path, $handler, $options);
    }

    public function post(string $path, array $handler, array $options = []): void
    {
        $this->add('POST', $path, $handler, $options);
    }

    private function add(string $method, string $path, array $handler, array $options): void
    {
        $pattern = '#^' . preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', '/' . trim($path, '/')) . '$#';
        $this->routes[] = compact('method', 'path', 'pattern', 'handler', 'options');
    }

    public function dispatch(): void
    {
        if (!installed() && !str_starts_with(Request::path(), '/install')) {
            redirect('install/');
        }

        foreach ($this->routes as $route) {
            if ($route['method'] !== Request::method()) {
                continue;
            }

            if (!preg_match($route['pattern'], Request::path(), $matches)) {
                continue;
            }

            if (($route['options']['auth'] ?? false) && !Auth::check()) {
                redirect('login');
            }

            if (!empty($route['options']['feature']) && !FeatureRegistry::enabled($route['options']['feature'])) {
                http_response_code(404);
                View::render('errors/404', ['message' => 'This feature is not enabled for your organisation.']);
                return;
            }

            if (!empty($route['options']['permission']) && !Auth::can($route['options']['permission'])) {
                http_response_code(403);
                View::render('errors/403', ['permission' => $route['options']['permission']]);
                return;
            }

            if (Request::method() === 'POST' && ($route['options']['csrf'] ?? true)) {
                Csrf::requireValid();
            }

            if (Request::method() === 'POST' && !in_array($route['path'], [
                '/login', '/login/verify', '/logout', '/profile/security', '/password/forgot', '/password/reset',
            ], true) && !\App\Services\LicenseService::writable()) {
                http_response_code(423);
                header('Content-Type: text/plain; charset=UTF-8');
                echo 'Changes are paused. Your information is still available. Contact your administrator about the license.';
                return;
            }

            [$class, $method] = $route['handler'];
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            call_user_func_array([new $class(), $method], $params);
            return;
        }

        http_response_code(404);
        View::render('errors/404');
    }
}

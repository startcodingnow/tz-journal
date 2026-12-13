<?php
declare(strict_types=1);

namespace App;

class Router
{
    /** @var array<int, array{m: string, p: string, h: array}> */
    private array $routes = [];

    public function get(string $path, array $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, array $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    private function add(string $method, string $path, array $handler): void
    {
        $this->routes[] = ['m' => $method, 'p' => $path, 'h' => $handler];
    }

    public function dispatch(string $method, string $uri): void
    {
        foreach ($this->routes as $route) {
            if ($route['m'] !== $method) {
                continue;
            }
            if ($route['p'] === $uri) {
                $this->invoke($route['h']);
                return;
            }
            // Path with {param} placeholders.
            $pattern = preg_replace('~/\{(\w+)\}~', '/(?P<$1>[^/]+)', $route['p']);
            if ($pattern !== $route['p'] && preg_match('~^' . $pattern . '$~', $uri, $m) === 1) {
                $named = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
                $this->invoke($route['h'], $named);
                return;
            }
        }
        view('errors/404', [], 404);
    }

    private function invoke(array $handler, array $params = []): void
    {
        [$class, $method] = $handler;
        $controller = new $class();
        $controller->{$method}(...array_values($params));
    }
}

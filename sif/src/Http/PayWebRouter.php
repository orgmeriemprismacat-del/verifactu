<?php

namespace Prisma\Sif\Http;

final class PayWebRouter
{
    public function __construct(private array $routes)
    {
    }

    /** No user input is ever used as a filesystem path. */
    public function resolve(string $uri, string $method): array
    {
        $path = explode('?', $uri, 2)[0];
        foreach ($this->routes['pages'] as $prefix => $file) {
            if ($path === '/' . $prefix || str_starts_with($path, '/' . $prefix . '/')) {
                $methods = (in_array($prefix, ['packs/confirmacio', 'descompte-curs-grup/confirmacio'], true) || isset(PayBrowserPrivacy::TOKEN_ROUTES[$prefix])) ? ['GET', 'HEAD', 'POST'] : ['GET', 'HEAD'];
                $key = $path === '/' . $prefix ? '' : substr($path, strlen('/' . $prefix . '/'));
                return $this->result($file, $method, $methods, rawurldecode($key));
            }
        }
        foreach ($this->routes['post'] as $prefix => $file) {
            if ($path === '/' . $prefix || $path === '/' . $prefix . '/') {
                return $this->result($file, $method, ['POST']);
            }
        }
        foreach (['callbacks' => ['POST'], 'returns' => ['GET', 'HEAD', 'POST']] as $group => $methods) {
            foreach ($this->routes[$group] as $file) {
                if ($path === '/' . $file) return $this->result($file, $method, $methods);
            }
        }
        foreach ($this->routes['ajax'] as $file) {
            if ($path === '/ajax/' . $file) {
                return $this->result('ajax/' . $file, $method, ['GET', 'HEAD', 'POST']);
            }
        }
        foreach ($this->routes['styles'] ?? [] as $file) {
            if ($path === '/css1619773569/' . $file) {
                $result = $this->result('css1619773569/' . $file, $method, ['GET', 'HEAD']);
                $result['type'] = 'text/css; charset=utf-8';
                return $result;
            }
        }
        foreach ($this->routes['scripts'] as $file) {
            if ($path === '/js1619773569/' . $file) {
                $result = $this->result('js1619773569/' . $file, $method, ['GET', 'HEAD']);
                $result['type'] = 'application/javascript; charset=utf-8';
                return $result;
            }
        }
        return ['status' => 404];
    }

    private function result(string $file, string $method, array $methods, ?string $key = null): array
    {
        if (!in_array($method, $methods, true)) return ['status' => 405, 'allow' => implode(', ', $methods)];
        return ['status' => 200, 'file' => $file, 'key' => $key];
    }
}

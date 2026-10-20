<?php

namespace Prisma\Sif\Http;

final class PayWebRouter
{
    public function __construct(private array $routes)
    {
    }

    /** Only the PAY host belonging to the active SIF_ENV may serve checkout. */
    public static function expectedPayHost(string $environment): ?string
    {
        return [
            'development' => 'pay-dev.prisma.cat',
            'test' => 'pay-test.prisma.cat',
            'preproduction' => 'pay-pre.prisma.cat',
            'production' => 'pay.prisma.cat',
        ][$environment] ?? null;
    }

    public static function isExpectedPayHost(string $environment, string $host): bool
    {
        $expected = self::expectedPayHost($environment);
        // Host is case-insensitive under DNS, but no port, trailing dot,
        // whitespace, forwarded host, or unrecognized environment is accepted.
        return $expected !== null && strcasecmp($host, $expected) === 0;
    }

    /**
     * Resolve a checked-out PAY runtime, disjoint from its public DocumentRoot.
     *
     * Reject both descendants AND ancestors of public/, including symlinks:
     * an ancestor of public is not a private checkout, even if routes appear
     * to resolve. Only absolute configured paths are meaningful in deployment.
     *
     * @return string|false Real absolute directory, or false if unsafe.
     */
    public static function privateCheckoutRoot(string $configured, string $publicRoot): string|false
    {
        $driveAbsolute = strlen($configured) > 2
            && ctype_alpha($configured[0])
            && $configured[1] === ':'
            && ($configured[2] === '/' || $configured[2] === '\\');
        if ($configured === '' || ($configured[0] !== '/' && !$driveAbsolute)) {
            return false;
        }
        $runtime = realpath($configured);
        $public = realpath($publicRoot);
        if ($runtime === false || $public === false
            || !is_dir($runtime) || !is_dir($public)) {
            return false;
        }
        $normalize = static function (string $path): string {
            $value = rtrim(str_replace('\\', '/', $path), '/');
            return DIRECTORY_SEPARATOR === '\\' ? strtolower($value) : $value;
        };
        $runtimePath = $normalize($runtime);
        $publicPath = $normalize($public);
        if ($runtimePath === $publicPath
            || str_starts_with($runtimePath . '/', $publicPath . '/')
            || str_starts_with($publicPath . '/', $runtimePath . '/')) {
            return false;
        }
        return $runtime;
    }

    /** No user input is ever used as a filesystem path. */
    public function resolve(string $uri, string $method): array
    {
        $path = explode('?', $uri, 2)[0];
        foreach ($this->routes['pages'] as $prefix => $file) {
            if ($path === '/' . $prefix || str_starts_with($path, '/' . $prefix . '/')) {
                $methods = ($prefix === 'packs/confirmacio' || isset(PayBrowserPrivacy::TOKEN_ROUTES[$prefix])) ? ['GET', 'HEAD', 'POST'] : ['GET', 'HEAD'];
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

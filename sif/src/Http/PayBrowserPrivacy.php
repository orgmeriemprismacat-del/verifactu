<?php

namespace Prisma\Sif\Http;

/** Browser transport only: a cookie is never proof of payment or token validity. */
final class PayBrowserPrivacy
{
    public const TOKEN_ROUTES = [
        'confirmacio' => 'mostrar_confirmacio_inscripcio_automatic.php',
        'pagament' => 'mostrar_pagina_pagament_automatic.php',
        'pagaments' => 'mostrar_pagina_pagament_grup_automatic.php',
        'tallers/confirmacio' => 'mostrar_confirmacio_taller_automatic.php',
        'regal/confirmacio' => 'mostrar_confirmacio_regal_pagament_automatic.php',
        'regal/pagament' => 'mostrar_pagina_pagament_regal_automatic.php',
        'bescanvia/confirmacio' => 'mostrar_confirmacio_bescanvia.php',
    ];

    public static function policy(string $environment): string
    {
        $web = [
            'development' => 'https://web-dev.prisma.cat',
            'preproduction' => 'https://web-pre.prisma.cat',
            'production' => 'https://www.prisma.cat',
            'test' => '',
        ];
        if (!array_key_exists($environment, $web)) {
            throw new \RuntimeException('PAY_PRIVACY_ENVIRONMENT_NOT_CONFIGURED');
        }
        $assets = "'self'" . ($web[$environment] === '' ? '' : ' ' . $web[$environment]);
        $bank = $environment === 'production'
            ? 'https://sis.redsys.es/sis/realizarPago'
            : 'https://sis-t.redsys.es:25443/sis/realizarPago';
        // Inline legacy code still requires unsafe-inline; do not claim XSS isolation.
        return "default-src 'none'; script-src $assets 'unsafe-inline'; "
            . "connect-src $assets; style-src $assets 'unsafe-inline'; "
            . "img-src $assets data:; font-src $assets data:; "
            . "form-action 'self' $bank; frame-src 'none'; object-src 'none'; "
            . "base-uri 'self'; frame-ancestors 'none'";
    }

    public static function cookieName(string $endpoint, string $view): string
    {
        return 'pay_access_' . substr(hash('sha256', $endpoint), 0, 16) . '_' . $view;
    }

    /** Returns true only after emitting a terminal response/redirect. */
    public static function exchange(array $route, string $uri, string $method): bool
    {
        // UC-015: preserve only the opaque PACK read selector through the
        // bank's cross-site return. The generic 'resposta*' fallback below
        // otherwise strips ?view= and makes status recovery impossible.
        // Always POST/Redirect/GET to discard Redsys form fields.
        if (($route['file'] ?? null) === 'respostaPagamentPack.php'
            && in_array($method, ['GET', 'HEAD', 'POST'], true)) {
            $clean = '/respostaPagamentPack.php';
            $query = (string) (parse_url($uri, PHP_URL_QUERY) ?? '');
            $views = [];
            foreach (explode('&', $query) as $part) {
                if (str_starts_with($part, 'view=')) {
                    $views[] = substr($part, 5);
                }
            }
            $allowed = count($views) === 1
                && preg_match('/^[a-f0-9]{32}$/D', $views[0]) === 1
                ? 'view=' . $views[0] : '';
            if ($method === 'POST' || $query !== $allowed) {
                header('Location: ' . $clean . ($allowed === '' ? '' : '?' . $allowed), true, 303);
                return true;
            }
            return false;
        }
        // The two generic return pages are shared by CURS and GRUP.
        // Preserve one *non-authorizing* read selector of exactly one channel.
        // Both selectors together or any bank query fields are stripped.
        // UC-016 owns the GRUP reader; only the common privacy boundary lives
        // here, avoiding a second competing implementation of that reader.
        if (in_array($route['file'] ?? '', ['respostaOkPagamentAutomatic.php', 'respostaKoPagamentAutomatic.php'], true)
            && in_array($method, ['GET', 'HEAD', 'POST'], true)) {
            $clean = '/' . $route['file'];
            $query = (string) (parse_url($uri, PHP_URL_QUERY) ?? '');
            $course = [];
            $group = [];
            foreach (explode('&', $query) as $part) {
                if (str_starts_with($part, 'view=')) $course[] = substr($part, 5);
                if (str_starts_with($part, 'groupview=')) $group[] = substr($part, 10);
            }
            $allowed = '';
            if (count($course) === 1 && $group === []
                && preg_match('/^[a-f0-9]{32}$/D', $course[0]) === 1) {
                $allowed = 'view=' . $course[0];
            } elseif (count($group) === 1 && $course === []
                && preg_match('/^[a-f0-9]{32}$/D', $group[0]) === 1) {
                $allowed = 'groupview=' . $group[0];
            }
            if ($method === 'POST' || $query !== $allowed) {
                header('Location: ' . $clean . ($allowed === '' ? '' : '?' . $allowed), true, 303);
                return true; // Never render Redsys POST parameters.
            }
            return false;
        }
        if (isset($route['file']) && str_starts_with($route['file'], 'resposta')
            && in_array($method, ['GET', 'HEAD'], true) && str_contains($uri, '?')) {
            header('Location: ' . explode('?', $uri, 2)[0], true, 303);
            return true;
        }
        if (!isset($route['file']) || !str_starts_with($route['file'], 'pagina_')) return false;
        $path = explode('?', $uri, 2)[0];
        foreach (self::TOKEN_ROUTES as $prefix => $endpoint) {
            $clean = '/' . $prefix . '/';
            if ($path !== '/' . $prefix && !str_starts_with($path, $clean)) continue;
            // A public selector binds each tab to its own HttpOnly cookie. It grants no access alone.
            $view = bin2hex(random_bytes(8));
            $cookie = self::cookieName($endpoint, $view);
            $options = ['path' => '/ajax/' . $endpoint, 'secure' => true,
                'httponly' => true, 'samesite' => 'Strict'];
            $token = (string) ($route['key'] ?? '');
            if ($method === 'POST') {
                $hosts = ['development' => 'pay-dev.prisma.cat', 'test' => 'pay-test.prisma.cat',
                    'preproduction' => 'pay-pre.prisma.cat', 'production' => 'pay.prisma.cat'];
                $host = $hosts[(string) getenv('SIF_ENV')] ?? '';
                if ($host === '' || ($_SERVER['HTTP_HOST'] ?? '') !== $host
                    || ($_SERVER['HTTP_ORIGIN'] ?? '') !== 'https://' . $host
                ) {
                    http_response_code(403);
                    return true;
                }
                $value = $_POST['accessToken'] ?? null;
                $token = is_string($value) ? $value : '';
            }
            if ($token === '' && $method !== 'POST') {
                // Strip unknown GET parameters at the gateway, before PHP renders
                // or any page script runs. Only the public view selector survives.
                $query = parse_url($uri, PHP_URL_QUERY);
                if (is_string($query) && $query !== '') {
                    $params = [];
                    parse_str($query, $params);
                    $viewParam = $params['view'] ?? null;
                    $allowedQuery = is_string($viewParam)
                        && preg_match('/^[a-f0-9]{16}$/D', $viewParam) === 1
                        ? 'view=' . $viewParam
                        : '';
                    if ($query !== $allowedQuery) {
                        header('Location: ' . $clean . ($allowedQuery === '' ? '' : '?' . $allowedQuery), true, 303);
                        return true;
                    }
                }
                return false;
            }
            if (strlen($token) > 2048 || preg_match('#^[A-Za-z0-9._~+/=-]+$#D', $token) !== 1) {
                setcookie($cookie, '', $options + ['expires' => time() - 3600]);
                http_response_code(400);
                return true;
            }
            setcookie($cookie, $token, $options); // session lifetime, no new business TTL
            header('Location: ' . $clean . '?view=' . $view, true, 303);
            return true;
        }
        return false;
    }
}

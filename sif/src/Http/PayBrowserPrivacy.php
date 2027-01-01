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
        // Match the CURS gateway contract: TEST/PRE remain sandbox. Only an
        // explicit DEV-only diagnostic flag permits the live payment form.
        // This does not authorize any financial or fiscal operation by itself.
        $diagnosticLive = $environment === 'development'
            && getenv('SIF_REDSYS_DIAGNOSTIC_LIVE') === '1';
        $bank = ($environment === 'production' || $diagnosticLive)
            ? 'https://sis.redsys.es/sis/realizarPago'
            : 'https://sis-t.redsys.es:25443/sis/realizarPago';
        // Inline legacy code still requires unsafe-inline; do not claim XSS isolation.
        return "default-src 'none'; script-src $assets 'unsafe-inline'; "
            . "connect-src $assets; style-src $assets 'unsafe-inline'; "
            . "img-src $assets data:; font-src $assets https://cdnjs.cloudflare.com https://use.fontawesome.com data:; "
            . "form-action 'self' $bank; frame-src 'none'; object-src 'none'; "
            . "base-uri 'self'; frame-ancestors 'none'";
    }

    public static function cookieName(string $endpoint, string $view): string
    {
        return 'pay_access_' . substr(hash('sha256', $endpoint), 0, 16) . '_' . $view;
    }

    /**
     * Same cookie scope for issue and expiry: HTTP-only, host-only and exact
     * AJAX path. The 15-minute expiry is a transport TTL, not a payment TTL.
     */
    public static function cookieOptions(string $endpoint, bool $expired = false): array
    {
        if (!in_array($endpoint, array_values(self::TOKEN_ROUTES), true)) {
            throw new \InvalidArgumentException('PAY_COOKIE_ENDPOINT_NOT_ALLOWED');
        }
        return [
            'expires' => time() + ($expired ? -3600 : 900),
            'path' => '/ajax/' . $endpoint,
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Strict',
        ];
    }

    /**
     * Only the fragment-to-cookie browser POST is covered here, never OTP,
     * payment authorization or an arbitrary request with an opaque origin.
     * With Referrer-Policy: no-referrer, Chromium sends Origin: null for a
     * same-origin form navigation. Fetch Metadata is browser-controlled.
     */
    public static function acceptsFragmentPost(string $environment, array $server): bool
    {
        $host = ['development' => 'pay-dev.prisma.cat', 'test' => 'pay-test.prisma.cat',
            'preproduction' => 'pay-pre.prisma.cat', 'production' => 'pay.prisma.cat'][$environment] ?? '';
        if ($host === '' || ($server['HTTP_HOST'] ?? '') !== $host) return false;
        $origin = $server['HTTP_ORIGIN'] ?? '';
        if ($origin === 'https://' . $host) return true;
        if ($origin !== 'null' || ($server['HTTP_SEC_FETCH_SITE'] ?? '') !== 'same-origin') return false;
        // Preserve the established DEV transport. Other environments require
        // an actual top-level document navigation, not a fetch or iframe.
        return $environment === 'development'
            || (($server['HTTP_SEC_FETCH_MODE'] ?? '') === 'navigate'
                && ($server['HTTP_SEC_FETCH_DEST'] ?? '') === 'document');
    }

    /** Returns true only after emitting a terminal response/redirect. */
    public static function exchange(array $route, string $uri, string $method): bool
    {
        // The continuation endpoint validates its own exact same-origin kind/view pair.
        // Do not let the generic response sanitizer erase its opaque selector.
        if (($route['file'] ?? null) === 'respostaRetornPagament.php') return false;
        // UC-088 keeps one non-authorizing opaque selector. Provider fields
        // are discarded before rendering; only the PAY session can resolve it.
        if (($route['file'] ?? null) === 'respostaPagamentReceptor.php'
            && in_array($method, ['GET', 'HEAD', 'POST'], true)) {
            $query = (string) (parse_url($uri, PHP_URL_QUERY) ?? '');
            $views = []; $invalidSelector = false;
            foreach (explode('&', $query) as $part) {
                [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
                $key = rawurldecode($key);
                if ($key === 'view') $views[] = $value;
                elseif (str_starts_with($key, 'view[')) $invalidSelector = true;
            }
            if ($invalidSelector || count($views) !== 1 || preg_match('/^[a-f0-9]{32}$/D', $views[0]) !== 1) {
                http_response_code(410);
                return true;
            }
            $allowed = 'view=' . $views[0];
            if ($method === 'POST' || $query !== $allowed) {
                header('Location: /respostaPagamentReceptor.php?' . $allowed, true, 303);
                return true;
            }
            return false;
        }
        // UC-015 PACK browser return: keep only one non-authorizing,
        // opaque view selector. Strip all Redsys POST fields via 303 and
        // never treat the provider's URLOK/URLKO as proof of payment.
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
        // UC-017: REGAL browser return is read-only. Retain the single
        // opaque selector across Redsys GET/POST; never retain bank fields.
        if (in_array($route['file'] ?? '', ['respostaOkPagamentRegal.php', 'respostaKoPagamentRegal.php'], true)
            && in_array($method, ['GET', 'HEAD', 'POST'], true)) {
            $query = (string) (parse_url($uri, PHP_URL_QUERY) ?? '');
            $views = []; $invalid = false;
            foreach (explode('&', $query) as $part) {
                [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
                $key = rawurldecode($key);
                if ($key === 'view') $views[] = $value;
                elseif (str_starts_with($key, 'view[')) $invalid = true;
            }
            $allowed = !$invalid && count($views) === 1
                && preg_match('/^[a-f0-9]{32}$/D', $views[0]) === 1
                ? 'view=' . $views[0] : '';
            if ($method === 'POST' || $query !== $allowed) {
                header('Location: /' . $route['file'] . ($allowed === '' ? '' : '?' . $allowed), true, 303);
                return true;
            }
            return false;
        }
        // Only a non-authorizing public selector survives on canonical CURS returns.
        if (in_array($route['file'] ?? '', ['respostaOkPagamentAutomatic.php', 'respostaKoPagamentAutomatic.php'], true)
            && in_array($method, ['GET', 'HEAD', 'POST'], true)) {
            $clean = '/' . $route['file'];
            $query = (string) (parse_url($uri, PHP_URL_QUERY) ?? '');
            $selectors = [];
            foreach (explode('&', $query) as $part) {
                if (str_starts_with($part, 'view=')) $selectors[] = substr($part, 5);
            }
            $allowed = count($selectors) === 1 && preg_match('/^[a-f0-9]{32}$/D', $selectors[0]) === 1
                ? 'view=' . $selectors[0] : '';
            if (($method === 'POST' && $allowed !== '') || $query !== $allowed) {
                header('Location: ' . $clean . ($allowed === '' ? '' : '?' . $allowed), true, 303);
                return true; // Ignore all bank POST fields; refresh becomes a GET.
            }
            return false;
        }
        if (isset($route['file']) && str_starts_with($route['file'], 'resposta')
            && in_array($method, ['GET', 'HEAD'], true) && str_contains($uri, '?')) {
            header('Location: ' . explode('?', $uri, 2)[0], true, 303);
            return true;
        }
        // The bearer cookie is needed only for this first AJAX render.
        // Expire the exact per-view cookie at the gateway, before private PHP
        // includes can output HTML. The current request still has $_COOKIE,
        // so the consumer can authenticate normally. Reloading the original
        // bookmarkable link issues a new view if the customer retries.
        $routeFile = $route['file'] ?? null;
        if ($method === 'GET' && is_string($routeFile) && str_starts_with($routeFile, 'ajax/')) {
            $endpoint = substr($routeFile, 5);
            // UC-018 keeps its read-only view through the original TTL; terminal denials can clear it.
            if ($endpoint === 'mostrar_confirmacio_bescanvia.php') return false;
            $view = $_GET['view'] ?? null;
            if (in_array($endpoint, array_values(self::TOKEN_ROUTES), true)
                && is_string($view) && preg_match('/^[a-f0-9]{16}$/D', $view) === 1
                && array_key_exists(self::cookieName($endpoint, $view), $_COOKIE)) {
                // Never clear unrelated tabs, sessions or other PrisMa cookies.
                if (!setcookie(self::cookieName($endpoint, $view), '',
                        self::cookieOptions($endpoint, true))) {
                    error_log('PAY_ACCESS_COOKIE_EXPIRE_FAILED');
                }
            }
            return false;
        }
        if (!isset($route['file']) || !str_starts_with($route['file'], 'pagina_')) return false;
        $path = explode('?', $uri, 2)[0];
        foreach (self::TOKEN_ROUTES as $prefix => $endpoint) {
            $clean = '/' . $prefix . '/';
            if ($path !== '/' . $prefix && !str_starts_with($path, $clean)) continue;
            // A public selector binds each tab to its own HttpOnly cookie. It grants no access alone.
            $view = bin2hex(random_bytes(8));
            $cookie = self::cookieName($endpoint, $view);
            $options = self::cookieOptions($endpoint);
            $token = (string) ($route['key'] ?? '');
            // UC-018 v2 only arrives through the fragment/POST exchange.
            if ($prefix === 'bescanvia/confirmacio' && $method !== 'POST' && $token !== '') {
                http_response_code(410);
                return true;
            }
            if ($method === 'POST') {
                if (!self::acceptsFragmentPost((string) getenv('SIF_ENV'), $_SERVER)) {
                    http_response_code(403);
                    return true;
                }
                $value = $_POST['accessToken'] ?? null;
                $token = is_string($value) ? $value : '';
            }
            // PrisMa's original payment invitations are bookmarkable:
            // Payment and course confirmation links keep their original URL. The
            // path is interpreted only as an access capability; the AJAX
            // consumer still authenticates it before reading an IDPAG.
            // Supply a fresh opaque view to the private page server-side,
            // without moving the bearer into an AJAX query parameter.
            if (in_array($prefix, ['confirmacio', 'pagament', 'pagaments'], true)
                && $method === 'GET' && $token !== '') {
                if ($prefix === 'confirmacio' && str_contains($token, '/')) {
                    [$slug, $token] = explode('/', $token, 2);
                    if ($slug === '' || $token === '') {
                        http_response_code(400);
                        return true;
                    }
                }
                $query = parse_url($uri, PHP_URL_QUERY);
                if ((is_string($query) && $query !== '')
                    || strlen($token) > 2048
                    || preg_match('#^[A-Za-z0-9._~+/=-]+$#D', $token) !== 1) {
                    http_response_code(400);
                    return true;
                }
                if (!setcookie($cookie, $token, $options)) {
                    http_response_code(503);
                    return true;
                }
                $_GET['view'] = $view;
                return false; // Render at the original path without redirecting.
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
                setcookie($cookie, '', self::cookieOptions($endpoint, true));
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

<?php

/** Canonical PAY consumers authenticate/decode this token as before. */
final class PayBrowserAccess
{
    public static function token(string $endpoint): string
    {
        $view = $_GET['view'] ?? null;
        if (!is_string($view) || preg_match('/^[a-f0-9]{16}$/D', $view) !== 1) {
            http_response_code(400);
            exit('Aquest enllaç no és vàlid.');
        }
        // Updated PAY pages use bounded server-side views. Existing /ajax tabs
        // retain their old cookie-based path for a rolling deployment.
        $uriPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        if (is_string($uriPath) && str_starts_with($uriPath, '/checkout-data/')) {
            if ($uriPath !== '/checkout-data/' . $endpoint) {
                http_response_code(400);
                exit('Aquest enllaç no és vàlid.');
            }
            try {
                return \Prisma\Sif\Http\PayBrowserAccessSession::resolve($endpoint, $view);
            } catch (\RuntimeException $exception) {
                http_response_code($exception->getCode() === 503 ? 503 : 410);
                exit('Aquest enllaç o formulari ja no està disponible. Torna a obrir l’enllaç original o contacta amb secretaria.');
            }
        }
        $name = 'pay_access_' . substr(hash('sha256', $endpoint), 0, 16) . '_' . $view;
        $value = $_COOKIE[$name] ?? null;
        if (!is_string($value) || strlen($value) > 2048
            || preg_match('#^[A-Za-z0-9._~+/=-]+$#D', $value) !== 1
        ) {
            http_response_code(400);
            exit('Aquest enllaç no és vàlid.');
        }
        return $value;
    }
}

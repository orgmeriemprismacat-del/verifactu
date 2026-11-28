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

    /** UC-018 only: preserve the original expiry until the read has finished.
     * This deletes the transport cookie, not the underlying gift or token.
     */
    public static function finishGiftConfirmationView(): void
    {
        $endpoint = 'mostrar_confirmacio_bescanvia.php';
        $view = $_GET['view'] ?? null;
        if (!is_string($view) || preg_match('/^[a-f0-9]{16}$/D', $view) !== 1) {
            return;
        }
        $name = 'pay_access_' . substr(hash('sha256', $endpoint), 0, 16) . '_' . $view;
        if (!array_key_exists($name, $_COOKIE)) return;
        if (!setcookie($name, '', [
            'expires' => time() - 3600,
            'path' => '/ajax/' . $endpoint,
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Strict',
        ])) {
            throw new RuntimeException('GIFT_CONFIRMATION_UNAVAILABLE', 503);
        }
    }
}

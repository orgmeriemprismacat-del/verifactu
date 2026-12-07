<?php

declare(strict_types=1);

/** Presentation of authenticated invoice mail commands, never an ACL grant. */
final class Uc049InvoiceMailPageConfig
{
    /**
     * Called only after the invoice page's read authorization. The edit check
     * and token are the same ones enforced by all UC049 Intranet gateways.
     * A read-only actor receives no action and no CSRF token from this helper.
     *
     * @param callable():array $resolveActor
     * @param callable():string $createCsrfToken
     * @return array{enabled:bool,qa_enabled:bool,development:bool,csrf:string,storage_scope:string}
     */
    public static function forAuthorizedReader(
        string $environment,
        callable $resolveActor,
        callable $createCsrfToken,
        array &$session
    ): array {
        $disabled = ['enabled' => false, 'qa_enabled' => false, 'development' => false,
            'csrf' => '', 'storage_scope' => ''];
        $environment = strtolower(trim($environment));
        if (!in_array($environment, ['development', 'test', 'preproduction', 'production'], true)) {
            return $disabled;
        }

        try {
            $actor = $resolveActor();
        } catch (RuntimeException $exception) {
            if ((int) $exception->getCode() === 403) {
                return $disabled;
            }
            throw $exception;
        }
        if (!is_array($actor) || !is_string($actor['actor_id'] ?? null)
            || $actor['actor_id'] === '' || strlen($actor['actor_id']) > 255
            || !is_array($actor['roles'] ?? null) || $actor['roles'] === []) {
            throw new RuntimeException('Identitat de correu de factura no disponible', 503);
        }
        $csrf = $createCsrfToken();
        if (!is_string($csrf) || preg_match('/^[a-f0-9]{64}$/D', $csrf) !== 1) {
            throw new RuntimeException('Token de correu de factura no disponible', 503);
        }

        // A stable namespace survives a CSRF refresh and session-id rotation.
        // The browser receives no actor ID; logout or a different actor gives
        // another namespace. Stored values are only opaque operation IDs.
        $salt = $session['sif_uc049_browser_scope_salt'] ?? null;
        if (!is_string($salt) || preg_match('/^[a-f0-9]{64}$/D', $salt) !== 1) {
            $salt = bin2hex(random_bytes(32));
            $session['sif_uc049_browser_scope_salt'] = $salt;
        }
        return [
            'enabled' => true,
            'qa_enabled' => $environment === 'development',
            'development' => $environment === 'development',
            'csrf' => $csrf,
            'storage_scope' => hash_hmac('sha256', 'UC049_DEV_QA' . "\0" . $actor['actor_id'], $salt),
        ];
    }
}

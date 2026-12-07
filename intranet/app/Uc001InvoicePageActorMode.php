<?php

declare(strict_types=1);

/**
 * UC-001 page presentation policy, applied ONLY after read authorization.
 *
 * A 403 from UC-005 edit authorization results in read-only presentation.
 * Any other failure (identity, SIF, session, unexpected code) stays fail-closed.
 * No token may be requested for a read-only actor.
 */
final class Uc001InvoicePageActorMode
{
    /**
     * @param callable():mixed $assertCanRectify
     * @param callable():string $createCsrfToken
     * @return array{enabled:bool,csrf:string}
     */
    public static function forAuthorizedReader(
        callable $assertCanRectify,
        callable $createCsrfToken
    ): array {
        try {
            $assertCanRectify();
        } catch (RuntimeException $exception) {
            if ((int) $exception->getCode() === 403) {
                return ['enabled' => false, 'csrf' => ''];
            }

            throw $exception;
        }

        $token = $createCsrfToken();
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            throw new RuntimeException('Token CSRF UC-005 no disponible', 503);
        }

        return ['enabled' => true, 'csrf' => $token];
    }
}

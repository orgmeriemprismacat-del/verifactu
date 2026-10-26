<?php

declare(strict_types=1);

/**
 * UC-015 PACK: browser transport for a previously confirmed fiscal scope.
 *
 * The existing PackBillingConfirmation remains the sole owner of the
 * signed checkout identity, CSRF/scope, nonce and expiry checks. This pure
 * boundary only rejects malformed PHP POST values before the detailed PACK
 * member/pricing SELECT and before any SIF/Redsys intent is prepared.
 * The shared G/P type-classification SELECT has already occurred.
 */
final class PackPaymentConfirmationPost
{
    /** @return array{checkout_token:string,billing_nonce:string} */
    public static function requireFields(array $post): array
    {
        $token = $post['pack_checkout_token'] ?? null;
        $nonce = $post['pack_billing_nonce'] ?? null;

        if (!is_string($token) || $token === '' || strlen($token) > 256
            || !is_string($nonce)
            || preg_match('/^[a-f0-9]{64}$/D', $nonce) !== 1) {
            throw new RuntimeException('PACK_PAYMENT_CONFIRMATION_POST_INVALID', 409);
        }

        return ['checkout_token' => $token, 'billing_nonce' => $nonce];
    }
}

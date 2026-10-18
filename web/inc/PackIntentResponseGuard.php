<?php

declare(strict_types=1);

/**
 * UC-015: strictly compare the returned SIF intent with the locked PACK scope.
 *
 * SifPaymentIntentClient already owns the authenticated HTTPS request. This
 * guard prevents JSON arrays, floats, booleans, overflow or forged identities
 * from being coerced into apparently matching Redsys merchant parameters.
 * It does not create an intent, invoice, order, session or payment.
 */
final class PackIntentResponseGuard
{
    public static function canonicalOrder(
        array $intent,
        int $idpag,
        string $sourceId,
        string $expectedAmount,
        string $terminal
    ): string {
        if ($idpag <= 0
            || preg_match('/^[1-9][0-9]*$/D', $sourceId) !== 1
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\\.[0-9]{2}$/D', $expectedAmount) !== 1
            || preg_match('/^[0-9]{1,3}$/D', $terminal) !== 1) {
            throw new RuntimeException('PACK_INTENT_CONTRACT_MISMATCH', 409);
        }

        $actualIdpag = $intent['idpag'] ?? null;
        if ($actualIdpag !== $idpag && $actualIdpag !== (string) $idpag) {
            throw new RuntimeException('PACK_INTENT_CONTRACT_MISMATCH', 409);
        }
        $order = $intent['ds_order'] ?? null;
        $uuid = $intent['uuid_intent'] ?? null;
        if (!is_string($order)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_string($uuid)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $uuid) !== 1) {
            throw new RuntimeException('PACK_INTENT_CONTRACT_MISMATCH', 409);
        }
        foreach ([
            'source_type' => 'PACK',
            'source_id' => $sourceId,
            'expected_amount' => $expectedAmount,
            'currency' => 'EUR',
            'terminal' => $terminal,
            'status' => 'PENDING',
        ] as $field => $expected) {
            if (!is_string($intent[$field] ?? null) || $intent[$field] !== $expected) {
                throw new RuntimeException('PACK_INTENT_CONTRACT_MISMATCH', 409);
            }
        }
        return $order;
    }
}

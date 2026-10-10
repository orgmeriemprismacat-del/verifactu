<?php

declare(strict_types=1);

namespace Prisma\Sif\Domain;

use Prisma\Sif\Exception\SifException;

/**
 * UC-012: pure, fail-closed identities for retrying an already-recorded payment.
 * No database access and no economic mutation.
 */
final class DebtClaimPaymentReplayInvariant
{
    public static function assertCaseSource(array $case, string $sourceId): void
    {
        if (($case['SOURCE_TYPE'] ?? null) !== 'LEGACY_INSCRIPTION'
            || ($case['SOURCE_ID'] ?? null) !== $sourceId
        ) {
            throw SifException::conflict(
                'Debt claim payment replay belongs to another inscription'
            );
        }
    }

    public static function assertEventIdentity(
        array $event,
        string $uuidCase,
        string $payloadHash
    ): void {
        $storedHash = $event['PAYLOAD_HASH'] ?? null;
        if (($event['UUID_CASE'] ?? null) !== $uuidCase
            || ($event['EVENT_TYPE'] ?? null) !== 'PAYMENT_LINK'
            || ($event['RESULT'] ?? null) !== 'APPLIED'
            || !is_string($storedHash)
            || !hash_equals($storedHash, $payloadHash)
        ) {
            throw SifException::conflict(
                'Debt claim payment link already exists with different case or payload'
            );
        }
    }
    /**
     * A confirmed pre-existing receipt may be replayed after later payments
     * changed the current balance. The historical event remains immutable:
     * verify its stored canonical payload and hash instead of comparing it
     * with the caller's current outstanding snapshot.
     *
     * The caller must independently verify the external receipt against its
     * original invoice, IDPAG and amount. This is NOT a bypass for arbitrary
     * browser-supplied replay flags or invoice identifiers.
     */
    public static function assertRecordedPaymentFact(
        array $event,
        string $uuidCase,
        string $uuidPayment,
        string $uuidFactura,
        string $canonicalPayloadHash
    ): void {
        self::assertEventIdentity($event, $uuidCase, $canonicalPayloadHash);
        if (($event['RESULT'] ?? null) !== 'APPLIED') {
            throw SifException::conflict(
                'Debt claim historical payment event is not applied'
            );
        }

        $raw = $event['PAYLOAD_JSON'] ?? null;
        if (!is_string($raw)) {
            throw SifException::conflict(
                'Debt claim payment replay has no canonical historical payload'
            );
        }

        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            throw SifException::conflict(
                'Debt claim payment replay has invalid historical payload'
            );
        }

        $keys = array_keys($payload);
        sort($keys, SORT_STRING);
        if ($keys !== ['outstanding_after', 'uuid_factura', 'uuid_payment']
            || ($payload['uuid_payment'] ?? null) !== $uuidPayment
            || ($payload['uuid_factura'] ?? null) !== $uuidFactura
            || !is_string($payload['outstanding_after'] ?? null)
            || preg_match('/^-?[0-9]+\.[0-9]{2}$/D', $payload['outstanding_after']) !== 1
        ) {
            throw SifException::conflict(
                'Debt claim payment replay historical identity differs'
            );
        }
    }

}

<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Preserve old idempotency aliases ONLY for the replay of persisted money. */
final class ManualInstallmentReceiptIdentityPolicy
{
    public function assertNewReceiptIdentity(string $idempotencyKey, bool $alreadyPersisted): void
    {
        if (!$alreadyPersisted
            && str_starts_with($idempotencyKey, 'MANUAL|FRACCIO|ID_INSC:')
        ) {
            throw SifException::validation(
                'New manual installment requires an immutable operation_id'
            );
        }
    }

    /**
     * Only a freshly CREATED direct MANUAL|FRACCIO charge needs this check.
     * A replay, including cross-channel reconciliation with a confirmed
     * payment, must retain its immutable original evidence and payload.
     *
     * A generated FRACCIO provider_ref is an idempotency alias, NOT evidence
     * that money was received. New receipts need a separate external reference.
     * This rule does not itself certify bank/account ownership.
     */
    public function assertNewDirectChargeHasReceiptReference(array $payload): void
    {
        $key = $payload['idempotency_key'] ?? null;
        $reference = $payload['reference'] ?? null;
        if (!is_string($key)
            || preg_match('/^MANUAL\|FRACCIO\|EVENT:[^\x00-\x20\x7f|]{1,90}$/D', $key) !== 1
            || ($payload['movement_type'] ?? null) !== 'CHARGE'
            || ($payload['source_channel'] ?? null) !== 'INTRANET'
            || ($payload['method'] ?? null) !== 'MANUAL'
            || !is_string($reference) || $reference === ''
            || trim($reference) !== $reference
            || strlen($reference) > 120
            || preg_match('/[\x00-\x1f\x7f]/D', $reference) === 1
            || str_starts_with($reference, 'FRACCIO|')
        ) {
            throw SifException::validation(
                'New direct installment needs immutable event and independent external receipt reference'
            );
        }
        if (!in_array($payload['ds_order'] ?? null, [null, ''], true)) {
            throw SifException::conflict(
                'A new manual installment cannot mint an unverified Redsys DS_ORDER'
            );
        }
    }

}

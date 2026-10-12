<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * A link authorization is separate from the underlying course debt.
 * This policy never recalculates, cancels or transfers an obligation.
 */
final class PaymentIntentRevocationPolicy
{
    public static function assertRequest(array $request): void
    {
        $uuid = $request['uuid_intent'] ?? null;
        $source = $request['source_type'] ?? null;
        $sourceId = $request['source_id'] ?? null;
        $idpag = $request['idpag'] ?? null;
        $reason = $request['reason_code'] ?? null;
        $actor = $request['actor_id'] ?? null;
        if (!is_string($uuid)
            || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid) !== 1
            || !in_array($source, ['CURS', 'PACK', 'GRUP', 'USOC_ALUMNE'], true)
            || !is_string($sourceId) || trim($sourceId) === ''
            || strlen($sourceId) > 64 || $sourceId !== trim($sourceId)
            || !is_int($idpag) || $idpag <= 0
            || !in_array($reason, ['WITHDRAWAL', 'COURSE_CHANGE', 'PAYER_TRANSFER', 'ADMIN_INVALIDATION'], true)
            || !is_string($actor) || trim($actor) === ''
            || strlen($actor) > 120 || $actor !== trim($actor)
        ) {
            throw SifException::validation('Invalid authenticated payment-link revocation request');
        }
    }

    /**
     * @return bool true only for a byte-for-byte equivalent cancellation replay
     */
    public static function assertRevocable(
        array $intent, ?array $previous, int $notifications, int $transactions, array $request
    ): bool {
        self::assertRequest($request);
        if (!hash_equals((string) ($intent['UUID_INTENT'] ?? ''), $request['uuid_intent'])
            || (string) ($intent['SOURCE_TYPE'] ?? '') !== $request['source_type']
            || (string) ($intent['SOURCE_ID'] ?? '') !== $request['source_id']
            || (int) ($intent['IDPAG'] ?? 0) !== $request['idpag']
            || trim((string) ($intent['DS_ORDER'] ?? '')) === ''
        ) {
            throw SifException::conflict('Payment link does not belong to the expected course/payment scope');
        }

        $status = strtoupper(trim((string) ($intent['STATUS'] ?? '')));
        if ($status === 'CANCELLED' && $previous !== null
            && (string) ($previous['UUID_INTENT'] ?? '') === $request['uuid_intent']
            && (string) ($previous['DS_ORDER'] ?? '') === (string) $intent['DS_ORDER']
            && (string) ($previous['SOURCE_TYPE'] ?? '') === $request['source_type']
            && (string) ($previous['SOURCE_ID'] ?? '') === $request['source_id']
            && (int) ($previous['IDPAG'] ?? 0) === $request['idpag']
            && (string) ($previous['REASON_CODE'] ?? '') === $request['reason_code']
            && (string) ($previous['ACTOR_ID'] ?? '') === $request['actor_id']
        ) {
            return true;
        }
        if ($status !== 'PENDING' || $previous !== null
            || $notifications !== 0 || $transactions !== 0
        ) {
            throw SifException::conflict(
                'Payment link has a callback, payment or non-pending status; reconcile before invalidation'
            );
        }
        return false;
    }
}

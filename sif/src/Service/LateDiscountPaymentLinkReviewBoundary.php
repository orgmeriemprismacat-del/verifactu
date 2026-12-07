<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * Prevent UC090 discount review bypass through generic payment links.
 *
 * First discover an operation's enrollment without locking it, then acquire
 * the enrollment FLOW mutex, then the current operation row, then review
 * rows. The source identity must be byte-identical after the mutex.
 *
 * PACK/GRUP operation SOURCE_ID is NOT an enrollment; their specialized
 * frozen participant gates remain authoritative.
 */
final class LateDiscountPaymentLinkReviewBoundary
{
    public function lockAndAssert(\PDO $db, CommercialOperationRepository $operations,
        string $uuidOperation): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 payment-link review requires caller-owned SIF transaction.');
        }
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',$uuidOperation)!==1) {
            throw new \InvalidArgumentException('UC090 payment-link commercial operation UUID invalid.');
        }
        $preflight = $operations->findByUuid($db, $uuidOperation, false);
        if (!is_array($preflight)) {
            throw new \DomainException('UC090 payment link commercial source unavailable.');
        }
        $enrollment = self::enrollmentScope($preflight);
        if ($enrollment !== null) {
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$enrollment);
        }
        $locked = $operations->findByUuid($db, $uuidOperation, true);
        if (!is_array($locked)
            || ($locked['UUID_OPERATION']??null)!==$uuidOperation
            || ($locked['UUID_OPERATION']??null)!==($preflight['UUID_OPERATION']??null)
            || ($locked['SOURCE_TYPE']??null)!==($preflight['SOURCE_TYPE']??null)
            || (string)($locked['SOURCE_ID']??'')!==(string)($preflight['SOURCE_ID']??'')) {
            throw new \DomainException('UC090 payment link source changed during enrollment lock.');
        }
        $fence=new LateDiscountPendingReviewFence();
        $fence->assertReady($db,$uuidOperation);
        if ($enrollment !== null) {
            // A pending case may be linked to a different older commercial
            // operation for this SAME enrollment. Checking the new link's
            // UUID alone misses it.
            $fence->assertEnrollmentReady($db,$enrollment);
        }
        return $locked;
    }

    public static function enrollmentScope(array $operation): ?int
    {
        $kind=$operation['SOURCE_TYPE']??null;
        $source=$operation['SOURCE_ID']??null;
        if (!is_string($kind) || $kind==='' || !is_string($source) && !is_int($source)) {
            throw new \DomainException('UC090 payment-link operation lacks immutable source identity.');
        }
        if (in_array($kind,['INSCRIPCIO','CURS','USOC_ALUMNE','UC116_DOC'],true)) {
            return self::positiveId((string)$source);
        }
        if ($kind==='CURS_PAYMENT') {
            if (preg_match('/^ID_INSC:([1-9][0-9]{0,9})\|IDPAG:([1-9][0-9]{0,9})\|PAID_BEFORE:[0-9]+$/D',
                (string)$source,$m)!==1) {
                throw new \DomainException('UC090 frozen fractional commercial source malformed.');
            }
            self::positiveId($m[2]); // Do not silently accept a bogus IDPAG.
            return self::positiveId($m[1]);
        }
        // Source IDs for shared operations are group/commercial identities,
        // NOT individual inscription IDs. Never derive a payer/membership.
        return null;
    }

    private static function positiveId(string $raw): int
    {
        if (preg_match('/^[1-9][0-9]{0,9}$/D',$raw)!==1
            || (int)$raw>2147483647) {
            throw new \DomainException('UC090 commercial enrollment source identifier invalid.');
        }
        return (int)$raw;
    }
}

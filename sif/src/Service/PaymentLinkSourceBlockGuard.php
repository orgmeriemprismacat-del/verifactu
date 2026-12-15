<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\AcademicIdentityChangeJournal;

/** Checks persisted IDPAG revocations before ANY new course Redsys intent. */
final class PaymentLinkSourceBlockGuard
{
    public function assertCourseLinkUsable(\PDO $db, int $idInsc, int $idpag): void
    {
        if ($idInsc <= 0 || $idpag <= 0) {
            throw SifException::validation('Invalid original course checkout scope');
        }
        // Candidate #2023 barrier: do not create or reuse an order while an
        // academic identity operation is incomplete. Independent of link revocation.
        AcademicIdentityChangeJournal::assertNotBlocked($db, $idInsc, $idpag);
        // Durable school takeover survives an optional source-block flag switch.
        (new GroupSchoolPayerTakeoverGuard())->assertOriginalIndividualCheckoutAllowed(
            $db, $idInsc, $idpag
        );
        // On DEV/TEST an issued cancellation is ALWAYS enforced, regardless
        // of the former feature toggle. A missing ledger is a deployment
        // failure (fail-closed), never an excuse to reuse a revoked IDPAG.
        //
        // Preserve the historical production cutover while DB migrations are
        // staged separately: this change must not enable new production writes.
        $environment = strtolower(trim((string) getenv('SIF_ENV')));
        if (!in_array($environment, ['dev', 'development', 'test'], true)
            && getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1'
        ) {
            return;
        }
        try {
            $stmt = $db->prepare(
                "SELECT 1 FROM payment_link_source_block
                 WHERE SOURCE_TYPE IN ('CURS', 'USOC_ALUMNE')
                   AND SOURCE_ID = ? AND IDPAG = ?
                 LIMIT 1"
            );
            if ($stmt === false || $stmt->execute([(string) $idInsc, $idpag]) !== true) {
                throw SifException::unavailable('Course payment source-block lookup unavailable');
            }
            if ($stmt->fetchColumn() === false) {
                // An absent revocation is safe only after a successful read.
                // SQLSTATE NULL/unknown is not evidence that the link is usable.
                if (!in_array($stmt->errorCode(), ['00000', '02000'], true)) {
                    throw SifException::unavailable('Course payment source-block lookup unavailable');
                }
                return;
            }
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Course payment source-block lookup unavailable');
        }
        throw SifException::conflict(
            'This course payment link has been revoked; use an expressly reauthorized link'
        );
    }
}

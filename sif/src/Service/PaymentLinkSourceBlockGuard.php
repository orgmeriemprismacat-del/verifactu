<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Checks persisted IDPAG revocations before ANY new course Redsys intent. */
final class PaymentLinkSourceBlockGuard
{
    public function assertCourseLinkUsable(\PDO $db, int $idInsc, int $idpag): void
    {
        if ($idInsc <= 0 || $idpag <= 0) {
            throw SifException::validation('Invalid original course checkout scope');
        }
        // Durable takeover guard applies even if the separate source-block
        // flag was later disabled. Do not resurrect old individual links.
        (new GroupSchoolPayerTakeoverGuard())->assertOriginalIndividualCheckoutAllowed(
            $db, $idInsc, $idpag
        );
        // Migration is required before enabling this flag; a missing table or
        // query error must fail closed, never be swallowed.
        if (getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1') {
            return;
        }
        $stmt = $db->prepare(
            "SELECT 1 FROM payment_link_source_block
             WHERE SOURCE_TYPE IN ('CURS', 'USOC_ALUMNE')
               AND SOURCE_ID = ? AND IDPAG = ?
             LIMIT 1"
        );
        $stmt->execute([(string) $idInsc, $idpag]);
        if ($stmt->fetchColumn() !== false) {
            throw SifException::conflict(
                'This course payment link has been revoked; use an expressly reauthorized link'
            );
        }
    }
}

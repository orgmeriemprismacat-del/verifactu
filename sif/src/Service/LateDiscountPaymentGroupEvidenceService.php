<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Safe UC090 composition of server-owned WEB enrollment membership and the
 * entire matching confirmed SIF CHARGE; still not fiscal or bank authorization.
 * The caller owns both transactions and their retry/rollback strategy.
 */
final class LateDiscountPaymentGroupEvidenceService
{
    public function __construct(
        private LateDiscountWebEnrollmentEvidenceReader $web,
        private LateDiscountPaymentScopeReader $payment,
        private LateDiscountPaymentGroupBinding $binding
    ) {}

    public function inspect(\PDO $webDb, \PDO $sifDb, int $idInsc, string $uuidPayment): array
    {
        if (!$webDb->inTransaction() || !$sifDb->inTransaction()) {
            throw new \LogicException('UC090 group scope needs WEB and SIF transactions.');
        }
        $web = $this->web->inspect($webDb, $idInsc);
        $payment = $this->payment->inspect($sifDb, $uuidPayment);
        // The payment reader validates allocations GLOBALLY; this binder
        // then rejects a second group's enrollment or mismatching IDPAG.
        $result = $this->binding->check($web, $payment);
        $result['discount_source_state'] = $web['status'];
        $result['has_approved_documentary_projection'] = ($web['status'] === 'DOCUMENTARY_APPROVAL_RECORDED');
        if (!$result['has_approved_documentary_projection']) {
            $result['status'] = 'COMMERCIAL_APPROVAL_REVIEW';
        }
        return $result;
    }
}

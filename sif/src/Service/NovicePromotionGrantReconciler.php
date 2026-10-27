<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-111 post-payment orchestration over ALREADY PREPARED SIF records.
 *
 * The enrollment stager and secretary projector create the canonical participant,
 * JASOM commercial operation and secretary-validated discount_validation.
 * This reconciler reads only committed SIF invoices and cannot infer a
 * secretary's approval from a browser flag or a Redsys callback.
 *
 * Safe to retry: the grant service and the UNIQUE holder constraint decide
 * whether a right may be issued, and no redeemable token/email is sent here.
 */
final class NovicePromotionGrantReconciler
{
    public function __construct(private NovicePromotionGrantService $grants)
    {
    }

    public function run(\PDO $db, int $limit = 100): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Reconciler requires a connection outside an existing transaction.');
        }

        if ($limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException('Reconciliation limit must be between 1 and 500.');
        }

        $stmt = $db->prepare(
            "SELECT op.UUID_OPERATION
             FROM commercial_operation op
             JOIN discount_validation validation
                ON validation.UUID_OPERATION = op.UUID_OPERATION
               AND validation.DISCOUNT_TYPE = 'NOVICE_TEACHER'
               AND validation.STATUS = 'VALIDATED'
               AND validation.FUTURE_ENTITLEMENT_REF IS NULL
             JOIN factura invoice
                ON invoice.UUID_FACTURA = op.UUID_FACTURA
               AND invoice.ESTAT_FACTURA = 'ISSUED'
               AND invoice.ESTAT_COBRAMENT = 'PAID'
             WHERE op.SOURCE_TYPE = 'CURS'
               AND op.PRODUCT_CODE = 'JASOM'
               AND op.STATUS IN ('PAID', 'INVOICED', 'COMPLETED')
             ORDER BY op.CREATED_AT, op.UUID_OPERATION
             LIMIT ?"
        );
        if ($stmt === false || !$stmt->bindValue(1, $limit, \PDO::PARAM_INT) || !$stmt->execute()) {
            throw \Prisma\Sif\Exception\SifException::unavailable('Novice grant candidate read failed.');
        }
        // Qualify ALL candidates before issuing any financial entitlement.
        // PDO may return false in silent error mode, and a duplicate JOIN
        // result must not be processed twice or counted as a second grant.
        $rows = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        // PDO ERRMODE_SILENT can return an empty-looking rowset with a
        // failed SQLSTATE. Never report an IDLE/successful batch for an
        // unverified source read, even if no entitlements were issued.
        if ($stmt->errorCode() !== '00000') {
            throw \Prisma\Sif\Exception\SifException::unavailable(
                'Novice grant candidate read outcome is untrusted.'
            );
        }
        $operations = self::requireCandidateRows($rows, $limit);

        $outcome = [
            'candidates' => count($operations),
            'issued' => 0,
            'reused' => 0,
            'conflicts' => 0,
            'errors' => 0,
            'failed_operation_refs' => [],
        ];

        foreach ($operations as $uuidOperation) {
            try {
                $result = $this->grants->issueForOperation($db, (string) $uuidOperation);
                $outcome[$result['idempotency_reused'] ? 'reused' : 'issued']++;
            } catch (\Prisma\Sif\Exception\SifException $exception) {
                // Do not silently grant or mark a candidate processed when
                // the payer, academic eligibility or economic link conflicts.
                $outcome[$exception->getCode() === 409 ? 'conflicts' : 'errors']++;
                $outcome['failed_operation_refs'][] = (string) $uuidOperation;
            } catch (\Throwable $exception) {
                // Preserve the other candidates for later work. The calling
                // script exits non-zero so the operator must inspect failures.
                $outcome['errors']++;
                $outcome['failed_operation_refs'][] = (string) $uuidOperation;
            }

            // A failed rollback may leave locks and uncommitted writes alive.
            // Never use that transaction for another candidate or report a
            // complete batch. The CLI must discard the connection and review.
            if ($db->inTransaction()) {
                throw \Prisma\Sif\Exception\SifException::unavailable('Novice grant connection requires review.');
            }
        }

        return $outcome;
    }

    /**
     * @return list<string> Canonical, unique UUIDv4 operation identifiers.
     * This check is deliberately BEFORE the first issuance transaction.
     */
    private static function requireCandidateRows(mixed $rows, int $limit): array
    {
        if (!is_array($rows) || !array_is_list($rows) || count($rows) > $limit) {
            throw \Prisma\Sif\Exception\SifException::unavailable(
                'Novice grant candidate rowset is not trustworthy.'
            );
        }

        $seen = [];
        foreach ($rows as $uuid) {
            if (!is_string($uuid)
                || preg_match(
                    '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
                    $uuid
                ) !== 1) {
                throw \Prisma\Sif\Exception\SifException::conflict(
                    'Novice grant candidate operation identity is not canonical.'
                );
            }
            if (isset($seen[$uuid])) {
                throw \Prisma\Sif\Exception\SifException::conflict(
                    'Novice grant candidate operation is duplicated.'
                );
            }
            $seen[$uuid] = true;
        }
        return $rows;
    }
}

<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

/** Verified UC028 route only. The generic direct-refund ownership guard stays unchanged. */
final class RefundRegistrationFundWriter
{
    public function persist(PDO $db, array $part, string $uuidPayment, string $caseId, int $order, ?array $reservedCaps = null): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Refund fund writer requires its payment transaction');
        $key = 'UC028|REFUND_EXIT|' . hash('sha256', $caseId . '|' . $part['uuid_factura'] . '|' . $part['source_enrollment_id']);
        $existing = RefundRegistrationSql::one($db, 'SELECT * FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY=? FOR UPDATE', [$key]);
        if ($existing !== null) return $this->reuse($db, $existing, $part, $uuidPayment);
        $rows = RefundRegistrationSql::rows($db, "SELECT * FROM enrollment_fund_movement
            WHERE UUID_PAYMENT=? AND MOVEMENT_TYPE='REFUND_EXIT' ORDER BY ID FOR UPDATE", [$uuidPayment]);
        $total = 0;
        foreach ($rows as $row) {
            $total += RefundRegistrationSourceResolver::cents($row['IMPORT']);
            if ($row['UUID_FACTURA'] === $part['uuid_factura'] && (int) $row['ID_INSC_ORIGEN'] === $part['source_enrollment_id']) {
                return $this->reuse($db, $row, $part, $uuidPayment);
            }
        }
        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        $payment = $funds->lockPayment($db, $uuidPayment);
        $amount = RefundRegistrationSourceResolver::cents($part['amount']);
        if ($payment['TIPUS_MOVIMENT'] !== 'REFUND' || $payment['ESTAT'] !== 'CONFIRMED'
            || $total + $amount > RefundRegistrationSourceResolver::cents($payment['IMPORT'])
            || $amount > RefundRegistrationSourceResolver::cents($funds->availableAmountForInscription($db, $part['source_enrollment_id'], true))) {
            throw SifException::conflict('Refund exceeds confirmed payment or remaining enrollment funds');
        }
        $plan = (new RefundRegistrationMonetaryLineage($db, $part, $uuidPayment))->availableSources($reservedCaps);
        $uuid = (new UuidGenerator())->generate();
        RefundRegistrationSql::execute($db, 'INSERT INTO enrollment_fund_movement (
            UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
            UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA, ID_FACTURA_LINIA,
            ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY, UUID_OPERATION, CORRELATION_ID, NOTES
            ) VALUES (?, ?, ?, ?, ?, NULL, ?, NULL, ?, NULL, ?, ?, ?, ?, ?)',
            [$uuid, $key, 'REFUND_EXIT', $order, $uuidPayment, $part['uuid_factura'], $part['source_enrollment_id'],
                $part['amount'], 'EUR', null, $caseId, 'UC028 verified monetary lineage']);
        foreach ($plan['selection'] as $index => $edge) {
            \Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::append(
                $db,$uuid,$edge['uuid_source_movement'],$edge['amount'],$index+1);
        }
        $stored = RefundRegistrationSql::one($db, 'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE', [$uuid]);
        if ($stored === null) throw SifException::unavailable('Refund exit could not be read after persistence');
        return $this->reuse($db, $stored, $part, $uuidPayment);
    }

    private function reuse(PDO $db, array $row, array $part, string $uuidPayment): array
    {
        if ($row['MOVEMENT_TYPE'] !== 'REFUND_EXIT' || $row['UUID_PAYMENT'] !== $uuidPayment
            || $row['UUID_FACTURA'] !== $part['uuid_factura'] || (int) $row['ID_INSC_ORIGEN'] !== $part['source_enrollment_id']
            || $row['CURRENCY'] !== 'EUR' || $row['IMPORT'] !== $part['amount']) {
            throw SifException::conflict('Recorded refund exit differs from the complete attested plan');
        }
        // Other parts of this same new payment may still be writing; the workflow verifies the complete N afterwards.
        (new RefundRegistrationMonetaryLineage($db, $part, $uuidPayment))->verifyConsumer($row);
        return ['uuid_movement' => $row['UUID_MOVEMENT'], 'amount' => $row['IMPORT']];
    }

    /** Called after the completed journal is appended, still before the gateway terminal/COMMIT. */
    public function assertSharedCompatibility(PDO $db, array $part, string $uuidPayment): void
    {
        $rows = RefundRegistrationSql::rows($db, "SELECT * FROM enrollment_fund_movement
            WHERE UUID_PAYMENT=? AND MOVEMENT_TYPE='REFUND_EXIT' ORDER BY ID FOR UPDATE", [$uuidPayment]);
        $matches = array_values(array_filter($rows, static fn ($row) => $row['UUID_FACTURA'] === $part['uuid_factura']
            && (int) $row['ID_INSC_ORIGEN'] === $part['source_enrollment_id'] && $row['IMPORT'] === $part['amount']));
        if (count($matches) !== 1) throw SifException::conflict('Refund shared-consumer compatibility requires its exact exit');
        $row = $matches[0];
        if(GroupedUc004Coverage::isShared($db,$part['uuid_factura'],true)){
            $members=GroupedUc004Coverage::readAll($db,$part['uuid_factura'],true,true);
            if(!isset($members[$part['source_enrollment_id']]))
                throw SifException::conflict('Grouped refund has no original member proof');
            GroupedUc004Coverage::paidByMember($db,$part['uuid_factura'],$members,true);
            GroupedUc004Coverage::refreshEconomicProjection($db,$part['uuid_factura']);
        }
        $indirect = false;
        $edges = RefundRegistrationSql::rows($db, \Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::sql($db,"SELECT * FROM enrollment_fund_movement_provenance
            WHERE UUID_MOVEMENT=? AND RELATION_TYPE='CONSUMES' ORDER BY ORDRE,ID FOR UPDATE"), [$row['UUID_MOVEMENT']]);
        foreach ($edges as $edge) {
            $source = RefundRegistrationSql::one($db, \Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::sql($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE'), [$edge['UUID_SOURCE_MOVEMENT']]);
            if (($source['MOVEMENT_TYPE'] ?? null) !== 'EXTERNAL_ALLOCATION') $indirect = true;
        }
        try {
            // Real shared replay proves that subsequent canonical consumers can understand this exit.
            // The shared consumer accepts indirect exits only with completed durable UC028 proof.
            // Propagate any remaining incompatibility inside the workflow transaction.
            (new EnrollmentFundMovementRepository(new UuidGenerator()))->insertOrReuseRefundExit($db, [
                'idempotency_key' => $row['IDEMPOTENCY_KEY'], 'order' => (int) $row['ORDRE'],
                'uuid_payment' => $uuidPayment, 'uuid_factura' => $part['uuid_factura'],
                'id_insc_origin' => $part['source_enrollment_id'], 'amount' => $part['amount'], 'currency' => 'EUR',
                'uuid_operation' => $row['UUID_OPERATION'] ?? null, 'correlation_id' => $row['CORRELATION_ID'],
                'notes' => $row['NOTES'] ?? null,
            ]);
        } catch (SifException $error) {
            if ($indirect && $error->getCode() === 409) {
                throw SifException::conflict('Indirect refund lineage requires compatible shared consumers (dependency PR #903); no refund was committed');
            }
            throw $error;
        }
    }
}

<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

/** Resolves an issued monetary reduction; a fiscal recipient is never an ownership proof. */
final class CreditCreationSourceResolver
{
    public function resolve(PDO $db, array $input): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Credit source requires an owning transaction');
        $origin = $input['uuid_factura_origen'];
        $rectification = $input['uuid_factura_rectificativa'];
        $enrollment = $input['source_enrollment_id'];
        if(($native=Uc004MultilineCreditOwner::locked($db,$origin))!==null)
            return Uc004MultilineCreditOwner::source($db,$input,$native);
        // Same invoice lock is shared with payments/refunds and serializes distinct rights.
        $q = $db->prepare('SELECT * FROM factura WHERE UUID_FACTURA = ? FOR UPDATE');
        $q->execute([$origin]); $invoice = $q->fetch(PDO::FETCH_ASSOC);
        if (!$invoice) throw SifException::validation('Credit source invoice not found');
        if (!in_array($invoice['ESTAT_FACTURA'], ['ISSUED', 'RECTIFIED'], true)) throw SifException::conflict('Source invoice is not an issued monetary obligation');
        $fiscalSnapshots = [$origin => $this->fiscalSnapshot($db, $invoice)];
        // Monetary ownership of shared invoices is apportioned by their upstream business process.
        $q = $db->prepare('SELECT SOURCE_TYPE, SOURCE_ID FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ID FOR UPDATE');
        $q->execute([$origin]); $lines = $q->fetchAll(PDO::FETCH_ASSOC);
        if ($lines === []) throw SifException::conflict('Credit invoice has no attributable lines');
        foreach ($lines as $line) {
            if ($line['SOURCE_TYPE'] !== 'INSCRIPCIO' || (int) $line['SOURCE_ID'] !== $enrollment) {
                throw SifException::conflict('Shared invoice requires its canonical per-holder settlement process');
            }
        }
        $q = $db->prepare('SELECT fr.UUID_FACTURA_RECTIFICATIVA, fr.MODE_RECTIFICACIO, f.*
            FROM factura_rectificacio fr JOIN factura f ON f.UUID_FACTURA = fr.UUID_FACTURA_RECTIFICATIVA
            WHERE fr.UUID_FACTURA_RECTIFICADA = ? ORDER BY fr.ID FOR UPDATE');
        $q->execute([$origin]); $rectifications = $q->fetchAll(PDO::FETCH_ASSOC);
        $due = DecimalAmount::cents($invoice['TOTAL']); $selected = null;
        foreach ($rectifications as $row) {
            // Substitution chains have their own settlement executor; no guessed monetary delta.
            if ($row['MODE_RECTIFICACIO'] !== 'DIFERENCIES' || !in_array($row['ESTAT_FACTURA'], ['ISSUED', 'RECTIFIED'], true)) {
                throw SifException::conflict('Source fiscal family requires canonical settlement review');
            }
            $q = $db->prepare('SELECT COUNT(*) FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA = ?');
            $q->execute([$row['UUID_FACTURA_RECTIFICATIVA']]);
            if ((int) $q->fetchColumn() !== 1) throw SifException::conflict('Multi-original rectification requires its canonical per-holder settlement');
            $fiscalSnapshots[$row['UUID_FACTURA_RECTIFICATIVA']] = $this->fiscalSnapshot($db, $row);
            $due += DecimalAmount::cents($row['TOTAL']);
            if ($row['UUID_FACTURA_RECTIFICATIVA'] === $rectification) $selected = $row;
        }
        if (!$selected || DecimalAmount::cents($selected['TOTAL']) >= 0 || $selected['TIPUS_SERIE'] !== 'R') {
            throw SifException::conflict('An issued monetary reduction linked to the source invoice is required');
        }
        // Re-rectified or replacement branches cannot be valued as independent credit rights.
        $q = $db->prepare('SELECT COUNT(*) FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA IN (SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA = ?)');
        $q->execute([$origin]);
        if ((int) $q->fetchColumn() > 0 || $due < 0) throw SifException::conflict('Fiscal family cannot be valued as a simple monetary reduction');

        $q = $db->prepare("SELECT COUNT(*) FROM credit_balance c WHERE c.UUID_FACTURA_ORIGEN=?
            AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement m WHERE m.UUID_CREDIT=c.UUID_CREDIT AND m.MOVEMENT_TYPE='CREDIT_CREATE')");
        $q->execute([$origin]);
        if ((int) $q->fetchColumn() > 0) throw SifException::conflict('Historical credit lacks proved fund backing; reconcile it before creating more value');

        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        $enrollmentAvailable = DecimalAmount::cents($funds->availableAmountForInscription($db, $enrollment, true));
        $q = $db->prepare("SELECT m.UUID_MOVEMENT, m.UUID_PAYMENT, m.IMPORT, pt.IMPORT AS PAYMENT_AMOUNT, pt.ESTAT, pt.TIPUS_MOVIMENT
            FROM enrollment_fund_movement m JOIN payment_transaction pt ON pt.UUID_PAYMENT=m.UUID_PAYMENT
            WHERE m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION' AND m.ID_INSC_DESTI=? AND m.UUID_FACTURA=?
              AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r WHERE r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT AND r.MOVEMENT_TYPE='REVERSAL')
            ORDER BY m.ID FOR UPDATE");
        $q->execute([$enrollment, $origin]); $sources = $q->fetchAll(PDO::FETCH_ASSOC);
        $bankAvailable = 0;
        foreach ($sources as $source) {
            if ($source['ESTAT'] !== 'CONFIRMED' || $source['TIPUS_MOVIMENT'] !== 'CHARGE') throw SifException::conflict('Credit funds are not confirmed external receipts');
            $q = $db->prepare("SELECT COALESCE(SUM(m.IMPORT),0) FROM enrollment_fund_movement m WHERE m.UUID_PAYMENT=? AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION'
                AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r WHERE r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT AND r.MOVEMENT_TYPE='REVERSAL')");
            $q->execute([$source['UUID_PAYMENT']]);
            if (DecimalAmount::cents($q->fetchColumn()) > DecimalAmount::cents($source['PAYMENT_AMOUNT'])) throw SifException::conflict('Source receipt is over-attributed');
            $q = $db->prepare("SELECT COALESCE(SUM(p.IMPORT),0) FROM enrollment_fund_movement_provenance p JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=p.UUID_MOVEMENT
                WHERE p.UUID_SOURCE_MOVEMENT=? AND p.RELATION_TYPE='CONSUMES'
                AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r WHERE r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT AND r.MOVEMENT_TYPE='REVERSAL')");
            $q->execute([$source['UUID_MOVEMENT']]);
            $left = DecimalAmount::cents($source['IMPORT']) - DecimalAmount::cents($q->fetchColumn());
            if ($left < 0) throw SifException::conflict('Source provenance is inconsistent');
            $bankAvailable += $left;
        }
        $q = $db->prepare("SELECT pt.TIPUS_MOVIMENT, pa.IMPORT_ASSIGNAT FROM payment_allocation pa JOIN payment_transaction pt ON pt.UUID_PAYMENT=pa.UUID_PAYMENT
            WHERE pa.UUID_FACTURA=? AND pt.ESTAT='CONFIRMED' ORDER BY pa.ID FOR UPDATE");
        $q->execute([$origin]); $payments = $q->fetchAll(PDO::FETCH_ASSOC); $netPaid = 0;
        foreach ($payments as $payment) {
            $amount = DecimalAmount::cents($payment['IMPORT_ASSIGNAT']);
            $netPaid += match ($payment['TIPUS_MOVIMENT']) { 'CHARGE', 'COMPENSATION' => $amount, 'REFUND' => -$amount,
                default => throw SifException::conflict('Unknown invoice economic movement') };
        }
        $q = $db->prepare("SELECT COALESCE(SUM(m.IMPORT),0) FROM enrollment_fund_movement m WHERE m.UUID_FACTURA=? AND m.MOVEMENT_TYPE IN ('CREDIT_CREATE','NON_RETURN_EXIT')
            AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r WHERE r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT AND r.MOVEMENT_TYPE='REVERSAL')");
        $q->execute([$origin]); $alreadyReleased = DecimalAmount::cents($q->fetchColumn());
        $available = max(0, min(max(0, $bankAvailable - $due), $enrollmentAvailable, $netPaid - $due - $alreadyReleased, -DecimalAmount::cents($selected['TOTAL'])));
        if (DecimalAmount::cents($input['amount']) > $available) throw SifException::conflict('Credit exceeds the released monetary right still available');
        return ['invoice' => $invoice, 'fiscal_snapshots' => $fiscalSnapshots, 'rectifications' => $rectifications, 'sources' => $sources,
            'available' => DecimalAmount::format($available), 'effective_due' => DecimalAmount::format($due),
            'net_paid' => DecimalAmount::format($netPaid), 'already_released' => DecimalAmount::format($alreadyReleased)];
    }
    private function fiscalSnapshot(PDO $db, array $invoice): array
    {
        $q = $db->prepare('SELECT * FROM factura_registres WHERE UUID_FACTURA=? ORDER BY FISCAL_ORDER DESC LIMIT 1 FOR UPDATE');
        $q->execute([$invoice['UUID_FACTURA']]); $record = $q->fetch(PDO::FETCH_ASSOC);
        if (!$record) throw SifException::conflict('Credit source has no immutable fiscal record');
        (new FiscalCorrectionSourceGuard())->assertUsable($invoice, $record);
        return ['fingerprint' => (new FiscalCorrectionSourceFingerprint())->calculate($invoice, $record),
            'aeat_state' => $record['ESTAT_AEAT']];
    }

}

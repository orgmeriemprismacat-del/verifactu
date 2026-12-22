<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * Strict read of one withdrawn enrollment's financial/fiscal obligation.
 *
 * Single original F1, no rectification/refund/transfer/credit, fully accounted
 * previous charges. Other cases are deliberately REVIEW, not eligible for an
 * online link. Does not create payment or alter invoice/funds.
 */
final class WithdrawalDebtEligibilityService
{
    private function exactCents(mixed $amount): int
    {
        $raw = (string) $amount;
        if (!preg_match('/^\d{1,10}\.\d{2}$/D', $raw)) {
            throw SifException::conflict('Invalid original fiscal amount');
        }
        [$euros, $decimals] = explode('.', $raw, 2);
        return ((int) $euros * 100) + (int) $decimals;
    }

    public function inspect(\PDO $sifDb, \PDO $webDb, int $idInsc): array
    {
        return $this->inspectOriginal($sifDb, $webDb, $idInsc, false);
    }

    /** Read the same fiscal family before a FINAL transition. Never authorizes payment. */
    public function inspectActiveFinal(\PDO $sifDb, \PDO $webDb, int $idInsc): array
    {
        return $this->inspectOriginal($sifDb, $webDb, $idInsc, true);
    }

    /** Only the FINAL reader can use this read-only scope for a payable M.
     * It never authorizes a withdrawn-course link or bypasses a revocation. */
    public function inspectPayableFinal(\PDO $sifDb, \PDO $webDb, int $idInsc): array
    {
        return $this->inspectOriginal($sifDb,$webDb,$idInsc,true,true);
    }

    private function inspectOriginal(\PDO $sifDb, \PDO $webDb, int $idInsc, bool $activeFinal, bool $payableFinal=false): array
    {
        if ($idInsc <= 0 || !$sifDb->inTransaction()) {
            throw new \LogicException('Withdrawn debt inspection requires a valid SIF transaction');
        }

        (new EnrollmentPaymentFlowLockRepository())->lockInscription($sifDb, $idInsc);
        $stmt = $webDb->prepare(
            'SELECT ID, IDPAG, `ANY`, MES, CURS, DATA_BAIXA, PAGAMENT, A_PAGAR, `INSC CURS`
             FROM inscripcions WHERE ID = ?'
        );
        $stmt->execute([$idInsc]);
        $enrollment = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($enrollment) || (int) ($enrollment['ID'] ?? 0) !== $idInsc) {
            throw SifException::conflict('Original withdrawn-course enrollment cannot be identified');
        }
        $idpag = (int) ($enrollment['IDPAG'] ?? 0);
        if ($idpag <= 0 || ($activeFinal ? !in_array($enrollment['INSC CURS'],$payableFinal?['1','M']:['1'],true) : trim((string) ($enrollment['DATA_BAIXA'] ?? '')) === '')) {
            throw SifException::conflict('Course has no recorded withdrawal or payable scope');
        }

        $stmt = $sifDb->prepare(
            "SELECT REASON_CODE FROM payment_link_source_block
             WHERE SOURCE_TYPE IN ('CURS','USOC_ALUMNE')
               AND SOURCE_ID = ? AND IDPAG = ? FOR UPDATE"
        );
        $stmt->execute([(string) $idInsc, $idpag]);
        $blocked = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $withdrawnBlock = $blocked !== [];
        foreach ($blocked as $row) {
            if ((string) $row['REASON_CODE'] !== 'WITHDRAWAL') {
                throw SifException::conflict('Source block was not established for this course withdrawal');
            }
        }

        $stmt = $sifDb->prepare(
            "SELECT f.UUID_FACTURA, f.TOTAL, f.TIPUS_SERIE,
                    f.TIPUS_FACTURA, f.ESTAT_FACTURA,
                    EXISTS(SELECT 1 FROM factura_rectificacio fr
                      WHERE fr.UUID_FACTURA_RECTIFICADA = f.UUID_FACTURA
                         OR fr.UUID_FACTURA_RECTIFICATIVA = f.UUID_FACTURA)
                    AS HAS_RECTIFICATION
             FROM factura f
             WHERE EXISTS (
                 SELECT 1 FROM fact_rels r
                 WHERE r.UUID_FACTURA = f.UUID_FACTURA
                   AND r.SOURCE_TYPE = 'INSCRIPCIO' AND r.SOURCE_ID = ?
                   AND r.RELATION_TYPE = 'ORIGIN'
             )
             ORDER BY f.UUID_FACTURA FOR UPDATE"
        );
        $stmt->execute([$idInsc]);
        $invoices = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $uuid = count($invoices) === 1
            ? (string) $invoices[0]['UUID_FACTURA'] : '';

        $lines = [];
        $allocations = [];
        if ($uuid !== '') {
            $stmt = $sifDb->prepare(
                'SELECT TOTAL, IMPORT_BASE, DESC_IMPORT, SOURCE_TYPE, SOURCE_ID
                 FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ORDRE FOR UPDATE'
            );
            $stmt->execute([$uuid]);
            $lines = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            $stmt = $sifDb->prepare(
                'SELECT pa.UUID_PAYMENT, pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT,
                        pt.IMPORT AS PAYMENT_IMPORT, pt.TIPUS_MOVIMENT, pt.ESTAT
                 FROM payment_allocation pa
                 LEFT JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
                 WHERE pa.UUID_FACTURA = ?
                 ORDER BY pa.ID FOR UPDATE'
            );
            $stmt->execute([$uuid]);
            $allocations = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        }

        $stmt = $sifDb->prepare(
            'SELECT UUID_PAYMENT, UUID_FACTURA, MOVEMENT_TYPE,
                    ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT
             FROM enrollment_fund_movement
             WHERE ID_INSC_ORIGEN = ? OR ID_INSC_DESTI = ?
             ORDER BY ID FOR UPDATE'
        );
        $stmt->execute([$idInsc, $idInsc]);
        $movements = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $stmt = $sifDb->prepare(
            "SELECT 1 FROM redsys_payment_intent
             WHERE SOURCE_TYPE IN ('CURS','USOC_ALUMNE')
               AND SOURCE_ID = ? AND IDPAG = ?
               AND STATUS IN ('PENDING','REVIEW')
             LIMIT 1 FOR UPDATE"
        );
        $stmt->execute([(string) $idInsc, $idpag]);
        $hasUnresolvedIntent = $stmt->fetchColumn() !== false;

        $credit = false;
        if ($uuid !== '') {
            $stmt = $sifDb->prepare(
                "SELECT 1 FROM credit_balance
                 WHERE (SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ?)
                    OR UUID_FACTURA_ORIGEN = ? OR UUID_FACTURA_RECTIFICATIVA = ?
                 LIMIT 1 FOR UPDATE"
            );
            $stmt->execute([$idInsc, $uuid, $uuid]);
            $credit = $stmt->fetchColumn() !== false;
        }

        $decision = (new WithdrawalDebtEligibilityPolicy())->evaluate(
            $enrollment, $invoices, $lines, $allocations, $movements,
            $withdrawnBlock, $credit, $hasUnresolvedIntent, $activeFinal, $payableFinal
        );

        // WEB PAGAMENT is a projection, never a debt source. If an opening
        // payment exists only in legacy data, migration/reconciliation is
        // required before a new Redsys charge; otherwise we would charge
        // that amount twice.
        $legacyRaw = (string) ($enrollment['PAGAMENT'] ?? '0.00');
        if (!preg_match('/^\d{1,10}\.\d{2}$/D', $legacyRaw)) {
            throw SifException::conflict('Legacy paid projection has ambiguous precision');
        }
        [$legacyEuros, $legacyDecimals] = explode('.', $legacyRaw, 2);
        $legacyPaid = ((int) $legacyEuros * 100) + (int) $legacyDecimals;
        $authoritativePaid = $this->exactCents($invoices[0]['TOTAL'] ?? null)
            - (int) $decision['pending_cents'];
        if ($legacyPaid !== $authoritativePaid) {
            throw SifException::conflict(
                'Withdrawn-course legacy paid projection differs from confirmed SIF receipts'
            );
        }

        // A charge on the same IDPAG with no allocation to the original
        // invoice must never disappear from this eligibility calculation.
        $stmt = $sifDb->prepare(
            "SELECT p.UUID_PAYMENT, p.TIPUS_MOVIMENT, p.ESTAT
             FROM payment_transaction p
             WHERE p.IDPAG = ? ORDER BY p.ID FOR UPDATE"
        );
        $stmt->execute([$idpag]);
        $paymentsForGroup = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $allocated = array_fill_keys(array_map(
            static fn (array $row): string => (string) $row['UUID_PAYMENT'],
            $allocations
        ), true);
        foreach ($paymentsForGroup as $payment) {
            if (!isset($allocated[(string) $payment['UUID_PAYMENT']])) {
                throw SifException::conflict(
                    'Payment group has another economic transaction requiring reconciliation'
                );
            }
        }

        return $decision + [
            'id_insc' => $idInsc,
            'idpag' => $idpag,
            'course' => [
                'any' => (int) $enrollment['ANY'],
                'mes' => (string) $enrollment['MES'],
                'curs' => (string) $enrollment['CURS'],
            ],
            'read_only' => true,
            'can_prepare_payment_authorization' => !$activeFinal,
            'can_start_redsys' => false,
        ];
    }
}

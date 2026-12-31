<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Single source of fiscal routing for ordinary single-inscription CURS
 * receipts, used during both PAY preflight and signed Redsys settlement.
 * Must execute under the caller's enrollment/payment serialization lock.
 */
final class CourseReceiptCoveragePlanner
{
    public function selectReceiptPlan(\PDO $db, int $idInsc, int $idpag, string $dsOrder, int $amountCents, int $contractCents, int $confirmedCents, ?array $confirmedBilling = null): array
    {
        $courseChange = TransitionalCourseChangeCollectionEvidence::forCollection($db, $idInsc, $idpag);
        $stmt = $db->prepare(
            "SELECT DISTINCT f.UUID_FACTURA, f.NUM_VISIBLE, f.TOTAL, f.TIPUS_SERIE,
                    f.TIPUS_FACTURA, f.ESTAT_FACTURA, f.EMESA_ABANS_COBRAMENT, f.BILLING_NIF_CIF,
                    (SELECT MIN(fr.FISCAL_ORDER) FROM factura_registres fr
                     WHERE fr.UUID_FACTURA = f.UUID_FACTURA) AS ISSUE_ORDER,
                    EXISTS(SELECT 1 FROM factura_rectificacio x
                           WHERE x.UUID_FACTURA_RECTIFICADA = f.UUID_FACTURA) AS HAS_RECTIFICATION,
                    EXISTS(SELECT 1 FROM factura_rectificacio x
                           WHERE x.UUID_FACTURA_RECTIFICATIVA = f.UUID_FACTURA) AS IS_RECTIFICATION,
                    EXISTS (
                        SELECT 1 FROM fact_rels other_rel
                        WHERE other_rel.UUID_FACTURA = f.UUID_FACTURA
                          AND (
                              other_rel.SOURCE_TYPE <> 'INSCRIPCIO'
                              OR other_rel.SOURCE_ID <> ?
                              OR other_rel.RELATION_TYPE <> 'ORIGIN'
                          )
                    ) AS HAS_OTHER_RELATIONS
             FROM factura f
             JOIN fact_rels rel ON rel.UUID_FACTURA = f.UUID_FACTURA
             WHERE rel.SOURCE_TYPE = 'INSCRIPCIO'
               AND rel.SOURCE_ID = ?
               AND rel.RELATION_TYPE = 'ORIGIN'
             ORDER BY f.UUID_FACTURA"
        );
        $stmt->execute([$idInsc, $idInsc]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $coverage = [];
        $invoiceByUuid = [];
        $closedHistoricalCents = 0;
        $closedHistorical = [];

        foreach ($rows as $row) {
            if ($row['ESTAT_FACTURA'] === 'HISTORICAL' && $courseChange === null
                && HistoricalClosedCourseCoverage::enabled()) {
                $old = HistoricalClosedCourseCoverage::read($db, (string)$row['UUID_FACTURA'], $idInsc, $idpag);
                // Fully settled historical F1: coverage only, never a
                // recipient constraint for a distinct new receipt.
                $closedHistoricalCents += $old['total'];
                $closedHistorical[(string)$row['UUID_FACTURA']] = true;
                continue;
            }
            if ((string) $row['TIPUS_SERIE'] !== 'A'
                || (string) $row['TIPUS_FACTURA'] !== 'F1'
                || (!in_array($row['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true))
                || ($courseChange !== null && ((string) $row['ESTAT_FACTURA'] !== 'ISSUED'
                    || (int) $row['HAS_RECTIFICATION'] !== 0 || (int) $row['HAS_OTHER_RELATIONS'] !== 0
                    || (int) $row['IS_RECTIFICATION'] !== 0))
            ) {
                throw SifException::conflict('Course invoice has a fiscal status requiring manual reconciliation');
            }

            if ((int)$row['HAS_OTHER_RELATIONS']!==0||\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$row['UUID_FACTURA'])!==null) {
                if(!GroupedUc004Coverage::isShared($db,$row['UUID_FACTURA'],true))
                    throw SifException::conflict('Shared commercial invoice requires its owner');
                $members=GroupedUc004Coverage::readAll($db,$row['UUID_FACTURA'],true);
                $member=$members[$idInsc]??null;
                if(!$member||(string)$member['IDPAG']!==(string)$idpag
                    ||($this->cents($member['TOTAL'])!==$contractCents
                        &&PartialInvoiceLinkRemainder::forClaim($db,$idInsc,$amountCents,$contractCents,$confirmedCents,$idpag)===null))
                    throw SifException::conflict('Grouped receipt membership or IDPAG changed');
                $paid=GroupedUc004Coverage::paidByMember($db,$row['UUID_FACTURA'],$members,true);
                $coverage[]=['uuid_factura'=>(string)$row['UUID_FACTURA'],'issue_order'=>(int)$row['ISSUE_ORDER'],
                    'covered_amount'=>$member['TOTAL'],'allocated_before'=>$this->money($paid[$idInsc])];
                $invoiceByUuid[(string)$row['UUID_FACTURA']]=$row;
                continue;
            }

            if($row['ESTAT_FACTURA']!=='ISSUED'||(int)$row['HAS_RECTIFICATION']!==0)
                throw SifException::conflict('Course invoice has a fiscal status requiring manual reconciliation');
            // F1 for one enrolment can contain 1 positive course line and
            // multiple negative discount rows (PR #622). It is NOT a group
            // invoice merely because it has more than one factura_linia.
            $lineStmt = $db->prepare(
                'SELECT ID, CONCEPTE, TOTAL, DESC_IMPORT, SOURCE_TYPE, SOURCE_ID, IMPORT_BASE
                 FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ORDRE FOR UPDATE'
            );
            $lineStmt->execute([$row['UUID_FACTURA']]);
            $lines = $lineStmt->fetchAll(\PDO::FETCH_ASSOC);
            if ($lines === [] || count($lines) > 21) {
                throw SifException::conflict('Missing or ambiguous course invoice lines');
            }
            $feeAnchor=TransitionalCourseChangeCollectionEvidence::collectibleFeeLine(
                $courseChange,(string)$row['UUID_FACTURA'],$idInsc,$this->cents($row['TOTAL']),$lines);
            if ($feeAnchor!==null) {
                TransitionalCourseChangeCollectionEvidence::assertFeeExistingReceipts($db,$courseChange);
            } else {
                $productCount = 0;
                $totalLines = 0;
                foreach ($lines as $invoiceLine) {
                    $lineAmount = $this->signedCents($invoiceLine['TOTAL']);
                    $sourceType = trim((string) ($invoiceLine['SOURCE_TYPE'] ?? ''));
                    $sourceId = trim((string) ($invoiceLine['SOURCE_ID'] ?? ''));
                    if ($sourceType === 'INSCRIPCIO' && $sourceId === (string) $idInsc) {
                        if ($lineAmount <= 0 || ++$productCount !== 1) {
                            throw SifException::conflict('Course invoice has multiple enrolment product lines');
                        }
                    } else {
                        // Discounts carry no separate commercial source and must
                        // deduct exactly the value of their explicit adjustment.
                        if ($lineAmount >= 0 || $sourceType !== '' || $sourceId !== ''
                            || $this->cents($invoiceLine['DESC_IMPORT'] ?? null) !== -$lineAmount) {
                            throw SifException::conflict('Shared invoice or non-reconciled discount line');
                        }
                    }
                    $totalLines += $lineAmount;
                }
                if ($productCount !== 1 || $totalLines !== $this->cents($row['TOTAL'])) {
                    throw SifException::conflict('Course invoice lines do not match invoice net total');
                }
            }

            $balanceStmt = $db->prepare(
                "SELECT COALESCE(SUM(CASE
                  WHEN pt.TIPUS_MOVIMENT IN ('CHARGE', 'COMPENSATION') THEN pa.IMPORT_ASSIGNAT
                  WHEN pt.TIPUS_MOVIMENT = 'REFUND' THEN -pa.IMPORT_ASSIGNAT
                  ELSE 0 END), 0)
                 FROM payment_allocation pa
                 JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
                 WHERE pa.UUID_FACTURA = ? AND pt.ESTAT = 'CONFIRMED'"
            );
            $balanceStmt->execute([$row['UUID_FACTURA']]);
            $paid = TransitionalCourseChangeCollectionEvidence::invoicePaid(
                $courseChange, (string) $row['UUID_FACTURA'],
                $this->cents($balanceStmt->fetchColumn()), $this->cents($row['TOTAL'])
            );
            $coverage[] = [
                'uuid_factura' => (string) $row['UUID_FACTURA'],
                'issue_order' => (int) $row['ISSUE_ORDER'],
                'covered_amount' => (string) $row['TOTAL'],
                'allocated_before' => $this->money($paid),
            ];
            $invoiceByUuid[(string) $row['UUID_FACTURA']] = $row;
        }

        if ($courseChange === null) {
            // Some already attributed historical imports have no physical
            // ORIGIN relation. Re-read only exact original fiscal-lot proof,
            // without making the immutable historical F1 a payable invoice.
            foreach (HistoricalClosedCourseCoverage::readDetachedForEnrollment($db,$idInsc,$idpag) as $uuid=>$old) {
                if (isset($invoiceByUuid[$uuid]) || isset($closedHistorical[$uuid])) throw SifException::conflict('Duplicate historical origin coverage');
                $closedHistoricalCents += $old['total'];
            }
        }

        if (isset($courseChange['native_invoice_coverage'])) {
            TransitionalCourseChangeCollectionEvidence::assertNativePortfolio($courseChange,$invoiceByUuid,$contractCents);
        } elseif ($courseChange !== null && !isset($invoiceByUuid[$courseChange['invoice_uuid']])) {
            throw SifException::conflict('UC071 transferred receipt has no eligible destination invoice.');
        }
        $plan = (new ConfirmedReceiptInvoiceRoutingPolicy())->plan(
            $this->money($contractCents), $this->money($confirmedCents),
            $this->money($amountCents), $coverage, $idpag, $dsOrder, 'ON_RECEIPT', $closedHistoricalCents
        );
        if (isset($courseChange['native_invoice_coverage'])&&$plan['new_invoice_amount']!==null)
            throw SifException::conflict('UC071 native fiscal collection cannot issue another invoice');
        if (isset($courseChange['fee_collection'])&&($plan['new_invoice_amount']!==null
            ||count($plan['invoice_allocations']??[])!==1
            ||($plan['invoice_allocations'][0]['uuid_factura']??null)!==$courseChange['invoice_uuid']))
            throw SifException::conflict('UC071 fee collection must use the existing full-obligation invoice');
        if ($courseChange !== null && $plan['new_invoice_amount'] !== null) {
            TransitionalCourseChangeCollectionEvidence::assertFractionHistory($db, $courseChange, $invoiceByUuid);
        }
        // PAY preflight and the worker must agree BEFORE any new bank order
        // is accepted. A paid old F1 is not allocated by this DS_ORDER, so it
        // cannot force its recipient onto a separately invoiced fraction.
        if ($confirmedBilling !== null) {
            (new CourseReceiptFiscalRecipientGuard())->assertAllocationsMatch(
                $db, $plan['invoice_allocations'], $confirmedBilling
            );
        }
        $plan['invoice_rows'] = $invoiceByUuid;
        return $plan;
    }

    private function cents(mixed $value): int
    {
        $raw = trim((string) $value);
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation('Invalid money in Redsys course settlement');
        }
        [$euros, $decimal] = array_pad(explode('.', $raw, 2), 2, '');
        return ((int) $euros * 100) + (int) str_pad($decimal, 2, '0');
    }

    private function signedCents(mixed $value): int
    {
        $raw = trim((string) $value);
        return str_starts_with($raw, '-')
            ? -$this->cents(substr($raw, 1))
            : $this->cents($raw);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

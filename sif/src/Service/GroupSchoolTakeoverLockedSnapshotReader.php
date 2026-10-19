<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\ManualSharedGlobalInvoiceScopeRepository;
use Prisma\Sif\Repository\SharedReceiptFundCoverageRepository;

/**
 * UC-006: SIF-owned read-only eligibility for a SIMPLE, fully invoiced GRUP.
 *
 * Deliberately NOT a general lifecycle reconciler. No refunds, credit,
 * corrections, transfers, incomplete invoicing or unclaimed receipt are
 * silently interpreted as new debt. Those families require #702 first.
 *
 * Call ONLY inside a SIF transaction in DEV/TEST; no PAY input is trusted.
 * Returns a frozen proposal input, never a payable link or authorized
 * economic mutation. Existing locks are retained by the caller until COMMIT.
 */
final class GroupSchoolTakeoverLockedSnapshotReader
{
    public function read(\PDO $db, string $uuidOperation, int $idpag, bool $allowAtomicRevocation = false): array
    {
        (new SharedReceiptRuntimePolicy())->assertDevelopmentDatabase($db);
        if (!$db->inTransaction() || $idpag < 1
            || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuidOperation) !== 1) {
            throw SifException::validation('School debt preflight needs active SIF transaction and original group identity');
        }

        $scopeRepo = new ManualSharedGlobalInvoiceScopeRepository();
        $scope = $scopeRepo->discover($db, $uuidOperation);
        $origins = $scope['enrollment_ids'];
        $invoices = $scope['invoices'];
        if ($origins === [] || $invoices === []) {
            throw SifException::conflict('School group family lacks issued fiscal coverage');
        }
        (new EnrollmentPaymentFlowLockRepository())->lockRelations($db,
            array_map(static fn (int $id): array => [
                'source_type' => 'INSCRIPCIO', 'source_id' => $id, 'relation_type' => 'ORIGIN',
            ], $origins)
        );
        if ($scope !== $scopeRepo->discover($db, $uuidOperation)) {
            throw SifException::conflict('School group changed while acquiring enrollment locks');
        }

        $stmt = $db->prepare(
            'SELECT SOURCE_TYPE, SOURCE_ID, PRODUCT_TYPE, CURRENCY, NET_AMOUNT
             FROM commercial_operation WHERE UUID_OPERATION = ? FOR UPDATE'
        );
        $stmt->execute([$uuidOperation]);
        $operation = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($operation)
            || (string) $operation['SOURCE_TYPE'] !== 'GRUP_INVOICE'
            || (string) $operation['SOURCE_ID'] !== 'IDPAG:' . $idpag
            || (string) $operation['PRODUCT_TYPE'] !== 'GRUP'
            || (string) $operation['CURRENCY'] !== 'EUR') {
            throw SifException::conflict('Original GRUP commercial source differs from SIF fiscal identity');
        }

        // This first reader supports ONLY fully invoiced, immutable coverage.
        // A partly unbilled GROUP must use the separate #679 fiscal route,
        // not an optimistic assumption about missing F1 lines.
        $stmt = $db->prepare(
            'SELECT col.UUID_LINE, col.NET_AMOUNT AS CONTRACT_AMOUNT,
                    l.LINK_TYPE, l.LINKED_AMOUNT, fl.UUID_FACTURA,
                    fl.SOURCE_TYPE, fl.SOURCE_ID
             FROM commercial_operation_line col
             LEFT JOIN operation_line_invoice_link l ON l.UUID_LINE = col.UUID_LINE
             LEFT JOIN factura_linia fl ON fl.ID = l.FACTURA_LINE_ID
             WHERE col.UUID_OPERATION = ?
             ORDER BY col.UUID_LINE, fl.ID FOR UPDATE'
        );
        $stmt->execute([$uuidOperation]);
        $links = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($links === [] || count($links) > 250) {
            throw SifException::conflict('School group fiscal graph is empty or too large');
        }
        $fiscalGraphRows = $links;
        $perLine = [];
        $seenInvoices = array_fill_keys($invoices, true);
        $seenOrigins = array_fill_keys($origins, true);
        foreach ($links as $row) {
            $key = (string) ($row['UUID_LINE'] ?? '');
            $source = (string) ($row['SOURCE_ID'] ?? '');
            $invoice = strtolower((string) ($row['UUID_FACTURA'] ?? ''));
            if ($key === '' || !isset($seenInvoices[$invoice])
                || ($row['LINK_TYPE'] ?? null) !== 'MATERIALISED_AS'
                || ($row['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
                || preg_match('/^[1-9][0-9]*$/D', $source) !== 1
                || !isset($seenOrigins[(int) $source])) {
                throw SifException::conflict('Unmaterialized or foreign fiscal enrollment line');
            }
            $contract = $this->cents($row['CONTRACT_AMOUNT'] ?? null);
            $materialized = $this->cents($row['LINKED_AMOUNT'] ?? null);
            if ($contract <= 0 || $materialized <= 0) {
                throw SifException::conflict('School takeover cannot reinterpret zero/negative fiscal coverage');
            }
            if (isset($perLine[$key]) && $perLine[$key]['contract'] !== $contract) {
                throw SifException::conflict('Commercial installment source changed');
            }
            $perLine[$key] ??= ['contract' => $contract, 'covered' => 0];
            $perLine[$key]['covered'] += $materialized;
        }
        $contractTotal = 0;
        foreach ($perLine as $line) {
            if ($line['covered'] !== $line['contract']) {
                throw SifException::conflict('School group has partially issued or over-issued fiscal lines');
            }
            $contractTotal += $line['contract'];
        }
        if ($contractTotal !== $this->cents($operation['NET_AMOUNT'])) {
            throw SifException::conflict('Fiscal line coverage differs from frozen commercial obligation');
        }

        $paidByInvoice = [];
        $invoiceHeads = [];
        $receiptAllocations = [];
        $relevantPayments = [];
        $invoiceRequests = [];
        $invoiceTotal = 0;
        foreach ($invoices as $uuid) {
            $head = $db->prepare(
                'SELECT ESTAT_FACTURA, TIPUS_FACTURA, TIPUS_SERIE, TOTAL
                 FROM factura WHERE UUID_FACTURA = ? FOR UPDATE'
            );
            $head->execute([$uuid]);
            $invoice = $head->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($invoice) || $invoice['ESTAT_FACTURA'] !== 'ISSUED'
                || $invoice['TIPUS_FACTURA'] !== 'F1'
                || $invoice['TIPUS_SERIE'] === 'R') {
                throw SifException::conflict('School takeover requires original issued F1 coverage');
            }
            $invoiceTotal += $this->cents($invoice['TOTAL']);
            $invoiceHeads[$uuid] = $invoice;
            $rect = $db->prepare(
                'SELECT 1 FROM factura_rectificacio
                 WHERE UUID_FACTURA_RECTIFICADA = ?
                    OR UUID_FACTURA_RECTIFICATIVA = ?
                 LIMIT 1 FOR UPDATE'
            );
            $rect->execute([$uuid, $uuid]);
            if ($rect->fetchColumn() !== false) {
                throw SifException::conflict('Rectified shared invoice needs fiscal/lifecycle review');
            }
            $payments = $db->prepare(
                'SELECT pa.UUID_PAYMENT, pa.IMPORT_ASSIGNAT, pt.IMPORT AS RECEIPT_TOTAL,
                        pt.IDPAG, pt.ESTAT, pt.TIPUS_MOVIMENT
                 FROM payment_allocation pa
                 JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
                 WHERE pa.UUID_FACTURA = ?
                 ORDER BY pa.ID FOR UPDATE'
            );
            $payments->execute([$uuid]);
            $paid = 0;
            foreach ($payments->fetchAll(\PDO::FETCH_ASSOC) as $pay) {
                if ((int) ($pay['IDPAG'] ?? 0) !== $idpag
                    || $pay['ESTAT'] !== 'CONFIRMED'
                    || $pay['TIPUS_MOVIMENT'] !== 'CHARGE') {
                    throw SifException::conflict('Changed/cancelled shared receipt needs full lifecycle reconciliation');
                }
                $paid += $this->cents($pay['IMPORT_ASSIGNAT']);
                $relevantPayments[(string) $pay['UUID_PAYMENT']] =
                    $this->cents($pay['RECEIPT_TOTAL']);
            }
            $paidByInvoice[$uuid] = $this->money($paid);
            $invoiceRequests[] = ['uuid_factura' => $uuid, 'amount' => '0.00'];
        }
        if ($invoiceTotal !== $contractTotal) {
            throw SifException::conflict('SIF invoice total is not the complete frozen group obligation');
        }

        // A single external CHARGE can cover several invoices. Check the
        // ENTIRE receipt, not just the allocations found within this family.
        foreach ($relevantPayments as $uuidPayment => $receiptTotal) {
            $all = $db->prepare(
                'SELECT pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT
                 FROM payment_allocation pa WHERE pa.UUID_PAYMENT = ?
                 ORDER BY pa.ID FOR UPDATE'
            );
            $all->execute([$uuidPayment]);
            $sum = 0;
            $allAllocations = $all->fetchAll(\PDO::FETCH_ASSOC);
            $receiptAllocations[$uuidPayment] = $allAllocations;
            foreach ($allAllocations as $allocation) {
                if (!isset($seenInvoices[(string) $allocation['UUID_FACTURA']])) {
                    throw SifException::conflict('Shared receipt includes foreign fiscal coverage');
                }
                $sum += $this->cents($allocation['IMPORT_ASSIGNAT']);
            }
            if ($sum !== $receiptTotal) {
                throw SifException::conflict('Shared CHARGE is not globally reconciled');
            }
        }
        $allGroupReceipts = $db->prepare(
            'SELECT UUID_PAYMENT, ESTAT, TIPUS_MOVIMENT
             FROM payment_transaction WHERE IDPAG = ? ORDER BY ID FOR UPDATE'
        );
        $allGroupReceipts->execute([$idpag]);
        foreach ($allGroupReceipts->fetchAll(\PDO::FETCH_ASSOC) as $receipt) {
            if (!isset($relevantPayments[(string) $receipt['UUID_PAYMENT']])
                || $receipt['ESTAT'] !== 'CONFIRMED'
                || $receipt['TIPUS_MOVIMENT'] !== 'CHARGE') {
                throw SifException::conflict('IDPAG contains out-of-family or adjusted payment history');
            }
        }

        $coverage = (new SharedReceiptFundCoverageRepository())->lockForSettlement(
            $db, $uuidOperation, $invoiceRequests, $paidByInvoice
        );
        $perEnrollment = [];
        foreach ($coverage['rows'] as $row) {
            $id = (int) $row['id_insc'];
            if (!isset($seenOrigins[$id])) {
                throw SifException::conflict('Locked fiscal coverage has foreign enrollment');
            }
            $perEnrollment[$id] ??= ['total' => 0, 'paid' => 0];
            $perEnrollment[$id]['total'] += $this->cents($row['total']);
            $perEnrollment[$id]['paid'] += $this->cents($row['paid_before']);
        }
        if (count($perEnrollment) !== count($origins)) {
            throw SifException::conflict('School obligation is missing enrollment fiscal lines');
        }

        $marks = implode(',', array_fill(0, count($origins), '?'));
        $funds = $db->prepare(
            'SELECT UUID_MOVEMENT, UUID_PAYMENT, ID_FACTURA_LINIA,
                    ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, MOVEMENT_TYPE, UUID_FACTURA
             FROM enrollment_fund_movement
             WHERE ID_INSC_ORIGEN IN (' . $marks . ')
                OR ID_INSC_DESTI IN (' . $marks . ')
             ORDER BY ID FOR UPDATE'
        );
        $funds->execute(array_merge($origins, $origins));
        $fundRows = $funds->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($fundRows as $movement) {
            if ($movement['MOVEMENT_TYPE'] !== 'EXTERNAL_ALLOCATION'
                || !isset($seenInvoices[(string) $movement['UUID_FACTURA']])) {
                throw SifException::conflict('Credit, transfer or refund requires full #702 lifecycle reconciliation');
            }
        }

        $credits = $db->prepare(
            'SELECT 1 FROM credit_balance
             WHERE (SOURCE_TYPE = ? AND SOURCE_ID IN (' . $marks . '))
                OR UUID_FACTURA_ORIGEN IN (' . implode(',', array_fill(0, count($invoices), '?')) . ')
                OR UUID_FACTURA_RECTIFICATIVA IN (' . implode(',', array_fill(0, count($invoices), '?')) . ')
             LIMIT 1 FOR UPDATE'
        );
        $credits->execute(array_merge(['INSCRIPCIO'], $origins, $invoices, $invoices));
        if ($credits->fetchColumn() !== false) {
            throw SifException::conflict('Group credit balance needs lifecycle reconciliation');
        }

        $auth = $db->prepare(
            'SELECT UUID_AUTH, ID_INSC, STATE, UUID_INTENT, DS_ORDER
             FROM withdrawn_course_debt_authorization
             WHERE IDPAG = ? AND ID_INSC IN (' . $marks . ')
             ORDER BY ID_INSC FOR UPDATE'
        );
        $auth->execute(array_merge([$idpag], $origins));
        $authRows = $auth->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($authRows as $withdrawn) {
            if (!in_array($withdrawn['STATE'], ['CANCELLED', 'SETTLED'], true)) {
                throw SifException::conflict('Course debt has a separate active authorization');
            }
        }

        // A previous withdrawal/course-change block is NOT permission to
        // silently reassign its debt to the school. This preview is limited
        // to ordinary untransformed groups or a matching prior takeover.
        $blocks = $db->prepare(
            "SELECT SOURCE_TYPE, SOURCE_ID, REASON_CODE, ACTOR_ID, BLOCKED_AT
             FROM payment_link_source_block
             WHERE IDPAG = ? AND SOURCE_TYPE IN ('CURS','USOC_ALUMNE')
               AND SOURCE_ID IN (" . $marks . ")
             ORDER BY SOURCE_ID, SOURCE_TYPE FOR UPDATE"
        );
        $blocks->execute(array_merge([$idpag], array_map('strval', $origins)));
        $blockRows = $blocks->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($blockRows as $block) {
            if ((string) $block['REASON_CODE'] !== 'PAYER_TRANSFER') {
                throw SifException::conflict('Historical course-link block needs independent debt lifecycle review');
            }
        }

        $links = $db->prepare(
            "SELECT UUID_PAYMENT_LINK, STATUS, REVOKED_AT
             FROM payment_link WHERE UUID_OPERATION = ? ORDER BY UUID_PAYMENT_LINK FOR UPDATE"
        );
        $links->execute([$uuidOperation]);
        $genericLinkRows = $links->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($genericLinkRows as $link) {
            if ($link['STATUS'] === 'ACTIVE' && !$allowAtomicRevocation) {
                throw SifException::conflict('Generic active payment link must be revoked before school takeover');
            }
            if ($link['STATUS'] === 'ACTIVE' && $link['REVOKED_AT'] !== null) {
                throw SifException::conflict('Active group payment link has inconsistent revocation metadata');
            }
        }

        $intent = $db->prepare(
            "SELECT UUID_INTENT, DS_ORDER, SOURCE_TYPE, SOURCE_ID, STATUS
             FROM redsys_payment_intent
             WHERE IDPAG = ?
             ORDER BY UUID_INTENT FOR UPDATE"
        );
        $intent->execute([$idpag]);
        $intentRows = $intent->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($intentRows as $row) {
            $status = (string) $row['STATUS'];
            if (!in_array((string) $row['SOURCE_TYPE'],
                ['GRUP', 'CURS', 'USOC_ALUMNE'], true)) {
                throw SifException::conflict('IDPAG contains another checkout channel needing reconciliation');
            }
            if ($status === 'REVIEW' || !in_array($status,
                ['PENDING', 'PROCESSED', 'CANCELLED'], true)) {
                throw SifException::conflict('School takeover has unsettled bank intent');
            }
            if ($status === 'PENDING') {
                $notification = $db->prepare(
                    'SELECT 1 FROM redsys_notifications
                     WHERE DS_ORDER = ? LIMIT 1 FOR UPDATE'
                );
                $notification->execute([$row['DS_ORDER']]);
                $payment = $db->prepare(
                    'SELECT 1 FROM payment_transaction
                     WHERE DS_ORDER = ? LIMIT 1 FOR UPDATE'
                );
                $payment->execute([$row['DS_ORDER']]);
                if ($notification->fetchColumn() !== false
                    || $payment->fetchColumn() !== false) {
                    throw SifException::conflict('Bank outcome has not been reconciled before takeover');
                }
            }
        }

        // Include identities of original F1, receipts, exact allocations,
        // lots, old authorizations and *all* old bank intents. A replacement
        // 40 EUR CHARGE or a new pending DS_ORDER changes the fingerprint
        // even when enrollment totals remain numerically identical.
        $partyQuery = $db->prepare(
            'SELECT PARTY_KEY, PARTY_ROLE, NIF_CIF
             FROM commercial_operation_party
             WHERE UUID_OPERATION = ? ORDER BY ID FOR UPDATE'
        );
        $partyQuery->execute([$uuidOperation]);
        $partyRows = $partyQuery->fetchAll(\PDO::FETCH_ASSOC);
        $payers = array_values(array_filter(
            $partyRows,
            static fn (array $party): bool =>
                ($party['PARTY_ROLE'] ?? null) === 'PAYER'
                && trim((string) ($party['NIF_CIF'] ?? '')) !== ''
        ));
        if (count($payers) !== 1) {
            throw SifException::conflict('Group fiscal recipient must have exactly one immutable billing identity');
        }
        ksort($relevantPayments, SORT_STRING);
        ksort($receiptAllocations, SORT_STRING);
        ksort($invoiceHeads, SORT_STRING);
        ksort($paidByInvoice, SORT_STRING);
        $familyIdentityHash = hash('sha256', json_encode([
            'scope' => $scope,
            'operation' => $operation,
            'fiscal_graph' => $fiscalGraphRows,
            'invoice_heads' => $invoiceHeads,
            'historical_receipts' => $relevantPayments,
            'receipt_allocations' => $receiptAllocations,
            'confirmed_fund_rows' => $fundRows,
            'withdrawn_authorizations' => $authRows,
            'existing_source_blocks' => $blockRows,
            'generic_payment_links' => $genericLinkRows,
            'bank_intents' => $intentRows,
            'frozen_parties' => $partyRows,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $result = [];
        foreach ($origins as $id) {
            $item = $perEnrollment[$id];
            $result[] = [
                'id_insc' => $id,
                'effective_obligation' => $this->money($item['total']),
                'effective_funding' => $this->money($item['paid']),
                'historic_confirmed_charges' => $this->money($item['paid']),
                // Existing F1 are proved, but their recipient has not been
                // classified as PERSON versus SCHOOL for takeover purposes.
                // An attempt to make a NEW school recipient needs review.
                'fiscal_state' => 'ISSUED_EXISTING',
                'lifecycle_state' => 'RECONCILED',
                'fund_ownership_state' => 'RECONCILED',
                'link_state' => 'REVOCABLE_LOCKED',
            ];
        }
        return [
            'uuid_operation' => $uuidOperation, 'source_type' => 'GRUP',
            'idpag' => $idpag, 'currency' => 'EUR',
            'scope_locked' => true, 'full_family_reconciled' => true,
            'link_intents_locked' => true, 'pending_callback_count' => 0,
            'review_item_count' => 0, 'enrollments' => $result,
            'family_identity_hash' => $familyIdentityHash,
            'read_only' => true, 'can_commit_takeover' => false,
            'can_issue_payment_link' => false,
        ];
    }

    private function cents(mixed $raw): int
    {
        if (!is_string($raw)
            || preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::conflict('School debt needs exact fiscal money values');
        }
        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $euros * 100 + (int) str_pad($decimals, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackMultiRecipientReceiptPartitionPlanner;
use Prisma\Sif\Service\PackMultiRecipientFrozenRecipientGuard;
use Prisma\Sif\Service\SharedReceiptRuntimePolicy;

/**
 * Read-only under the CALLER'S transaction. Never accepts browser snapshots.
 *
 * Intentionally requires independent BILLING_RECIPIENT commercial parties per
 * fiscal line. Today's PACK stager uses one PAYER and is therefore rejected.
 * No route or worker uses this repository until multi-recipient staging and
 * the atomic N-F1 executor have been implemented and proven.
 */
final class PackMultiRecipientLockedCoverageRepository
{
    public function planLocked(PDO $db, string $uuidOperation, string $dsOrder): array
    {
        // SUPERADA PER DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01:
        // this historical F-01 adapter plans multiple recipients under ONE
        // DS_ORDER/CHARGE, expressly disallowed. Do not let an old DEV flag,
        // callback, or direct caller bypass the newer per-payment boundary.
        // A replacement needs separate verified payment identities, amounts,
        // locks and allocations for each recipient; this is not that executor.
        throw SifException::conflict(
            'PACK multi-recipient one-charge planner retired; split payment per fiscal recipient'
        );

        if (!$db->inTransaction()) {
            throw SifException::conflict('PACK multi-recipient planning requires an enclosing transaction');
        }
        $environment = strtoupper(trim((string) (getenv('SIF_ENV') ?: '')));
        if (!in_array($environment, ['DEV', 'DEVELOPMENT', 'TEST', 'TESTING'], true)
            || (string) getenv('SIF_PACK_MULTI_RECIPIENT_PLAN_ENABLED') !== '1') {
            throw SifException::conflict('PACK multi-recipient plan is disabled');
        }
        (new SharedReceiptRuntimePolicy())->assertDevelopmentDatabase($db);
        $uuidOperation = strtolower(trim($uuidOperation));
        if (!self::uuid($uuidOperation) || !preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder)) {
            throw SifException::validation('Invalid locked PACK operation or Redsys order');
        }

        // The same locks protect the signed receipt, intent and operation.
        $intent = $this->row($db,
            'SELECT * FROM redsys_payment_intent WHERE DS_ORDER = ? FOR UPDATE', [$dsOrder]);
        $receipt = $this->row($db,
            'SELECT * FROM redsys_notifications WHERE DS_ORDER = ? FOR UPDATE', [$dsOrder]);
        if ($intent === null || $receipt === null
            || (string) ($intent['SOURCE_TYPE'] ?? '') !== 'PACK'
            || (string) ($intent['STATUS'] ?? '') !== 'PENDING'
            || (string) ($intent['CURRENCY'] ?? '') !== 'EUR'
            || (string) ($receipt['STATUS'] ?? '') !== 'VALIDATED'
            || (int) ($receipt['SIGNATURE_VALID'] ?? 0) !== 1
            || !preg_match('/^[0-9]{1,4}$/D', (string) ($receipt['RESPONSE_CODE'] ?? ''))
            || (int) $receipt['RESPONSE_CODE'] >= 100
            || (int) ($intent['IDPAG'] ?? 0) <= 0
            || (int) $intent['IDPAG'] !== (int) ($receipt['IDPAG'] ?? 0)
            || (string) ($receipt['CURRENCY_CODE'] ?? '978') !== '978'
            || ((string) ($receipt['TERMINAL'] ?? '') !== ''
                && (string) $receipt['TERMINAL'] !== (string) ($intent['TERMINAL'] ?? ''))
            || self::cents($intent['EXPECTED_AMOUNT'] ?? null) !== self::cents($receipt['IMPORT'] ?? null)) {
            throw SifException::conflict('PACK multi-recipient plan lacks approved matching Redsys intent');
        }
        // A previously recorded CHARGE for this DS_ORDER is a replay, not
        // a request to issue an additional fiscal family. Its invariant
        // must be checked by the real payment settlement, never by preview.
        $existingCharge = $this->rows($db,
            'SELECT UUID_PAYMENT FROM payment_transaction
             WHERE DS_ORDER = ? FOR UPDATE', [$dsOrder]);
        if ($existingCharge !== []) {
            throw SifException::conflict('PACK receipt already has an economic payment requiring replay verification');
        }

        $idpag = (int) $intent['IDPAG'];
        $amount = (string) $receipt['IMPORT'];
        $frozen = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($frozen)
            || strtolower((string) ($frozen['operation']['uuid'] ?? '')) !== $uuidOperation
            || (int) ($frozen['payment']['idpag'] ?? 0) !== $idpag
            || self::cents($frozen['payment']['amount'] ?? null) !== self::cents($amount)) {
            throw SifException::conflict('PACK multi-recipient receipt is not linked to frozen operation');
        }
        $operation = $this->row($db,
            'SELECT UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, NET_AMOUNT, UUID_FACTURA,
                    UUID_INTENT, UUID_PAYMENT, CURRENCY, PRODUCT_TYPE,
                    CLASSIFICATION, STATUS FROM commercial_operation
             WHERE UUID_OPERATION = ? FOR UPDATE', [$uuidOperation]);
        if ($operation === null
            || (string) $operation['SOURCE_TYPE'] !== 'PACK_PAYMENT'
            || !preg_match('/^IDPAG:' . $idpag . '\|PACK:[1-9][0-9]*$/D',
                (string) ($operation['SOURCE_ID'] ?? ''))
            || (string) $operation['CURRENCY'] !== 'EUR'
            || (string) ($operation['PRODUCT_TYPE'] ?? '') !== 'PACK'
            || (string) ($operation['CLASSIFICATION'] ?? '') !== 'BILLABLE'
            || !in_array((string) ($operation['STATUS'] ?? ''),
                ['READY_FOR_PAYMENT', 'INTENT_CREATED'], true)
            || trim((string) ($operation['UUID_PAYMENT'] ?? '')) !== ''
            || strtolower((string) ($operation['UUID_INTENT'] ?? ''))
                !== strtolower((string) ($intent['UUID_INTENT'] ?? ''))) {
            throw SifException::conflict('PACK commercial operation is not the signed intent origin');
        }

        // The frozen recipients and their commercial pack ID must agree with
        // BOTH locked sources. Matching two untrusted scope maps is not proof
        // that those maps belong to this SIF intent and operation.
        PackMultiRecipientFrozenRecipientGuard::assertOriginMatches(
            $frozen,
            $idpag,
            (string) $operation['SOURCE_ID'],
            (string) ($intent['SOURCE_ID'] ?? '')
        );

        $lines = $this->rows($db,
            "SELECT l.UUID_LINE, l.ORDRE, l.LINE_TYPE, l.NET_AMOUNT, l.GROSS_AMOUNT,
                    l.DISCOUNT_AMOUNT, l.SNAPSHOT_JSON, l.PARTICIPANT_PARTY_KEY,
                    l.TAX_REGIME, l.EXEMPTION_OR_NON_SUBJECT_REASON,
                    p.PARTY_ROLE, p.NIF_CIF, p.PARTY_KEY
             FROM commercial_operation_line l
             JOIN commercial_operation_party p
                ON p.UUID_OPERATION = l.UUID_OPERATION
               AND p.PARTY_KEY = l.PARTICIPANT_PARTY_KEY
             WHERE l.UUID_OPERATION = ? ORDER BY l.ORDRE FOR UPDATE", [$uuidOperation]);
        if (count($lines) < 2 || count($lines) > 500) {
            throw SifException::conflict('PACK fiscal scope must contain bounded complete commercial lines');
        }
        $commercial = [];
        $ids = [];
        $contract = 0;
        foreach ($lines as $index => $line) {
            $id = json_decode((string) ($line['SNAPSHOT_JSON'] ?? ''), true);
            $insc = is_array($id) ? ($id['source_id'] ?? null) : null;
            $insc = is_int($insc) ? $insc : (is_string($insc) && ctype_digit($insc) ? (int) $insc : 0);
            $uuidLine = strtolower((string) ($line['UUID_LINE'] ?? ''));
            $nif = strtoupper((string) preg_replace('/[\s.\-]/u', '', (string) ($line['NIF_CIF'] ?? '')));
            $net = self::cents($line['NET_AMOUNT'] ?? null);
            if (!self::uuid($uuidLine)
                || (int) ($line['ORDRE'] ?? 0) !== $index + 1
                || ($line['LINE_TYPE'] ?? null) !== 'PRODUCT'
                || ($line['TAX_REGIME'] ?? null) !== 'EXEMPT'
                || ($line['EXEMPTION_OR_NON_SUBJECT_REASON'] ?? null) !== 'E1'
                || ($line['PARTY_ROLE'] ?? null) !== 'BILLING_RECIPIENT'
                || (string) ($line['PARTICIPANT_PARTY_KEY'] ?? '') !== (string) ($line['PARTY_KEY'] ?? '')
                || !preg_match('/^[A-Z0-9]{9}$/D', $nif)
                || $insc <= 0 || isset($ids[$insc]) || isset($commercial[$uuidLine])
                || ($id['source_type'] ?? null) !== 'INSCRIPCIO'
                || $net <= 0
                || self::cents($line['GROSS_AMOUNT'] ?? null)
                    - self::cents($line['DISCOUNT_AMOUNT'] ?? null) !== $net) {
                throw SifException::conflict('PACK commercial line has untrusted fiscal enrollment or recipient');
            }
            $ids[$insc] = true;
            $commercial[$uuidLine] = [
                'id_insc' => $insc,
                'recipient_key' => 'NIF:' . $nif,
                'net' => $net,
                'covered' => 0,
            ];
            $contract += $net;
        }
        if ($contract !== self::cents($operation['NET_AMOUNT'] ?? null)) {
            throw SifException::conflict('PACK commercial line totals differ from locked obligation');
        }

        // Verify every linked fiscal line and its invoice header, never infer a
        // paid amount from WEB or from the mere existence of a fiscal document.
        $links = $this->rows($db,
            "SELECT l.UUID_LINE, l.LINKED_AMOUNT, l.FACTURA_LINE_ID, l.LINK_TYPE,
                    fl.UUID_FACTURA, fl.SOURCE_TYPE, fl.SOURCE_ID, fl.TOTAL
             FROM operation_line_invoice_link l
             JOIN commercial_operation_line col ON col.UUID_LINE = l.UUID_LINE
             JOIN factura_linia fl ON fl.ID = l.FACTURA_LINE_ID
             WHERE col.UUID_OPERATION = ?
             ORDER BY l.UUID_LINE, l.FACTURA_LINE_ID FOR UPDATE", [$uuidOperation]);
        $byInvoice = [];
        $seenFiscalLine = [];
        $linkRecords = [];
        foreach ($links as $link) {
            $uuidLine = strtolower((string) ($link['UUID_LINE'] ?? ''));
            $uuidInvoice = strtolower((string) ($link['UUID_FACTURA'] ?? ''));
            $lineId = (int) ($link['FACTURA_LINE_ID'] ?? 0);
            $net = self::cents($link['LINKED_AMOUNT'] ?? null);
            if (!isset($commercial[$uuidLine]) || !self::uuid($uuidInvoice)
                || $lineId <= 0 || isset($seenFiscalLine[$lineId])
                || ($link['LINK_TYPE'] ?? '') !== 'MATERIALISED_AS'
                || ($link['SOURCE_TYPE'] ?? '') !== 'INSCRIPCIO'
                || (int) ($link['SOURCE_ID'] ?? 0) !== $commercial[$uuidLine]['id_insc']
                || $net <= 0 || $net > self::cents($link['TOTAL'] ?? null)) {
                throw SifException::conflict('PACK prior fiscal commercial line is not verified');
            }
            $seenFiscalLine[$lineId] = true;
            $commercial[$uuidLine]['covered'] += $net;
            if ($commercial[$uuidLine]['covered'] > $commercial[$uuidLine]['net']) {
                throw SifException::conflict('PACK prior invoice exceeds a frozen commercial line');
            }
            $byInvoice[$uuidInvoice]['linked_total'] = ($byInvoice[$uuidInvoice]['linked_total'] ?? 0) + $net;
            $byInvoice[$uuidInvoice]['links'][$lineId] = true;
            $linkRecords[] = [
                'uuid_line' => $uuidLine, 'invoice_uuid' => $uuidInvoice,
                'invoice_line_id' => $lineId, 'linked' => $net,
            ];
        }

        // A legacy/intranet F1 may be present without an operation-line link.
        // Never issue a new F1 simply because this adapter cannot see that
        // existing fiscal debt coverage. Reconcile the complete enrollment
        // family before planning ANY new fiscal materialization.
        foreach (array_keys($ids) as $inscriptionId) {
            foreach ([
                "SELECT UUID_FACTURA FROM factura_linia
                 WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ? ORDER BY ID FOR UPDATE",
                "SELECT UUID_FACTURA FROM fact_rels
                 WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ?
                   AND RELATION_TYPE = 'ORIGIN' ORDER BY ID FOR UPDATE",
            ] as $familySql) {
                $family = $this->rows($db, $familySql, [(int) $inscriptionId]);
                foreach ($family as $invoiceRow) {
                    $other = strtolower((string) ($invoiceRow['UUID_FACTURA'] ?? ''));
                    if (!self::uuid($other) || !isset($byInvoice[$other])) {
                        throw SifException::conflict(
                            'PACK enrollment has an invoice outside locked commercial fiscal coverage'
                        );
                    }
                }
            }
        }

        // Also inspect PACK-level relations. An older invoice with a PACK
        // origin but no new SIF line linkage is never safe to reissue.
        $packOrigin = $this->rows($db,
            "SELECT UUID_FACTURA FROM fact_rels
             WHERE SOURCE_TYPE = 'PACK' AND IDPAG = ?
               AND RELATION_TYPE = 'ORIGIN' ORDER BY ID FOR UPDATE", [$idpag]);
        foreach ($packOrigin as $origin) {
            $uuid = strtolower((string) ($origin['UUID_FACTURA'] ?? ''));
            if (!self::uuid($uuid) || !isset($byInvoice[$uuid])) {
                throw SifException::conflict('PACK has historical fiscal origin outside locked coverage');
            }
        }

        $primary = strtolower(trim((string) ($operation['UUID_FACTURA'] ?? '')));
        if (($byInvoice === [] && $primary !== '')
            || ($byInvoice !== [] && !isset($byInvoice[$primary]))) {
            throw SifException::conflict('PACK primary historic invoice pointer is inconsistent');
        }
        $invoiceStates = [];
        $seenIssueOrders = [];
        $paidBefore = [];
        $targetInvoices = [];
        foreach ($byInvoice as $invoice => $part) {
            $fiscal = $this->row($db,
                "SELECT UUID_FACTURA, TOTAL, ESTAT_FACTURA, TIPUS_FACTURA, BILLING_NIF_CIF,
                        (SELECT MIN(fr.FISCAL_ORDER) FROM factura_registres fr
                         WHERE fr.UUID_FACTURA = factura.UUID_FACTURA) AS ISSUE_ORDER,
                        EXISTS(SELECT 1 FROM factura_rectificacio x
                               WHERE x.UUID_FACTURA_RECTIFICADA = factura.UUID_FACTURA)
                            AS HAS_RECTIFICATION
                 FROM factura WHERE UUID_FACTURA = ? FOR UPDATE", [$invoice]);
            $nif = is_array($fiscal) ? strtoupper((string) preg_replace('/[\s.\-]/u', '',
                (string) ($fiscal['BILLING_NIF_CIF'] ?? ''))) : '';
            if (!is_array($fiscal)
                || ($fiscal['ESTAT_FACTURA'] ?? '') !== 'ISSUED'
                || ($fiscal['TIPUS_FACTURA'] ?? '') !== 'F1'
                || (int) ($fiscal['HAS_RECTIFICATION'] ?? 1) !== 0
                || (int) ($fiscal['ISSUE_ORDER'] ?? 0) <= 0
                || self::cents($fiscal['TOTAL'] ?? null) !== $part['linked_total']) {
                throw SifException::conflict('PACK previous F1 has unsupported status, link or amount');
            }
            $order = (int) $fiscal['ISSUE_ORDER'];
            if (isset($seenIssueOrders[$order])) {
                throw SifException::conflict('PACK fiscal family repeats a chain issue order');
            }
            $seenIssueOrders[$order] = true;
            foreach ($linkRecords as $link) {
                if ($link['invoice_uuid'] === $invoice
                    && $commercial[$link['uuid_line']]['recipient_key'] !== 'NIF:' . $nif) {
                    throw SifException::conflict('PACK fiscal recipient differs from immutable commercial party');
                }
            }
            $fiscalRows = $this->rows($db,
                'SELECT ID, TOTAL, SOURCE_TYPE, SOURCE_ID FROM factura_linia
                 WHERE UUID_FACTURA = ? ORDER BY ID FOR UPDATE', [$invoice]);
            $invoiceSum = 0;
            foreach ($fiscalRows as $row) {
                $signed = self::signedCents($row['TOTAL'] ?? null);
                $id = (int) ($row['ID'] ?? 0);
                if ($signed === 0) {
                    throw SifException::conflict('PACK prior fiscal invoice has unsupported zero line');
                }
                if ($signed > 0 && !isset($part['links'][$id])) {
                    throw SifException::conflict('PACK invoice contains an unlinked positive fiscal line');
                }
                if ($signed < 0 && (trim((string) ($row['SOURCE_TYPE'] ?? '')) !== ''
                    || trim((string) ($row['SOURCE_ID'] ?? '')) !== '')) {
                    throw SifException::conflict('PACK negative discount line has assigned commercial source');
                }
                $invoiceSum += $signed;
            }
            if ($invoiceSum !== $part['linked_total']) {
                throw SifException::conflict('PACK prior invoice line total not covered by immutable links');
            }

            $payments = $this->rows($db,
                'SELECT pa.IMPORT_ASSIGNAT, pt.TIPUS_MOVIMENT, pt.ESTAT
                 FROM payment_allocation pa
                 JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
                 WHERE pa.UUID_FACTURA = ? ORDER BY pt.ID, pa.ID FOR UPDATE', [$invoice]);
            $paid = 0;
            foreach ($payments as $row) {
                if (($row['TIPUS_MOVIMENT'] ?? '') !== 'CHARGE'
                    || ($row['ESTAT'] ?? '') !== 'CONFIRMED') {
                    throw SifException::conflict('PACK prior refund, adjustment or incomplete receipt needs review');
                }
                $paid += self::cents($row['IMPORT_ASSIGNAT'] ?? null);
            }
            if ($paid > $part['linked_total']) {
                throw SifException::conflict('PACK previous invoice was overpaid');
            }
            $paidBefore[$invoice] = self::money($paid);
            $targetInvoices[] = ['uuid_factura' => $invoice, 'amount' => self::money($part['linked_total'])];
            $invoiceStates[$invoice] = (int) $fiscal['ISSUE_ORDER'];
        }

        // Existing fund lot integrity is checked independently and in the SAME
        // transaction, including genuine original ownership and PA balance.
        $paidLine = [];
        if ($targetInvoices !== []) {
            $funds = (new SharedReceiptFundCoverageRepository())->lockForSettlement(
                $db, $uuidOperation, $targetInvoices, $paidBefore
            );
            foreach ($funds['rows'] as $row) {
                $key = strtolower((string) $row['uuid_factura']) . '|'
                    . (int) $row['invoice_line_id'];
                if (isset($paidLine[$key])) {
                    throw SifException::conflict('Duplicate locked PACK fund coverage line');
                }
                $paidLine[$key] = self::cents($row['paid_before'] ?? null);
            }
        }

        $buckets = [];
        foreach ($linkRecords as $link) {
            $paid = $paidLine[$link['invoice_uuid'] . '|' . $link['invoice_line_id']] ?? null;
            if ($paid === null || $paid > $link['linked']) {
                throw SifException::conflict('PACK existing invoice lacks complete per-line fund attribution');
            }
            $pending = $link['linked'] - $paid;
            if ($pending > 0) {
                $buckets[] = self::bucket($commercial[$link['uuid_line']],
                    $link['uuid_line'], $pending, $link['invoice_uuid'],
                    $invoiceStates[$link['invoice_uuid']]);
            }
        }
        foreach ($commercial as $uuidLine => $row) {
            $remaining = $row['net'] - $row['covered'];
            if ($remaining > 0) {
                $buckets[] = self::bucket($row, $uuidLine, $remaining, null, null);
            }
        }

        // F-01: no SIF party/staging row is fiscal consent by itself. Verify
        // each immutable beneficiary against the frozen SIF-confirmed PAY
        // recipient map while intent, fiscal coverage and operation are locked.
        // The older PACK PAYER-only intent has no such map and stays NO-GO.
        PackMultiRecipientFrozenRecipientGuard::assertMatches($frozen, $commercial, $idpag);

        // This pure planner rejects a single-recipient scope and refuses to
        // skip an earlier enrollment merely because the invoice is not issued.
        return (new PackMultiRecipientReceiptPartitionPlanner())->plan(
            $uuidOperation, $idpag, $dsOrder, $amount, $buckets
        );
    }

    private static function bucket(
        array $commercial,
        string $uuidLine,
        int $pending,
        ?string $invoice,
        ?int $issueOrder
    ): array {
        return [
            'id_insc' => $commercial['id_insc'],
            'uuid_line' => $uuidLine,
            'recipient_key' => $commercial['recipient_key'],
            'invoice_uuid' => $invoice,
            'invoice_state' => $invoice === null ? 'NOT_ISSUED' : 'ISSUED_F1_UNRECTIFIED',
            'issue_order' => $issueOrder,
            'pending_amount' => self::money($pending),
            'coverage_status' => 'LOCKED_RECONCILED',
        ];
    }

    private function row(PDO $db, string $sql, array $params): ?array
    {
        $rows = $this->rows($db, $sql, $params);
        if (count($rows) > 1) {
            throw SifException::conflict('PACK locked fiscal row is not unique');
        }
        return $rows[0] ?? null;
    }

    private function rows(PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function uuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $value) === 1;
    }

    private static function signedCents(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/^-?(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value)) {
            throw SifException::validation('PACK fiscal signed monetary amount is not exact');
        }
        return str_starts_with($value, '-')
            ? -self::cents(substr($value, 1)) : self::cents($value);
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value)) {
            throw SifException::validation('PACK fiscal monetary amount is not exact');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

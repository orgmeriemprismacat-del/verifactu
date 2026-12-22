<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * UC-023: pre-COMMIT integrity barrier for an approved first MANUAL F1.
 *
 * This class NEVER writes money or fiscal records. It is called by the
 * canonical fiscal owner AFTER writing the invoice, CHARGE, allocation, fund
 * and evidence metadata in ONE caller-owned InnoDB transaction but BEFORE
 * that transaction commits. A failing condition must roll back the whole
 * transaction. It cannot be used to turn an unsigned bank assertion into
 * approved payment evidence.
 */
final class ManualFirstFractionAtomicPostcondition
{
    public function assertPersisted(PDO $db, array $prepared, array $issued): array
    {
        if (!$db->inTransaction()) {
            throw SifException::conflict('UC023 fiscal settlement verification requires an open transaction');
        }
        $payload = $prepared['invoice_payload'] ?? null;
        if (($prepared['status'] ?? null) !== 'VALIDATED_FISCAL_PAYLOAD_NOT_ISSUED'
            || ($prepared['requires_atomic_issuer'] ?? null) !== true
            || !is_array($payload)
            || ($issued['ok'] ?? null) !== true
            || ($issued['idempotency_reused'] ?? null) !== false) {
            throw SifException::conflict('UC023 postcondition is reserved for a new approved atomic F1');
        }
        $invoice = $this->uuid($issued['uuid_factura'] ?? null);
        $payment = $this->uuid($issued['uuid_payment'] ?? null);
        $inscription = $this->id($payload['relations'][0]['source_id'] ?? null);
        $operation = $this->uuid($payload['uuid_operation'] ?? null);
        $idpag = $this->id($payload['payment']['idpag'] ?? null);
        $total = $this->cents($payload['totals']['total'] ?? null);
        $reference = $payload['payment']['reference'] ?? null;
        $key = $payload['idempotency_key'] ?? null;
        $payKey = $payload['payment']['idempotency_key'] ?? null;
        $evidenceId = $this->uuid($prepared['evidence_id'] ?? null);
        $digest = $prepared['evidence_sha256'] ?? null;
        if ($total <= 0 || !is_string($reference) || $reference === ''
            || !is_string($key) || $key === ''
            || $payKey !== 'PAYMENT|' . $key
            || !is_string($digest) || preg_match('/^[a-f0-9]{64}$/D', $digest) !== 1
            || ($issued['evidence_id'] ?? null) !== $evidenceId
            || ($issued['evidence_sha256'] ?? null) !== $digest
            || ($payload['payment']['allocation_type'] ?? null) !== 'INSTALLMENT_PAYMENT'
            || ($payload['payment']['movement_type'] ?? null) !== 'CHARGE'
            || $this->cents($payload['payment']['amount'] ?? null) !== $total) {
            throw SifException::conflict('UC023 receipt, fiscal payload or authenticated evidence changed during issuance');
        }

        // The canonical assembler currently approves only explicit E1 for
        // this course route. The precommit guard must catch an issuer that
        // wrote a different IVA regime or moved cents between gross, discount
        // and taxable base while preserving the same final TOTAL.
        $totals = $payload['totals'] ?? null;
        if (!is_array($totals)
            || ($totals['iva_regim'] ?? null) !== 'EXEMPT'
            || ($totals['exemption_reason'] ?? null) !== 'E1'
            || $this->cents($totals['iva_pct'] ?? null) !== 0
            || $this->cents($totals['iva_import'] ?? null) !== 0
            || $this->cents($totals['import_base'] ?? null)
                - $this->cents($totals['discount'] ?? null)
                !== $this->cents($totals['taxable_base'] ?? null)
            || $this->cents($totals['taxable_base'] ?? null) !== $total) {
            throw SifException::conflict('UC023 fiscal E1/gross/discount/net snapshot is not approved');
        }

        $f = $this->exactlyOne($db, 'SELECT UUID_FACTURA, IDEMPOTENCY_KEY, TIPUS_SERIE,
                TIPUS_FACTURA, ESTAT_FACTURA, SOURCE_CHANNEL, TOTAL, BILLING_NIF_CIF,
                NUM_VISIBLE, IMPORT_BASE, DESC_IMPORT, BASE_IMPOSABLE, IVA_REGIM,
                IVA_PCT, IVA_IMPORT, CAUSA_EXEMPCIO_NO_SUBJECTA
                FROM factura WHERE UUID_FACTURA = ? FOR UPDATE', [$invoice]);
        if ((string) $f['UUID_FACTURA'] !== $invoice
            || (string) $f['IDEMPOTENCY_KEY'] !== $key
            || ($f['TIPUS_SERIE'] ?? null) !== ($payload['series'] ?? null)
            || ($f['TIPUS_FACTURA'] ?? null) !== 'F1'
            || ($f['ESTAT_FACTURA'] ?? null) !== 'ISSUED'
            || ($f['SOURCE_CHANNEL'] ?? null) !== 'INTRANET'
            || $this->cents($f['TOTAL'] ?? null) !== $total
            || ($f['BILLING_NIF_CIF'] ?? null) !== ($payload['billing']['nif'] ?? null)
            || $this->cents($f['IMPORT_BASE'] ?? null) !== $this->cents($totals['import_base'])
            || $this->cents($f['DESC_IMPORT'] ?? null) !== $this->cents($totals['discount'])
            || $this->cents($f['BASE_IMPOSABLE'] ?? null) !== $total
            || ($f['IVA_REGIM'] ?? null) !== 'EXEMPT'
            || $this->cents($f['IVA_PCT'] ?? null) !== 0
            || $this->cents($f['IVA_IMPORT'] ?? null) !== 0
            || ($f['CAUSA_EXEMPCIO_NO_SUBJECTA'] ?? null) !== 'E1') {
            throw SifException::conflict('UC023 persisted fiscal F1 does not match its approved invoice');
        }

        // The gross course line and explicit negative discounts must exist
        // exactly as in the validated fiscal payload. Matching only the F1
        // TOTAL could conceal an altered visible price, discount provenance
        // or a second funded enrollment despite an unchanged net amount.
        $this->assertFiscalLines($db, $invoice, $inscription, $payload['lines'] ?? null, $totals);

        $reg = $this->exactlyOne($db, 'SELECT ID, TIPUS_REGISTRE, FISCAL_ORDER,
                HASH_FACT, HASH_FACT_ANT, PAYLOAD_JSON
                FROM factura_registres WHERE UUID_FACTURA = ? LIMIT 2 FOR UPDATE', [$invoice]);
        if (($reg['TIPUS_REGISTRE'] ?? null) !== 'ALTA'
            || $this->id($reg['FISCAL_ORDER'] ?? null) <= 0
            || !is_string($reg['HASH_FACT'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/Di', $reg['HASH_FACT']) !== 1) {
            throw SifException::conflict('UC023 fiscal F1 lacks immutable ALTA/chain registration');
        }
        // The canonical InvoiceRepository writes the record control, chain
        // pointer and AEAT outbox in the SAME invoice transaction. A fiscal
        // ALTA row alone does not prove that a valid immutable invoice can
        // be dispatched, or that the hash-chain tail has been advanced.
        (new ManualFirstFractionFiscalRecordIntegrity())->assertMatches($reg, $f);

        $recordId = $this->id($reg['ID'] ?? null);
        $order = $this->id($reg['FISCAL_ORDER']);
        // InvoiceRepository falls back to the fiscal idempotency key when
        // correlation_id is omitted or blank; use the SAME rule here.
        $correlation = trim((string) ($payload['correlation_id'] ?? ''));
        if ($correlation === '') {
            $correlation = $key;
        }
        $control = $this->exactlyOne($db,
            'SELECT FACTURA_REGISTRE_ID, PREVIOUS_REGISTRE_ID, RECORD_ACTION,
                    REJECTION_PREVIOUS, WITHOUT_PREVIOUS_RECORD, GENERATOR_VERSION,
                    CORRELATION_ID
             FROM factura_registre_control WHERE FACTURA_REGISTRE_ID = ?
             LIMIT 2 FOR UPDATE', [$recordId]);
        if ($this->id($control['FACTURA_REGISTRE_ID'] ?? null) !== $recordId
            || ($control['RECORD_ACTION'] ?? null) !== 'ALTA'
            || (int) ($control['REJECTION_PREVIOUS'] ?? -1) !== 0
            || (int) ($control['WITHOUT_PREVIOUS_RECORD'] ?? -1) !== 0
            || !is_string($control['GENERATOR_VERSION'] ?? null)
            || trim($control['GENERATOR_VERSION']) === ''
            || ($control['CORRELATION_ID'] ?? null) !== $correlation
            || ($order === 1 && ($control['PREVIOUS_REGISTRE_ID'] ?? null) !== null)
            || ($order > 1 && $this->id($control['PREVIOUS_REGISTRE_ID'] ?? null) < 1)
            || ($order === 1 && ($reg['HASH_FACT_ANT'] ?? null) !== null)
            || ($order > 1 && (!is_string($reg['HASH_FACT_ANT'] ?? null)
                || preg_match('/^[a-f0-9]{64}$/Di', $reg['HASH_FACT_ANT']) !== 1))) {
            throw SifException::conflict('UC023 fiscal ALTA lacks matching immutable record control');
        }
        $chain = $this->exactlyOne($db,
            'SELECT ID, LAST_FISCAL_ORDER, LAST_HASH FROM fiscal_chain_state
             WHERE ID = 1 FOR UPDATE', []);
        if ($this->id($chain['ID'] ?? null) !== 1
            || $this->id($chain['LAST_FISCAL_ORDER'] ?? null) !== $order
            || !hash_equals(strtolower($reg['HASH_FACT']),
                strtolower((string) ($chain['LAST_HASH'] ?? '')))) {
            throw SifException::conflict('UC023 fiscal chain tail differs from the new ALTA');
        }
        $queue = $this->exactlyOne($db,
            'SELECT UUID_FACTURA, IDEMPOTENCY_KEY, STATUS, ATTEMPTS, PAYLOAD_JSON
             FROM fiscal_queue WHERE UUID_FACTURA = ? LIMIT 2 FOR UPDATE', [$invoice]);
        if (($queue['UUID_FACTURA'] ?? null) !== $invoice
            || ($queue['IDEMPOTENCY_KEY'] ?? null) !== 'AEAT|' . $key
            || ($queue['STATUS'] ?? null) !== 'PENDING'
            || (int) ($queue['ATTEMPTS'] ?? -1) !== 0
            || !$this->sameJsonPayload($queue['PAYLOAD_JSON'] ?? null,
                $reg['PAYLOAD_JSON'] ?? null)) {
            throw SifException::conflict('UC023 fiscal AEAT outbox differs from the immutable ALTA');
        }

        $p = $this->exactlyOne($db, 'SELECT UUID_PAYMENT, IDEMPOTENCY_KEY, TIPUS_MOVIMENT,
                METODE, SOURCE_CHANNEL, IMPORT, ESTAT, IDPAG,
                REFERENCIA_BANCARIA, DS_ORDER
                FROM payment_transaction WHERE UUID_PAYMENT = ? FOR UPDATE', [$payment]);
        if ((string) $p['UUID_PAYMENT'] !== $payment
            || ($p['IDEMPOTENCY_KEY'] ?? null) !== $payKey
            || ($p['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
            || ($p['ESTAT'] ?? null) !== 'CONFIRMED'
            || ($p['SOURCE_CHANNEL'] ?? null) !== 'INTRANET'
            || ($p['METODE'] ?? null) !== ($payload['payment']['method'] ?? null)
            || $this->id($p['IDPAG'] ?? null) !== $idpag
            || $this->cents($p['IMPORT'] ?? null) !== $total
            || ($p['REFERENCIA_BANCARIA'] ?? null) !== $reference
            || !in_array($p['DS_ORDER'] ?? null, [null, ''], true)) {
            throw SifException::conflict('UC023 fiscal F1 was not settled by its unique approved CHARGE');
        }

        $a = $this->exactlyOne($db, 'SELECT UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
                FROM payment_allocation WHERE UUID_PAYMENT = ? LIMIT 2 FOR UPDATE', [$payment]);
        if (($a['UUID_FACTURA'] ?? null) !== $invoice
            || ($a['TIPUS_ASSIGNACIO'] ?? null) !== 'INSTALLMENT_PAYMENT'
            || $this->cents($a['IMPORT_ASSIGNAT'] ?? null) !== $total) {
            throw SifException::conflict('UC023 first fiscal installment has missing or duplicate allocation');
        }

        $lot = $this->exactlyOne($db, 'SELECT UUID_FACTURA, ID_FACTURA_LINIA,
                ID_INSC_DESTI, MOVEMENT_TYPE, IMPORT, CURRENCY
                FROM enrollment_fund_movement WHERE UUID_PAYMENT = ? LIMIT 2 FOR UPDATE', [$payment]);
        $line = $this->id($lot['ID_FACTURA_LINIA'] ?? null);
        if (($lot['UUID_FACTURA'] ?? null) !== $invoice
            || $this->id($lot['ID_INSC_DESTI'] ?? null) !== $inscription
            || ($lot['MOVEMENT_TYPE'] ?? null) !== 'EXTERNAL_ALLOCATION'
            || ($lot['CURRENCY'] ?? null) !== 'EUR'
            || $this->cents($lot['IMPORT'] ?? null) !== $total) {
            throw SifException::conflict('UC023 confirmed CHARGE lacks its exact enrollment fund lot');
        }
        $lineRow = $this->exactlyOne($db, 'SELECT UUID_FACTURA, SOURCE_TYPE, SOURCE_ID
                FROM factura_linia WHERE ID = ? FOR UPDATE', [$line]);
        if (($lineRow['UUID_FACTURA'] ?? null) !== $invoice
            || ($lineRow['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
            || $this->id($lineRow['SOURCE_ID'] ?? null) !== $inscription) {
            throw SifException::conflict('UC023 fund lot is not anchored on the original course fiscal line');
        }

        $rel = $this->exactlyOne($db, 'SELECT UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, RELATION_TYPE
                FROM fact_rels WHERE UUID_FACTURA = ? AND SOURCE_TYPE = ?
                AND SOURCE_ID = ? AND RELATION_TYPE = ? LIMIT 2 FOR UPDATE',
                [$invoice, 'INSCRIPCIO', $inscription, 'ORIGIN']);
        if (($rel['UUID_FACTURA'] ?? null) !== $invoice
            || ($rel['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
            || $this->id($rel['SOURCE_ID'] ?? null) !== $inscription
            || ($rel['RELATION_TYPE'] ?? null) !== 'ORIGIN') {
            throw SifException::conflict('UC023 invoice has no unique enrollment origin');
        }

        $coverage = $this->exactlyOne($db, 'SELECT UUID_OPERATION, COVERED_AMOUNT,
                ISSUANCE_KEY, BILLING_NIF_CIF
                FROM commercial_course_invoice_coverage
                WHERE UUID_FACTURA = ? FOR UPDATE', [$invoice]);
        if (($coverage['UUID_OPERATION'] ?? null) !== $operation
            || $this->cents($coverage['COVERED_AMOUNT'] ?? null) !== $total
            || ($coverage['ISSUANCE_KEY'] ?? null) !== $key
            || ($coverage['BILLING_NIF_CIF'] ?? null) !== ($payload['billing']['nif'] ?? null)) {
            throw SifException::conflict('UC023 first F1 has no matching commercial coverage claim');
        }

        $claim = $this->exactlyOne($db, 'SELECT UUID_PAYMENT, RECEIPT_TYPE, RECEIPT_VALUE
                FROM payment_external_receipt_claim
                WHERE RECEIPT_KEY = ? LIMIT 2 FOR UPDATE', ['BANK_REFERENCE|' . $reference]);
        if (($claim['UUID_PAYMENT'] ?? null) !== $payment
            || ($claim['RECEIPT_TYPE'] ?? null) !== 'BANK_REFERENCE'
            || ($claim['RECEIPT_VALUE'] ?? null) !== $reference) {
            throw SifException::conflict('UC023 external bank receipt was not claimed atomically');
        }

        // Evidence provenance is not durable just because the issuer
        // returned an ID/hash. Require a terminal SIF audit row in this SAME
        // transaction, written by the canonical fiscal owner, before COMMIT.
        $audit = $this->exactlyOne($db,
            "SELECT ACTION, RESULT, RESOURCE_TYPE, RESOURCE_ID,
                    SOURCE_CHANNEL, REASON_CODE, CHANGESET_JSON
               FROM sif_audit_event
              WHERE RESOURCE_TYPE = 'PAYMENT' AND RESOURCE_ID = ?
                AND ACTION = 'CREATE' AND REASON_CODE = ?
              LIMIT 2 FOR UPDATE",
            [$payment,($prepared['later_installment']??false)===true?'UC023_LATER_MANUAL_F1':'UC023_FIRST_MANUAL_F1']);
        if (($audit['ACTION'] ?? null) !== 'CREATE'
            || ($audit['RESULT'] ?? null) !== 'SUCCEEDED'
            || ($audit['RESOURCE_TYPE'] ?? null) !== 'PAYMENT'
            || ($audit['RESOURCE_ID'] ?? null) !== $payment
            || ($audit['SOURCE_CHANNEL'] ?? null) !== 'INTRANET'
            || ($audit['REASON_CODE'] ?? null) !== (($prepared['later_installment']??false)===true?'UC023_LATER_MANUAL_F1':'UC023_FIRST_MANUAL_F1')) {
            throw SifException::conflict('UC023 fiscal settlement lacks an authorized terminal evidence audit');
        }
        try {
            $changeset = json_decode((string) ($audit['CHANGESET_JSON'] ?? ''),
                true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('UC023 fiscal evidence audit is not a valid immutable snapshot');
        }
        if (!is_array($changeset)
            || ($changeset['uuid_factura'] ?? null) !== $invoice
            || ($changeset['uuid_payment'] ?? null) !== $payment
            || ($changeset['uuid_operation'] ?? null) !== $operation
            || ($changeset['inscription_id'] ?? null) !== $inscription
            || ($changeset['evidence_id'] ?? null) !== $evidenceId
            || ($changeset['evidence_sha256'] ?? null) !== $digest
            || ($changeset['receipt_reference_hash'] ?? null) !== hash('sha256', $reference)
            || ($changeset['amount'] ?? null) !== $payload['totals']['total']) {
            throw SifException::conflict('UC023 persisted fiscal audit does not match attested receipt');
        }
        return [
            'uuid_factura' => $invoice,
            'uuid_payment' => $payment,
            'inscription_id' => $inscription,
            'amount' => $payload['totals']['total'],
            'evidence_id' => $evidenceId,
            'evidence_sha256' => $digest,
            'postcondition' => 'FISCAL_LEDGER_RECONCILED_WITHIN_TRANSACTION',
            'durable_evidence_audit_verified' => true,
        ];
    }

    private function assertFiscalLines(
        PDO $db, string $invoice, int $inscription, mixed $expected, array $totals
    ): void {
        if (!is_array($expected) || !array_is_list($expected)
            || $expected === [] || count($expected) > 21) {
            throw SifException::conflict('UC023 F1 has no bounded approved fiscal lines');
        }
        $stmt = $db->prepare('SELECT ORDRE, UUID_FACTURA, SOURCE_TYPE, SOURCE_ID,
                CONCEPTE, DETALL, IMPORT_BASE, DESC_IMPORT, DESC_ORIGEN,
                DESC_TEXT_VISIBLE, BASE_IMPOSABLE, IVA_REGIM, IVA_PCT,
                IVA_IMPORT, CAUSA_EXEMPCIO_NO_SUBJECTA, TOTAL
                FROM factura_linia WHERE UUID_FACTURA = ?
                ORDER BY ORDRE LIMIT 22 FOR UPDATE');
        if (!$stmt || !$stmt->execute([$invoice])) {
            throw SifException::conflict('UC023 cannot read materialized invoice line details');
        }
        $actual = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($actual) || count($actual) !== count($expected)) {
            throw SifException::conflict('UC023 course F1 does not have its complete fiscal line set');
        }
        $total = $base = $discount = 0;
        foreach ($expected as $index => $line) {
            $row = $actual[$index] ?? null;
            if (!is_array($line) || !is_array($row)) {
                throw SifException::conflict('UC023 invoice contains an invalid frozen fiscal line');
            }
            $type = $line['source_type'] ?? null;
            $sourceId = $line['source_id'] ?? null;
            if ($index === 0) {
                if ($type !== 'INSCRIPCIO' || $sourceId !== $inscription) {
                    throw SifException::conflict('UC023 F1 has no unique positive course origin');
                }
            } elseif ($type !== null || $sourceId !== null
                || $this->signedCents($line['total'] ?? null) >= 0) {
                throw SifException::conflict('UC023 discount line carries foreign funds or a positive charge');
            }
            $rowSource = $row['SOURCE_ID'] ?? null;
            if ($this->id($row['ORDRE'] ?? null) !== $index + 1
                || ($row['UUID_FACTURA'] ?? null) !== $invoice
                || ($row['SOURCE_TYPE'] ?? null) !== $type
                || ($sourceId === null ? $rowSource !== null : $this->id($rowSource) !== $sourceId)
                || ($row['CONCEPTE'] ?? null) !== ($line['concept'] ?? null)
                || ($row['DETALL'] ?? null) !== ($line['detail'] ?? null)
                || ($row['DESC_ORIGEN'] ?? null) !== ($line['discount_origin'] ?? null)
                || ($row['DESC_TEXT_VISIBLE'] ?? null) !== ($line['discount_text'] ?? null)
                || ($row['IVA_REGIM'] ?? null) !== 'EXEMPT'
                || ($row['CAUSA_EXEMPCIO_NO_SUBJECTA'] ?? null) !== 'E1'
                || $this->cents($row['IVA_PCT'] ?? null) !== 0
                || $this->cents($row['IVA_IMPORT'] ?? null) !== 0
                || $this->signedCents($row['IMPORT_BASE'] ?? null)
                    !== $this->signedCents($line['import_base'] ?? null)
                || $this->cents($row['DESC_IMPORT'] ?? null)
                    !== $this->cents($line['discount_amount'] ?? '0.00')
                || $this->signedCents($row['BASE_IMPOSABLE'] ?? null)
                    !== $this->signedCents($line['taxable_base'] ?? null)
                || $this->signedCents($row['TOTAL'] ?? null)
                    !== $this->signedCents($line['total'] ?? null)) {
                throw SifException::conflict('UC023 persisted fiscal line differs from the approved course/discount split');
            }
            $base += $this->signedCents($row['IMPORT_BASE']);
            $discount += $this->cents($row['DESC_IMPORT']);
            $total += $this->signedCents($row['TOTAL']);
        }
        if ($total !== $this->cents($totals['total'] ?? null)
            || $base !== $this->cents($totals['import_base'] ?? null)
            || $discount !== $this->cents($totals['discount'] ?? null)) {
            throw SifException::conflict('UC023 course F1 line sums differ from immutable fiscal header');
        }
    }

    private function signedCents(mixed $value): int
    {
        if (!is_string($value)) {
            throw SifException::conflict('UC023 requires an exact signed fiscal line amount');
        }
        if (str_starts_with($value, '-')) {
            $value = substr($value, 1);
            if ($value === '' || $this->cents($value) === 0) {
                throw SifException::conflict('UC023 cannot accept negative zero fiscal lines');
            }
            return -$this->cents($value);
        }
        return $this->cents($value);
    }

    /** MySQL JSON may normalize object-key order independently of PHP encoding. */
    private function sameJsonPayload(mixed $left, mixed $right): bool
    {
        if (!is_string($left) || !is_string($right)) {
            return false;
        }
        try {
            // Keep JSON objects separate from lists. Associative decoding
            // would collapse an object with key "0" into the same PHP array
            // as a JSON list, even under a strict PHP comparison.
            $a = json_decode($left, false, 512, JSON_THROW_ON_ERROR);
            $b = json_decode($right, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }
        // PHP's loose array comparison considers JSON numbers equal to
        // strings such as 2 == "2". For the immutable fiscal queue we must
        // ignore only object-key order, NEVER differences in JSON types or
        // array order. MySQL may reorder object keys when persisting JSON.
        return $a instanceof \stdClass && $b instanceof \stdClass
            && $this->canonicalFiscalJson($a) === $this->canonicalFiscalJson($b);
    }

    private function canonicalFiscalJson(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $fields = get_object_vars($value);
            ksort($fields, SORT_STRING);
            foreach ($fields as $key => $child) {
                $fields[$key] = $this->canonicalFiscalJson($child);
            }
            return ['OBJECT', $fields];
        }
        if (is_array($value)) {
            return ['ARRAY', array_map(
                fn (mixed $child): mixed => $this->canonicalFiscalJson($child),
                $value
            )];
        }
        return ['SCALAR', get_debug_type($value), $value];
    }

    private function exactlyOne(PDO $db, string $sql, array $args): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt || !$stmt->execute($args)) {
            throw SifException::conflict('UC023 cannot read fiscal settlement before commit');
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1 || !is_array($rows[0])) {
            throw SifException::conflict('UC023 atomic fiscal settlement has a missing or duplicated record');
        }
        return $rows[0];
    }

    private function uuid(mixed $v): string
    {
        if (!is_string($v) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $v) !== 1) {
            throw SifException::conflict('UC023 requires an exact invoice/payment/evidence UUID');
        }
        return $v;
    }

    private function id(mixed $v): int
    {
        if ((!is_int($v) && !is_string($v))
            || preg_match('/^[1-9][0-9]*$/D', (string)$v) !== 1
            || (string)(int)$v !== (string)$v) {
            throw SifException::conflict('UC023 fiscal record has an invalid numeric identity');
        }
        return (int)$v;
    }

    private function cents(mixed $v): int
    {
        if (!is_string($v) || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $v) !== 1) {
            throw SifException::conflict('UC023 fiscal money requires exact string cents');
        }
        [$eur,$ct] = array_pad(explode('.',$v,2),2,'');
        return (int)$eur*100+(int)str_pad($ct,2,'0');
    }
}


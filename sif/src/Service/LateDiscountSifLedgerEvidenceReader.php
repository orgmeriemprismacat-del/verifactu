<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090 / read-only SIF evidence for one enrollment.
 *
 * This is NOT an eligibility, payer identity or surplus calculator. The SIF
 * cannot infer a legitimate payer from billing fields or split an invoice-level
 * payment allocation between PACK/GRUP participants. The caller must reconcile
 * WEB's frozen commercial offer, any legacy coverage, historical transfers,
 * actual bank exits and the fiscal decision separately before authorizing money.
 *
 * The caller owns an existing transaction. No HTTP endpoint or cutover flag
 * is connected to this reader.
 */
final class LateDiscountSifLedgerEvidenceReader
{
    private const MAX_ROWS = 300;

    /**
     * @return array{status:string,id_insc:int,invoice_count:int,payment_count:int,
     *   has_shared_invoice:bool,has_ambiguous_relation:bool,
     *   snapshot_fingerprint:string,invoice_lines:array,relations:array,
     *   fund_movements:array,payment_allocations:array,invoice_composition:array,
     *   reconciliation_complete:bool,payer_party_key:null,
     *   available_surplus_cents:null,financial_effect_authorized:bool}
     */
    public function inspect(\PDO $db, int $idInsc): array
    {
        if ($idInsc < 1) {
            throw new \InvalidArgumentException('UC090 requires a positive enrollment id.');
        }
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 ledger inspection requires an existing SIF transaction.');
        }

        $direct = $this->rows($db,
            "SELECT fl.ID AS LINE_ID, fl.UUID_FACTURA, fl.SOURCE_TYPE, fl.SOURCE_ID, fl.TOTAL AS LINE_TOTAL,
                    f.ESTAT_FACTURA, f.ESTAT_COBRAMENT, f.ESTAT_AEAT
             FROM factura_linia fl JOIN factura f ON f.UUID_FACTURA = fl.UUID_FACTURA
             WHERE fl.SOURCE_TYPE = 'INSCRIPCIO' AND fl.SOURCE_ID = ?
             ORDER BY fl.ID LIMIT 301 FOR UPDATE", [$idInsc]);
        $relations = $this->rows($db,
            "SELECT ID, UUID_FACTURA, ID_FACTURA_LINIA, SOURCE_TYPE, SOURCE_ID, RELATION_TYPE
             FROM fact_rels
             WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ?
             ORDER BY ID LIMIT 301 FOR UPDATE", [$idInsc]);
        $movements = $this->rows($db,
            'SELECT ID, UUID_MOVEMENT, MOVEMENT_TYPE, UUID_PAYMENT, UUID_CREDIT, UUID_FACTURA,
                    ID_FACTURA_LINIA, ID_INSC_ORIGEN, ID_INSC_DESTI, IMPORT, CURRENCY,
                    REVERSES_UUID_MOVEMENT
             FROM enrollment_fund_movement
             WHERE ID_INSC_ORIGEN = ? OR ID_INSC_DESTI = ?
             ORDER BY ID LIMIT 301 FOR UPDATE', [$idInsc, $idInsc]);

        $invoiceIds = [];
        foreach ([$direct, $relations] as $collection) {
            foreach ($collection as $entry) {
                if ((int)($entry['SOURCE_ID'] ?? 0) !== $idInsc
                    || (string)($entry['SOURCE_TYPE'] ?? '') !== 'INSCRIPCIO') {
                    throw new \DomainException('UC090 fiscal relation source is inconsistent.');
                }
                $id = $this->uuid($entry['UUID_FACTURA'] ?? null);
                $invoiceIds[$id] = true;
            }
        }
        // A transfer, refund or historical attribution may be the only link
        // to an invoice. Do not limit N:M coverage to factura_linia/fact_rels.
        foreach ($movements as $movement) {
            if (($movement['UUID_FACTURA'] ?? null) !== null) {
                $invoiceIds[$this->uuid($movement['UUID_FACTURA'])] = true;
            }
        }
        ksort($invoiceIds, SORT_STRING);
        $paymentAllocations = [];
        $invoiceComposition = [];
        $hasShared = false;
        $ambiguousRelation = false;
        $paymentIds = [];
        $paymentSources = [];
        $unconfirmedPayments = false;
        $unsupportedPaymentKinds = false;
        foreach ($invoiceIds as $invoiceId => $_) {
            $composition = $this->rows($db,
                'SELECT ID, UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, TOTAL
                 FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ID LIMIT 301 FOR UPDATE', [$invoiceId]);
            $allLines = [];
            foreach ($composition as $line) {
                if ($this->uuid($line['UUID_FACTURA'] ?? null) !== $invoiceId) {
                    throw new \DomainException('UC090 invoice composition is inconsistent.');
                }
                $allLines[(string)($line['ID'] ?? '')] = true;
                // Another source on the invoice is a potential shared
                // obligation even when legacy code uses a different source type.
                // Discount-only rows normally have a null SOURCE_ID.
                if (($line['SOURCE_ID'] ?? null) !== null
                    && ((string)($line['SOURCE_TYPE'] ?? '') !== 'INSCRIPCIO'
                        || (int)$line['SOURCE_ID'] !== $idInsc)) {
                    $hasShared = true;
                }
            }
            foreach ($relations as $relation) {
                if ($this->uuid($relation['UUID_FACTURA'] ?? null) !== $invoiceId) continue;
                $ref = $relation['ID_FACTURA_LINIA'] ?? null;
                if ($ref === null || !isset($allLines[(string)$ref])) {
                    $ambiguousRelation = true;
                }
            }
            $invoiceComposition[$invoiceId] = $composition;
            $allocations = $this->rows($db,
                'SELECT pa.ID, pa.UUID_FACTURA, pa.UUID_PAYMENT, pa.IMPORT_ASSIGNAT,
                        pa.TIPUS_ASSIGNACIO, pt.TIPUS_MOVIMENT, pt.ESTAT AS PAYMENT_STATUS,
                        pt.IMPORT AS PAYMENT_AMOUNT
                 FROM payment_allocation pa
                 JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
                 WHERE pa.UUID_FACTURA = ? ORDER BY pa.ID LIMIT 301 FOR UPDATE', [$invoiceId]);
            foreach ($allocations as $allocation) {
                if ($this->uuid($allocation['UUID_FACTURA'] ?? null) !== $invoiceId) {
                    throw new \DomainException('UC090 allocation is linked to a different invoice.');
                }
                $paymentId = $this->uuid($allocation['UUID_PAYMENT'] ?? null);
                $kind = $allocation['TIPUS_MOVIMENT'] ?? null;
                $paymentStatus = $allocation['PAYMENT_STATUS'] ?? null;
                if (!is_string($kind) || strlen($kind) > 30
                    || preg_match('/^[A-Z][A-Z0-9_]*$/D', $kind) !== 1
                    || !is_string($paymentStatus) || strlen($paymentStatus) > 30
                    || preg_match('/^[A-Z][A-Z0-9_]*$/D', $paymentStatus) !== 1) {
                    throw new \DomainException('UC090 payment ledger classification is malformed.');
                }
                if (isset($paymentSources[$paymentId])
                    && ($paymentSources[$paymentId]['kind'] !== $kind
                        || $paymentSources[$paymentId]['status'] !== $paymentStatus)) {
                    throw new \DomainException('UC090 one payment has contradictory invoice classifications.');
                }
                $paymentSources[$paymentId] = ['kind'=>$kind,'status'=>$paymentStatus];
                $paymentIds[$paymentId] = true;
                if (!in_array($kind, ['CHARGE', 'REFUND', 'COMPENSATION'], true)) {
                    $unsupportedPaymentKinds = true;
                }
                if ($paymentStatus !== 'CONFIRMED') {
                    $unconfirmedPayments = true;
                }
            }
            $paymentAllocations[$invoiceId] = $allocations;
        }
        ksort($paymentSources, SORT_STRING);
        $chargeIds = [];
        $refundIds = [];
        $compensationIds = [];
        foreach ($paymentSources as $paymentId => $class) {
            if ($class['kind'] === 'CHARGE') $chargeIds[] = $paymentId;
            if ($class['kind'] === 'REFUND') $refundIds[] = $paymentId;
            if ($class['kind'] === 'COMPENSATION') $compensationIds[] = $paymentId;
        }
        // Movement sources not represented in invoice allocation must be
        // escalated. They can include a refund or transfer, not a second CHARGE.
        $unmatchedFundPaymentIds = [];
        foreach ($movements as $movement) {
            $paymentId = $movement['UUID_PAYMENT'] ?? null;
            if ($paymentId === null) continue;
            $paymentId = $this->uuid($paymentId);
            if (!isset($paymentSources[$paymentId])) {
                $unmatchedFundPaymentIds[$paymentId] = true;
            }
        }
        ksort($unmatchedFundPaymentIds, SORT_STRING);
        // These rows are evidence, not a sum: REVERSAL, CREDIT_CREATE,
        // REFUND_EXIT and shared allocations have different semantics and may
        // refer to other enrollments, invoices or payment transactions.
        $snapshot = [
            'id_insc' => $idInsc,
            'direct' => $direct,
            'relations' => $relations,
            'movements' => $movements,
            'composition' => $invoiceComposition,
            'allocations' => $paymentAllocations,
        ];
        return [
            'status' => 'REVIEW_REQUIRED',
            'id_insc' => $idInsc,
            'invoice_count' => count($invoiceIds),
            'payment_count' => count($paymentIds),
            'original_charge_payment_uuids' => $chargeIds,
            'registered_refund_payment_uuids' => $refundIds,
            'compensation_payment_uuids' => $compensationIds,
            'unmatched_fund_payment_uuids' => array_keys($unmatchedFundPaymentIds),
            'has_unconfirmed_payment_sources' => $unconfirmedPayments,
            'has_unclassified_payment_sources' => $unsupportedPaymentKinds,
            'has_multi_charge_scope' => count($chargeIds) > 1,
            'has_shared_invoice' => $hasShared,
            'has_ambiguous_relation' => $ambiguousRelation,
            'snapshot_fingerprint' => hash('sha256', json_encode($snapshot,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
            'invoice_lines' => $direct,
            'relations' => $relations,
            'fund_movements' => $movements,
            'payment_allocations' => $paymentAllocations,
            'invoice_composition' => $invoiceComposition,
            'reconciliation_complete' => false,
            'payer_party_key' => null,
            'available_surplus_cents' => null,
            'financial_effect_authorized' => false,
        ];
    }

    private function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/Di', $value) !== 1) {
            throw new \DomainException('UC090 ledger includes an invalid reference UUID.');
        }
        return strtolower($value);
    }

    /** @return list<array<string,mixed>> */
    private function rows(\PDO $db, string $query, array $parameters): array
    {
        $statement = $db->prepare($query);
        if (!$statement instanceof \PDOStatement || !$statement->execute($parameters)) {
            throw new \RuntimeException('UC090 SIF evidence read failed.');
        }
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > self::MAX_ROWS) {
            throw new \RuntimeException('UC090 SIF evidence read is unavailable or unbounded.');
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new \RuntimeException('UC090 SIF ledger row is malformed.');
            }
        }
        return $rows;
    }
}

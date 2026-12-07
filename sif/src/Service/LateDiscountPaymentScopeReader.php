<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Read-only global attribution of ONE confirmed external CHARGE.
 * This prevents per-enrollment inspection from missing over-allocation to
 * another participant in a shared PACK/GRUP payment.
 * It is not bank payer proof, entitlement or an instruction to refund.
 */
final class LateDiscountPaymentScopeReader
{
    private const MAX_ROWS = 200;
    // Observed ordinary charge allocation kinds in the canonical payment path.
    // Unknown types remain REVIEW, not invented refunds or balances.
    private const KNOWN_CHARGE_ALLOCATION_TYPES = ['INVOICE_PAYMENT', 'INSTALLMENT_PAYMENT'];

    /** @return array<string,mixed> */
    public function inspect(\PDO $db, string $uuidPayment): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 payment scope needs a caller-owned SIF transaction.');
        }
        $uuidPayment = self::uuid($uuidPayment);
        $p = $this->rows($db,
            'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, ESTAT, IMPORT, IDPAG
             FROM payment_transaction WHERE UUID_PAYMENT = ? LIMIT 2 FOR UPDATE',
            [$uuidPayment], 2);
        if (count($p) !== 1 || self::uuid($p[0]['UUID_PAYMENT'] ?? null) !== $uuidPayment
            || ($p[0]['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
            || ($p[0]['ESTAT'] ?? null) !== 'CONFIRMED') {
            throw new \DomainException('UC090 requires one confirmed CHARGE payment.');
        }
        $gross = self::cents($p[0]['IMPORT'] ?? null);
        if ($gross === 0) {
            throw new \DomainException('UC090 CHARGE amount must be positive.');
        }
        $paymentGroup = ($p[0]['IDPAG'] ?? null) === null ? null : self::positiveId($p[0]['IDPAG']);
        $invoiceRows = $this->rows($db,
            'SELECT ID, UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
             FROM payment_allocation WHERE UUID_PAYMENT = ?
             ORDER BY ID LIMIT 201 FOR UPDATE', [$uuidPayment]);
        $fundRows = $this->rows($db,
            'SELECT ID, UUID_MOVEMENT, MOVEMENT_TYPE, UUID_PAYMENT, UUID_FACTURA,
                    ID_FACTURA_LINIA, ID_INSC_DESTI, IMPORT, CURRENCY
             FROM enrollment_fund_movement WHERE UUID_PAYMENT = ?
             ORDER BY ID LIMIT 201 FOR UPDATE', [$uuidPayment]);

        $allocatedByInvoice = [];
        $invoiceTotal = 0;
        $allocationTypes = [];
        $unknownAllocationType = false;
        foreach ($invoiceRows as $row) {
            if (self::uuid($row['UUID_PAYMENT'] ?? null) !== $uuidPayment) {
                throw new \DomainException('UC090 invoice allocation payment mismatch.');
            }
            $invoice = self::uuid($row['UUID_FACTURA'] ?? null);
            $type = $row['TIPUS_ASSIGNACIO'] ?? null;
            if (!is_string($type) || strlen($type) > 30
                || preg_match('/^[A-Z][A-Z0-9_]*$/D', $type) !== 1) {
                throw new \DomainException('UC090 payment allocation type is malformed.');
            }
            $allocationTypes[$type] = true;
            if (!in_array($type, self::KNOWN_CHARGE_ALLOCATION_TYPES, true)) {
                $unknownAllocationType = true;
            }
            $amount = self::cents($row['IMPORT_ASSIGNAT'] ?? null);
            if ($amount === 0) {
                throw new \DomainException('UC090 invoice allocation must be positive.');
            }
            $invoiceTotal += $amount;
            if ($invoiceTotal > $gross) {
                throw new \DomainException('UC090 invoices exceed the confirmed CHARGE.');
            }
            $allocatedByInvoice[$invoice] = ($allocatedByInvoice[$invoice] ?? 0) + $amount;
        }

        $fundTotal = 0;
        $byEnrollment = [];
        $seenMovements = [];
        $fundByInvoice = [];
        $movements = [];
        $uncertain = $unknownAllocationType;
        foreach ($fundRows as $row) {
            if (self::uuid($row['UUID_PAYMENT'] ?? null) !== $uuidPayment
                || ($row['CURRENCY'] ?? null) !== 'EUR') {
                throw new \DomainException('UC090 fund attribution payment/currency mismatch.');
            }
            $uuid = self::uuid($row['UUID_MOVEMENT'] ?? null);
            if (isset($seenMovements[$uuid])) {
                throw new \DomainException('UC090 fund attribution movement repeated.');
            }
            $seenMovements[$uuid] = true;
            $movement = (string)($row['MOVEMENT_TYPE'] ?? '');
            if ($movement !== 'EXTERNAL_ALLOCATION') {
                // A CHARGE's movements must not silently be treated as
                // per-enrollment cash when they denote other economic effects.
                throw new \DomainException('UC090 non-charge fund movement requires review.');
            }
            $idInsc = self::positiveId($row['ID_INSC_DESTI'] ?? null);
            $invoice = self::uuid($row['UUID_FACTURA'] ?? null);
            if (!isset($allocatedByInvoice[$invoice])) {
                throw new \DomainException('UC090 enrollment attribution lacks invoice allocation.');
            }
            if ($row['ID_FACTURA_LINIA'] === null) {
                $uncertain = true;
            } else {
                self::positiveId($row['ID_FACTURA_LINIA']);
            }
            $amount = self::cents($row['IMPORT'] ?? null);
            if ($amount === 0) {
                throw new \DomainException('UC090 fund attribution must be positive.');
            }
            $fundTotal += $amount;
            if ($fundTotal > $gross) {
                throw new \DomainException('UC090 enrollment attributions exceed confirmed CHARGE.');
            }
            $fundByInvoice[$invoice] = ($fundByInvoice[$invoice] ?? 0) + $amount;
            if ($fundByInvoice[$invoice] > $allocatedByInvoice[$invoice]) {
                throw new \DomainException('UC090 enrollment lines exceed the invoice allocation.');
            }
            $byEnrollment[$idInsc] = ($byEnrollment[$idInsc] ?? 0) + $amount;
            $movements[$uuid] = ['invoice'=>$invoice, 'amount'=>$amount];
        }

        // A reversal may have different or NULL ID_INSC columns; inspect it
        // by its original movement UUID, not by enrollment membership.
        $reversed = [];
        if ($movements !== []) {
            $ids = array_keys($movements);
            $reversals = $this->rows($db,
                'SELECT UUID_MOVEMENT, REVERSES_UUID_MOVEMENT, MOVEMENT_TYPE, IMPORT, CURRENCY
                 FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT IN ('
                 . implode(', ', array_fill(0, count($ids), '?')) . ')
                 ORDER BY ID LIMIT 201 FOR UPDATE', $ids);
            foreach ($reversals as $reverse) {
                $origin = self::uuid($reverse['REVERSES_UUID_MOVEMENT'] ?? null);
                $reverseId = self::uuid($reverse['UUID_MOVEMENT'] ?? null);
                if (!isset($movements[$origin]) || isset($reversed[$origin])
                    || $origin === $reverseId
                    || ($reverse['MOVEMENT_TYPE'] ?? null) !== 'REVERSAL'
                    || ($reverse['CURRENCY'] ?? null) !== 'EUR'
                    || self::cents($reverse['IMPORT'] ?? null) !== $movements[$origin]['amount']) {
                    throw new \DomainException('UC090 reversal does not match one original attribution.');
                }
                $reversed[$origin] = true;
            }
        }
        if ($reversed !== []) {
            $uncertain = true;
        }
        // A gross invoice allocation and the fund attribution are different
        // ledgers. Equality can be useful evidence but cannot prove the payer.
        if ($invoiceTotal !== $fundTotal) {
            $uncertain = true;
        }
        ksort($byEnrollment, SORT_NUMERIC);
        ksort($allocatedByInvoice, SORT_STRING);
        ksort($allocationTypes, SORT_STRING);
        $snapshot = [$uuidPayment, $p, $invoiceRows, $fundRows, $reversed];
        return [
            'status' => 'REVIEW_REQUIRED',
            'uuid_payment' => $uuidPayment,
            'confirmed_charge_cents' => $gross,
            'idpag' => $paymentGroup,
            'invoice_allocated_cents' => $invoiceTotal,
            'enrollment_attributed_cents' => $fundTotal,
            'by_enrollment_recorded' => $byEnrollment,
            'by_invoice' => $allocatedByInvoice,
            'reversal_count' => count($reversed),
            'has_attribution_gaps' => $uncertain,
            'has_unreviewed_allocation_type' => $unknownAllocationType,
            'allocation_types_observed' => array_keys($allocationTypes),
            'snapshot_fingerprint' => hash('sha256', json_encode(self::canonicalRows($snapshot), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)),
            'payer_party_key' => null,
            'reconciliation_complete' => false,
            'available_surplus_cents' => null,
            'bank_refund_verified' => false,
            'financial_effect_authorized' => false,
        ];
    }

    /** PDO integer/string fetch settings must not change an evidence hash. */
    private static function canonicalRows(mixed $value): mixed
    {
        if (is_array($value)) {
            if (!array_is_list($value)) ksort($value, SORT_STRING);
            foreach ($value as $key => $item) $value[$key] = self::canonicalRows($item);
            return $value;
        }
        if (is_int($value)) return (string)$value;
        if ($value === null || is_bool($value) || is_string($value)) return $value;
        throw new \DomainException('UC090 payment scope contains inexact evidence.');
    }

    private static function uuid(mixed $uuid): string
    {
        if (!is_string($uuid)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $uuid) !== 1) {
            throw new \DomainException('UC090 invalid UUID.');
        }
        return strtolower($uuid);
    }

    private static function positiveId(mixed $id): int
    {
        $v = is_int($id) ? (string)$id : $id;
        if (!is_string($v) || !preg_match('/^[1-9][0-9]{0,15}$/D', $v)) {
            throw new \DomainException('UC090 invalid enrollment/line identifier.');
        }
        return (int)$v;
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/^(0|[1-9][0-9]{0,9})\.([0-9]{2})$/D', $value, $m)) {
            throw new \DomainException('UC090 monetary amount must be exact decimal EUR.');
        }
        return (int)$m[1] * 100 + (int)$m[2];
    }

    private function rows(\PDO $db, string $query, array $params, int $limit = self::MAX_ROWS): array
    {
        $q = $db->prepare($query);
        if (!$q instanceof \PDOStatement || !$q->execute($params)) {
            throw new \RuntimeException('UC090 payment scope query unavailable.');
        }
        $rows = $q->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > $limit) {
            throw new \RuntimeException('UC090 payment scope has an unbounded result.');
        }
        foreach ($rows as $r) {
            if (!is_array($r)) {
                throw new \RuntimeException('UC090 payment scope malformed row.');
            }
        }
        return $rows;
    }
}

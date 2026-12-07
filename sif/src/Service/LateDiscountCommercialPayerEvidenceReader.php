<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090: locked declared-payer lineage for a confirmed CHARGE.
 * A commercial PAYER is NOT proof of card/bank ownership or authority to
 * demand a refund. No monetary action is permitted by this reader.
 * UUID_PAYMENT / UUID_INTENT on commercial_operation are primary historical
 * pointers: subsequent fractions bind to their own immutable receipt intent.
 */
final class LateDiscountCommercialPayerEvidenceReader
{
    public function inspect(\PDO $db, string $uuidPayment, string $uuidOperation): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 payer evidence requires a SIF transaction.');
        }
        $uuidPayment = self::uuid($uuidPayment);
        $uuidOperation = self::uuid($uuidOperation);
        $payment = $this->one($db,
            'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, ESTAT, IMPORT, IDPAG, DS_ORDER FROM payment_transaction
             WHERE UUID_PAYMENT = ? LIMIT 2 FOR UPDATE', [$uuidPayment]);
        if ($payment === null || self::uuid($payment['UUID_PAYMENT'] ?? null) !== $uuidPayment
            || ($payment['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
            || ($payment['ESTAT'] ?? null) !== 'CONFIRMED') {
            throw new \DomainException('UC090 requires one confirmed original charge.');
        }
        $operation = $this->one($db,
            'SELECT UUID_OPERATION, UUID_PAYMENT, UUID_INTENT, SOURCE_TYPE, SOURCE_ID, CURRENCY
             FROM commercial_operation WHERE UUID_OPERATION = ? LIMIT 2 FOR UPDATE', [$uuidOperation]);
        if ($operation === null || self::uuid($operation['UUID_OPERATION'] ?? null) !== $uuidOperation
            || ($operation['CURRENCY'] ?? null) !== 'EUR') {
            throw new \DomainException('UC090 commercial operation is not trustworthy.');
        }
        $attached = $operation['UUID_PAYMENT'] ?? null;
        $primaryPaymentMatches = $attached !== null && self::uuid($attached) === $uuidPayment;
        $parties = $this->many($db,
            "SELECT PARTY_KEY FROM commercial_operation_party
             WHERE UUID_OPERATION = ? AND PARTY_ROLE = 'PAYER'
             ORDER BY PARTY_KEY LIMIT 51 FOR UPDATE", [$uuidOperation], 50);
        $links = $this->many($db,
            'SELECT PAYER_PARTY_KEY FROM payment_link WHERE UUID_OPERATION = ?
             ORDER BY UUID_PAYMENT_LINK LIMIT 51 FOR UPDATE', [$uuidOperation], 50);
        $unique = [];
        foreach ($parties as $party) {
            $key = self::partyKey($party['PARTY_KEY'] ?? null);
            if (isset($unique[$key])) {
                throw new \DomainException('UC090 duplicate commercial payer party.');
            }
            $unique[$key] = true;
        }
        $linkKeys = [];
        $unboundLink = false;
        foreach ($links as $link) {
            $raw = $link['PAYER_PARTY_KEY'] ?? null;
            if ($raw === null || $raw === '') {
                $unboundLink = true;
                continue;
            }
            $linkKeys[self::partyKey($raw)] = true;
        }
        $receipt = $this->receiptEvidence($db, $payment, $uuidOperation);
        $intent = $receipt['intent'];
        $intentCompatible = $receipt['compatible'];
        // An online CHARGE is never linked by the mutable primary pointer
        // alone. A manual CHARGE keeps that narrow historical fallback;
        // no bank/representative/consent verification is invented for either.
        $linked = $receipt['has_ds_order'] ? $receipt['operation_bound'] : $primaryPaymentMatches;
        $commercialKey = count($unique) === 1 ? array_key_first($unique) : null;
        $linkCompatible = $commercialKey !== null && $links !== [] && !$unboundLink
            && count($linkKeys) === 1 && isset($linkKeys[$commercialKey]);
        $status = !$intentCompatible ? 'INTENT_BINDING_REVIEW'
            : (!$linked ? 'PAYMENT_OPERATION_LINK_REVIEW'
            : ($commercialKey === null ? 'COMMERCIAL_PAYER_REVIEW'
            : (!$linkCompatible ? 'PAYER_LINK_PROVENANCE_REVIEW'
            : 'DECLARED_PAYER_FOUND_BANK_IDENTITY_UNVERIFIED')));
        // Even the strongest positive result is commercial evidence only.
        $operationEvidence = $operation;
        if ($receipt['has_ds_order']) {
            // A new primary pointer must not rewrite a prior receipt's proof.
            unset($operationEvidence['UUID_PAYMENT'], $operationEvidence['UUID_INTENT']);
        }
        $evidence = [$uuidPayment, $uuidOperation, $payment, $operationEvidence,
            $parties, $links, $intent, $receipt['fund_rows']];
        return [
            'status' => $status,
            'uuid_payment' => $uuidPayment,
            'uuid_operation' => $uuidOperation,
            'uuid_intent' => $intent === null ? null : self::uuid($intent['UUID_INTENT'] ?? null),
            'payment_operation_link_source' => $linked && $intentCompatible
                ? ($receipt['has_ds_order'] ? 'FROZEN_RECEIPT_INTENT' : 'PRIMARY_PAYMENT_POINTER') : null,
            'operational_payer' => $receipt['operational_payer'],
            'operational_payer_source' => $receipt['operational_payer'] === null
                ? null : 'PAY_CHECKOUT_DECLARED',
            'declared_payer_party_key' => $linked && $intentCompatible && $linkCompatible
                ? $commercialKey : null,
            'commercial_payer_count' => count($unique),
            'payment_link_count' => count($links),
            'snapshot_fingerprint' => hash('sha256', json_encode($evidence, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)),
            'bank_payer_verified' => false,
            'payer_party_key' => null,
            'reconciliation_complete' => false,
            'available_surplus_cents' => null,
            'financial_effect_authorized' => false,
        ];
    }

    /** Resolve THIS receipt, not commercial_operation's first or latest intent. */
    private function receiptEvidence(\PDO $db, array $payment, string $operation): array
    {
        $order = $payment['DS_ORDER'] ?? null;
        $result = ['has_ds_order' => $order !== null && $order !== '', 'intent' => null,
            'compatible' => true, 'operation_bound' => false, 'operational_payer' => null,
            'fund_rows' => []];
        if (!$result['has_ds_order']) {
            return $result;
        }
        if (!is_string($order) || strlen($order) > 40
            || preg_match('/^[A-Za-z0-9]+$/D', $order) !== 1) {
            throw new \DomainException('UC090 confirmed receipt reference is malformed.');
        }
        $amount = self::cents($payment['IMPORT'] ?? null);
        $idpag = self::positiveId($payment['IDPAG'] ?? null);
        if ($amount === 0) {
            throw new \DomainException('UC090 confirmed charge must be positive.');
        }
        $intent = $this->one($db,
            'SELECT UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, EXPECTED_AMOUNT, CURRENCY, SNAPSHOT_JSON
             FROM redsys_payment_intent WHERE DS_ORDER = ? LIMIT 2 FOR UPDATE', [$order]);
        $result['intent'] = $intent;
        $result['compatible'] = false;
        if ($intent === null) {
            return $result;
        }
        self::uuid($intent['UUID_INTENT'] ?? null);
        $snapshot = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($snapshot)) {
            throw new \DomainException('UC090 frozen receipt snapshot is invalid.');
        }
        $snapshotOperation = $snapshot['operation']['uuid'] ?? null;
        $bound = is_string($snapshotOperation) && self::uuid($snapshotOperation) === $operation;
        $compatible = ($intent['DS_ORDER'] ?? null) === $order
            && ($intent['CURRENCY'] ?? null) === 'EUR'
            && self::positiveId($intent['IDPAG'] ?? null) === $idpag
            && self::cents($intent['EXPECTED_AMOUNT'] ?? null) === $amount
            && self::positiveId($snapshot['payment']['idpag'] ?? null) === $idpag
            && self::cents($snapshot['payment']['amount'] ?? null) === $amount;
        $result['compatible'] = $compatible;
        $result['operation_bound'] = $bound;
        if (!$compatible || !$bound
            || !in_array($intent['SOURCE_TYPE'] ?? null, ['PACK', 'GRUP'], true)) {
            return $result;
        }
        $hasCheckout = false;
        foreach (['declared_payer', 'confirmed_billing', 'confirmed_pack_scope',
            'confirmed_group_scope', 'billing_confirmed_at'] as $key) {
            $hasCheckout = $hasCheckout || array_key_exists($key, $snapshot);
        }
        // Old shared receipts stay commercial evidence only. Do not impose a
        // new manual approval or fabricate a verified-owner row for them.
        if (!$hasCheckout) {
            return $result;
        }
        $rows = $this->many($db,
            "SELECT m.UUID_MOVEMENT, m.UUID_PAYMENT, m.IMPORT, m.CURRENCY,
                    m.ID_INSC_DESTI, m.UUID_OPERATION, m.CORRELATION_ID,
                    o.SOURCE_TYPE, o.PAYER_TYPE, o.PAYER_REF,
                    o.FUND_OWNER_TYPE, o.FUND_OWNER_REF, o.OWNERSHIP_BASIS, o.EVIDENCE_REF
             FROM enrollment_fund_movement m
             LEFT JOIN shared_receipt_fund_ownership o
               ON o.UUID_MOVEMENT = m.UUID_MOVEMENT AND o.UUID_PAYMENT = m.UUID_PAYMENT
             WHERE m.UUID_PAYMENT = ? AND m.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
             ORDER BY m.ID LIMIT 2001 FOR UPDATE", [(string) $payment['UUID_PAYMENT']], 2000);
        $coverage = [];
        $seen = [];
        $total = 0;
        foreach ($rows as $row) {
            $movement = self::uuid($row['UUID_MOVEMENT'] ?? null);
            $part = self::cents($row['IMPORT'] ?? null);
            if (isset($seen[$movement]) || $part === 0
                || self::uuid($row['UUID_PAYMENT'] ?? null) !== self::uuid($payment['UUID_PAYMENT'])
                || ($row['CURRENCY'] ?? null) !== 'EUR' || $part > $amount - $total) {
                throw new \DomainException('UC090 frozen checkout fund coverage is inconsistent.');
            }
            $seen[$movement] = true;
            $total += $part;
            $coverage[] = ['id_insc' => self::positiveId($row['ID_INSC_DESTI'] ?? null)];
        }
        if ($total !== $amount) {
            throw new \DomainException('UC090 frozen checkout fund coverage is incomplete.');
        }
        $route = ['source_type' => $intent['SOURCE_TYPE'], 'idpag' => $idpag,
            'receipt_reference' => $order, 'uuid_operation' => $operation,
            'receipt_amount' => $payment['IMPORT']];
        // Reuse the canonical PAY identity classification, scope and immutable
        // ownership provenance checks; this still grants no right to a payout.
        $resolver = new SharedReceiptCheckoutPayerResolver();
        $resolved = $resolver->fromFrozenIntent($intent, $route, $coverage);
        $resolver->assertFrozenReplayOwners($intent, $route, $rows);
        $result['operational_payer'] = $resolved['payer'];
        $result['fund_rows'] = $rows;
        return $result;
    }

    private static function positiveId(mixed $value): int
    {
        if (is_int($value)) {
            $value = (string) $value;
        }
        if (!is_string($value) || preg_match('/^[1-9][0-9]{0,15}$/D', $value) !== 1) {
            throw new \DomainException('UC090 receipt identity is invalid.');
        }
        return (int) $value;
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value) || preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D', $value, $match) !== 1) {
            throw new \DomainException('UC090 receipt amount must be an exact decimal.');
        }
        return (int) $match[1] * 100 + (int) str_pad($match[2] ?? '', 2, '0', STR_PAD_RIGHT);
    }

    private static function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $value) !== 1) {
            throw new \DomainException('UC090 invalid UUID.');
        }
        return strtolower($value);
    }

    private static function partyKey(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-zA-Z0-9._:-]{1,100}$/D', $value) !== 1) {
            throw new \DomainException('UC090 invalid frozen payer party key.');
        }
        return $value;
    }

    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $rows = $this->many($db, $sql, $params, 1);
        return $rows[0] ?? null;
    }

    private function many(\PDO $db, string $sql, array $params, int $limit): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($params)) {
            throw new \RuntimeException('UC090 payer source is unavailable.');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > $limit) {
            throw new \DomainException('UC090 payer source is ambiguous or unbounded.');
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new \RuntimeException('UC090 malformed payer evidence.');
            }
        }
        return $rows;
    }
}

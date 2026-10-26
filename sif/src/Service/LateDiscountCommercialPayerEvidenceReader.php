<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090: locked declared-payer lineage for a confirmed CHARGE.
 * A commercial PAYER is NOT proof of card/bank ownership or authority to
 * demand a refund. No monetary action is permitted by this reader.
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
            'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, ESTAT, IDPAG, DS_ORDER FROM payment_transaction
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
        if ($attached !== null && self::uuid($attached) !== $uuidPayment) {
            throw new \DomainException('UC090 commercial operation points to another payment.');
        }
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
        $intent = null;
        $intentId = $operation['UUID_INTENT'] ?? null;
        if ($intentId !== null && $intentId !== '') {
            $intentId = self::uuid($intentId);
            $intent = $this->one($db,
                'SELECT UUID_INTENT, DS_ORDER, IDPAG, CURRENCY FROM redsys_payment_intent
                 WHERE UUID_INTENT = ? LIMIT 2 FOR UPDATE', [$intentId]);
        }
        $intentCompatible = $intentId === null || (
            $intent !== null && self::uuid($intent['UUID_INTENT'] ?? null) === $intentId
            && ($intent['CURRENCY'] ?? null) === 'EUR'
            && ($payment['DS_ORDER'] ?? null) !== null
            && ($intent['DS_ORDER'] ?? null) === $payment['DS_ORDER']
            && ($payment['IDPAG'] ?? null) !== null
            && (string)($intent['IDPAG'] ?? '') === (string)$payment['IDPAG']
        );
        $commercialKey = count($unique) === 1 ? array_key_first($unique) : null;
        $linkCompatible = $commercialKey !== null && $links !== [] && !$unboundLink
            && count($linkKeys) === 1 && isset($linkKeys[$commercialKey]);
        $linked = $attached !== null;
        $status = !$linked ? 'PAYMENT_OPERATION_LINK_REVIEW'
            : (!$intentCompatible ? 'INTENT_BINDING_REVIEW'
            : ($commercialKey === null ? 'COMMERCIAL_PAYER_REVIEW'
            : (!$linkCompatible ? 'PAYER_LINK_PROVENANCE_REVIEW'
            : 'DECLARED_PAYER_FOUND_BANK_IDENTITY_UNVERIFIED')));
        // Even the strongest positive result is commercial evidence only.
        $evidence = [$uuidPayment, $uuidOperation, $payment, $operation, $parties, $links, $intent];
        return [
            'status' => $status,
            'uuid_payment' => $uuidPayment,
            'uuid_operation' => $uuidOperation,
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

<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090: WEB commercial evidence for documentary discounts 5–8.
 *
 * Reads commercial facts, not a payment or an entitlement to a refund.
 * Deliberately refuses a mutable catalogue-price fallback or legacy
 * VALID_DESC alone as proof of an approved after-payment reduction.
 * Requires an independently opened transaction and checked InnoDB tables.
 */
final class LateDiscountWebEnrollmentEvidenceReader
{
    private const DOC_TYPES = [5, 6, 7, 8];

    /**
     * @return array<string,mixed>
     */
    public function inspect(\PDO $web, int $idInsc): array
    {
        if ($idInsc < 1) {
            throw new \InvalidArgumentException('UC090 enrollment ID must be positive.');
        }
        if (!$web->inTransaction()) {
            throw new \LogicException('UC090 WEB evidence requires a caller-owned transaction.');
        }
        $this->requireInnoDb($web);
        $rows = $this->rows($web,
            'SELECT ID, IDPAG, TIPUS_DESC, VALID_DESC, A_PAGAR, PAGAMENT, FACTURA_RELACIONADA
             FROM inscripcions WHERE ID = ? LIMIT 2 FOR UPDATE',
            [$idInsc]);
        if (count($rows) !== 1) {
            throw new \DomainException('UC090 enrollment missing or ambiguous.');
        }
        $row = $rows[0];
        if ((string)($row['ID'] ?? '') !== (string)$idInsc) {
            throw new \DomainException('UC090 enrollment binding mismatch.');
        }
        $idpag = self::positiveId($row['IDPAG'] ?? null);
        $type = self::integer($row['TIPUS_DESC'] ?? null);
        $state = self::integer($row['VALID_DESC'] ?? null);
        if (!in_array($state, [0, 1, 2], true)) {
            throw new \DomainException('UC090 enrollment validation state unknown.');
        }
        $nominal = self::cents($row['A_PAGAR'] ?? null);
        $webPaidHint = self::cents($row['PAGAMENT'] ?? null);
        $legacyInvoice = self::legacyRelation($row['FACTURA_RELACIONADA'] ?? null);

        // IDPAG can group multiple enrollments; do not infer that one payer
        // or one invoice belongs to this person.
        $members = $this->rows($web,
            'SELECT ID FROM inscripcions WHERE IDPAG = ? ORDER BY ID LIMIT 201 FOR UPDATE',
            [$idpag], 201);
        if ($members === [] || count($members) > 200) {
            throw new \DomainException('UC090 IDPAG group membership unavailable or too large.');
        }
        $ids = [];
        foreach ($members as $member) {
            $id = self::positiveId($member['ID'] ?? null);
            if (isset($ids[$id])) {
                throw new \DomainException('UC090 duplicate group enrollment.');
            }
            $ids[$id] = true;
        }
        if (!isset($ids[$idInsc])) {
            throw new \DomainException('UC090 enrollment not included in its IDPAG group.');
        }
        ksort($ids, SORT_NUMERIC);

        $projection = $this->rows($web,
            'SELECT REQUEST_ID, UUID_VALIDATION, ID_INSC, IDPAG, ORIGINAL_TYPE,
                    ORIGINAL_AMOUNT, DECISION, TARGET_TYPE, BASE_AMOUNT,
                    TARGET_AMOUNT, STATE
             FROM discount_documentary_projection WHERE ID_INSC = ? LIMIT 2 FOR UPDATE',
            [$idInsc]);

        $proof = null;
        $status = 'REVIEW_REQUIRED';
        if (count($projection) > 1) {
            throw new \DomainException('UC090 multiple commercial discount decisions.');
        }
        if ($projection !== []) {
            $p = $projection[0];
            if (self::positiveId($p['ID_INSC'] ?? null) !== $idInsc
                || self::positiveId($p['IDPAG'] ?? null) !== $idpag
                || !in_array(self::integer($p['ORIGINAL_TYPE'] ?? null), self::DOC_TYPES, true)
                || !is_string($p['REQUEST_ID'] ?? null)
                || preg_match('/^[A-Za-z0-9._:-]{8,120}$/D', $p['REQUEST_ID']) !== 1
                || !is_string($p['UUID_VALIDATION'] ?? null)
                || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $p['UUID_VALIDATION']) !== 1) {
                throw new \DomainException('UC090 documentary approval is not bound to the enrollment.');
            }
            $old = self::cents($p['ORIGINAL_AMOUNT'] ?? null);
            $target = self::cents($p['TARGET_AMOUNT'] ?? null);
            $base = self::cents($p['BASE_AMOUNT'] ?? null);
            $decision = (string)($p['DECISION'] ?? '');
            $projectionState = (string)($p['STATE'] ?? '');
            $targetType = self::integer($p['TARGET_TYPE'] ?? null);
            if ($old > $base || $target > $base || $old < 0 || $target < 0
                || !in_array($targetType, [0, 1, 5, 6, 7, 8], true)) {
                throw new \DomainException('UC090 documentary amount or type is inconsistent.');
            }
            // UC116 may have already projected a price, but that fact does not
            // prove a late discount applies to a settled invoice or payment.
            if (in_array($type, self::DOC_TYPES, true) && $state === 1
                && $decision === 'APPROVED' && $projectionState === 'APPLIED'
                && $targetType === $type && $old >= $target
                && $nominal === $target) {
                $status = 'DOCUMENTARY_APPROVAL_RECORDED';
            }
            $proof = [
                'uuid_validation' => strtolower($p['UUID_VALIDATION']),
                'review_request_id' => $p['REQUEST_ID'],
                'decision' => $decision,
                'state' => $projectionState,
                'original_type' => self::integer($p['ORIGINAL_TYPE']),
                'target_type' => $targetType,
                'original_amount_cents' => $old,
                'target_amount_cents' => $target,
                'base_amount_cents' => $base,
            ];
        }
        if (!in_array($type, self::DOC_TYPES, true)) {
            $status = 'OTHER_DISCOUNT_SOURCE_REVIEW';
        }
        $snapshot = [
            'id_insc' => $idInsc, 'idpag' => $idpag,
            'type' => $type, 'validated' => $state,
            'nominal_cents' => $nominal, 'legacy_paid_hint_cents' => $webPaidHint,
            'legacy_invoice_relation' => $legacyInvoice,
            'group_enrollments' => array_keys($ids),
            'documentary_projection' => $proof,
        ];
        return [
            'status' => $status,
            'id_insc' => $idInsc,
            'idpag' => $idpag,
            'discount_type' => $type,
            'validation_state' => $state,
            'commercial_amount_cents' => $nominal,
            'legacy_paid_hint_cents' => $webPaidHint,
            'legacy_invoice_relation' => $legacyInvoice,
            'group_enrollment_ids' => array_keys($ids),
            'documentary_projection' => $proof,
            'snapshot_fingerprint' => hash('sha256', json_encode($snapshot,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
            'reconciliation_complete' => false,
            'payer_party_key' => null,
            'available_surplus_cents' => null,
            'financial_effect_authorized' => false,
        ];
    }

    private function requireInnoDb(\PDO $db): void
    {
        $tables = $this->rows($db,
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME IN ('inscripcions', 'discount_documentary_projection')
             ORDER BY TABLE_NAME", []);
        if (count($tables) !== 2) {
            throw new \DomainException('UC090 WEB database schema is not ready for consistent reads.');
        }
        $engines = [];
        foreach ($tables as $table) {
            $name = (string)($table['TABLE_NAME'] ?? '');
            if (!in_array($name, ['inscripcions', 'discount_documentary_projection'], true)
                || isset($engines[$name]) || strtoupper((string)($table['ENGINE'] ?? '')) !== 'INNODB') {
                throw new \DomainException('UC090 WEB source requires trusted InnoDB tables.');
            }
            $engines[$name] = true;
        }
        if (!isset($engines['inscripcions'], $engines['discount_documentary_projection'])) {
            throw new \DomainException('UC090 WEB enrollment/documentary schema is incomplete.');
        }
    }

    private static function positiveId(mixed $value): int
    {
        $literal = is_int($value) ? (string)$value : $value;
        if (!is_string($literal) || preg_match('/^[1-9][0-9]*$/D', $literal) !== 1
            || strlen($literal) > strlen((string)PHP_INT_MAX)
            || (strlen($literal) === strlen((string)PHP_INT_MAX)
                && strcmp($literal, (string)PHP_INT_MAX) > 0)) {
            throw new \DomainException('UC090 invalid positive WEB identity.');
        }
        return (int)$literal;
    }

    private static function integer(mixed $value): int
    {
        $literal = is_int($value) ? (string)$value : $value;
        if (!is_string($literal) || preg_match('/^(0|[1-9][0-9]{0,2})$/D', $literal) !== 1) {
            throw new \DomainException('UC090 invalid WEB classification.');
        }
        return (int)$literal;
    }

    private static function cents(mixed $amount): int
    {
        $literal = is_int($amount) ? (string)$amount . '.00' : $amount;
        if (!is_string($literal)
            || preg_match('/^(0|[1-9][0-9]{0,8})(?:\.([0-9]{2}))?$/D', $literal, $m) !== 1) {
            throw new \DomainException('UC090 WEB amount requires an exact decimal.');
        }
        return (int)$m[1] * 100 + (int)($m[2] ?? 0);
    }

    private static function legacyRelation(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $literal = is_int($value) ? (string)$value : $value;
        if (!is_string($literal) || preg_match('/^[0-9]+$/D', $literal) !== 1) {
            throw new \DomainException('UC090 invalid legacy invoice relation.');
        }
        $normalized = ltrim($literal, '0');
        if ($normalized === '') return null;
        return self::positiveId($normalized);
    }

    /** @return list<array<string,mixed>> */
    private function rows(\PDO $db, string $query, array $bindings, int $max = 2): array
    {
        $statement = $db->prepare($query);
        if (!$statement instanceof \PDOStatement || !$statement->execute($bindings)) {
            throw new \RuntimeException('UC090 WEB evidence reader could not query authoritative data.');
        }
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > $max) {
            throw new \RuntimeException('UC090 WEB commercial source is ambiguous.');
        }
        foreach ($rows as $row) {
            if (!is_array($row)) throw new \RuntimeException('UC090 WEB commercial source is malformed.');
        }
        return $rows;
    }
}

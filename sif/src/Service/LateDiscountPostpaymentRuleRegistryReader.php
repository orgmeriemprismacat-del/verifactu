<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Reads an explicitly approved retroactive rule from the PRIVATE SIF rule
 * registry. No seeded/default rule; two applicable versions fail closed.
 * A rule is not a proof of eligibility, approved price, payer or refund.
 */
final class LateDiscountPostpaymentRuleRegistryReader
{
    /** @param array<string,mixed> $intake Frozen request from the SIF reader. */
    public function inspect(\PDO $db, array $intake): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 commercial rule requires caller-owned transaction.');
        }
        if (($intake['status'] ?? null) !== 'PENDING_COMMERCIAL_REVIEW'
            || !is_int($intake['requested_discount_type'] ?? null)
            || $intake['requested_discount_type'] < 1 || $intake['requested_discount_type'] > 99
            || !is_array($intake['snapshot'] ?? null)) {
            throw new \DomainException('UC090 rule requires frozen and identified intake.');
        }
        $type = $intake['requested_discount_type'];
        $chargedAt = self::date($intake['snapshot']['charge_at'] ?? null);
        $sql = 'SELECT DISCOUNT_TYPE,RULE_REF,RULE_VERSION,VALID_FROM,VALID_TO,'
            . 'MAX_RETROACTIVE_DAYS,ALLOWS_STACKING,APPROVED_BY,APPROVED_AT,STATUS '
            . 'FROM uc090_postpayment_rule_registry '
            . "WHERE DISCOUNT_TYPE=? AND STATUS='APPROVED' "
            . 'AND VALID_FROM<=? AND VALID_TO>=? '
            . 'ORDER BY RULE_REF,RULE_VERSION LIMIT 2 FOR UPDATE';
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement
            || !$stmt->execute([$type,$chargedAt->format('Y-m-d H:i:s'),$chargedAt->format('Y-m-d H:i:s')])) {
            throw new \RuntimeException('UC090 rule registry unavailable.');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1 || !is_array($rows[0])) {
            throw new \DomainException('UC090 retroactive rule missing or ambiguous.');
        }
        $row = $rows[0];
        $ref = self::token($row['RULE_REF'] ?? null, 80);
        $version = self::token($row['RULE_VERSION'] ?? null, 80);
        $start = self::date($row['VALID_FROM'] ?? null);
        $end = self::date($row['VALID_TO'] ?? null);
        $approvedAt = self::date($row['APPROVED_AT'] ?? null);
        $approver = self::token($row['APPROVED_BY'] ?? null, 100);
        $days = self::int($row['MAX_RETROACTIVE_DAYS'] ?? null, 3650);
        $stack = self::int($row['ALLOWS_STACKING'] ?? null, 1, true);
        if ((string)($row['DISCOUNT_TYPE'] ?? '') !== (string)$type
            || ($row['STATUS'] ?? null) !== 'APPROVED'
            || $start > $chargedAt || $end < $chargedAt || $start > $end
            || $approvedAt > new \DateTimeImmutable('now', new \DateTimeZone('UTC'))) {
            throw new \DomainException('UC090 source rule is not approved for payment date.');
        }
        return [
            'origin' => 'AUTHORIZED_RULE_REGISTRY',
            'enabled' => true,
            'discount_type' => $type,
            'rule_ref' => $ref,
            'rule_version' => $version,
            'valid_from' => $start->format('Y-m-d H:i:s'),
            'valid_to' => $end->format('Y-m-d H:i:s'),
            'max_retroactive_days' => $days,
            'allows_stacking' => $stack === 1,
        ];
    }

    private static function int(mixed $raw, int $max, bool $allowZero = false): int
    {
        $v = is_int($raw) ? (string)$raw : $raw;
        if (!is_string($v) || preg_match('/^(0|[1-9][0-9]{0,9})$/D', $v) !== 1
            || (int)$v > $max || (!$allowZero && (int)$v < 1)) {
            throw new \DomainException('UC090 invalid retroactivity or stacking rule.');
        }
        return (int)$v;
    }

    private static function date(mixed $raw): \DateTimeImmutable
    {
        if (!is_string($raw)
            || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$raw) !== 1) {
            throw new \DomainException('UC090 rule date is not UTC canonical.');
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$raw,new \DateTimeZone('UTC'));
        if (!$parsed || $parsed->format('Y-m-d H:i:s') !== $raw) {
            throw new \DomainException('UC090 invalid rule date.');
        }
        return $parsed;
    }

    private static function token(mixed $value, int $limit): string
    {
        if (!is_string($value) || strlen($value) < 1 || strlen($value) > $limit
            || preg_match('/^[A-Za-z0-9._:-]+$/D', $value) !== 1) {
            throw new \DomainException('UC090 invalid approved rule provenance.');
        }
        return $value;
    }
}

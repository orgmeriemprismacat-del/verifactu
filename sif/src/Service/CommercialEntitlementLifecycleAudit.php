<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-117: read-only structural integrity audit of the *existing* SIF ledger.
 * No coupon, holder, amount, code hash, UUID or PII leaves this service.
 * This is not a lifecycle writer, approval or fiscal/E2E qualification.
 */
final class CommercialEntitlementLifecycleAudit
{
    private const REQUIRED_ENGINES = ['commercial_entitlement', 'commercial_entitlement_event'];

    /** @var array<string,string> */
    private const QUERIES = [
        'entitlements' => 'SELECT COUNT(*) FROM commercial_entitlement',
        'events' => 'SELECT COUNT(*) FROM commercial_entitlement_event',
        'entitlements_without_event' => 'SELECT COUNT(*) FROM commercial_entitlement e
             WHERE NOT EXISTS (
                 SELECT 1 FROM commercial_entitlement_event v
                 WHERE v.UUID_ENTITLEMENT = e.UUID_ENTITLEMENT
             )',
        'gift_claimed_without_claim_event' => "SELECT COUNT(*) FROM commercial_entitlement e
             WHERE e.ENTITLEMENT_TYPE = 'GIFT'
               AND e.HOLDER_PARTY_KEY NOT LIKE 'gift:unclaimed:%'
               AND NOT EXISTS (
                 SELECT 1 FROM commercial_entitlement_event v
                 WHERE v.UUID_ENTITLEMENT = e.UUID_ENTITLEMENT
                   AND v.ACTION = 'CLAIM' AND v.RESULT = 'SUCCESS'
               )",
        'gift_missing_matching_issue_event' => "SELECT COUNT(*) FROM commercial_entitlement e
             WHERE e.ENTITLEMENT_TYPE = 'GIFT'
               AND NOT EXISTS (
                 SELECT 1 FROM commercial_entitlement_event v
                 WHERE v.UUID_ENTITLEMENT = e.UUID_ENTITLEMENT
                   AND v.ACTION = 'ISSUE' AND v.RESULT = 'SUCCESS'
                   AND v.FROM_STATUS IS NULL AND v.TO_STATUS = 'ACTIVE'
                   AND v.UUID_OPERATION = e.ORIGIN_UUID_OPERATION
                   AND v.CAUSATION_ID = e.IDEMPOTENCY_KEY
                   AND v.OCCURRED_AT = e.ISSUED_AT
               )",
        'gift_duplicate_issue_events' => "SELECT COUNT(*) FROM (
             SELECT v.UUID_ENTITLEMENT
             FROM commercial_entitlement_event v
             JOIN commercial_entitlement e ON e.UUID_ENTITLEMENT = v.UUID_ENTITLEMENT
             WHERE e.ENTITLEMENT_TYPE = 'GIFT' AND v.ACTION = 'ISSUE'
             GROUP BY v.UUID_ENTITLEMENT HAVING COUNT(*) > 1
             ) duplicate_issue_groups",
        'gift_reserved_without_matching_event' => "SELECT COUNT(*) FROM commercial_entitlement e
             WHERE e.ENTITLEMENT_TYPE = 'GIFT' AND e.STATUS = 'RESERVED'
               AND NOT EXISTS (
                 SELECT 1 FROM commercial_entitlement_event v
                 WHERE v.UUID_ENTITLEMENT = e.UUID_ENTITLEMENT
                   AND v.ACTION = 'RESERVE' AND v.RESULT = 'SUCCESS'
                   AND v.TO_STATUS = 'RESERVED'
                   AND v.FROM_STATUS IN ('ISSUED','ACTIVE')
                   AND v.CAUSATION_ID IS NOT NULL AND v.CAUSATION_ID <> ''
               )",
        'gift_consumed_without_matching_reserve_event' => "SELECT COUNT(*) FROM commercial_entitlement e
             WHERE e.ENTITLEMENT_TYPE = 'GIFT' AND e.STATUS = 'CONSUMED'
               AND NOT EXISTS (
                 SELECT 1 FROM commercial_entitlement_event v
                 WHERE v.UUID_ENTITLEMENT = e.UUID_ENTITLEMENT
                   AND v.ACTION = 'CONSUME' AND v.RESULT = 'SUCCESS'
                   AND v.TO_STATUS = 'CONSUMED'
                   AND v.UUID_OPERATION = e.CONSUMED_UUID_OPERATION
                   AND v.CAUSATION_ID IS NOT NULL AND v.CAUSATION_ID <> ''
                   AND EXISTS (
                     SELECT 1 FROM commercial_entitlement_event reserve_event
                     WHERE reserve_event.UUID_ENTITLEMENT = e.UUID_ENTITLEMENT
                       AND reserve_event.ACTION = 'RESERVE'
                       AND reserve_event.RESULT = 'SUCCESS'
                       AND reserve_event.TO_STATUS = 'RESERVED'
                       AND reserve_event.FROM_STATUS IN ('ISSUED','ACTIVE')
                       AND reserve_event.UUID_OPERATION IS NULL
                       AND reserve_event.CAUSATION_ID = v.CAUSATION_ID
                   )
               )",
        'consumed_missing_proof' => "SELECT COUNT(*) FROM commercial_entitlement
             WHERE STATUS = 'CONSUMED' AND (CONSUMED_AT IS NULL OR CONSUMED_UUID_OPERATION IS NULL)",
        'reserved_missing_timestamp' => "SELECT COUNT(*) FROM commercial_entitlement
             WHERE STATUS = 'RESERVED' AND RESERVED_AT IS NULL",
        'expiry_before_issue' => 'SELECT COUNT(*) FROM commercial_entitlement
             WHERE EXPIRES_AT IS NOT NULL AND EXPIRES_AT < ISSUED_AT',
        'consumed_event_missing_operation' => "SELECT COUNT(*) FROM commercial_entitlement_event
             WHERE ACTION = 'CONSUME' AND RESULT = 'SUCCESS' AND UUID_OPERATION IS NULL",
        'duplicate_action_causation' => 'SELECT COUNT(*) FROM (
             SELECT UUID_ENTITLEMENT, ACTION, CAUSATION_ID
             FROM commercial_entitlement_event
             WHERE CAUSATION_ID IS NOT NULL AND CAUSATION_ID <> \'\'
             GROUP BY UUID_ENTITLEMENT, ACTION, CAUSATION_ID
             HAVING COUNT(*) > 1
             ) duplicate_groups',
        'consumed_without_matching_event' => "SELECT COUNT(*) FROM commercial_entitlement e
             WHERE e.STATUS = 'CONSUMED'
               AND NOT EXISTS (
                 SELECT 1 FROM commercial_entitlement_event v
                 WHERE v.UUID_ENTITLEMENT = e.UUID_ENTITLEMENT
                   AND v.ACTION = 'CONSUME' AND v.RESULT = 'SUCCESS'
                   AND v.TO_STATUS = 'CONSUMED'
                   AND v.UUID_OPERATION = e.CONSUMED_UUID_OPERATION
               )",
    ];

    /** @return array<string,mixed> */
    public function inspect(\PDO $db): array
    {
        // Caller must begin a MySQL READ ONLY consistent transaction, never a DML transaction.
        if (!$db->inTransaction()) {
            throw new \LogicException('UC117 audit requires an active read-only transaction');
        }

        $engines = $db->prepare(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME IN ('commercial_entitlement', 'commercial_entitlement_event')"
        );
        if (!$engines || !$engines->execute()) {
            throw new \RuntimeException('UC117_SCHEMA_UNAVAILABLE');
        }
        $found = [];
        foreach ($engines->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $found[(string) ($row['TABLE_NAME'] ?? '')] = strtoupper((string) ($row['ENGINE'] ?? ''));
        }
        foreach (self::REQUIRED_ENGINES as $table) {
            if (($found[$table] ?? '') !== 'INNODB') {
                throw new \RuntimeException('UC117_INNODB_REQUIRED');
            }
        }

        $counts = [];
        foreach (self::QUERIES as $name => $sql) {
            $stmt = $db->query($sql);
            if (!$stmt) {
                throw new \RuntimeException('UC117_AUDIT_QUERY_FAILED');
            }
            $value = $stmt->fetchColumn();
            if (!is_int($value) && (!is_string($value) || !ctype_digit($value))) {
                throw new \RuntimeException('UC117_AUDIT_COUNT_INVALID');
            }
            $number = filter_var((string) $value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($number === false) {
                throw new \RuntimeException('UC117_AUDIT_COUNT_INVALID');
            }
            $counts[$name] = $number;
        }

        $findings = [];
        foreach ($counts as $check => $count) {
            if (!in_array($check, ['entitlements', 'events'], true) && $count > 0) {
                $findings[$check] = $count;
            }
        }
        // Explicitly do not turn empty DBs or clean counts into a release GO.
        return [
            'scope' => 'UC-117 SIF entitlement ledger structural integrity',
            'read_only' => true,
            'environment_verified' => false,
            'production_authorized' => false,
            'lifecycle_complete' => false,
            'totals' => [
                'entitlements' => $counts['entitlements'],
                'events' => $counts['events'],
            ],
            'finding_counts' => $findings,
            'structural_checks_passed' => $findings === [] && $counts['entitlements'] > 0
                && $counts['events'] > 0,
            'note' => 'Not a payment, migration, event-order, historical-coverage or AEAT certification.',
        ];
    }

    /** @return array<string,string> Pure SELECT plan for offline verification. */
    public static function queryPlan(): array
    {
        return self::QUERIES;
    }
}

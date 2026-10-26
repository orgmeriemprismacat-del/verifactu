<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Contract\LegacyReconciliationStore;
use Prisma\Sif\Domain\UuidGenerator;

/** Existing September ledger. No DDL or updates to invoices/payments/WEB. */
final class LegacyReconciliationRunRepository implements LegacyReconciliationStore
{
    private const TYPE = 'SIF_LEGACY_IDENTITY';
    private const SOURCE = 'SIF_WEB';

    public function __construct(private PDO $db, private UuidGenerator $uuids)
    {
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    private function execute(string $sql, array $args = []): \PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        if ($stmt === false || !$stmt->execute($args)) throw new \RuntimeException('UC082_SQL_FAILED');
        return $stmt;
    }

    private function transaction(callable $work): mixed
    {
        if ($this->db->inTransaction() || !$this->db->beginTransaction()) {
            throw new \RuntimeException('UC082_TRANSACTION_NOT_OWNED');
        }
        try {
            $result = $work();
            if (!$this->db->commit()) throw new \RuntimeException('UC082_COMMIT_FAILED');
            return $result;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function open(array $plan, array $actor): array
    {
        for ($try = 0; ; $try++) {
            try {
                return $this->transaction(function () use ($plan, $actor): array {
                    $row = $this->execute('SELECT * FROM reconciliation_run WHERE IDEMPOTENCY_KEY=? FOR UPDATE',
                        [$plan['key']])->fetch(PDO::FETCH_ASSOC);
                    if (is_array($row)) {
                        $this->validateRun($row, $plan);
                        $this->audit($row['UUID_RUN'], 'REUSED', $plan, $actor);
                        return ['uuid_run' => $row['UUID_RUN'], 'reused' => true];
                    }
                    $uuid = $this->uuids->generate();
                    $summary = $this->metadata($plan);
                    // Existing UC-081 producer participates in this transaction.
                    // A hard stop after OPEN therefore leaves a visible incident.
                    $incident = (new IncidentRepository())->openDetailedWithJournal($this->db, [
                        'resource_type' => 'RECONCILIATION_RUN', 'resource_id' => $uuid,
                        'source_type' => 'UC082', 'source_id' => $uuid,
                        'type' => 'UC082_REVIEW_REQUIRED', 'severity' => 'MEDIUM',
                        'reason_code' => 'UC082_ECONOMIC_SCOPE_NOT_VERIFIED',
                        'message' => 'UC-082 diagnostic lot requires UC-053 review; economic scope is not verified.',
                        'correlation_id' => $actor['correlation_id'],
                        'idempotency_key' => 'UC082|RUN|' . $uuid,
                        'evidence' => ['uuid_run' => $uuid, 'input_hash' => $plan['input_hash'],
                            'scope_hash' => $plan['scope_hash'], 'plan_hash' => $plan['plan_hash']],
                    ], ['actor_id' => $actor['actor_id'], 'actor_role' => $actor['role']]);
                    $summary['incident_id'] = $incident['incident_id'];
                    $summary['uuid_incident'] = $incident['uuid_incident'];
                    $this->execute('INSERT INTO reconciliation_run
                        (UUID_RUN,RECONCILIATION_TYPE,SOURCE_SYSTEM,INPUT_HASH,IDEMPOTENCY_KEY,STATUS,
                         STARTED_BY,CORRELATION_ID,STARTED_AT,SUMMARY_JSON)
                        VALUES (?,?,?,?,?,\'RUNNING\',?,?,NOW(6),?)',
                        [$uuid,self::TYPE,self::SOURCE,$plan['input_hash'],$plan['key'],
                         $actor['actor_id'],$actor['correlation_id'],self::json($summary)]);
                    $this->audit($uuid, 'OPENED', $plan, $actor);
                    return ['uuid_run' => $uuid, 'reused' => false];
                });
            } catch (\PDOException $e) {
                // A concurrent first insert can hit UNIQUE or deadlock. Retry in
                // a NEW transaction, then compare the winning run's frozen hash.
                $errno = (int) ($e->errorInfo[1] ?? 0);
                if ($try >= 2 || !in_array($errno, [1062, 1213], true)) throw $e;
            }
        }
    }

    private function locked(string $uuid, array $plan): array
    {
        $row = $this->execute('SELECT * FROM reconciliation_run WHERE UUID_RUN=? FOR UPDATE',
            [$uuid])->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) throw new \DomainException('UC082_RUN_NOT_FOUND');
        $this->validateRun($row, $plan);
        return $row;
    }

    private function validateRun(array $row, array $plan): void
    {
        $meta = json_decode((string) $row['SUMMARY_JSON'], true, 64, JSON_THROW_ON_ERROR);
        if ($row['RECONCILIATION_TYPE'] !== self::TYPE || $row['SOURCE_SYSTEM'] !== self::SOURCE
            || $row['IDEMPOTENCY_KEY'] !== $plan['key']
            || !hash_equals((string) $row['INPUT_HASH'], $plan['input_hash'])
            || !is_array($meta) || ($meta['plan_hash'] ?? '') !== $plan['plan_hash']
            || ($meta['scope_hash'] ?? null) !== $plan['scope_hash']
            || ($meta['environment'] ?? null) !== $plan['environment']
            || ($meta['rule_version'] ?? null) !== $plan['rule_version']
            || ($meta['inventory_mode'] ?? null) !== $plan['inventory_mode']
            || ($meta['coverage'] ?? null) !== 'IDENTITY_ONLY'
            || ($meta['financially_verified'] ?? null) !== false
            || ($meta['uc082_complete'] ?? null) !== false
            || !is_array($meta['source_evidence'] ?? null)
            // The object key order can vary in MySQL JSON. Evidence values
            // and read end clocks, however, must match the frozen plan.
            || self::canonicalJson(self::json($meta['source_evidence']))
                !== self::canonicalJson(self::json($plan['source_evidence']))
            || !is_int($meta['incident_id'] ?? null) || $meta['incident_id'] <= 0
            || ($meta['expected_items'] ?? null) !== count($plan['items'])
            || !in_array($row['STATUS'], ['RUNNING','COMPLETED'], true)) {
            throw new \DomainException('UC082_INPUT_OR_RUN_CONFLICT');
        }
    }

    public function append(string $run, array $plan, array $item, array $actor): void
    {
        $this->transaction(function () use ($run, $plan, $item, $actor): void {
            // This parent row lock serializes every UC082 insert. No dependency
            // on a semantic UNIQUE index that the canonical schema lacks.
            $row = $this->locked($run, $plan);
            $rows = $this->execute('SELECT * FROM reconciliation_item WHERE UUID_RUN=? AND SOURCE_REFERENCE=?',
                [$run,$item['reference']])->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) > 1) throw new \DomainException('UC082_DUPLICATE_ITEM');
            if ($rows !== []) {
                $this->validateItem($rows[0], $item);
                return; // Preserve RESOLVED, resolver identity and evidence.
            }
            if ($row['STATUS'] === 'COMPLETED') throw new \DomainException('UC082_COMPLETED_RUN_MISSING_ITEM');
            $this->execute('INSERT INTO reconciliation_item
                (UUID_ITEM,UUID_RUN,ITEM_TYPE,SOURCE_REFERENCE,UUID_FACTURA,UUID_PAYMENT,RESULT,
                 DIFFERENCE_CODE,DIFFERENCE_JSON,RESOLUTION_STATUS,RESOLUTION_ACTION)
                VALUES (?,?,\'LEGACY_IDENTITY\',?,NULL,NULL,\'REVIEW_REQUIRED\',?,?,\'PENDING\',\'UC053_REVIEW\')',
                [$this->uuids->generate(),$run,$item['reference'],$item['code'],self::json($item)]);
            $this->audit($run, 'ITEM_RECORDED', $plan, $actor);
        });
    }

    private function validateItem(array $row, array $item): void
    {
        $stored = json_decode((string) $row['DIFFERENCE_JSON'], true, 64, JSON_THROW_ON_ERROR);
        if ($row['ITEM_TYPE'] !== 'LEGACY_IDENTITY' || $row['SOURCE_REFERENCE'] !== $item['reference']
            || $row['DIFFERENCE_CODE'] !== $item['code'] || !is_array($stored)
            || ($stored['hash'] ?? '') !== $item['hash']) {
            throw new \DomainException('UC082_ITEM_EVIDENCE_CONFLICT');
        }
        $expected = $item;
        unset($expected['hash']);
        // MySQL JSON may reorder object members. The frozen hash is the
        // producer's original encoding; verify that trusted plan first, then
        // compare structured values with object order normalized. List order,
        // scalar types, extra fields and every evidence value remain binding.
        if (!hash_equals($item['hash'], hash('sha256', self::json($expected)))
            || self::canonicalJson($row['DIFFERENCE_JSON']) !== self::canonicalJson(self::json($expected))) {
            throw new \DomainException('UC082_ITEM_EVIDENCE_CORRUPTED');
        }
    }

    public function complete(string $run, array $plan, array $actor): array
    {
        return $this->transaction(function () use ($run, $plan, $actor): array {
            $row = $this->locked($run, $plan);
            $items = $this->execute('SELECT * FROM reconciliation_item WHERE UUID_RUN=? ORDER BY SOURCE_REFERENCE',
                [$run])->fetchAll(PDO::FETCH_ASSOC);
            if (count($items) !== count($plan['items'])) throw new \DomainException('UC082_ITEM_COUNT_CONFLICT');
            foreach ($items as $i => $item) $this->validateItem($item, $plan['items'][$i]);
            if ($row['STATUS'] !== 'COMPLETED') {
                $meta = json_decode($row['SUMMARY_JSON'], true, 64, JSON_THROW_ON_ERROR);
                $meta['processed_items'] = count($items);
                $this->execute('UPDATE reconciliation_run SET STATUS=\'COMPLETED\',FINISHED_AT=NOW(6),SUMMARY_JSON=?
                    WHERE UUID_RUN=? AND STATUS=\'RUNNING\'', [self::json($meta),$run]);
                $this->audit($run, 'COMPLETED', $plan, $actor);
            }
            return $this->projection($run);
        });
    }

    public function read(string $run, array $actor): array
    {
        return $this->transaction(function () use ($run, $actor): array {
            // Consistent parent/items view, also excludes TPV runs.
            $this->execute('SELECT UUID_RUN FROM reconciliation_run WHERE UUID_RUN=? FOR UPDATE', [$run]);
            $result = $this->projection($run);
            if (($result['summary']['environment'] ?? '') !== $actor['environment']) {
                throw new \DomainException('UC082_ACTOR_ENVIRONMENT_MISMATCH');
            }
            $row = $this->execute('SELECT * FROM reconciliation_run WHERE UUID_RUN=?', [$run])->fetch(PDO::FETCH_ASSOC);
            $this->audit($run, 'READ', ['input_hash' => $row['INPUT_HASH']], $actor);
            return $result;
        });
    }

    private function projection(string $run): array
    {
        $row = $this->execute('SELECT * FROM reconciliation_run WHERE UUID_RUN=?', [$run])->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || $row['RECONCILIATION_TYPE'] !== self::TYPE
            || $row['SOURCE_SYSTEM'] !== self::SOURCE) throw new \DomainException('UC082_RUN_NOT_FOUND');
        $items = $this->execute('SELECT UUID_ITEM,SOURCE_REFERENCE,DIFFERENCE_CODE,DIFFERENCE_JSON,RESOLUTION_STATUS,
            RESOLUTION_ACTION FROM reconciliation_item WHERE UUID_RUN=? ORDER BY SOURCE_REFERENCE', [$run])->fetchAll(PDO::FETCH_ASSOC);
        $meta = json_decode((string) $row['SUMMARY_JSON'], true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($meta) || !is_int($meta['expected_items'] ?? null)
            || count($items) > $meta['expected_items']
            || ($row['STATUS'] === 'COMPLETED' && count($items) !== $meta['expected_items'])) {
            throw new \DomainException('UC082_ITEM_COUNT_CONFLICT');
        }
        foreach ($items as &$item) {
            $item['evidence'] = json_decode($item['DIFFERENCE_JSON'], true, 64, JSON_THROW_ON_ERROR);
            unset($item['DIFFERENCE_JSON']);
        }
        unset($item);
        $events = $this->execute('SELECT UUID_EVENT,CHANGESET_JSON FROM sif_audit_event
            WHERE ACTION=\'UC082_RECHECK\' AND RESULT=\'RECORDED\' AND RESOURCE_ID=? ORDER BY RECORDED_AT DESC,ID DESC LIMIT 101',
            [$run])->fetchAll(PDO::FETCH_ASSOC);
        $historyMore = count($events) > 100;
        if ($historyMore) array_pop($events);
        $history = [];
        foreach ($events as $event) {
            $change = json_decode($event['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($change) || ($change['previous_run'] ?? '') !== $run
                || !is_string($change['revalidated_run'] ?? null)
                || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $change['revalidated_run'])
                || !self::recheckEventMatches($change, $run,
                    $change['revalidated_run'], $meta)) {
                throw new \DomainException('UC082_RECHECK_HISTORY_CORRUPTED');
            }
            $history[] = ['uuid_event' => $event['UUID_EVENT'], 'revalidated_run' => $change['revalidated_run']];
        }
        // Append-only economic observations are technical audit events linked
        // to this exact UUID_RUN. They never change frozen identity items,
        // their RESOLUTION_STATUS, or the economic NO-GO sentinel.
        $economic = (new LegacyReconciliationEconomicEvidenceRepository($this->db, $this->uuids))
            ->history($run, $meta, (string)$row['INPUT_HASH']);
        return ['uuid_run' => $run, 'status' => $row['STATUS'], 'items' => $items,
            'summary' => $meta,
            'revalidations' => $history, 'more_revalidations' => $historyMore,
            'economic_reviews' => $economic['reviews'],
            'more_economic_reviews' => $economic['more'],
            'diagnostic_only' => true, 'financially_verified' => false,
            'can_resolve_items' => false, 'uc082_complete' => false];
    }

    public function recordFailure(string $run, array $plan, array $actor): void
    {
        $this->transaction(function () use ($run, $plan, $actor): void {
            $this->locked($run, $plan);
            $this->audit($run, 'INTERRUPTED', $plan, $actor);
        });
    }

    public function page(int $afterId, int $limit, array $actor): array
    {
        if ($afterId < 0 || $limit < 1 || $limit > 100) throw new \InvalidArgumentException('UC082_INVALID_PAGE');
        return $this->transaction(function () use ($afterId, $limit, $actor): array {
            $rows = $this->execute('SELECT ID,UUID_RUN,STATUS,STARTED_AT,FINISHED_AT,SUMMARY_JSON
                FROM reconciliation_run WHERE RECONCILIATION_TYPE=? AND SOURCE_SYSTEM=?
                  AND JSON_UNQUOTE(JSON_EXTRACT(SUMMARY_JSON,\'$.environment\'))=? AND ID>?
                ORDER BY ID ASC LIMIT ' . ($limit + 1),
                [self::TYPE,self::SOURCE,$actor['environment'],$afterId])->fetchAll(PDO::FETCH_ASSOC);
            $more = count($rows) > $limit;
            if ($more) array_pop($rows);
            $results = [];
            foreach ($rows as $row) {
                $meta = json_decode($row['SUMMARY_JSON'], true, 64, JSON_THROW_ON_ERROR);
                if (!is_array($meta) || ($meta['environment'] ?? '') !== $actor['environment']
                    || !is_int($meta['expected_items'] ?? null) || !is_int($meta['incident_id'] ?? null)
                    || !in_array($row['STATUS'],['RUNNING','COMPLETED'],true)) {
                    throw new \DomainException('UC082_PAGE_SCOPE_CONFLICT');
                }
                $results[] = ['id' => (int)$row['ID'], 'uuid_run' => $row['UUID_RUN'],
                    'status' => $row['STATUS'], 'started_at' => $row['STARTED_AT'],
                    'finished_at' => $row['FINISHED_AT'], 'expected_items' => $meta['expected_items'],
                    'incident_id' => $meta['incident_id'], 'financially_verified' => false];
            }
            $this->audit('PAGE', 'LISTED', ['input_hash' => hash('sha256', self::json([
                'environment' => $actor['environment'], 'after_id' => $afterId, 'limit' => $limit]))],
                $actor, 'RECONCILIATION_PAGE');
            return ['runs' => $results, 'has_more' => $more,
                'next_after_id' => $results === [] ? $afterId : $results[count($results)-1]['id'],
                'diagnostic_only' => true, 'uc082_complete' => false];
        });
    }

    public function linkRevalidation(string $previous, string $current, array $actor): array
    {
        \Prisma\Sif\Service\LegacyReconciliationBatchService::authorize($actor);
        if ($previous === $current) throw new \DomainException('UC082_RECHECK_REQUIRES_NEW_RUN');
        return $this->transaction(function () use ($previous, $current, $actor): array {
            $ids = [$previous,$current]; sort($ids, SORT_STRING);
            foreach ($ids as $id) $this->execute('SELECT UUID_RUN FROM reconciliation_run WHERE UUID_RUN=? FOR UPDATE', [$id]);
            $before = $this->projection($previous);
            $after = $this->projection($current);
            // Defend the direct store API and races since the service preflight:
            // a partial older inventory is not valid recheck evidence.
            if ($before['status'] !== 'COMPLETED') {
                throw new \DomainException('UC082_RECHECK_PREVIOUS_INCOMPLETE');
            }
            if ($after['status'] !== 'COMPLETED'
                || $before['summary']['environment'] !== $actor['environment']
                || $after['summary']['environment'] !== $actor['environment']
                || $before['summary']['scope_hash'] !== $after['summary']['scope_hash']
                || !\Prisma\Sif\Service\LegacyReconciliationBatchService::compatibleRecheckRules(
                    $before['summary']['rule_version'],$after['summary']['rule_version'])) {
                throw new \DomainException('UC082_RECHECK_SCOPE_CONFLICT');
            }
            // Repeat the cross-source posteriority guard UNDER the run locks.
            // Checking old SIF against new SIF alone admits overlap with old WEB.
            $lastPreviousFinish = null;
            foreach (['SIF', 'WEB'] as $source) {
                $prior = new \DateTimeImmutable(
                    $before['summary']['source_evidence'][$source]['read_finished_at']
                        ?? $before['summary']['source_evidence'][$source]['captured_at']
                );
                if ($lastPreviousFinish === null || $prior > $lastPreviousFinish) {
                    $lastPreviousFinish = $prior;
                }
            }
            foreach (['SIF', 'WEB'] as $source) {
                $nextStart = new \DateTimeImmutable($after['summary']['source_evidence'][$source]['captured_at']);
                if ($nextStart <= $lastPreviousFinish) {
                    throw new \DomainException('UC082_RECHECK_REQUIRES_LATER_CAPTURES');
                }
            }
            $rows = $this->execute('SELECT UUID_EVENT,CHANGESET_JSON FROM sif_audit_event
                WHERE ACTION=\'UC082_RECHECK\' AND RESULT=\'RECORDED\' AND RESOURCE_ID=?
                  AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,\'$.revalidated_run\'))=?',
                [$previous,$current])->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) > 1) throw new \DomainException('UC082_DUPLICATE_RECHECK_EVENT');
            if ($rows !== []) {
                $change = json_decode((string)($rows[0]['CHANGESET_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
                if (!is_array($change) || !self::recheckEventMatches($change, $previous,
                    $current, $before['summary'], $after['summary'])) {
                    throw new \DomainException('UC082_RECHECK_HISTORY_CORRUPTED');
                }
                return ['uuid_event' => $rows[0]['UUID_EVENT'], 'reused' => true,
                    'previous_run' => $previous, 'revalidated_run' => $current];
            }
            $uuid = $this->uuids->generate();
            $this->execute('INSERT INTO sif_audit_event
                (UUID_EVENT,REQUEST_ID,CORRELATION_ID,ACTION,RESULT,RESOURCE_TYPE,RESOURCE_ID,
                 SOURCE_ENVIRONMENT,SOURCE_CHANNEL,ACTOR_TYPE,ACTOR_ID,ACTOR_ROLE,CHANGESET_JSON,OCCURRED_AT)
                VALUES (?,?,?,\'UC082_RECHECK\',\'RECORDED\',\'RECONCILIATION_RUN\',?,?,?,\'PROCESS\',?,?,?,NOW(6))',
                [$uuid,$actor['request_id'],$actor['correlation_id'],$previous,$actor['environment'],
                 $actor['source_channel'] ?? 'CLI',$actor['actor_id'],$actor['role'],
                 self::json(['previous_run' => $previous, 'revalidated_run' => $current,
                    'previous_plan_hash' => $before['summary']['plan_hash'],
                    'current_plan_hash' => $after['summary']['plan_hash'],
                    'previous_rule' => $before['summary']['rule_version'],
                    'current_rule' => $after['summary']['rule_version'],
                    'repairs_executed' => false, 'resolutions_preserved' => true])]);
            return ['uuid_event' => $uuid, 'reused' => false,
                'previous_run' => $previous, 'revalidated_run' => $current];
        });
    }

    /**
     * UC082_RECHECK is append-only evidence. A matching pair of UUIDs is not
     * enough to reuse an event whose frozen plan/rules or safety flags changed.
     * An optional current summary is available under both run locks on replay.
     */
    private static function recheckEventMatches(array $change, string $previous,
        string $current, array $before, ?array $after = null): bool
    {
        if (($change['previous_run'] ?? null) !== $previous
            || ($change['revalidated_run'] ?? null) !== $current
            || !is_string($change['previous_plan_hash'] ?? null)
            || !is_string($before['plan_hash'] ?? null)
            || !hash_equals($before['plan_hash'], $change['previous_plan_hash'])
            || ($change['previous_rule'] ?? null) !== ($before['rule_version'] ?? null)
            || ($change['repairs_executed'] ?? null) !== false
            || ($change['resolutions_preserved'] ?? null) !== true
            || !is_string($change['current_plan_hash'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $change['current_plan_hash']) !== 1
            || !in_array($change['current_rule'] ?? null,
                ['UC082-IDENTITY-V1','UC082-IDENTITY-V2'], true)
            || !\Prisma\Sif\Service\LegacyReconciliationBatchService::compatibleRecheckRules(
                (string)($before['rule_version'] ?? ''), (string)$change['current_rule'])) {
            return false;
        }
        return $after === null || (
            isset($after['plan_hash'], $after['rule_version'])
            && hash_equals((string)$after['plan_hash'], $change['current_plan_hash'])
            && $change['current_rule'] === $after['rule_version']
        );
    }

    private function metadata(array $plan): array
    {
        return ['plan_hash' => $plan['plan_hash'], 'scope_hash' => $plan['scope_hash'],
            'environment' => $plan['environment'],
            'rule_version' => $plan['rule_version'], 'expected_items' => count($plan['items']),
            'inventory_mode' => $plan['inventory_mode'] ?? 'RELATIONS_ONLY',
            'source_evidence' => $plan['source_evidence'], 'capture_times_differ' => $plan['capture_times_differ'],
            'diagnostic_summary' => $plan['diagnostic_summary'], 'coverage' => 'IDENTITY_ONLY',
            'cross_host_atomicity_verified' => false, 'financially_verified' => false,
            'repairs_executed' => false, 'uc082_complete' => false];
    }

    private function audit(string $run, string $result, array $plan, array $actor, string $resourceType = 'RECONCILIATION_RUN'): void
    {
        $this->execute('INSERT INTO sif_audit_event
            (UUID_EVENT,REQUEST_ID,CORRELATION_ID,ACTION,RESULT,RESOURCE_TYPE,RESOURCE_ID,
             SOURCE_ENVIRONMENT,SOURCE_CHANNEL,ACTOR_TYPE,ACTOR_ID,ACTOR_ROLE,AFTER_HASH,OCCURRED_AT)
            VALUES (?,?,?,\'UC082_BATCH\',?,?,?,?,?,\'PROCESS\',?,?,?,NOW(6))',
            [$this->uuids->generate(),$actor['request_id'],$actor['correlation_id'],$result,$resourceType,$run,
             $actor['environment'],$actor['source_channel'] ?? 'CLI',$actor['actor_id'],$actor['role'],$plan['input_hash']]);
    }

    private static function json(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    private static function canonicalJson(string $json): string
    {
        // Decode objects as objects: {"0":...} must not alias a JSON list.
        $value = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
        if ($value instanceof \stdClass) unset($value->hash);
        $normalize = static function (mixed $node) use (&$normalize): mixed {
            if ($node instanceof \stdClass) {
                $members = get_object_vars($node);
                ksort($members, SORT_STRING);
                foreach ($members as &$child) $child = $normalize($child);
                unset($child);
                return (object) $members;
            }
            if (is_array($node)) foreach ($node as &$child) $child = $normalize($child);
            return $node;
        };
        return json_encode($normalize($value), JSON_THROW_ON_ERROR);
    }
}

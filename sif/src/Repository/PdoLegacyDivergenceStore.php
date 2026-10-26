<?php
declare(strict_types=1);
namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\LegacyDivergenceContract as C;

/** UC-053 namespace over the existing September ledger; no TPV schema changes. */
final class PdoLegacyDivergenceStore implements LegacyDivergenceStore
{
    public function __construct(private PDO $db, private string $environment)
    {
        if ($db->inTransaction()) throw SifException::conflict('UC-053 journal cannot join a fiscal transaction');
        $tables = ['reconciliation_run', 'reconciliation_item', 'sif_audit_event'];
        $rows = $this->query('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (?, ?, ?)', $tables)->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 3) throw SifException::conflict('UC-053 journal schema incomplete');
        foreach ($rows as $row) if (strtoupper((string) $row['ENGINE']) !== 'INNODB') {
            throw SifException::conflict('UC-053 journal requires InnoDB');
        }
    }

    public function locked(string $identity, callable $callback): mixed
    {
        if ($this->db->inTransaction()) throw SifException::conflict('UC-053 requires its own operational transaction');
        $lock = 'uc053:' . substr(hash('sha256', $identity), 0, 58);
        if ((int) $this->query('SELECT GET_LOCK(?, 0)', [$lock])->fetchColumn() !== 1) {
            throw SifException::conflict('UC-053 resource is being investigated');
        }
        try { return $callback(); }
        finally { try { $this->query('SELECT RELEASE_LOCK(?)', [$lock]); } catch (\Throwable) {} }
    }

    public function atomic(callable $callback): mixed
    {
        if ($this->db->inTransaction()) throw SifException::conflict('UC-053 cannot join another transaction');
        if (!$this->db->beginTransaction()) throw SifException::unavailable('UC-053 journal unavailable');
        try {
            $r = $callback();
            if (!$this->db->commit()) throw SifException::unavailable('UC-053 journal commit failed');
            return $r;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function item(string $uuid): ?array
    {
        $r = $this->query("SELECT i.UUID_ITEM, i.UUID_RUN, i.ITEM_TYPE, i.SOURCE_REFERENCE, i.DIFFERENCE_CODE, i.DIFFERENCE_JSON,
            i.RESOLUTION_STATUS, r.STATUS, r.RECONCILIATION_TYPE, r.SOURCE_SYSTEM, r.SUMMARY_JSON
            FROM reconciliation_item i INNER JOIN reconciliation_run r ON r.UUID_RUN=i.UUID_RUN
            WHERE i.UUID_ITEM=?" . ($this->db->inTransaction() ? ' FOR UPDATE' : ''), [$uuid])->fetch(PDO::FETCH_ASSOC);
        if (!is_array($r)) return null;
        if ($r['ITEM_TYPE'] !== 'LEGACY_IDENTITY' || $r['RECONCILIATION_TYPE'] !== 'SIF_LEGACY_IDENTITY'
            || $r['SOURCE_SYSTEM'] !== 'SIF_WEB' || $r['STATUS'] !== 'COMPLETED') {
            throw SifException::conflict('UC-053 requires an existing completed UC-082 identity item');
        }
        $meta = json_decode($r['SUMMARY_JSON'], true, 64, JSON_THROW_ON_ERROR);
        if (($meta['environment'] ?? '') !== $this->environment) throw SifException::forbidden('UC-053 item environment mismatch');
        $original = json_decode($r['DIFFERENCE_JSON'], true, 64, JSON_THROW_ON_ERROR);
        $frozenHash = $original['hash'] ?? '';
        $d = $original['evidence'] ?? [];
        $v1keys = ['source_type', 'source_id', 'uuid_factura', 'relation_type', 'diagnostic_code', 'resolution_status'];
        if (!is_array($d) || array_diff(array_keys($d), $v1keys) !== []
            || array_diff($v1keys, array_keys($d)) !== []) {
            throw SifException::conflict('UC-082 item is not a supported v1 identity; use individual items');
        }
        // MySQL JSON may reorder object members. Rebuild the frozen v1 encoder
        // order rather than hashing storage presentation; do not rewrite bytes.
        $ordered = [];
        foreach ($v1keys as $key) $ordered[$key] = $d[$key];
        $encoded = ['reference' => $original['reference'] ?? null, 'code' => $original['code'] ?? null, 'evidence' => $ordered];
        if (array_diff(array_keys($original), ['reference', 'code', 'evidence', 'hash']) !== []
            || !is_string($frozenHash) || !hash_equals($frozenHash, hash('sha256', json_encode($encoded, JSON_THROW_ON_ERROR)))) {
            throw SifException::conflict('UC-082 original item evidence is corrupt');
        }
        // The UC-082 producer persists the reference/code independently of JSON.
        // Reject inconsistent evidence instead of resolving an untrusted item.
        if (!is_string($original['reference'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $original['reference']) !== 1
            || !is_string($original['code'] ?? null)
            || ($r['SOURCE_REFERENCE'] ?? null) !== $original['reference']
            || ($r['DIFFERENCE_CODE'] ?? null) !== $original['code']
            || ($d['diagnostic_code'] ?? null) !== $original['code']) {
            throw SifException::conflict('UC-082 item columns disagree with frozen evidence');
        }
        $d = $ordered;
        $scope = [];
        if (isset($d['uuid_factura'])) $scope['invoice_uuids'] = [$d['uuid_factura']];
        if (($d['source_type'] ?? '') === 'INSCRIPCIO' && isset($d['source_id'])) $scope['enrollment_ids'] = [$d['source_id']];
        if ($scope === []) throw SifException::conflict('UC-082 scope sentinel requires its individual identity items');
        $base = ['contract' => C::VERSION, 'uuid_item' => $uuid, 'uuid_run' => $r['UUID_RUN'],
            'base_evidence_hash' => $frozenHash, 'scope' => C::scope($scope),
            'target' => array_intersect_key($d, array_flip(['source_type', 'source_id', 'uuid_factura', 'relation_type', 'line_id', 'factura_relacionada'])),
            'diagnostic' => $d, 'sequence' => 0, 'result' => 'NOT_VERIFIED',
            'resolution_status' => $r['RESOLUTION_STATUS']];
        if (($d['source_type'] ?? '') !== 'INSCRIPCIO') unset($base['target']['source_id']);
        $latest = $this->query("SELECT CHANGESET_JSON, UUID_EVENT, RESOURCE_ID, RESULT, AFTER_HASH
            FROM sif_audit_event
            WHERE RESOURCE_TYPE='UC053_ITEM' AND RESOURCE_ID=? AND RESULT IN ('RESOLVED','PENDING')
            ORDER BY ID DESC LIMIT 1", [$uuid])->fetch(PDO::FETCH_ASSOC);
        if (is_array($latest)) {
            $event = json_decode($latest['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR);
            $state = $event['item_state'] ?? null;
            if (!is_array($state) || ($state['contract'] ?? '') !== C::VERSION
                || ($state['base_evidence_hash'] ?? '') !== $frozenHash
                || ($state['resolution_status'] ?? '') !== $r['RESOLUTION_STATUS']
                || ($event['result'] ?? null) !== $r['RESOLUTION_STATUS']
                || ($event['uuid_item'] ?? null) !== $uuid
                || ($event['response']['uuid_item'] ?? null) !== $uuid
                || ($event['response']['resolution_status'] ?? null) !== $r['RESOLUTION_STATUS']) {
                throw SifException::conflict('UC-053 resolution evidence differs from the original item');
            }
            $v = $state['version'] ?? ''; unset($state['version']);
            if (!is_string($v) || !hash_equals($v, C::hash($state))
                || ($event['after_hash'] ?? null) !== $v
                || ($latest['AFTER_HASH'] ?? null) !== $v
                || ($latest['UUID_EVENT'] ?? null) !== ($event['uuid_event'] ?? null)
                || ($latest['RESOURCE_ID'] ?? null) !== $uuid
                || ($latest['RESULT'] ?? null) !== $r['RESOLUTION_STATUS']) {
                throw SifException::conflict('UC-053 resolution evidence corrupt');
            }
            // A matching self-hash is not sufficient: tie each terminal state
            // to the unchanged UC-082 scope, target and original diagnostic.
            if (($state['uuid_item'] ?? null) !== $uuid
                || ($state['uuid_run'] ?? null) !== $r['UUID_RUN']
                || !is_array($state['scope'] ?? null)
                || !is_array($state['target'] ?? null)
                || !is_array($state['diagnostic'] ?? null)
                || !hash_equals(C::hash($base['scope']), C::hash($state['scope']))
                || !hash_equals(C::hash($base['target']), C::hash($state['target']))
                || !hash_equals(C::hash($base['diagnostic']), C::hash($state['diagnostic']))) {
                throw SifException::conflict('UC-053 stored resolution target differs from frozen UC-082 evidence');
            }
            return $state + ['version' => $v];
        }
        // Never synthesize a completed UC-053 case from only a mutable status
        // field. A RESOLVED row must be backed by its immutable terminal event.
        if ($r['RESOLUTION_STATUS'] !== 'PENDING') {
            throw SifException::conflict('UC-053 item has no matching terminal evidence');
        }
        $base['version'] = C::hash($base);
        return $base;
    }

    public function receipt(string $uuid): ?array
    {
        $r = $this->query("SELECT CHANGESET_JSON FROM sif_audit_event
            WHERE UUID_EVENT=? AND RESOURCE_TYPE='UC053_ITEM'", [$uuid])->fetch(PDO::FETCH_ASSOC);
        return is_array($r) ? json_decode($r['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR) : null;
    }

    public function requested(array $event): void
    {
        $this->requireTransaction();
        $uuid = C::stableUuid($event['uuid_event'] . '|REQUESTED');
        $old = $this->receipt($uuid);
        if ($old !== null) {
            if (!hash_equals($old['fingerprint'], $event['fingerprint'])) throw SifException::conflict('UC-053 request changed during retry');
            return;
        }
        $event['uuid_event'] = $uuid;
        $event['result'] = 'REQUESTED';
        $this->audit($event);
    }

    public function finish(array $item, array $event): void
    {
        $this->requireTransaction();
        $old = $this->item($item['uuid_item']);
        if ($old === null || !hash_equals($old['version'], $event['expected_version'])) {
            throw SifException::conflict('UC-053 item changed before persistence');
        }
        $stmt = $this->query("UPDATE reconciliation_item SET
            RESOLUTION_STATUS=?, RESOLUTION_ACTION=?, RESOLVED_BY=?,
            RESOLVED_AT=CASE WHEN ?='RESOLVED' THEN NOW(6) ELSE NULL END
            WHERE UUID_ITEM=? AND ITEM_TYPE='LEGACY_IDENTITY'",
            [$item['resolution_status'], $event['action'],
             $item['resolution_status'] === 'RESOLVED' ? $event['actor']['actor_id'] : null,
             $item['resolution_status'], $item['uuid_item']]);
        $post = $this->query("SELECT RESOLUTION_STATUS, RESOLUTION_ACTION, RESOLVED_BY
            FROM reconciliation_item WHERE UUID_ITEM=? AND ITEM_TYPE='LEGACY_IDENTITY'", [$item['uuid_item']])->fetch(PDO::FETCH_ASSOC);
        $owner = $item['resolution_status'] === 'RESOLVED' ? $event['actor']['actor_id'] : null;
        if (!is_array($post) || $post['RESOLUTION_STATUS'] !== $item['resolution_status']
            || $post['RESOLUTION_ACTION'] !== $event['action'] || $post['RESOLVED_BY'] !== $owner) {
            throw SifException::unavailable('UC-053 item postcondition failed');
        }
        $this->audit($event);
    }

    private function audit(array $event): void
    {
        $a = $event['actor'];
        $this->query("INSERT INTO sif_audit_event (UUID_EVENT, REQUEST_ID, CORRELATION_ID,
            ACTION, RESULT, RESOURCE_TYPE, RESOURCE_ID, SOURCE_ENVIRONMENT, SOURCE_CHANNEL,
            ACTOR_TYPE, ACTOR_ID, ACTOR_ROLE, REASON_CODE, BEFORE_HASH, AFTER_HASH, CHANGESET_JSON, OCCURRED_AT)
            VALUES (?, ?, ?, ?, ?, 'UC053_ITEM', ?, ?, 'PRIVATE_CLI', 'OPERATOR', ?, ?, ?, ?, ?, ?, NOW(6))",
            [$event['uuid_event'], $a['request_id'], $a['correlation_id'], $event['action'],
             $event['result'], $event['uuid_item'], $this->environment, $a['actor_id'],
             implode(',', $a['roles']), $event['reason'], $event['expected_version'],
             $event['after_hash'] ?? null, C::json($event)]);
    }

    private function query(string $sql, array $args): \PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        if ($stmt === false || !$stmt->execute($args)) throw SifException::unavailable('UC-053 journal query failed');
        return $stmt;
    }

    private function requireTransaction(): void
    {
        if (!$this->db->inTransaction()) throw SifException::conflict('UC-053 journal write requires owned transaction');
    }
}

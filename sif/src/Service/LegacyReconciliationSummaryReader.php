<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacySummaryProjectionJournal;

/** Canonical UC-082/053 adapter for the unchanged UC-047 evidence classifier from PR #918. */
final class LegacyReconciliationSummaryReader
{
    public const DIFFERENCES = ['SUMMARY_VERSIONED_SCHEMA_MISSING', 'SUMMARY_VERSIONED_SCHEMA_INCOMPLETE', 'SUMMARY_VERSIONED_EVIDENCE_INCOMPLETE',
        'SUMMARY_VERSIONED_AMBIGUOUS', 'SUMMARY_VERSIONED_STATE_LOST', 'SUMMARY_VERSIONED_PROJECTION_NOT_VERIFIED',
        'SUMMARY_VERSIONED_HISTORY_MISSING', 'SUMMARY_VERSIONED_SIF_CURSOR_MISSING', 'SUMMARY_VERSIONED_REVISION_INVALID',
        'SUMMARY_VERSIONED_SIF_STATE_INVALID', 'SUMMARY_VERSIONED_CORRUPT', 'SUMMARY_VERSIONED_PROJECTION_CORRUPT',
        'SUMMARY_VERSIONED_SIF_CURSOR_CORRUPT', 'SUMMARY_VERSIONED_HISTORY_CONFLICT', 'SUMMARY_VERSIONED_SIF_CURSOR_STALE',
        'SUMMARY_VERSIONED_STALE', 'SUMMARY_VERSIONED_REVISION_CONFLICT', 'SUMMARY_VERSIONED_STATE_CONFLICT',
        'SUMMARY_VERSIONED_PROJECTION_MISSING', 'SUMMARY_VERSIONED_PROJECTION_ITEM_MISSING',
        'SUMMARY_VERSIONED_PROJECTION_ITEM_NOT_VERIFIED', 'SUMMARY_VERSIONED_PROJECTION_SCOPE_UNVERIFIED'];

    private const SIF_TABLES = ['sif_legacy_summary_projection', 'sif_legacy_summary_projection_event',
        'sif_legacy_summary_projection_item', 'sif_legacy_summary_revision'];
    private const WEB_TABLES = ['sif_legacy_summary_history', 'sif_legacy_summary_state'];
    private const STATE_KEYS = ['uuid_factura', 'source_type', 'source_id', 'version_no', 'num_visible',
        'estat_cobrament', 'snapshot_hash', 'projection_key'];
    private const ROWS = [
        'web_summary_states' => self::STATE_KEYS,
        'web_summary_history_latest' => self::STATE_KEYS,
        'sif_summary_revisions' => ['uuid_factura', 'version_no', 'snapshot_hash'],
        'sif_summary_projections' => ['projection_key', 'uuid_factura', 'uuid_payment', 'status', 'payload', 'payload_hash'],
        'sif_summary_projection_items' => ['projection_key', 'source_type', 'source_id', 'result', 'last_error_code'],
    ];

    public function __construct(private \PDO $sif, private \PDO $web) {}

    /** UC-047 is the current contract. Missing or partial schemas cannot fall back to historical notes. */
    public function schema(): array
    {
        $result = [];
        foreach ([['sif', $this->sif, self::SIF_TABLES], ['web', $this->web, self::WEB_TABLES]] as [$name, $db, $tables]) {
            $rows = $this->rows($db, 'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (' . $this->marks($tables) . ') ORDER BY TABLE_NAME', $tables);
            $result[$name] = array_map(static fn(array $r): array =>
                ['table_name' => $r['TABLE_NAME'], 'engine' => strtoupper((string) $r['ENGINE'])], $rows);
            usort($result[$name], static fn(array $a, array $b): int => $a['table_name'] <=> $b['table_name']);
        }
        return $result;
    }

    public static function schemaStatus(array $schema): string
    {
        self::shape($schema, ['sif', 'web']);
        $complete = true;
        foreach (['sif' => self::SIF_TABLES, 'web' => self::WEB_TABLES] as $side => $expected) {
            if (!is_array($schema[$side]) || !array_is_list($schema[$side])) throw SifException::conflict('Invalid summary schema evidence');
            $names = [];
            foreach ($schema[$side] as $row) {
                self::shape($row, ['table_name', 'engine']);
                if (!is_string($row['table_name']) || !in_array($row['table_name'], $expected, true)
                    || isset($names[$row['table_name']]) || !is_string($row['engine'])) {
                    throw SifException::conflict('Invalid summary schema inventory');
                }
                $names[$row['table_name']] = true;
                if ($row['engine'] !== 'INNODB') $complete = false;
            }
            if (array_keys($names) !== $expected) $complete = false;
        }
        if ($schema['sif'] === [] && $schema['web'] === []) return 'ABSENT';
        return $complete ? 'COMPLETE' : 'INCOMPLETE';
    }

    /** Reads participate in the comparator's source snapshots; no writes or transaction ownership here. */
    public function capture(int $id, array $invoices, array $schema, array $legacyMarkerCounts): array
    {
        if (!$this->sif->inTransaction() || !$this->web->inTransaction()) {
            throw SifException::conflict('Summary evidence requires both source transactions');
        }
        $status = self::schemaStatus($schema);
        $summary = ['contract' => 'UC047_VERSIONED_V1',
            'schema_status' => $status, 'schema' => $schema];
        foreach (self::ROWS as $field => $_) $summary[$field] = [];
        if ($status === 'COMPLETE') {
            $states = $this->rows($this->web, "SELECT UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, VERSION_NO,
                NUM_VISIBLE, ESTAT_COBRAMENT, SNAPSHOT_HASH, PROJECTION_KEY FROM sif_legacy_summary_state
                WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? ORDER BY UUID_FACTURA LIMIT 5001", [$id]);
            $history = $this->rows($this->web, "SELECT h.UUID_FACTURA, h.SOURCE_TYPE, h.SOURCE_ID, h.VERSION_NO,
                h.NUM_VISIBLE, h.ESTAT_COBRAMENT, h.SNAPSHOT_HASH, h.PROJECTION_KEY
                FROM sif_legacy_summary_history h
                JOIN (SELECT UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, MAX(VERSION_NO) AS LAST_VERSION
                      FROM sif_legacy_summary_history WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=?
                      GROUP BY UUID_FACTURA, SOURCE_TYPE, SOURCE_ID) latest
                  ON latest.UUID_FACTURA=h.UUID_FACTURA AND latest.SOURCE_TYPE=h.SOURCE_TYPE
                 AND latest.SOURCE_ID=h.SOURCE_ID AND latest.LAST_VERSION=h.VERSION_NO
                ORDER BY h.UUID_FACTURA LIMIT 5001", [$id]);
            $summary['web_summary_states'] = array_map(fn(array $r): array => $this->stateRow($r), $states);
            $summary['web_summary_history_latest'] = array_map(fn(array $r): array => $this->stateRow($r), $history);
            $uuids = self::invoiceIds($invoices);
            if ($uuids !== []) {
                $revisions = $this->rows($this->sif, 'SELECT UUID_FACTURA, VERSION_NO, SNAPSHOT_HASH
                    FROM sif_legacy_summary_revision WHERE UUID_FACTURA IN (' . $this->marks($uuids) . ')
                    ORDER BY UUID_FACTURA LIMIT 5001', $uuids);
                $projections = $this->rows($this->sif, 'SELECT PROJECTION_KEY, UUID_FACTURA, UUID_PAYMENT, STATUS, PAYLOAD_JSON
                    FROM sif_legacy_summary_projection WHERE UUID_FACTURA IN (' . $this->marks($uuids) . ')
                    ORDER BY PROJECTION_KEY LIMIT 5001', $uuids);
                $items = $this->rows($this->sif, "SELECT pi.PROJECTION_KEY, pi.SOURCE_TYPE, pi.SOURCE_ID, pi.RESULT, pi.LAST_ERROR_CODE
                    FROM sif_legacy_summary_projection_item pi
                    JOIN sif_legacy_summary_projection p ON p.PROJECTION_KEY=pi.PROJECTION_KEY
                    WHERE p.UUID_FACTURA IN (" . $this->marks($uuids) . ") AND pi.SOURCE_TYPE='INSCRIPCIO' AND pi.SOURCE_ID=?
                    ORDER BY pi.PROJECTION_KEY, pi.SOURCE_ID LIMIT 5001", [...$uuids, $id]);
                $summary['sif_summary_revisions'] = array_map(static fn(array $r): array =>
                    ['uuid_factura' => strtolower((string) $r['UUID_FACTURA']), 'version_no' => $r['VERSION_NO'],
                        'snapshot_hash' => $r['SNAPSHOT_HASH']], $revisions);
                $summary['sif_summary_projections'] = array_map(self::projectionRow(...), $projections);
                $summary['sif_summary_projection_items'] = array_map(static fn(array $r): array =>
                    ['projection_key' => $r['PROJECTION_KEY'], 'source_type' => $r['SOURCE_TYPE'], 'source_id' => $r['SOURCE_ID'],
                        'result' => $r['RESULT'], 'last_error_code' => $r['LAST_ERROR_CODE']], $items);
            }
        }
        [$summary['checks'], $summary['diagnostic_codes']] = self::classify($summary, $id, $invoices, $legacyMarkerCounts);
        return $summary;
    }

    /** Lock the exact SIF proof collections before the final source capture. WEB retains its own read snapshot. */
    public function lockForVerification(int $id): void
    {
        if (!$this->sif->inTransaction()) throw SifException::conflict('Summary proof locks require a transaction');
        if (self::schemaStatus($this->schema()) !== 'COMPLETE') return;
        $uuids = $this->rows($this->sif, "SELECT DISTINCT UUID_FACTURA FROM fact_rels
            WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? ORDER BY UUID_FACTURA FOR UPDATE", [$id]);
        $uuids = array_column($uuids, 'UUID_FACTURA');
        if ($uuids === []) return;
        $this->rows($this->sif, 'SELECT UUID_FACTURA FROM sif_legacy_summary_revision
            WHERE UUID_FACTURA IN (' . $this->marks($uuids) . ') FOR UPDATE', $uuids);
        $this->rows($this->sif, 'SELECT PROJECTION_KEY FROM sif_legacy_summary_projection
            WHERE UUID_FACTURA IN (' . $this->marks($uuids) . ') FOR UPDATE', $uuids);
        $this->rows($this->sif, "SELECT pi.PROJECTION_KEY FROM sif_legacy_summary_projection_item pi
            JOIN sif_legacy_summary_projection p ON p.PROJECTION_KEY=pi.PROJECTION_KEY
            WHERE p.UUID_FACTURA IN (" . $this->marks($uuids) . ") AND pi.SOURCE_TYPE='INSCRIPCIO' AND pi.SOURCE_ID=? FOR UPDATE", [...$uuids, $id]);
    }

    /** Validate persisted V3 proof independently of object-key order; never reinterpret old V2 evidence. */
    public static function validate(array $summary, int $id, array $invoices, array $legacyMarkerCounts): void
    {
        self::shape($summary, ['contract', 'schema_status', 'schema', ...array_keys(self::ROWS), 'checks', 'diagnostic_codes']);
        if (!is_array($summary['schema'])) throw SifException::conflict('Invalid structured summary evidence');
        $status = self::schemaStatus($summary['schema']);
        if ($summary['schema_status'] !== $status || $summary['contract'] !== 'UC047_VERSIONED_V1'
            || $legacyMarkerCounts !== []) {
            throw SifException::conflict('Summary evidence contract differs from installed schema');
        }
        foreach (self::ROWS as $field => $keys) {
            if (!is_array($summary[$field]) || !array_is_list($summary[$field])
                || count($summary[$field]) > 5000 || ($status !== 'COMPLETE' && $summary[$field] !== [])) {
                throw SifException::conflict('Invalid structured summary rows');
            }
            foreach ($summary[$field] as $row) {
                self::shape($row, $keys);
                foreach ($row as $key => $value) {
                    if ($field === 'sif_summary_projections' && $key === 'payload') continue;
                    if (!is_scalar($value) && $value !== null) throw SifException::conflict('Invalid structured summary value');
                }
                if ($field === 'sif_summary_projections') {
                    if (!is_string($row['payload_hash']) || preg_match('/^[a-f0-9]{64}$/D', $row['payload_hash']) !== 1
                        || ($row['payload'] !== null && (!self::validProjectionPayload($row)
                            || $row['payload_hash'] !== $row['projection_key']))) {
                        throw SifException::conflict('Invalid frozen projection scope proof');
                    }
                }
            }
        }
        [$checks, $codes] = self::classify($summary, $id, $invoices, $legacyMarkerCounts);
        if (!is_array($summary['checks']) || !is_array($summary['diagnostic_codes'])
            || LegacyReconciliationEvidence::hash($summary['checks']) !== LegacyReconciliationEvidence::hash($checks)
            || $summary['diagnostic_codes'] !== $codes) {
            throw SifException::conflict('Summary diagnostics disagree with their frozen evidence');
        }
    }

    private static function classify(array $summary, int $id, array $invoices, array $counts): array
    {
        $checks = [];
        $codes = match ($summary['schema_status']) {
            'ABSENT' => ['SUMMARY_VERSIONED_SCHEMA_MISSING'],
            'INCOMPLETE' => ['SUMMARY_VERSIONED_SCHEMA_INCOMPLETE'],
            default => [],
        };
        $seen = [];
        foreach ($invoices as $index => $invoice) {
            $uuid = strtolower((string) $invoice['UUID_FACTURA']);
            if (isset($seen[$uuid])) continue;
            $seen[$uuid] = true;
            if ($summary['schema_status'] === 'ABSENT') $issues = ['SUMMARY_VERSIONED_SCHEMA_MISSING'];
            elseif ($summary['schema_status'] === 'INCOMPLETE') $issues = ['SUMMARY_VERSIONED_SCHEMA_INCOMPLETE'];
            elseif ($summary['schema_status'] === 'COMPLETE') {
                // A group invoice may already have projected A without ever projecting B.
                // Only a hash-verified immutable payload can prove that a journal excludes B;
                // absence of B's mutable item row alone cannot prove that B was never attempted.
                $selected = $summary;
                $selected['sif_summary_projections'] = [];
                $uncertain = false;
                foreach ($summary['sif_summary_projections'] as $proof) {
                    if (($proof['uuid_factura'] ?? null) !== $uuid) continue;
                    $scope = self::projectionScope($proof, $id);
                    if ($scope === true) $selected['sif_summary_projections'][] = $proof;
                    elseif ($scope === null || self::hasSourceCheckpoint($summary, $proof['projection_key'], $id)) $uncertain = true;
                }
                $issues = $uncertain ? ['SUMMARY_VERSIONED_PROJECTION_SCOPE_UNVERIFIED']
                    : (new LegacyVersionedSummaryEvidence())->classify($selected,
                        ['num_visible' => $invoice['NUM_VISIBLE'], 'estat_cobrament' => $invoice['ESTAT_COBRAMENT']], $uuid, (string) $id);
            } else throw SifException::conflict('Unsupported current summary schema');
            $checks[] = ['uuid_factura' => $uuid, 'codes' => $issues];
            foreach ($issues as $code) $codes[] = $code === 'SUMMARY_VERSIONED_MISSING' ? 'SYNC_PENDING' : $code;
        }
        return [$checks, array_values(array_unique($codes))];
    }

    /** Unknown/corrupt payloads remain opaque; preserve a digest, never arbitrary source text. */
    private static function projectionRow(array $row): array
    {
        $raw = (string) ($row['PAYLOAD_JSON'] ?? '');
        try { $payload = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { $payload = null; }
        $proof = ['projection_key' => $row['PROJECTION_KEY'], 'uuid_factura' => strtolower((string) $row['UUID_FACTURA']),
            'uuid_payment' => isset($row['UUID_PAYMENT']) ? strtolower((string) $row['UUID_PAYMENT']) : null,
            'status' => $row['STATUS'], 'payload' => $payload, 'payload_hash' => hash('sha256', $raw)];
        if (self::validProjectionPayload($proof)) $proof['payload_hash'] = $proof['projection_key'];
        else $proof['payload'] = null;
        return $proof;
    }

    private static function projectionScope(array $proof, int $id): ?bool
    {
        if (!self::validProjectionPayload($proof)) return null;
        foreach ($proof['payload']['relations'] as $relation) {
            if ($relation['source_type'] === 'INSCRIPCIO' && $relation['source_id'] === $id) return true;
        }
        return false;
    }

    /** Same key/header identity as UC-047 Journal::load, restricted to its known nonfreeform payloads. */
    private static function validProjectionPayload(array $proof): bool
    {
        $payload = $proof['payload'] ?? null;
        if (!is_array($payload) || !in_array($payload['version'] ?? null, [1, 2], true)) return false;
        $keys = ['version', 'uuid_factura', 'uuid_payment', 'num_visible', 'estat_cobrament', 'relations'];
        if ($payload['version'] === 2) $keys = [...$keys, 'revision', 'snapshot_hash'];
        if (array_diff(array_keys($payload), $keys) !== [] || array_diff($keys, array_keys($payload)) !== []) return false;
        $uuid = '/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD';
        if (!is_string($payload['uuid_factura']) || preg_match($uuid, $payload['uuid_factura']) !== 1
            || !is_string($proof['uuid_factura'] ?? null) || strcasecmp($payload['uuid_factura'], $proof['uuid_factura']) !== 0
            || ($payload['uuid_payment'] !== null && (!is_string($payload['uuid_payment'])
                || preg_match($uuid, $payload['uuid_payment']) !== 1 || !is_string($proof['uuid_payment'] ?? null)
                || strcasecmp($payload['uuid_payment'], $proof['uuid_payment']) !== 0))
            || ($payload['uuid_payment'] === null && ($proof['uuid_payment'] ?? null) !== null)
            || !is_string($payload['num_visible']) || trim($payload['num_visible']) !== $payload['num_visible']
            || $payload['num_visible'] === '' || strlen($payload['num_visible']) > 120
            || preg_match('/[\x00-\x1F\x7F]/', $payload['num_visible'])
            || !in_array($payload['estat_cobrament'], ['PENDING', 'PARTIAL', 'PAID', 'OVERPAID', 'REFUNDED', 'PARTIALLY_REFUNDED'], true)
            || !is_array($payload['relations']) || !array_is_list($payload['relations']) || $payload['relations'] === []
            || count($payload['relations']) > 5000 || !is_string($proof['projection_key'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $proof['projection_key']) !== 1) return false;
        $seen = [];
        foreach ($payload['relations'] as $relation) {
            if (!is_array($relation) || count($relation) !== 3
                || !in_array($relation['source_type'] ?? null, ['INSCRIPCIO', 'REGAL'], true)
                || !is_int($relation['source_id'] ?? null) || $relation['source_id'] < 1
                || !array_key_exists('factura_relacionada', $relation)
                || ($relation['factura_relacionada'] !== null && (!is_int($relation['factura_relacionada']) || $relation['factura_relacionada'] < 1))) return false;
            $identity = $relation['source_type'] . ':' . $relation['source_id'];
            if (isset($seen[$identity])) return false;
            $seen[$identity] = true;
        }
        try {
            if ($payload['version'] === 2 && ((!is_int($payload['revision']) && !is_string($payload['revision']))
                || preg_match('/^[1-9][0-9]{0,17}$/D', (string) $payload['revision']) !== 1
                || !is_string($payload['snapshot_hash'])
                || !hash_equals(hash('sha256', json_encode([$payload['num_visible'], $payload['estat_cobrament']], JSON_THROW_ON_ERROR)), $payload['snapshot_hash']))) return false;
            return hash_equals($proof['projection_key'], (new LegacySummaryProjectionJournal())->key($payload));
        } catch (\JsonException) { return false; }
    }

    private static function hasSourceCheckpoint(array $summary, mixed $key, int $id): bool
    {
        foreach (['web_summary_states', 'web_summary_history_latest', 'sif_summary_projection_items'] as $field) {
            foreach ($summary[$field] as $row) {
                if (($row['projection_key'] ?? null) === $key && ($row['source_type'] ?? null) === 'INSCRIPCIO'
                    && (string) ($row['source_id'] ?? '') === (string) $id) return true;
            }
        }
        return false;
    }

    private static function invoiceIds(array $invoices): array
    {
        $ids = array_values(array_unique(array_column($invoices, 'UUID_FACTURA')));
        sort($ids, SORT_STRING);
        return $ids;
    }

    private function stateRow(array $row): array
    {
        $result = [];
        foreach (self::STATE_KEYS as $key) $result[$key] = $key === 'uuid_factura'
            ? strtolower((string) $row[strtoupper($key)]) : $row[strtoupper($key)];
        return $result;
    }

    private static function shape(mixed $value, array $keys): void
    {
        if (!is_array($value) || array_diff(array_keys($value), $keys) !== [] || array_diff($keys, array_keys($value)) !== []) {
            throw SifException::conflict('Unsupported summary evidence shape');
        }
    }

    private function marks(array $values): string { return implode(',', array_fill(0, count($values), '?')); }

    private function rows(\PDO $db, string $sql, array $parameters): array
    {
        $statement = $db->prepare($sql);
        if (!$statement || !$statement->execute($parameters)) throw SifException::unavailable('Summary evidence source unavailable');
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) > 5000) throw SifException::conflict('Summary evidence exceeds its bounded scope');
        return $rows;
    }
}

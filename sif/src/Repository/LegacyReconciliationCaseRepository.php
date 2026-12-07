<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\LegacyReconciliationEvidence;

/** Append-only UC-053 referral receipts; the reconciliation item remains authoritative. */
final class LegacyReconciliationCaseRepository
{
    public const ACTION = 'REFER_LEGACY_RECONCILIATION';

    public function receipt(\PDO $db, string $key, array $input): ?array
    {
        $rows = $this->rows($db, "SELECT UUID_EVENT, ACTION, RESULT, RESOURCE_TYPE, RESOURCE_ID,
            ACTOR_ID, REASON_CODE, SOURCE_ENVIRONMENT, SOURCE_CHANNEL, ACTOR_TYPE,
            REQUEST_ID, CORRELATION_ID, ERROR_CODE, BEFORE_HASH, AFTER_HASH, CHANGESET_JSON
            FROM sif_audit_event WHERE ACTION=?
              AND CAST(JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.command_key')) AS BINARY)=CAST(? AS BINARY)
            ORDER BY ID DESC LIMIT 2", [self::ACTION, $key]);
        if ($rows === []) return null;
        if (count($rows) !== 1) throw SifException::conflict('Ambiguous investigation receipt');
        $row = $rows[0];
        try { $body = json_decode($row['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR); }
        catch (\Throwable) { throw SifException::conflict('Invalid investigation receipt'); }
        $result = is_array($body) ? ($body['result'] ?? null) : null;
        if (!is_array($body) || ($body['contract'] ?? null) !== 'UC053-CASE-1'
            || ($body['command_key'] ?? null) !== $key
            || ($body['input_hash'] ?? null) !== LegacyReconciliationEvidence::hash($input)
            || ($body['item_evidence_hash'] ?? null) !== $input['item_evidence_hash']
            || ($row['ACTION'] ?? null) !== self::ACTION || ($row['RESULT'] ?? null) !== 'SUCCEEDED'
            || ($row['RESOURCE_TYPE'] ?? null) !== 'RECONCILIATION_ITEM'
            || ($row['RESOURCE_ID'] ?? null) !== $input['uuid_item']
            || ($row['ACTOR_ID'] ?? null) !== $input['actor_id']
            || ($row['REASON_CODE'] ?? null) !== strtoupper($input['reason'])
            || ($row['SOURCE_ENVIRONMENT'] ?? null) !== strtoupper($input['environment'])
            || !in_array($row['SOURCE_CHANNEL'] ?? null, ['CLI', 'SIF_PANEL'], true)
            || ($row['ACTOR_TYPE'] ?? null) !== ($row['SOURCE_CHANNEL'] === 'CLI' ? 'PROCESS' : 'HUMAN')
            || !is_string($row['REQUEST_ID'] ?? null) || trim($row['REQUEST_ID']) === ''
            || !is_string($row['CORRELATION_ID'] ?? null) || trim($row['CORRELATION_ID']) === ''
            || ($row['ERROR_CODE'] ?? null) !== null
            || ($row['BEFORE_HASH'] ?? null) !== $input['item_evidence_hash']
            || !is_array($result) || ($row['AFTER_HASH'] ?? null) !== LegacyReconciliationEvidence::hash($result)
            || ($result['ok'] ?? null) !== true || ($result['decision'] ?? null) !== 'REFERRED'
            || ($result['uuid_item'] ?? null) !== $input['uuid_item']
            || ($result['uuid_run'] ?? null) !== $input['uuid_run']
            || ($result['destination'] ?? null) !== $input['destination']
            || ($result['command_key'] ?? null) !== $key
            || ($result['status'] ?? null) !== 'PENDING'
            || ($result['external_reference'] ?? null) !== $input['external_reference']
            || ($result['external_reference_status'] ?? null) !== ($input['external_reference'] === null ? null : 'OPERATOR_REPORTED')
            || ($result['requires_verification'] ?? null) !== true || ($result['idempotency_reused'] ?? null) !== false
            || !is_int($result['incident_id'] ?? null) || $result['incident_id'] < 1
            || !is_string($result['uuid_incident'] ?? null)
            || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $result['uuid_incident'])) {
            throw SifException::conflict('Investigation receipt does not match its evidence');
        }
        $incident = (new IncidentRepository())->findById($db, $result['incident_id'], true);
        $incidentKey = 'UC053-CASE:' . hash('sha256', $key);
        $openingKey = 'INCIDENT|OPEN|' . hash('sha256', $incidentKey);
        $openings = $this->rows($db, 'SELECT * FROM sif_incident_action
            WHERE IDEMPOTENCY_KEY=? ORDER BY ID LIMIT 2 FOR UPDATE', [$openingKey]);
        $opening = count($openings) === 1 ? $openings[0] : [];
        try { $evidence = json_decode($opening['EVIDENCE_JSON'] ?? '', true, 64, JSON_THROW_ON_ERROR); }
        catch (\Throwable) { $evidence = null; }
        // The OPEN is immutable, even when UC-081 later changes the incident status.
        if ($incident === null || ($incident['UUID_INCIDENT'] ?? null) !== $result['uuid_incident']
            || ($incident['IDEMPOTENCY_KEY'] ?? null) !== $incidentKey
            || ($incident['RESOURCE_TYPE'] ?? null) !== 'RECONCILIATION_ITEM'
            || ($incident['RESOURCE_ID'] ?? null) !== $input['uuid_item']
            || ($incident['TIPUS_INCIDENCIA'] ?? null) !== 'LEGACY_RECONCILIATION'
            || ($opening['IDEMPOTENCY_KEY'] ?? null) !== $openingKey
            || ($opening['ACTION_TYPE'] ?? null) !== 'OPEN' || ($opening['NEW_STATUS'] ?? null) !== 'OPEN'
            || (int) ($opening['INCIDENT_ID'] ?? 0) !== $result['incident_id']
            || ($opening['ACTOR_ID'] ?? null) !== $input['actor_id']
            || ($opening['REASON_CODE'] ?? null) !== strtoupper($input['reason'])
            || !IncidentActionRepository::hasIntactPayload($opening)
            || !is_array($evidence) || ($evidence['uuid_item'] ?? null) !== $input['uuid_item']
            || ($evidence['uuid_run'] ?? null) !== $input['uuid_run']
            || ($evidence['item_evidence_hash'] ?? null) !== $input['item_evidence_hash']
            || ($evidence['destination'] ?? null) !== $input['destination']
            || ($evidence['external_reference'] ?? null) !== $input['external_reference']) {
            throw SifException::conflict('Investigation receipt lacks its incident opening evidence');
        }
        return array_replace($result, ['idempotency_reused' => true]);
    }

    public function append(\PDO $db, string $key, array $input, array $context, array $result): void
    {
        if (!$db->inTransaction()) throw SifException::conflict('Investigation requires its terminal transaction');
        (new SifAuditEventRepository())->append($db, [
            'request_id' => $context['request_id'], 'correlation_id' => $context['correlation_id'],
            'action' => self::ACTION, 'result' => 'SUCCEEDED',
            'resource_type' => 'RECONCILIATION_ITEM', 'resource_id' => $input['uuid_item'],
            'source_environment' => $input['environment'], 'source_channel' => $context['channel'],
            'actor_type' => $context['channel'] === 'CLI' ? 'PROCESS' : 'HUMAN',
            'actor_id' => $input['actor_id'], 'actor_role' => $context['actor_role'],
            'reason_code' => $input['reason'], 'before_hash' => $input['item_evidence_hash'],
            'after_hash' => LegacyReconciliationEvidence::hash($result),
            'changeset' => ['contract' => 'UC053-CASE-1', 'command_key' => $key,
                'input_hash' => LegacyReconciliationEvidence::hash($input),
                'item_evidence_hash' => $input['item_evidence_hash'], 'result' => $result],
        ]);
    }

    public function history(\PDO $db, string $uuid): array
    {
        $rows = $this->rows($db, "SELECT UUID_EVENT, ACTION, RESULT, ACTOR_ID, REASON_CODE,
            REQUEST_ID, CORRELATION_ID, BEFORE_HASH, AFTER_HASH, CHANGESET_JSON, OCCURRED_AT
            FROM sif_audit_event WHERE RESOURCE_TYPE='RECONCILIATION_ITEM' AND RESOURCE_ID=?
              AND ACTION IN (?, 'RESOLVE_LEGACY_RECONCILIATION') ORDER BY ID DESC LIMIT 51", [$uuid, self::ACTION]);
        $more = count($rows) > 50;
        $events = [];
        foreach (array_slice($rows, 0, 50) as $row) {
            try { $changes = json_decode($row['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR); }
            catch (\Throwable) { throw SifException::conflict('Investigation history is inconsistent'); }
            if (!is_array($changes) || array_is_list($changes)) throw SifException::conflict('Investigation history is inconsistent');
            $result = is_array($changes['result'] ?? null) ? $changes['result'] : [];
            if ($row['ACTION'] === self::ACTION && (($changes['contract'] ?? null) !== 'UC053-CASE-1'
                || ($row['RESULT'] ?? null) !== 'SUCCEEDED'
                || ($row['BEFORE_HASH'] ?? null) !== ($changes['item_evidence_hash'] ?? null)
                || ($row['AFTER_HASH'] ?? null) !== LegacyReconciliationEvidence::hash($result)
                || ($result['uuid_item'] ?? null) !== $uuid || ($result['decision'] ?? null) !== 'REFERRED'
                || ($result['status'] ?? null) !== 'PENDING' || ($result['requires_verification'] ?? null) !== true
                || ($result['command_key'] ?? null) !== ($changes['command_key'] ?? null)
                || ($result['external_reference_status'] ?? null) !== (isset($result['external_reference']) ? 'OPERATOR_REPORTED' : null))) {
                throw SifException::conflict('Investigation history receipt is inconsistent');
            }
            $events[] = ['uuid_event' => $row['UUID_EVENT'], 'action' => $row['ACTION'],
                'result' => $row['RESULT'], 'actor_id' => $row['ACTOR_ID'], 'reason' => $row['REASON_CODE'],
                'request_id' => $row['REQUEST_ID'], 'correlation_id' => $row['CORRELATION_ID'],
                'before_hash' => $row['BEFORE_HASH'], 'after_hash' => $row['AFTER_HASH'],
                'occurred_at' => $row['OCCURRED_AT'], 'command_key' => $changes['command_key'] ?? null,
                'destination' => $result['destination'] ?? null, 'incident_id' => $result['incident_id'] ?? null,
                'uuid_incident' => $result['uuid_incident'] ?? null,
                'external_reference' => $result['external_reference'] ?? null,
                'external_reference_status' => isset($result['external_reference']) ? 'OPERATOR_REPORTED' : null];
        }
        return ['events' => $events, 'more' => $more];
    }

    private function rows(\PDO $db, string $sql, array $values): array
    {
        $statement = $db->prepare($sql);
        if (!$statement || !$statement->execute($values)) throw SifException::unavailable('Investigation ledger unavailable');
        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }
}

<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\UuidGenerator;

/** UC-077: the queue transition, incident journal and alert event share a commit. */
final class FiscalQueueIncidentRepository
{
    public function openDetailedWithJournal(\PDO $db, array $payload, array $actor = []): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('Fiscal queue alerts require the queue transaction.');
        }
        $incident = (new IncidentRepository())->openDetailedWithJournal($db, $payload, $actor);
        // Serialize recovery on the incident as well as on the queue. Reused
        // historical incidents may predate the atomic alert-event producer.
        $locked = (new IncidentRepository())->findById($db, (int) $incident['incident_id'], true);
        if ($locked === null) {
            throw new \RuntimeException('Fiscal queue incident disappeared before alert persistence');
        }
        // FOR UPDATE is a current read under MySQL REPEATABLE READ: a second
        // caller must see an alert committed while it waited for the incident.
        $existing = $db->prepare(
            "SELECT AFTER_SNAPSHOT_JSON FROM operational_event
             WHERE OPERATION_TYPE = 'AEAT_OPERATIONAL_ALERT' AND SOURCE_TYPE = 'FISCAL_QUEUE'
               AND SOURCE_ID = ? AND REASON_CODE = ? FOR UPDATE"
        );
        $existing->execute([(string) $payload['resource_id'], (string) $payload['reason_code']]);
        $rows = $existing->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($rows as $json) {
            $snapshot = json_decode((string) $json, true);
            if (!is_array($snapshot)
                || ($snapshot['uuid_incident'] ?? null) !== $incident['uuid_incident']
                || ($snapshot['incident_id'] ?? null) !== (int) $incident['incident_id']
            ) {
                // Do not manufacture a replacement for conflicting evidence.
                throw new \RuntimeException('Existing fiscal queue alert has conflicting incident evidence');
            }
        }
        if ($rows === []) {
            (new OperationalEventRepository(new UuidGenerator()))->append($db, [
                'operation_type' => 'AEAT_OPERATIONAL_ALERT',
                'source_type' => 'FISCAL_QUEUE',
                'source_id' => (string) $payload['resource_id'],
                'uuid_factura' => $payload['uuid_factura'] ?? null,
                'fiscal_impact' => 'NONE',
                'economic_impact' => 'NONE',
                'status' => 'PENDING',
                'reason_code' => (string) $payload['reason_code'],
                'after_snapshot' => [
                    'incident_id' => $incident['incident_id'],
                    'uuid_incident' => $incident['uuid_incident'],
                    'type' => $payload['type'],
                    'delivery_status' => 'PENDING',
                ],
                'actor_type' => 'SYSTEM',
                'actor_id' => $actor['actor_id'] ?? 'sif-aeat-worker',
                'actor_role' => $actor['actor_role'] ?? 'SYSTEM',
                'source_channel' => 'AEAT_WORKER',
                'correlation_id' => (string) $payload['correlation_id'],
                'occurred_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            ]);
        }
        return $incident;
    }

    public function terminalResponse(\PDO $db, array $item, string $status, array $response = []): ?array
    {
        $requiresReview = ($response['requires_review'] ?? false) === true
            || ($response['duplicate'] ?? false) === true;
        if (!in_array($status, ['REJECTED', 'ACCEPTED_WITH_ERRORS'], true) && !$requiresReview) {
            return null;
        }
        $type = match ($status) {
            'REJECTED' => 'AEAT_REJECTED',
            'ACCEPTED_WITH_ERRORS' => 'AEAT_ACCEPTED_WITH_ERRORS',
            default => 'AEAT_RESPONSE_REVIEW',
        };
        return $this->openDetailedWithJournal($db, [
            'uuid_factura' => (string) $item['UUID_FACTURA'],
            'resource_type' => 'FISCAL_QUEUE',
            'resource_id' => (string) $item['ID'],
            'source_type' => 'AEAT_WORKER',
            'source_id' => (string) $item['ID'],
            'type' => $type,
            'message' => 'Queue ID ' . $item['ID'] . ': ' . $status . '; review preserved AEAT response',
            'severity' => $status === 'REJECTED' ? 'HIGH' : 'MEDIUM',
            'correlation_id' => 'FISCAL_QUEUE:' . $item['ID'],
            'idempotency_key' => $type . '|QUEUE:' . $item['ID'],
            'reason_code' => $type,
        ]);
    }
}

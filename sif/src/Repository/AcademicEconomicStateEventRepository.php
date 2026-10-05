<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

final class AcademicEconomicStateEventRepository
{
    public function __construct(private UuidGenerator $uuids)
    {
    }

    public function append(\PDO $db, array $event): string
    {
        foreach ([
            'enrollment_key',
            'action',
            'result',
            'economic_state_snapshot',
            'rule_version',
            'actor_type',
            'correlation_id',
            'occurred_at',
        ] as $field) {
            if (trim((string) ($event[$field] ?? '')) === '') {
                throw SifException::validation(
                    'Missing academic/economic event field: ' . $field
                );
            }
        }

        $economicSnapshot = is_array($event['economic_snapshot'] ?? null)
            ? $event['economic_snapshot']
            : ['state' => (string) $event['economic_state_snapshot']];
        $economicJson = json_encode(
            $economicSnapshot,
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_THROW_ON_ERROR
        );

        $metadataJson = null;
        if (isset($event['metadata'])) {
            if (!is_array($event['metadata'])) {
                throw SifException::validation(
                    'Academic/economic event metadata must be an array'
                );
            }
            $metadataJson = json_encode(
                $event['metadata'],
                JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_THROW_ON_ERROR
            );
        }

        $uuid = $this->uuids->generate();
        $db->prepare(
            'INSERT INTO academic_economic_state_event (
                UUID_EVENT, ENROLLMENT_KEY, UUID_OPERATION,
                PARTICIPANT_PARTY_KEY, ACTION, RESULT,
                ACADEMIC_STATE_BEFORE, ACADEMIC_STATE_AFTER,
                ACCESS_STATE_BEFORE, ACCESS_STATE_AFTER,
                ECONOMIC_STATE_SNAPSHOT, ECONOMIC_SNAPSHOT_HASH,
                RULE_VERSION, ACTOR_TYPE, ACTOR_ID,
                CORRELATION_ID, CAUSATION_ID, REASON_CODE,
                METADATA_JSON, OCCURRED_AT
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $uuid,
            (string) $event['enrollment_key'],
            $event['uuid_operation'] ?? null,
            $event['participant_party_key'] ?? null,
            strtoupper((string) $event['action']),
            strtoupper((string) $event['result']),
            $event['academic_state_before'] ?? null,
            $event['academic_state_after'] ?? null,
            $event['access_state_before'] ?? null,
            $event['access_state_after'] ?? null,
            strtoupper((string) $event['economic_state_snapshot']),
            hash('sha256', $economicJson),
            (string) $event['rule_version'],
            strtoupper((string) $event['actor_type']),
            $event['actor_id'] ?? null,
            (string) $event['correlation_id'],
            $event['causation_id'] ?? null,
            $event['reason_code'] ?? null,
            $metadataJson,
            (string) $event['occurred_at'],
        ]);

        return $uuid;
    }
}

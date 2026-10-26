<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;

/** Shared read-only proof for dedicated and common UC075 recovery. */
final class FiscalCancellationExecutionEvidence
{
    public function resolve(\PDO $db, string $approvalUuid, array $result, string $environment): array
    {
        $uuid = $result['uuid_factura'] ?? null;
        $order = $result['fiscal_order'] ?? null;
        if (!is_string($uuid) || !is_int($order) || $order < 1 || ($result['record_type'] ?? null) !== 'ANULACIO') {
            throw SifException::conflict('Cancellation execution evidence requires its canonical fiscal result');
        }
        $statement = $db->prepare('SELECT PAYLOAD_JSON, HASH_FACT, HASH_FACT_ANT FROM factura_registres
            WHERE UUID_FACTURA = ? AND FISCAL_ORDER = ? LIMIT 1');
        $statement->execute([$uuid, $order]);
        $record = $statement->fetch(\PDO::FETCH_ASSOC);
        try {
            $payload = is_array($record) ? json_decode((string) ($record['PAYLOAD_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR) : null;
        } catch (\JsonException) {
            $payload = null;
        }
        $execution = is_array($payload) ? ($payload['uc075_execution'] ?? null) : null;
        $environment = strtoupper(trim($environment));
        if (!is_array($payload) || !is_array($execution)
            || ($payload['uuid_factura'] ?? null) !== $uuid || ($payload['fiscal_order'] ?? null) !== $order
            || ($payload['record_type'] ?? null) !== 'ANULACIO'
            || ($payload['uc074_classification_event_uuid'] ?? null) !== $approvalUuid
            || ($record['HASH_FACT'] ?? null) !== ($result['hash'] ?? null)
            || !hash_equals((string) $record['HASH_FACT'], (new HashCalculator())->calculate($payload, $record['HASH_FACT_ANT'] ?? null))
            || ($execution['actor_type'] ?? null) !== 'HUMAN'
            || !is_string($execution['actor_id'] ?? null) || trim($execution['actor_id']) === ''
            || !is_string($execution['actor_role'] ?? null) || trim($execution['actor_role']) === ''
            || !is_string($execution['request_id'] ?? null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $execution['request_id']) !== 1
            || ($execution['source_environment'] ?? null) !== $environment
            || ($execution['source_channel'] ?? null) !== 'INTERNAL_API') {
            throw SifException::conflict('Cancellation immutable executor evidence is inconsistent');
        }
        $statement = $db->prepare("SELECT * FROM sif_audit_event
            WHERE ACTION = 'FISCAL_RECORD_EXECUTED' AND RESULT = 'SUCCEEDED'
              AND CAUSATION_ID = ? AND RESOURCE_TYPE = 'FACTURA_REGISTRE' AND RESOURCE_ID = ? ORDER BY ID LIMIT 2");
        $statement->execute([$approvalUuid, (string) $order]);
        $events = $statement->fetchAll(\PDO::FETCH_ASSOC);
        if ($events === []) throw SifException::unavailable('Cancellation execution audit requires reconciliation');
        if (count($events) !== 1) throw SifException::conflict('Cancellation has ambiguous execution audit evidence');
        $event = $events[0];
        try {
            $data = json_decode((string) ($event['CHANGESET_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }
        $hashes = new PayloadIdempotencyValidator();
        if (!is_array($data)
            || !is_string($event['UUID_EVENT'] ?? null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $event['UUID_EVENT']) !== 1
            || ($event['ACTOR_TYPE'] ?? null) !== $execution['actor_type']
            || ($event['ACTOR_ID'] ?? null) !== ($execution['actor_id'] ?? null)
            || ($event['ACTOR_ROLE'] ?? null) !== ($execution['actor_role'] ?? null)
            || ($event['REQUEST_ID'] ?? null) !== ($execution['request_id'] ?? null)
            || ($event['CORRELATION_ID'] ?? null) !== ($execution['request_id'] ?? null)
            || ($event['SOURCE_ENVIRONMENT'] ?? null) !== $environment
            || ($event['SOURCE_CHANNEL'] ?? null) !== 'INTERNAL_API'
            || ($data['classification_event_uuid'] ?? null) !== $approvalUuid
            || ($data['uuid_factura'] ?? null) !== $uuid || ($data['record_type'] ?? null) !== 'ANULACIO'
            || ($data['fiscal_order'] ?? null) !== $order || ($data['record_hash'] ?? null) !== $result['hash']
            || ($data['queue_idempotency_key'] ?? null) !== ($result['queue_idempotency_key'] ?? null)
            || !is_array($data['execution'] ?? null)
            || !hash_equals($hashes->calculateHash($execution), $hashes->calculateHash($data['execution']))) {
            throw SifException::conflict('Cancellation execution audit does not match its immutable fiscal result');
        }
        return array_intersect_key($event, array_flip(['UUID_EVENT', 'ACTOR_ID', 'ACTOR_ROLE', 'CORRELATION_ID']));
    }
}

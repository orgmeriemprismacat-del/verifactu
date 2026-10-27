<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\LegacySyncRepository;

/** UC-082 review and verified resolution. No fiscal or monetary producer. */
final class LegacyReconciliationWorkflow
{
    public function __construct(private \PDO $sif, private \PDO $reader,
        private array $readRoles, private array $manageRoles, private string $environment,
        private ?\Closure $writerFactory = null, private string $channel = 'SIF_PANEL')
    {
    }

    public function dispatch(array $actor, array $payload): array
    {
        $context = $this->context($actor, $payload);
        $action = $payload['action'] ?? null;
        $manage = in_array($action, ['compare', 'resolve'], true);
        $context['can_reconcile'] = $this->allowed($actor, $manage ? $this->manageRoles : $this->readRoles);
        if (in_array($action, ['preview', 'compare'], true)) {
            $ids = is_array($payload['enrollment_ids'] ?? null) ? $payload['enrollment_ids'] : [];
            $comparisonKey = is_string($payload['key'] ?? null) ? $payload['key'] : '';
            return (new LegacyReconciliationComparisonService($this->sif, $this->reader))->compare(
                $ids, $comparisonKey, $context, $action === 'preview',
                $action === 'compare' ? (is_string($payload['expected_hash'] ?? null) ? $payload['expected_hash'] : '') : null);
        }
        $gateway = new PaymentActionGateway($this->sif, new TransactionRunner($this->sif),
            new PaymentActionEventRepository(new UuidGenerator()));
        $audit = (new PaymentAuditContextFactory())->build(['env' => $this->environment], array_replace($actor, ['request_id' => $context['request_id']]),
            ['correlation_id' => $context['correlation_id']], $action === 'resolve' ? 'RESOLVE_RECONCILIATION' : 'SEARCH',
            $this->channel, $context['reason']);
        $audit['actor_type'] = $this->channel === 'CLI' ? 'PROCESS' : 'HUMAN';
        $attempt = $gateway->begin($audit);
        try {
            $this->authorize($context);
            if ($action === 'list') return $gateway->runStarted($attempt, function (): array {
                return ['ok' => true, 'runs' => $this->rows("SELECT UUID_RUN, INPUT_HASH, STATUS, STARTED_BY,
                    CORRELATION_ID, STARTED_AT, FINISHED_AT FROM reconciliation_run
                    WHERE RECONCILIATION_TYPE='SIF_LEGACY' ORDER BY ID DESC LIMIT 100")];
            });
            if ($action === 'view') {
                $uuid = $this->uuid($payload['uuid_run'] ?? null);
                return $gateway->runStarted($attempt, fn(): array => $this->view($uuid));
            }
            if ($action !== 'resolve') throw SifException::validation('Unknown reconciliation action');
            return $this->resolve($payload, $context, $gateway, $attempt);
        } catch (\Throwable $error) {
            $attempt->fail($error);
            throw $error;
        }
    }

    private function resolve(array $payload, array $context, PaymentActionGateway $gateway, PaymentActionAttempt $attempt): array
    {
        $itemId = $this->uuid($payload['uuid_item'] ?? null);
        $operation = $payload['resolution'] ?? null;
        if (!in_array($operation, ['VERIFY', 'SYNC_SUMMARY'], true)) throw SifException::validation('Unknown corrective action');
        $key = $payload['command_key'] ?? null;
        if (!is_string($key) || !preg_match('/^[A-Za-z0-9_.:-]{1,120}$/D', $key)) throw SifException::validation('Invalid command key');
        $expected = $payload['expected_hash'] ?? null;
        if (!is_string($expected) || !preg_match('/^[a-f0-9]{64}$/D', $expected)) throw SifException::validation('Missing preview fingerprint');
        $fingerprint = hash('sha256', json_encode([$itemId, $operation, $expected, $context['actor_id'], $context['reason']], JSON_THROW_ON_ERROR));
        $lock = 'uc082-item:' . $itemId;
        if ((int) $this->rows('SELECT GET_LOCK(?,5) AS acquired', [$lock])[0]['acquired'] !== 1) throw SifException::conflict('Item is busy');
        try {
            $engine = $this->rows("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='legacy_reconciliation_command'");
            if (($engine[0]['ENGINE'] ?? '') !== 'InnoDB') throw SifException::unavailable('Transactional command ledger required');
            $item = $this->item($itemId);
            $commands = $this->rows('SELECT * FROM legacy_reconciliation_command WHERE COMMAND_KEY=?', [$key]);
            if ($commands !== []) {
                if (!hash_equals($commands[0]['INPUT_HASH'], $fingerprint)) throw SifException::conflict('Command key belongs to another action');
                if ($commands[0]['STATUS'] === 'COMPLETED') {
                    return $gateway->runStarted($attempt, static fn(): array =>
                        array_replace(json_decode($commands[0]['RESULT_JSON'], true, 512, JSON_THROW_ON_ERROR), ['idempotency_reused' => true]));
                }
            }
            $id = (int) substr($item['SOURCE_REFERENCE'], strlen('INSCRIPCIO:'));
            $before = $this->preview([$id], $context);
            $entry = $before['snapshot']['enrollments'][0];
            $absent = !in_array($item['DIFFERENCE_CODE'], $entry['differences'], true);
            if ($commands === []) {
                $this->expected($payload, $before['input_hash']);
                if ($item['RESOLUTION_STATUS'] === 'RESOLVED') throw SifException::conflict('Item already resolved by another command');
                // Durable reservation precedes any independent WEB commit.
                $this->sif->prepare('INSERT INTO legacy_reconciliation_command
                    (COMMAND_KEY, UUID_ITEM, ACTION, INPUT_HASH, EXPECTED_HASH, ACTOR_ID, REQUEST_ID, CORRELATION_ID, REASON_CODE)
                    VALUES (?,?,?,?,?,?,?,?,?)')->execute([$key, $itemId, $operation, $fingerprint, $expected,
                        $context['actor_id'], $context['request_id'], $context['correlation_id'], $context['reason']]);
            } elseif (!$absent && !hash_equals($expected, $before['input_hash'])) {
                throw SifException::conflict('Pending command sources changed; review a new preview');
            }
            if ($operation === 'SYNC_SUMMARY' && !$absent) {
                if ($item['DIFFERENCE_CODE'] !== 'SYNC_PENDING') throw SifException::conflict('This difference requires its specific corrective use case');
                if ($this->writerFactory === null) throw SifException::forbidden('Separate WEB summary writer is not enabled');
                if (in_array('SOURCE_CONFLICT', $entry['differences'], true)) throw SifException::conflict('Conflicting source cannot be synchronized');
                $writer = ($this->writerFactory)();
                if (!$writer instanceof \PDO || $writer === $this->reader || $writer === $this->sif) throw SifException::conflict('Independent WEB writer required');
                $repair = new LegacySummaryRecoveryService(new LegacySyncPostCommitVerifier(new LegacySyncRepository()));
                foreach ($entry['invoices'] as $invoice) {
                    $repair->project($this->sif, $writer, [['source_type' => 'INSCRIPCIO', 'source_id' => $id,
                        'factura_relacionada' => $invoice['FACTURA_RELACIONADA'] === null ? null : (int) $invoice['FACTURA_RELACIONADA']]],
                        $invoice['UUID_FACTURA'], $invoice['NUM_VISIBLE'], $invoice['ESTAT_COBRAMENT']);
                }
            }
            $after = $this->preview([$id], $context);
            if ($after['snapshot']['enrollments'][0]['legacy'] === [] || $after['snapshot']['enrollments'][0]['invoices'] === []) {
                throw SifException::conflict('Resolution requires both verified sources');
            }
            $remaining = in_array($item['DIFFERENCE_CODE'], $after['snapshot']['enrollments'][0]['differences'], true);
            if ($remaining) throw SifException::conflict('Difference still exists; item remains pending');
            // Hold the SIF rows until the terminal commit, and re-read WEB while held.
            return $gateway->runStarted($attempt, function () use ($itemId, $key, $operation, $context, $after, $id): array {
                $locked = $this->item($itemId, true);
                $this->rows("SELECT f.UUID_FACTURA FROM fact_rels r JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA
                    WHERE r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=? FOR UPDATE", [$id]);
                $this->rows("SELECT p.UUID_PAYMENT, a.IMPORT_ASSIGNAT FROM fact_rels r
                    JOIN payment_allocation a ON a.UUID_FACTURA=r.UUID_FACTURA
                    JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
                    WHERE r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=? FOR UPDATE", [$id]);
                $this->rows("SELECT a.UUID_PAYMENT FROM payment_allocation a WHERE a.UUID_PAYMENT IN
                    (SELECT linked.UUID_PAYMENT FROM payment_allocation linked JOIN fact_rels r ON r.UUID_FACTURA=linked.UUID_FACTURA
                     WHERE r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=?) FOR UPDATE", [$id]);
                $this->rows('SELECT UUID_MOVEMENT FROM enrollment_fund_movement
                    WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? FOR UPDATE', [$id, $id]);
                $current = (new LegacyReconciliationComparisonService($this->sif, $this->reader))->captureForVerification([$id]);
                if (!hash_equals($after['input_hash'], hash('sha256', json_encode($current, JSON_THROW_ON_ERROR)))) {
                    throw SifException::conflict('Sources changed during final verification');
                }
                $this->sif->prepare("UPDATE reconciliation_item SET RESOLUTION_STATUS='RESOLVED', RESOLUTION_ACTION=?,
                    RESOLVED_BY=?, RESOLVED_AT=NOW(6) WHERE UUID_ITEM=? AND RESOLUTION_STATUS<>'RESOLVED'")
                    ->execute([$operation, $context['actor_id'], $itemId]);
                $result = ['ok' => true, 'uuid_item' => $itemId, 'status' => 'RESOLVED', 'idempotency_reused' => false,
                    'payment_audit_changeset' => ['uuid_item' => $itemId, 'command_key' => $key],
                    'after_hash' => $after['input_hash']];
                (new SifAuditEventRepository())->append($this->sif, [
                    'request_id' => $context['request_id'], 'correlation_id' => $context['correlation_id'],
                    'action' => 'RESOLVE_LEGACY_RECONCILIATION', 'result' => 'SUCCEEDED',
                    'resource_type' => 'RECONCILIATION_ITEM', 'resource_id' => $itemId,
                    'source_environment' => $this->environment, 'source_channel' => $context['channel'],
                    'actor_type' => $this->channel === 'CLI' ? 'PROCESS' : 'HUMAN', 'actor_id' => $context['actor_id'], 'reason_code' => $context['reason'],
                    'after_hash' => $after['input_hash'], 'changeset' => ['command_key' => $key, 'action' => $operation],
                ]);
                $this->sif->prepare("UPDATE legacy_reconciliation_command SET STATUS='COMPLETED', RESULT_JSON=?, UPDATED_AT=NOW(6) WHERE COMMAND_KEY=?")
                    ->execute([json_encode($result, JSON_THROW_ON_ERROR), $key]);
                return $result;
            });
        } finally {
            $this->rows('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private function preview(array $ids, array $context): array
    {
        return (new LegacyReconciliationComparisonService($this->sif, $this->reader))->compare($ids,
            'preview-' . (new UuidGenerator())->generate(), $context, true);
    }

    private function item(string $uuid, bool $lock = false): array
    {
        $rows = $this->rows("SELECT i.* FROM reconciliation_item i JOIN reconciliation_run r ON r.UUID_RUN=i.UUID_RUN
            WHERE i.UUID_ITEM=? AND r.RECONCILIATION_TYPE='SIF_LEGACY'" . ($lock ? ' FOR UPDATE' : ''), [$uuid]);
        if ($rows === [] || !preg_match('/^INSCRIPCIO:[1-9][0-9]*$/D', $rows[0]['SOURCE_REFERENCE'])) throw SifException::notFound('Reconciliation item not found');
        return $rows[0];
    }

    private function view(string $uuid): array
    {
        $runs = $this->rows("SELECT * FROM reconciliation_run WHERE UUID_RUN=? AND RECONCILIATION_TYPE='SIF_LEGACY'", [$uuid]);
        if ($runs === []) throw SifException::notFound('Reconciliation run not found');
        $items = $this->rows('SELECT * FROM reconciliation_item WHERE UUID_RUN=? ORDER BY ID', [$uuid]);
        $commands = $this->rows('SELECT c.COMMAND_KEY, c.UUID_ITEM, c.ACTION, c.EXPECTED_HASH, c.ACTOR_ID, c.REASON_CODE, c.STATUS
            FROM legacy_reconciliation_command c JOIN reconciliation_item i ON i.UUID_ITEM=c.UUID_ITEM
            WHERE i.UUID_RUN=? ORDER BY c.CREATED_AT DESC LIMIT 100', [$uuid]);
        return ['ok' => true, 'run' => $runs[0], 'items' => $items, 'commands' => $commands];
    }

    private function context(array $actor, array $payload): array
    {
        if (!is_string($actor['actor_id'] ?? null) || $actor['actor_id'] === '' || !is_array($actor['roles'] ?? null)) throw SifException::unauthorized('Missing authenticated identity');
        $request = (new UuidGenerator())->generate();
        $reason = $payload['reason'] ?? 'LEGACY_RECONCILIATION';
        if (!is_string($reason) || !preg_match('/^[A-Za-z0-9_.:-]{1,80}$/D', $reason)) throw SifException::validation('Invalid reason');
        return ['actor_id' => $actor['actor_id'], 'roles' => $actor['roles'], 'request_id' => $request,
            'correlation_id' => $request, 'environment' => $this->environment, 'channel' => $this->channel, 'reason' => $reason];
    }

    private function allowed(array $actor, array $allowed): bool
    {
        $normalize = static fn($role): string => strtoupper(trim((string) $role));
        return array_intersect(array_map($normalize, $actor['roles']), array_map($normalize, $allowed)) !== [];
    }

    private function authorize(array $context): void
    {
        if (!$context['can_reconcile']) throw SifException::forbidden('Reconciliation role is not authorized');
    }

    private function expected(array $payload, string $hash): void
    {
        if (!is_string($payload['expected_hash'] ?? null) || !hash_equals($hash, $payload['expected_hash'])) throw SifException::conflict('Preview is stale; compare the current sources again');
    }

    private function uuid(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $value)) throw SifException::validation('Invalid reconciliation UUID');
        return strtolower($value);
    }

    private function rows(string $sql, array $parameters = []): array
    {
        $stmt = $this->sif->prepare($sql);
        $stmt->execute($parameters);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
}

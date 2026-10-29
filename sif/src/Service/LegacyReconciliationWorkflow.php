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
    private const RULE = 'UC082-ENROLLMENT-2';
    private const DIFFERENCES = ['LEGACY_SOURCE_MISSING', 'SIF_SOURCE_MISSING', 'SOURCE_CONFLICT',
        'SYNC_PENDING', 'DUPLICATE_SUMMARY_MARKER', 'PAYMENT_UNVERIFIED',
        'INDIVIDUAL_ALLOCATION_UNVERIFIED', 'INDIVIDUAL_AMOUNT_MISMATCH',
        'ALLOCATION_AMOUNT_MISMATCH', 'CURRENCY_UNVERIFIED'];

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
            if ($action === 'inspect') {
                $uuid = $this->uuid($payload['uuid_item'] ?? null);
                return $gateway->runStarted($attempt, fn(): array => $this->readItemForInvestigation($uuid));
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
            if (array_key_exists('expected_item_evidence_hash', $payload)
                && (!is_string($payload['expected_item_evidence_hash'])
                    || !preg_match('/^[a-f0-9]{64}$/D', $payload['expected_item_evidence_hash'])
                    || !hash_equals($item['_frozen_identity'], $payload['expected_item_evidence_hash']))) {
                throw SifException::conflict('The reviewed reconciliation item evidence changed');
            }
            $commands = $this->rows('SELECT * FROM legacy_reconciliation_command WHERE COMMAND_KEY=?', [$key]);
            if ($commands !== []) {
                $this->assertCommand($commands[0], $item, $operation, $expected, $fingerprint, $context);
                if ($commands[0]['STATUS'] === 'COMPLETED') {
                    $receipt = $this->completedReceipt($commands[0], $item, $key);
                    return $gateway->runStarted($attempt, static fn(): array =>
                        array_replace($receipt, ['idempotency_reused' => true]));
                }
            }
            if ($item['RESOLUTION_STATUS'] !== 'PENDING') throw SifException::conflict('Item already resolved by another command');
            $id = $item['_source_id'];
            $before = $this->preview([$id], $context);
            $entry = $before['snapshot']['enrollments'][0];
            $absent = !$this->causePresent($item['DIFFERENCE_CODE'], $entry);
            if ($commands === []) {
                $this->expected($payload, $before['input_hash']);
                // Durable reservation precedes any independent WEB commit.
                $this->sif->prepare('INSERT INTO legacy_reconciliation_command
                    (COMMAND_KEY, UUID_ITEM, ACTION, INPUT_HASH, EXPECTED_HASH, ACTOR_ID, REQUEST_ID, CORRELATION_ID, REASON_CODE, RESULT_JSON)
                    VALUES (?,?,?,?,?,?,?,?,?,?)')->execute([$key, $itemId, $operation, $fingerprint, $expected,
                        $context['actor_id'], $context['request_id'], $context['correlation_id'], $context['reason'],
                        json_encode(['contract' => 'UC053-CANONICAL-RESERVATION-1', 'phase' => 'RESERVED',
                            'item_evidence_hash' => $item['_frozen_identity']], JSON_THROW_ON_ERROR)]);
            } elseif (!$absent && !hash_equals($expected, $before['input_hash'])) {
                throw SifException::conflict('Pending command sources changed; review a new preview');
            }
            if ($operation === 'SYNC_SUMMARY' && !$absent) {
                if ($item['DIFFERENCE_CODE'] !== 'SYNC_PENDING') throw SifException::conflict('This difference requires its specific corrective use case');
                if ($this->writerFactory === null) throw SifException::forbidden('Separate WEB summary writer is not enabled');
                $recoverable = $this->summaryRecoveryInvoices($entry);
                $writer = ($this->writerFactory)();
                if (!$writer instanceof \PDO || $writer === $this->reader || $writer === $this->sif) throw SifException::conflict('Independent WEB writer required');
                $repair = new LegacySummaryRecoveryService(new LegacySyncPostCommitVerifier(new LegacySyncRepository()));
                foreach ($recoverable as $invoice) {
                    $repair->project($this->sif, $writer, [['source_type' => 'INSCRIPCIO', 'source_id' => $id,
                        'factura_relacionada' => $invoice['FACTURA_RELACIONADA'] === null ? null : (int) $invoice['FACTURA_RELACIONADA']]],
                        $invoice['UUID_FACTURA'], $invoice['NUM_VISIBLE'], $invoice['ESTAT_COBRAMENT']);
                }
            }
            $after = $this->preview([$id], $context);
            if ($after['snapshot']['enrollments'][0]['legacy'] === [] || $after['snapshot']['enrollments'][0]['invoices'] === []) {
                throw SifException::conflict('Resolution requires both verified sources');
            }
            $remaining = $this->causePresent($item['DIFFERENCE_CODE'], $after['snapshot']['enrollments'][0]);
            if ($remaining) throw SifException::conflict('Difference still exists; item remains pending');
            // Hold the SIF rows until the terminal commit, and re-read WEB while held.
            return $gateway->runStarted($attempt, function () use ($itemId, $key, $operation, $context, $after, $id, $item): array {
                $locked = $this->item($itemId, true);
                // A different, individually valid item must not inherit this source verification.
                if (!hash_equals($item['_frozen_identity'], $locked['_frozen_identity'])
                    || $locked['RESOLUTION_STATUS'] !== $item['RESOLUTION_STATUS']) {
                    throw SifException::conflict('Reconciliation evidence changed during verification');
                }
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
                if (($after['snapshot']['rule_version'] ?? null) === 'UC082-ENROLLMENT-3') {
                    (new LegacyReconciliationDetailReader($this->sif, $this->reader))->lockForVerification($id);
                    (new LegacyReconciliationSummaryReader($this->sif, $this->reader))->lockForVerification($id);
                }
                $current = (new LegacyReconciliationComparisonService($this->sif, $this->reader))->captureForVerification([$id]);
                if (!hash_equals($after['input_hash'], $this->sourceHash($current))) {
                    throw SifException::conflict('Sources changed during final verification');
                }
                $this->sif->prepare("UPDATE reconciliation_item SET RESOLUTION_STATUS='RESOLVED', RESOLUTION_ACTION=?,
                    RESOLVED_BY=?, RESOLVED_AT=NOW(6) WHERE UUID_ITEM=? AND RESOLUTION_STATUS<>'RESOLVED'")
                    ->execute([$operation, $context['actor_id'], $itemId]);
                $result = ['ok' => true, 'uuid_item' => $itemId, 'status' => 'RESOLVED', 'idempotency_reused' => false,
                    'payment_audit_changeset' => ['uuid_item' => $itemId, 'command_key' => $key],
                    'after_hash' => $after['input_hash'], 'item_evidence_hash' => $item['_frozen_identity']];
                (new SifAuditEventRepository())->append($this->sif, [
                    'request_id' => $context['request_id'], 'correlation_id' => $context['correlation_id'],
                    'action' => 'RESOLVE_LEGACY_RECONCILIATION', 'result' => 'SUCCEEDED',
                    'resource_type' => 'RECONCILIATION_ITEM', 'resource_id' => $itemId,
                    'source_environment' => $this->environment, 'source_channel' => $context['channel'],
                    'actor_type' => $this->channel === 'CLI' ? 'PROCESS' : 'HUMAN', 'actor_id' => $context['actor_id'], 'reason_code' => $context['reason'],
                    'after_hash' => $after['input_hash'], 'changeset' => ['command_key' => $key, 'action' => $operation,
                        'item_evidence_hash' => $item['_frozen_identity']],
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

    /**
     * Internal read model for an already authorized, audited consumer.
     * The public dispatch('inspect') owns its read-role/gateway checks; callers
     * composing an incident commit supply that boundary and their active transaction.
     */
    public function readItemForInvestigation(string $uuid, bool $lock = false): array
    {
        if ($lock && !$this->sif->inTransaction()) throw SifException::conflict('Locked investigation requires a SIF transaction');
        $item = $this->item($this->uuid($uuid), $lock);
        return ['ok' => true, 'item' => [
            'uuid_item' => $item['UUID_ITEM'], 'uuid_run' => $item['UUID_RUN'], 'source_id' => $item['_source_id'],
            'source_reference' => $item['SOURCE_REFERENCE'], 'rule_version' => $item['_rule_version'],
            'difference_code' => $item['DIFFERENCE_CODE'], 'resolution_status' => $item['RESOLUTION_STATUS'],
            'resolution_action' => $item['RESOLUTION_ACTION'], 'resolved_by' => $item['RESOLVED_BY'],
            'resolved_at' => $item['RESOLVED_AT'], 'item_evidence_hash' => $item['_frozen_identity'],
        ], 'frozen' => ['rule_version' => $item['_rule_version'], 'capture_window_utc' => $item['_capture_window'],
            'entry' => $item['_selected_entry']]];
    }

    private function item(string $uuid, bool $lock = false): array
    {
        $rows = $this->rows("SELECT i.*, r.RECONCILIATION_TYPE AS RUN_RECONCILIATION_TYPE,
            r.SOURCE_SYSTEM AS RUN_SOURCE_SYSTEM, r.STATUS AS RUN_STATUS,
            r.INPUT_HASH AS RUN_INPUT_HASH, r.SUMMARY_JSON AS RUN_SUMMARY_JSON
            FROM reconciliation_item i JOIN reconciliation_run r ON r.UUID_RUN=i.UUID_RUN
            WHERE i.UUID_ITEM=? AND r.RECONCILIATION_TYPE='SIF_LEGACY'" . ($lock ? ' FOR UPDATE' : ''), [$uuid]);
        if (count($rows) !== 1) throw SifException::notFound('Reconciliation item not found');
        return $this->verifiedItem($rows[0], $uuid);
    }

    /** Accept only evidence emitted by the canonical enrollment comparator, never another UC's ledger. */
    private function verifiedItem(array $item, string $uuid): array
    {
        if (($item['UUID_ITEM'] ?? null) !== $uuid
            || !is_string($item['UUID_RUN'] ?? null)
            || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $item['UUID_RUN'])
            || ($item['RUN_RECONCILIATION_TYPE'] ?? null) !== 'SIF_LEGACY'
            || ($item['RUN_SOURCE_SYSTEM'] ?? null) !== 'WEB' || ($item['RUN_STATUS'] ?? null) !== 'COMPLETED'
            || ($item['ITEM_TYPE'] ?? null) !== 'LEGACY_ENROLLMENT' || ($item['RESULT'] ?? null) !== 'PENDING'
            || ($item['UUID_FACTURA'] ?? null) !== null || ($item['UUID_PAYMENT'] ?? null) !== null
            || !is_string($item['DIFFERENCE_CODE'] ?? null)
            || !in_array($item['RESOLUTION_STATUS'] ?? null, ['PENDING', 'RESOLVED'], true)) {
            throw SifException::conflict('Unsupported reconciliation item contract');
        }
        if (($item['RESOLUTION_STATUS'] === 'PENDING' && (($item['RESOLUTION_ACTION'] ?? null) !== 'REVIEW_SOURCE'
                || ($item['RESOLVED_BY'] ?? null) !== null || ($item['RESOLVED_AT'] ?? null) !== null))
            || ($item['RESOLUTION_STATUS'] === 'RESOLVED' && (!in_array($item['RESOLUTION_ACTION'] ?? null, ['VERIFY', 'SYNC_SUMMARY'], true)
                || !is_string($item['RESOLVED_BY'] ?? null) || $item['RESOLVED_BY'] === ''
                || !is_string($item['RESOLVED_AT'] ?? null) || $item['RESOLVED_AT'] === ''))) {
            throw SifException::conflict('Inconsistent reconciliation resolution state');
        }
        $summary = $this->ordered($this->jsonObject($item['RUN_SUMMARY_JSON'] ?? null),
            ['rule_version', 'scope', 'input_hash', 'capture_window_utc', 'snapshot', 'enrollments', 'differences']);
        $evidence = $this->ordered($this->jsonObject($item['DIFFERENCE_JSON'] ?? null),
            ['source_id', 'rule_version', 'snapshot_hash', 'invoice_uuids']);
        $snapshot = $this->ordered($summary['snapshot'], ['rule_version', 'scope', 'enrollments']);
        $rule = $summary['rule_version'];
        $v3 = $rule === 'UC082-ENROLLMENT-3';
        if ((!$v3 && $rule !== self::RULE) || !$this->supportedDifference($item['DIFFERENCE_CODE'], $v3)
            || $evidence['rule_version'] !== $rule || $snapshot['rule_version'] !== $rule
            || !is_int($evidence['source_id']) || $evidence['source_id'] <= 0
            || ($item['SOURCE_REFERENCE'] ?? null) !== 'INSCRIPCIO:' . $evidence['source_id']
            || !is_array($snapshot['scope']) || !array_is_list($snapshot['scope'])
            || count($snapshot['scope']) < 1 || count($snapshot['scope']) > 500
            || $summary['scope'] !== $snapshot['scope']
            || !is_array($snapshot['enrollments']) || !array_is_list($snapshot['enrollments'])
            || count($snapshot['enrollments']) !== count($snapshot['scope'])
            || $summary['enrollments'] !== count($snapshot['scope'])) {
            throw SifException::conflict('Inconsistent reconciliation evidence scope');
        }
        $selected = null;
        $previousId = 0;
        $differences = 0;
        foreach ($snapshot['enrollments'] as $index => $raw) {
            $entry = $this->ordered($raw, $v3
                ? ['id', 'legacy', 'invoices', 'payments', 'funds', 'available_amount', 'differences', 'summary', 'detail']
                : ['id', 'legacy', 'invoices', 'payments', 'funds', 'available_amount', 'differences']);
            if (!is_int($entry['id']) || $entry['id'] <= $previousId || $entry['id'] !== $snapshot['scope'][$index]
                || !is_array($entry['differences']) || !array_is_list($entry['differences'])
                || count(array_unique($entry['differences'], SORT_REGULAR)) !== count($entry['differences'])) {
                throw SifException::conflict('Inconsistent reconciliation snapshot');
            }
            foreach ($entry['differences'] as $code) {
                if (!is_string($code) || !$this->supportedDifference($code, $v3)) throw SifException::conflict('Unsupported reconciliation difference');
            }
            // MySQL JSON may reorder object keys. Restore the writer's field order
            // before checking its existing hashes; do not change historical digests.
            foreach ([
                'legacy' => ['ID', 'IDPAG', 'FACTURA_RELACIONADA', 'A_PAGAR', 'PAGAMENT', 'OBSERVACIONS'],
                'invoices' => ['UUID_FACTURA', 'NUM_VISIBLE', 'ESTAT_COBRAMENT', 'IDPAG', 'FACTURA_RELACIONADA'],
                'payments' => ['UUID_PAYMENT', 'IDPAG', 'DS_ORDER', 'IMPORT', 'ESTAT', 'TIPUS_MOVIMENT',
                    'UUID_FACTURA', 'IMPORT_ASSIGNAT', 'TOTAL_ALLOCATED'],
                'funds' => ['UUID_MOVEMENT', 'MOVEMENT_TYPE', 'ID_INSC_ORIGEN', 'ID_INSC_DESTI',
                    'IMPORT', 'CURRENCY', 'REVERSES_UUID_MOVEMENT'],
            ] as $field => $keys) {
                if (!is_array($entry[$field]) || !array_is_list($entry[$field])) throw SifException::conflict('Invalid reconciliation snapshot rows');
                $entry[$field] = array_map(fn($row): array => $this->ordered($row, $keys), $entry[$field]);
            }
            if ($v3) {
                if (!is_array($entry['summary']) || !is_array($entry['detail'])) throw SifException::conflict('Missing V3 investigation evidence');
                $counts = $entry['legacy'][0]['OBSERVACIONS'] ?? [];
                if (!is_array($counts) || !array_is_list($counts)) throw SifException::conflict('Invalid minimized legacy summary');
                LegacyReconciliationSummaryReader::validate($entry['summary'], $entry['id'], $entry['invoices'], $counts);
                LegacyReconciliationDetailReader::validate($entry['detail'], $entry['id']);
                $this->assertV3SourceAgreement($entry);
                $diagnostics = array_values(array_unique([...$entry['summary']['diagnostic_codes'], ...$entry['detail']['diagnostic_codes']]));
                if (array_diff($diagnostics, $entry['differences']) !== []) throw SifException::conflict('V3 investigation diagnostics were omitted');
                foreach ($entry['differences'] as $code) {
                    if ((!in_array($code, self::DIFFERENCES, true) || in_array($code, ['SYNC_PENDING', 'DUPLICATE_SUMMARY_MARKER'], true))
                        && !in_array($code, $diagnostics, true)) throw SifException::conflict('V3 difference lacks its diagnostic evidence');
                }
            }
            $snapshot['enrollments'][$index] = $entry;
            $previousId = $entry['id'];
            $differences += count($entry['differences']);
            if ($entry['id'] === $evidence['source_id']) $selected = $entry;
        }
        $snapshotHash = $this->sourceHash($snapshot);
        if ($selected === null || $summary['differences'] !== $differences
            || ($item['RUN_INPUT_HASH'] ?? null) !== $snapshotHash || $summary['input_hash'] !== $snapshotHash
            || $evidence['snapshot_hash'] !== ($v3 ? LegacyReconciliationEvidence::hash($selected) : hash('sha256', json_encode($selected, JSON_THROW_ON_ERROR)))
            || $evidence['invoice_uuids'] !== array_column($selected['invoices'], 'UUID_FACTURA')
            || !in_array($item['DIFFERENCE_CODE'], $selected['differences'], true)) {
            throw SifException::conflict('Reconciliation item is not bound to its frozen snapshot');
        }
        $summary['snapshot'] = $snapshot;
        $item['_source_id'] = $evidence['source_id'];
        $identity = [$item['UUID_ITEM'], $item['UUID_RUN'], $item['SOURCE_REFERENCE'], $item['DIFFERENCE_CODE'], $summary, $evidence];
        $item['_frozen_identity'] = $v3 ? LegacyReconciliationEvidence::hash($identity) : hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR));
        $item['_rule_version'] = $rule;
        $item['_capture_window'] = $summary['capture_window_utc'];
        $item['_selected_entry'] = $selected;
        return $item;
    }

    private function supportedDifference(string $code, bool $v3): bool
    {
        return in_array($code, self::DIFFERENCES, true) || ($v3 && (in_array($code, LegacyReconciliationSummaryReader::DIFFERENCES, true)
            || in_array($code, LegacyReconciliationDetailReader::DIFFERENCES, true)));
    }

    private function assertV3SourceAgreement(array $entry): void
    {
        $detail = $entry['detail'];
        if ($detail['sources']['web_enrollment_present'] !== ($entry['legacy'] !== []) || count($entry['legacy']) > 1) {
            throw SifException::conflict('V3 source presence disagrees across evidence');
        }
        if ($entry['legacy'] !== []) {
            $legacy = $entry['legacy'][0];
            if ((string) $legacy['ID'] !== (string) $entry['id']) throw SifException::conflict('V3 legacy source identity changed');
            foreach (['IDPAG' => 'idpag', 'FACTURA_RELACIONADA' => 'factura_relacionada'] as $column => $field) {
                $reference = in_array($legacy[$column], [null, '', 0, '0'], true) ? null : (string) $legacy[$column];
                if ($reference !== $detail['legacy'][$field]) throw SifException::conflict('V3 source references disagree');
            }
            foreach (['A_PAGAR' => 'due_amount', 'PAGAMENT' => 'paid_amount'] as $column => $field) {
                try { $amount = \Prisma\Sif\Domain\DecimalAmount::normalize($legacy[$column]); }
                catch (\InvalidArgumentException) { throw SifException::conflict('V3 source money is malformed'); }
                if ($amount !== $detail['legacy'][$field]) throw SifException::conflict('V3 source amounts disagree');
            }
        }
        $fiscal = [];
        foreach ($detail['invoices'] as $invoice) if ($invoice['economic_scope'] !== 'MISSING') $fiscal[$invoice['uuid_factura']] = $invoice;
        $seen = [];
        foreach ($entry['invoices'] as $invoice) {
            $uuid = strtolower((string) $invoice['UUID_FACTURA']);
            if (!isset($fiscal[$uuid]) || $fiscal[$uuid]['num_visible'] !== $invoice['NUM_VISIBLE']
                || $fiscal[$uuid]['estat_cobrament'] !== $invoice['ESTAT_COBRAMENT']) {
                throw SifException::conflict('V3 fiscal identity disagrees across evidence');
            }
            $seen[$uuid] = true;
        }
        if (count($seen) !== count($fiscal)) throw SifException::conflict('V3 fiscal scope differs across evidence');
    }

    private function sourceHash(array $snapshot): string
    {
        return ($snapshot['rule_version'] ?? null) === 'UC082-ENROLLMENT-3'
            ? LegacyReconciliationEvidence::hash($snapshot) : hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }

    /** A renamed summary defect is still pending; a V2 note cannot close a broken V3 structured state. */
    private function causePresent(string $code, array $entry): bool
    {
        if (isset($entry['summary']) && (in_array($code, ['SYNC_PENDING', 'DUPLICATE_SUMMARY_MARKER'], true)
            || str_starts_with($code, 'SUMMARY_VERSIONED_'))) {
            return $entry['summary']['diagnostic_codes'] !== [];
        }
        return in_array($code, $entry['differences'], true);
    }

    private function summaryRecoveryInvoices(array $entry): array
    {
        if ($entry['legacy'] === [] || $entry['invoices'] === [] || array_intersect($entry['differences'],
            ['SOURCE_CONFLICT', 'SIF_RELATION_INVALID', 'SIF_RELATION_AMBIGUOUS', 'SIF_INVOICE_MISSING']) !== []) {
            throw SifException::conflict('Unverified source identity cannot be synchronized');
        }
        $summary = $entry['summary'] ?? null;
        if (!is_array($summary)) throw SifException::conflict('A current V3 summary preview is required for recovery');
        if ($summary['schema_status'] !== 'COMPLETE' || $summary['diagnostic_codes'] !== ['SYNC_PENDING']) {
            throw SifException::conflict('Summary history or journal requires its UC-047 recovery workflow');
        }
        $targets = [];
        foreach ($summary['checks'] as $check) {
            if ($check['codes'] === []) continue;
            if (!in_array($check['codes'], [['SYNC_PENDING'], ['SUMMARY_VERSIONED_MISSING']], true)) {
                throw SifException::conflict('Existing summary projection cannot be restarted by reconciliation');
            }
            $targets[$check['uuid_factura']] = true;
        }
        $invoices = [];
        foreach ($entry['invoices'] as $invoice) {
            $uuid = strtolower($invoice['UUID_FACTURA']);
            if (isset($targets[$uuid])) { $invoices[] = $invoice; unset($targets[$uuid]); }
        }
        if ($invoices === [] || $targets !== []) throw SifException::conflict('Summary recovery has no verified invoice target');
        return $invoices;
    }

    private function assertCommand(array $command, array $item, string $operation, string $expected,
        string $fingerprint, array $context): void
    {
        if (($command['INPUT_HASH'] ?? null) !== $fingerprint || ($command['UUID_ITEM'] ?? null) !== $item['UUID_ITEM']
            || ($command['ACTION'] ?? null) !== $operation || ($command['EXPECTED_HASH'] ?? null) !== $expected
            || ($command['ACTOR_ID'] ?? null) !== $context['actor_id'] || ($command['REASON_CODE'] ?? null) !== $context['reason']
            || !in_array($command['STATUS'] ?? null, ['PENDING', 'COMPLETED'], true)) {
            throw SifException::conflict('Command key belongs to another action');
        }
        if ($command['STATUS'] === 'PENDING') {
            // Old PENDING rows did not preserve an item anchor. They remain evidence
            // of an attempt, but cannot safely authorize a new source read or repair.
            if (($command['RESULT_JSON'] ?? null) === null) {
                throw SifException::conflict('Pending command has no frozen evidence; create a new preview and command_key');
            }
            $reservation = $this->ordered($this->jsonObject($command['RESULT_JSON']), ['contract', 'phase', 'item_evidence_hash']);
            if ($reservation !== ['contract' => 'UC053-CANONICAL-RESERVATION-1', 'phase' => 'RESERVED',
                'item_evidence_hash' => $item['_frozen_identity']]) {
                throw SifException::conflict('Pending command evidence no longer matches its reserved item');
            }
        }
    }

    private function completedReceipt(array $command, array $item, string $key): array
    {
        $result = $this->jsonObject($command['RESULT_JSON'] ?? null);
        $changes = $this->ordered($result['payment_audit_changeset'] ?? null, ['uuid_item', 'command_key']);
        if (($result['ok'] ?? null) !== true || ($result['status'] ?? null) !== 'RESOLVED'
            || ($result['uuid_item'] ?? null) !== $item['UUID_ITEM'] || ($result['idempotency_reused'] ?? null) !== false
            || $changes !== ['uuid_item' => $item['UUID_ITEM'], 'command_key' => $key]
            || !is_string($result['after_hash'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $result['after_hash'])
            || $item['RESOLUTION_STATUS'] !== 'RESOLVED' || $item['RESOLUTION_ACTION'] !== $command['ACTION']
            || $item['RESOLVED_BY'] !== $command['ACTOR_ID']
            || (array_key_exists('item_evidence_hash', $result) && $result['item_evidence_hash'] !== $item['_frozen_identity'])) {
            throw SifException::conflict('Completed reconciliation receipt is inconsistent');
        }
        // Older completed receipts have no item_evidence_hash. Their unchanged
        // command fingerprint, frozen item/run and committed terminal are still verified.
        $events = $this->rows("SELECT ACTION, RESULT, RESOURCE_TYPE, RESOURCE_ID, SOURCE_ENVIRONMENT,
            SOURCE_CHANNEL, ACTOR_TYPE, ACTOR_ID, REASON_CODE, AFTER_HASH, CHANGESET_JSON, ERROR_CODE,
            REQUEST_ID, CORRELATION_ID FROM sif_audit_event
            WHERE RESOURCE_TYPE='RECONCILIATION_ITEM' AND RESOURCE_ID=? AND ACTION='RESOLVE_LEGACY_RECONCILIATION'
              AND CAST(JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON, '$.command_key')) AS BINARY)=CAST(? AS BINARY)
            ORDER BY ID DESC LIMIT 2", [$item['UUID_ITEM'], $key]);
        if (count($events) !== 1) throw SifException::conflict('Completed reconciliation lacks one committed terminal audit');
        $event = $events[0];
        $eventChanges = $this->jsonObject($event['CHANGESET_JSON'] ?? null);
        $anchored = array_key_exists('item_evidence_hash', $eventChanges);
        $eventChanges = $this->ordered($eventChanges, $anchored ? ['command_key', 'action', 'item_evidence_hash'] : ['command_key', 'action']);
        if (($event['ACTION'] ?? null) !== 'RESOLVE_LEGACY_RECONCILIATION' || ($event['RESULT'] ?? null) !== 'SUCCEEDED'
            || ($event['RESOURCE_TYPE'] ?? null) !== 'RECONCILIATION_ITEM' || ($event['RESOURCE_ID'] ?? null) !== $item['UUID_ITEM']
            || ($event['ACTOR_ID'] ?? null) !== trim($command['ACTOR_ID'])
            || ($event['REASON_CODE'] ?? null) !== strtoupper(trim($command['REASON_CODE']))
            || ($event['SOURCE_ENVIRONMENT'] ?? null) !== strtoupper($this->environment)
            || !in_array($event['SOURCE_CHANNEL'] ?? null, ['CLI', 'SIF_PANEL'], true)
            || ($event['ACTOR_TYPE'] ?? null) !== ($event['SOURCE_CHANNEL'] === 'CLI' ? 'PROCESS' : 'HUMAN')
            || ($event['AFTER_HASH'] ?? null) !== $result['after_hash'] || ($event['ERROR_CODE'] ?? null) !== null
            || !is_string($event['REQUEST_ID'] ?? null) || trim($event['REQUEST_ID']) === ''
            || !is_string($event['CORRELATION_ID'] ?? null) || trim($event['CORRELATION_ID']) === ''
            || $eventChanges['command_key'] !== $key || $eventChanges['action'] !== $command['ACTION']
            || $anchored !== array_key_exists('item_evidence_hash', $result)
            || ($anchored && $eventChanges['item_evidence_hash'] !== $item['_frozen_identity'])) {
            throw SifException::conflict('Completed reconciliation receipt disagrees with its terminal audit');
        }
        return $result;
    }

    private function jsonObject(mixed $value): array
    {
        try { $decoded = is_string($value) ? json_decode($value, true, 512, JSON_THROW_ON_ERROR) : null; }
        catch (\JsonException) { throw SifException::conflict('Invalid persisted reconciliation evidence'); }
        if (!is_array($decoded) || array_is_list($decoded)) throw SifException::conflict('Missing persisted reconciliation evidence');
        return $decoded;
    }

    private function ordered(mixed $value, array $keys): array
    {
        if (!is_array($value) || count($value) !== count($keys) || array_diff($keys, array_keys($value)) !== []) {
            throw SifException::conflict('Unsupported reconciliation evidence shape');
        }
        $ordered = [];
        foreach ($keys as $key) $ordered[$key] = $value[$key];
        return $ordered;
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

<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyDivergenceStore;

/** Per-item UC-053 coordination. Does not issue fiscal/economic operations. */
final class SifLegacyReconciliationService
{
    public function __construct(
        private LegacyDivergenceSource $source,
        private LegacyDivergenceStore $store,
        private array $readRoles,
        private array $resolveRoles,
        private ?\Closure $recoverSummary = null,
        private LegacyDivergenceSnapshotInspector $inspector = new LegacyDivergenceSnapshotInspector()
    ) {}

    public function preview(array $scope, array $actor): array
    {
        LegacyDivergenceContract::authorize($actor, $this->readRoles);
        $scope = LegacyDivergenceContract::scope($scope);
        $read = $this->read($scope);
        return ['read_only' => true, 'state_hash' => $read['state_hash']]
            + $this->inspector->inspect($read['snapshot']);
    }

    public function inspect(string $uuid, array $actor): array
    {
        LegacyDivergenceContract::authorize($actor, $this->readRoles);
        return $this->find(LegacyDivergenceContract::uuid($uuid));
    }

    public function resolve(string $uuid, string $expectedVersion, string $action, string $reason, array $actor): array
    {
        $actor = LegacyDivergenceContract::authorize($actor, $this->resolveRoles);
        $uuid = LegacyDivergenceContract::uuid($uuid);
        if (!preg_match('/^[a-f0-9]{64}$/D', $expectedVersion)
            || !in_array($action, ['RECHECK', 'RECOVER_SUMMARY'], true)) throw SifException::validation('Invalid UC-053 resolution command');
        $reason = LegacyDivergenceContract::token($reason, 80);
        $fingerprint = LegacyDivergenceContract::hash(['uuid_item' => $uuid, 'expected_version' => $expectedVersion,
            'action' => $action, 'reason' => $reason, 'actor' => $actor['actor_id'],
            'correlation_id' => $actor['correlation_id']]);
        $eventId = LegacyDivergenceContract::stableUuid('RESOLVE|' . $uuid . '|' . $actor['request_id']);
        return $this->store->locked('ITEM|' . $uuid, function () use ($uuid, $expectedVersion, $action, $reason, $actor, $fingerprint, $eventId): array {
            $oldReceipt = $this->store->receipt($eventId);
            if ($oldReceipt !== null) {
                // A replay is historical evidence, not an implicit new read.
                // Validate the complete terminal envelope before returning it:
                // JSON can be internally forged without changing the request ID.
                $response = $oldReceipt['response'] ?? null;
                $state = $oldReceipt['item_state'] ?? null;
                $stateVersion = is_array($state) ? ($state['version'] ?? null) : null;
                if (is_array($state)) unset($state['version']);
                if (!is_string($oldReceipt['fingerprint'] ?? null)
                    || !hash_equals($oldReceipt['fingerprint'], $fingerprint)
                    || ($oldReceipt['uuid_item'] ?? null) !== $uuid
                    || ($oldReceipt['uuid_event'] ?? null) !== $eventId
                    || ($oldReceipt['expected_version'] ?? null) !== $expectedVersion
                    || ($oldReceipt['action'] ?? null) !== $action
                    || ($oldReceipt['reason'] ?? null) !== $reason
                    || ($oldReceipt['actor']['actor_id'] ?? null) !== $actor['actor_id']
                    || ($oldReceipt['actor']['request_id'] ?? null) !== $actor['request_id']
                    || ($oldReceipt['actor']['correlation_id'] ?? null) !== $actor['correlation_id']
                    || !in_array(($oldReceipt['result'] ?? null), ['RESOLVED', 'PENDING'], true)
                    || !is_array($response)
                    || ($response['uuid_item'] ?? null) !== $uuid
                    || ($response['resolution_status'] ?? null) !== $oldReceipt['result']
                    || !is_array($state)
                    || !is_string($stateVersion)
                    || !preg_match('/^[a-f0-9]{64}$/D', $stateVersion)
                    || !hash_equals($stateVersion, LegacyDivergenceContract::hash($state))
                    || ($state['uuid_item'] ?? null) !== $uuid
                    || ($state['resolution_status'] ?? null) !== $oldReceipt['result']
                    || ($response['version'] ?? null) !== $stateVersion
                    || !is_string($response['version'] ?? null)
                    || ($oldReceipt['after_hash'] ?? null) !== $response['version']) {
                    throw SifException::conflict('UC-053 terminal receipt does not match the original command');
                }
                // An internally rehashed receipt must still belong to the
                // frozen UC-082 item. Read the SIF item, never WEB, and do
                // not compare with the newer mutable resolution status:
                // historical receipts remain reusable after later rechecks.
                $current = $this->find($uuid);
                if (($state['contract'] ?? null) !== ($current['contract'] ?? null)
                    || ($state['uuid_run'] ?? null) !== ($current['uuid_run'] ?? null)
                    || !is_string($state['base_evidence_hash'] ?? null)
                    || !hash_equals($state['base_evidence_hash'], (string) ($current['base_evidence_hash'] ?? ''))
                    || !is_array($state['scope'] ?? null)
                    || !is_array($state['target'] ?? null)
                    || !is_array($state['diagnostic'] ?? null)
                    || LegacyDivergenceContract::hash($state['scope']) !== LegacyDivergenceContract::hash($current['scope'])
                    || LegacyDivergenceContract::hash($state['target']) !== LegacyDivergenceContract::hash($current['target'])
                    || LegacyDivergenceContract::hash($state['diagnostic']) !== LegacyDivergenceContract::hash($current['diagnostic'])) {
                    throw SifException::conflict('UC-053 replay is not anchored to the frozen UC-082 item');
                }
                return $response + ['idempotency_reused' => true];
            }
            $item = $this->find($uuid);
            if (!hash_equals($item['version'], $expectedVersion)) throw SifException::conflict('UC-053 item version changed');
            $event = ['uuid_event' => $eventId, 'uuid_item' => $uuid, 'expected_version' => $expectedVersion,
                'action' => $action, 'reason' => $reason, 'actor' => $actor, 'fingerprint' => $fingerprint];
            // Durable intent before reading or mutating WEB. SQL commit failure
            // must prevent a call to any recovery adapter.
            $this->store->atomic(fn() => $this->store->requested($event));
            $first = $this->read($item['scope']);
            $before = $this->matching($first, $item['target']);
            $repairOk = true;
            $repair = null;
            if ($action === 'RECOVER_SUMMARY') {
                $repairOk = false;
                if (count($before) === 1 && $this->sameTarget($before[0], $item['target'])
                    && in_array(($before[0]['comparison_codes'] ?? []),
                    [['SUMMARY_MARKER_MISSING'], ['SUMMARY_VERSIONED_MISSING']], true)
                    && $this->recoverSummary !== null) {
                    try {
                        $repair = ($this->recoverSummary)($before[0], $actor);
                        $repairOk = ($repair['status'] ?? null) === 'VERIFIED';
                    } catch (\Throwable) { $repair = ['status' => 'PENDING', 'code' => 'SUMMARY_RECOVERY_FAILED']; }
                } elseif ($this->consistent($before, $item['target'])) {
                    // A previous attempt may have committed WEB before its ack.
                    // No second repair is needed; two new reads remain required.
                    $repairOk = true;
                    $repair = ['status' => 'ALREADY_CONSISTENT'];
                } else {
                    $repair = ['status' => 'PENDING', 'code' => 'USE_DOMAIN_REPAIR_OR_DEPENDENCY_UNAVAILABLE'];
                }
            }
            $after1 = $action === 'RECOVER_SUMMARY' ? $this->read($item['scope']) : $first;
            $after2 = $this->read($item['scope']);
            $fresh = $this->matching($after2, $item['target']);
            $stable = hash_equals($after1['state_hash'], $after2['state_hash']);
            $resolved = $repairOk && $stable && $this->consistent($fresh, $item['target']);
            $next = $item;
            $next['sequence']++;
            $next['state_hash'] = $after2['state_hash'];
            $next['last_comparison'] = $fresh;
            $next['result'] = $resolved ? 'MATCHED' : 'CONFLICT';
            $next['resolution_status'] = $resolved ? 'RESOLVED' : 'PENDING';
            $next['last_check'] = ['stable_reads' => $stable,
                'first_read' => [$after1['read_started_at'], $after1['read_finished_at']],
                'second_read' => [$after2['read_started_at'], $after2['read_finished_at']],
                'repair' => $repair, 'excluded_dimensions' => ['academic_access', 'pdf_custody', 'bank_settlement', 'aeat_transport']];
            $next['version'] = $this->version($next);
            $response = ['ok' => true, 'uuid_item' => $uuid, 'version' => $next['version'],
                'resolution_status' => $next['resolution_status'], 'stable_reads' => $stable,
                'comparison' => $fresh, 'repair' => $repair, 'uc053_complete' => false,
                'creates_invoices' => false, 'creates_payments' => false];
            $event += ['result' => $next['resolution_status'], 'after_hash' => $next['version'], 'response' => $response, 'item_state' => $next];
            $this->store->atomic(fn() => $this->store->finish($next, $event));
            return $response + ['idempotency_reused' => false];
        });
    }

    /**
     * Select candidates by frozen UC-082 source identity, not just UUID.
     * Keep every relation type for this source pair: two live relations are
     * ambiguous, even if one still equals the originally recorded type.
     */
    private function matching(array $read, array $target): array
    {
        return array_values(array_filter($this->inspector->inspect($read['snapshot'])['items'],
            static function (array $d) use ($target): bool {
                foreach (['source_type', 'uuid_factura', 'source_id'] as $key) {
                    if (array_key_exists($key, $target)
                        && (string) $target[$key] !== (string) ($d[$key] ?? null)) return false;
                }
                return true;
            }));
    }

    /** Refuse a recheck or WEB repair after a frozen relation/line has drifted. */
    private function sameTarget(array $candidate, array $target): bool
    {
        foreach (['relation_type', 'line_id', 'factura_relacionada'] as $key) {
            if (array_key_exists($key, $target)
                && (string) $target[$key] !== (string) ($candidate[$key] ?? null)) return false;
        }
        return true;
    }

    private function consistent(array $items, array $target): bool
    {
        return count($items) === 1 && $this->sameTarget($items[0], $target)
            && ($items[0]['checks_complete'] ?? false) === true;
    }

    private function read(array $scope): array
    {
        $r = $this->source->read($scope);
        if (!is_array($r['snapshot'] ?? null) || !is_string($r['state_hash'] ?? null)
            || !hash_equals(LegacyDivergenceContract::hash($r['snapshot']), $r['state_hash'])
            || ($r['snapshot']['scope_complete'] ?? null) !== true
            || ($r['snapshot']['detail_version'] ?? null) !== 1
            || ($r['snapshot']['requested_scope'] ?? null) !== $scope) {
            throw SifException::conflict('UC-053 live evidence contract is incomplete');
        }
        return $r;
    }

    private function find(string $uuid): array
    {
        return $this->store->item($uuid) ?? throw SifException::notFound('UC-053 item not found');
    }

    private function version(array $item): string
    {
        unset($item['version']);
        return LegacyDivergenceContract::hash($item);
    }
}

<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\LegacyReconciliationCaseRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;

/** UC-053 investigation and referral over the single canonical UC-082 item ledger. */
final class LegacyReconciliationInvestigationService
{
    public function __construct(private \PDO $db, private LegacyReconciliationWorkflow $frozenWorkflow,
        private \Closure $liveWorkflowFactory, private array $readRoles, private array $manageRoles,
        private array $incidentOpenRoles, private string $environment, private string $channel = 'SIF_PANEL')
    {
    }

    public function dispatch(array $actor, array $payload): array
    {
        $action = $payload['action'] ?? null;
        if (in_array($action, ['list', 'view', 'inspect'], true)) return $this->frozenWorkflow->dispatch($actor, $payload);
        if (in_array($action, ['preview', 'compare', 'resolve'], true)) {
            // A repair from this interface is tied to the frozen evidence actually shown.
            if ($action === 'resolve') $this->hash($payload['expected_item_evidence_hash'] ?? null);
            return ($this->liveWorkflowFactory)()->dispatch($actor, $payload);
        }
        $context = $this->context($actor, $payload);
        $gateway = new PaymentActionGateway($this->db, new TransactionRunner($this->db),
            new PaymentActionEventRepository(new UuidGenerator()));
        $audit = (new PaymentAuditContextFactory())->build(['env' => $this->environment],
            array_replace($actor, ['request_id' => $context['request_id'], 'effective_role' => $context['actor_role']]),
            ['correlation_id' => $context['correlation_id']],
            $action === 'refer' ? 'RESOLVE_RECONCILIATION' : 'SEARCH', $this->channel, $context['reason']);
        $audit['actor_type'] = $this->channel === 'CLI' ? 'PROCESS' : 'HUMAN';
        $attempt = $gateway->begin($audit);
        try {
            if (!self::allowed($actor, $action === 'refer' ? $this->manageRoles : $this->readRoles)) {
                throw SifException::forbidden('Investigation role is not authorized');
            }
            if (!in_array($action, ['investigate', 'refer'], true)) throw SifException::validation('Unknown investigation action');
            $uuid = $this->uuid($payload['uuid_item'] ?? null);
            if ($action === 'refer') return $this->refer($uuid, $actor, $payload, $context, $gateway, $attempt);

            $inspection = $this->frozenWorkflow->readItemForInvestigation($uuid);
            $live = ['available' => false, 'code' => 'SOURCE_UNAVAILABLE'];
            try {
                $preview = ($this->liveWorkflowFactory)()->dispatch($actor, ['action' => 'preview',
                    'enrollment_ids' => [$inspection['item']['source_id']], 'key' => 'uc053-' . (new UuidGenerator())->generate(),
                    'reason' => $context['reason']]);
                $live = ['available' => true, 'input_hash' => $preview['input_hash'], 'snapshot' => $preview['snapshot']];
            } catch (\Throwable) {
                // Frozen proof and referral remain readable when the independent WEB source is down.
                // A missing live source never becomes an empty, apparently matching comparison.
            }
            return $gateway->runStarted($attempt, function () use ($uuid, $inspection, $live): array {
                $current = $this->frozenWorkflow->readItemForInvestigation($uuid, true);
                if ($current['item']['item_evidence_hash'] !== $inspection['item']['item_evidence_hash']) {
                    throw SifException::conflict('Investigation item changed during source capture');
                }
                return array_replace($current, ['live' => $live,
                    'guidance' => self::guidance($current['item']['difference_code'], $live),
                    'history' => (new LegacyReconciliationCaseRepository())->history($this->db, $uuid)]);
            });
        } catch (\Throwable $error) {
            $attempt->fail($error);
            throw $error;
        }
    }

    private function refer(string $uuid, array $actor, array $payload, array $context,
        PaymentActionGateway $gateway, PaymentActionAttempt $attempt): array
    {
        if (!self::allowed($actor, $this->incidentOpenRoles)) throw SifException::forbidden('Incident opening role required');
        $expected = $this->hash($payload['expected_item_evidence_hash'] ?? null);
        $key = $this->token($payload['command_key'] ?? null, 120);
        $destination = $this->token($payload['destination'] ?? null, 20);
        $external = ($payload['external_reference'] ?? null) === null || $payload['external_reference'] === ''
            ? null : $this->token($payload['external_reference'], 120);
        // Global command lock prevents the same key creating receipts on two different items.
        $locks = ['uc053-case:' . substr(hash('sha256', $key), 0, 50), 'uc082-item:' . $uuid];
        $held = [];
        try {
            foreach ($locks as $lock) {
                if ((int) ($this->rows('SELECT GET_LOCK(?,5) AS acquired', [$lock])[0]['acquired'] ?? 0) !== 1) {
                    throw SifException::conflict('Investigation item is busy');
                }
                $held[] = $lock;
            }
            return $gateway->runStarted($attempt, function () use ($uuid, $actor, $context, $expected, $key, $destination, $external): array {
                $engines = $this->rows("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN
                    ('reconciliation_item','errors_verifactu','sif_incident_action','sif_audit_event','payment_action_event')", []);
                if (count($engines) !== 5 || array_unique(array_column($engines, 'ENGINE')) !== ['InnoDB']) {
                    throw SifException::unavailable('Investigation requires transactional ledgers');
                }
                $inspection = $this->frozenWorkflow->readItemForInvestigation($uuid, true);
                $item = $inspection['item'];
                if (!hash_equals($item['item_evidence_hash'], $expected)) throw SifException::conflict('Review the current frozen evidence');
                $destinations = array_column(self::guidance($item['difference_code'])['destinations'], 'id');
                if (!in_array($destination, $destinations, true)) throw SifException::validation('Corrective use case does not match the diagnostic');
                $input = ['uuid_item' => $uuid, 'uuid_run' => $item['uuid_run'], 'item_evidence_hash' => $expected,
                    'destination' => $destination, 'external_reference' => $external, 'actor_id' => $context['actor_id'],
                    'reason' => $context['reason'], 'environment' => $this->environment];
                $cases = new LegacyReconciliationCaseRepository();
                $receipt = $cases->receipt($this->db, $key, $input);
                if ($receipt !== null) return $receipt;
                if ($item['resolution_status'] !== 'PENDING') throw SifException::conflict('Resolved item requires a new comparison');

                $invoiceIds = array_values(array_unique(array_column($inspection['frozen']['entry']['invoices'], 'UUID_FACTURA')));
                $message = 'Divergència ' . $item['difference_code'] . ' a ' . $item['source_reference']
                    . '; derivada a ' . $destination . '. Item ' . $uuid . '.';
                if ($external !== null) $message .= ' Referència declarada per l’operador: ' . $external . '.';
                $incident = (new IncidentRepository())->openDetailedWithJournal($this->db, [
                    'uuid_factura' => count($invoiceIds) === 1 ? $invoiceIds[0] : null,
                    'resource_type' => 'RECONCILIATION_ITEM', 'resource_id' => $uuid,
                    'source_type' => 'INSCRIPCIO', 'source_id' => (string) $item['source_id'],
                    'type' => 'LEGACY_RECONCILIATION', 'message' => $message, 'severity' => 'MEDIUM',
                    'correlation_id' => $context['correlation_id'],
                    'idempotency_key' => 'UC053-CASE:' . hash('sha256', $key), 'reason_code' => $context['reason'],
                    'evidence' => ['uuid_item' => $uuid, 'uuid_run' => $item['uuid_run'],
                        'item_evidence_hash' => $expected, 'destination' => $destination,
                        'external_reference' => $external, 'external_reference_status' => $external === null ? null : 'OPERATOR_REPORTED'],
                ], ['actor_id' => $context['actor_id'], 'actor_role' => $this->effectiveRole($actor, $this->incidentOpenRoles)]);
                // A committed incident without our terminal is not a valid partial success.
                if (($incident['reused'] ?? false) === true) throw SifException::conflict('Existing referral lacks its atomic receipt');
                $result = ['ok' => true, 'decision' => 'REFERRED', 'uuid_item' => $uuid,
                    'uuid_run' => $item['uuid_run'], 'status' => 'PENDING', 'destination' => $destination,
                    'command_key' => $key, 'incident_id' => (int) $incident['incident_id'],
                    'uuid_incident' => $incident['uuid_incident'], 'external_reference' => $external,
                    'external_reference_status' => $external === null ? null : 'OPERATOR_REPORTED',
                    'requires_verification' => true, 'idempotency_reused' => false,
                    'payment_audit_changeset' => ['uuid_item' => $uuid, 'uuid_incident' => $incident['uuid_incident'], 'command_key' => $key]];
                $cases->append($this->db, $key, $input, $context, $result);
                return $result;
            });
        } finally {
            foreach (array_reverse($held) as $lock) $this->rows('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    public static function guidance(string $code, array $live = []): array
    {
        $destinations = ['UC-081' => 'Investigar la incidència'];
        $description = 'Conserva la divergència pendent fins a disposar de prova i d’una correcció autoritzada.';
        if ($code === 'SYNC_PENDING' || str_starts_with($code, 'SUMMARY_') || $code === 'DUPLICATE_SUMMARY_MARKER') {
            $destinations = ['UC-047' => 'Revisar la projecció del resum', ...$destinations];
            $description = 'El resum actual es contrasta amb l’estat i l’historial confirmats. Un intent pendent es recupera des de la seva projecció.';
        } elseif (str_starts_with($code, 'WEB_LINK') || in_array($code, ['SOURCE_CONFLICT', 'LEGACY_SOURCE_MISSING',
            'SIF_RELATION_INVALID', 'SIF_RELATION_AMBIGUOUS', 'SIF_INVOICE_MISSING'], true)) {
            $destinations = ['UC-044' => 'Revisar les relacions d’origen', ...$destinations];
        } elseif ($code === 'SIF_SOURCE_MISSING') {
            $destinations = ['UC-044' => 'Revisar les relacions d’origen', 'UC-023' => 'Investigar la factura o el cobrament d’origen', ...$destinations];
        } elseif ($code === 'PAYMENT_UNVERIFIED') {
            $destinations = ['UC-025' => 'Investigar l’evidència del pagament', 'UC-023' => 'Revisar l’entrada bancària', ...$destinations];
        } elseif (in_array($code, ['ECONOMIC_HISTORY_REVIEW', 'PAYMENT_BALANCE_REVIEW', 'SIF_PAYMENT_STATE_CONFLICT'], true)) {
            $destinations = ['UC-074' => 'Revisar el context econòmic i fiscal', 'UC-081' => 'Investigar la incidència'];
        } elseif (str_contains($code, 'ALLOCATION') || str_contains($code, 'INDIVIDUAL') || str_contains($code, 'AMOUNT') || str_contains($code, 'BALANCE')) {
            $destinations = ['UC-056' => 'Revisar l’atribució del pagament existent', 'UC-105' => 'Revisar l’assignació interna de fons', ...$destinations];
        } elseif (str_contains($code, 'INVOICE') || str_contains($code, 'FISCAL') || str_contains($code, 'PAYMENT_STATE')) {
            $destinations = ['UC-074' => 'Classificar la correcció fiscal', 'UC-030' => 'Revisar la rectificació necessària', ...$destinations];
        }
        $entry = $live['snapshot']['enrollments'][0] ?? [];
        $canSync = ($live['available'] ?? false) === true && $code === 'SYNC_PENDING'
            && ($entry['summary']['schema_status'] ?? null) === 'COMPLETE'
            && ($entry['summary']['diagnostic_codes'] ?? null) === ['SYNC_PENDING']
            && ($entry['legacy'] ?? []) !== [] && ($entry['invoices'] ?? []) !== []
            && array_intersect($entry['differences'] ?? [],
                ['SOURCE_CONFLICT', 'SIF_RELATION_INVALID', 'SIF_RELATION_AMBIGUOUS', 'SIF_INVOICE_MISSING']) === [];
        // Other economic causes retain their own pending items. A scoped summary
        // projection neither reallocates money nor claims that those causes vanished.
        return ['title' => str_replace('_', ' ', $code), 'description' => $description,
            'destinations' => array_map(static fn($id, $label): array => ['id' => $id, 'label' => $label], array_keys($destinations), array_values($destinations)),
            'can_sync' => $canSync];
    }

    public static function allowed(array $actor, array $roles): bool
    {
        $normalize = static fn($role): string => strtoupper(trim((string) $role));
        return array_intersect(array_map($normalize, (array) ($actor['roles'] ?? [])), array_map($normalize, $roles)) !== [];
    }

    private function context(array $actor, array $payload): array
    {
        if (!is_string($actor['actor_id'] ?? null) || trim($actor['actor_id']) === '' || !is_array($actor['roles'] ?? null)) {
            throw SifException::unauthorized('Authenticated investigation actor required');
        }
        $request = (new UuidGenerator())->generate();
        $reason = $this->token($payload['reason'] ?? 'LEGACY_INVESTIGATION', 80);
        return ['actor_id' => trim($actor['actor_id']), 'actor_role' => $this->effectiveRole($actor,
                ($payload['action'] ?? null) === 'refer' ? $this->manageRoles : $this->readRoles),
            'request_id' => $request, 'correlation_id' => $request, 'reason' => $reason, 'channel' => $this->channel];
    }

    private function effectiveRole(array $actor, array $required): string
    {
        $normalize = static fn($r): string => strtoupper(trim((string) $r));
        $roles = array_values(array_map($normalize, $actor['roles']));
        $matches = array_values(array_intersect($roles, array_map($normalize, $required)));
        return $matches[0] ?? $roles[0] ?? 'UNKNOWN';
    }

    private function uuid(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $value)) throw SifException::validation('Invalid item UUID');
        return strtolower($value);
    }

    private function token(mixed $value, int $limit): string
    {
        if (!is_string($value) || !preg_match('/^[A-Za-z0-9_.:-]{1,' . $limit . '}$/D', $value)) throw SifException::validation('Invalid investigation field');
        return $value;
    }

    private function hash(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[a-f0-9]{64}$/D', $value)) throw SifException::validation('Frozen evidence hash required');
        return $value;
    }

    private function rows(string $sql, array $values): array
    {
        $statement = $this->db->prepare($sql);
        if (!$statement || !$statement->execute($values)) throw SifException::unavailable('Investigation lock unavailable');
        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }
}

<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CreditBalanceRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Durable preview/confirmation; all value, decision and success traces commit together. */
final class CreditCreationWorkflow
{
    private CreditBalanceService $credits;
    public function __construct(private PDO $db, private array $config)
    {
        $this->credits = new CreditBalanceService(new TransactionRunner($db), new CreditBalanceRepository(new UuidGenerator()),
            new ManualPaymentInvoiceRepository(), new CreditBalancePayloadBuilder(), new PaymentPayloadValidator(),
            new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator()));
    }

    public function run(array $actor, array $raw, string $sourceChannel = 'INTRANET'): array
    {
        if ($this->db->inTransaction()) throw new \LogicException('Credit workflow owns the transaction');
        if (!in_array($sourceChannel, ['INTRANET', 'CLI'], true)) throw SifException::forbidden('Unsupported credit approval channel');
        $action = is_string($raw['action'] ?? null) ? $raw['action'] : '';
        $auditActor = $actor;
        $configuredRoles = array_map('strtoupper', (array) ($this->config['credit_creation']['write_roles'] ?? []));
        foreach ((array) ($actor['roles'] ?? []) as $role) {
            if (is_string($role) && in_array(strtoupper(trim($role)), $configuredRoles, true)) {
                $auditActor['effective_role'] = strtoupper(trim($role)); break;
            }
        }
        $audit = (new PaymentAuditContextFactory())->build($this->config, $auditActor, [],
            $action === 'confirm_credit' ? 'CREATE' : ($action === 'review_credit' ? 'MARK_PENDING_REVIEW' : 'VIEW'),
            $sourceChannel, 'UC029_CREDIT_WORKFLOW');
        // Serialize even a lost-response retry before reading the append-only stream.
        $id = $action === 'preview_credit'
            ? hash('sha256', implode('|', [$audit['source_environment'],
                is_string($raw['uuid_factura_rectificativa'] ?? null) ? strtolower(trim($raw['uuid_factura_rectificativa'])) : '',
                is_int($raw['source_enrollment_id'] ?? null) || is_string($raw['source_enrollment_id'] ?? null) ? (string) $raw['source_enrollment_id'] : '']))
            : (is_string($raw['case_id'] ?? null) ? $raw['case_id'] : (is_string($raw['uuid_credit'] ?? null) ? $raw['uuid_credit'] : $audit['request_id']));
        if (preg_match('/^[a-f0-9]{64}$/D', $id) === 1) {
            $audit['correlation_id'] = $id;
            if ($action === 'confirm_credit') $audit['payment_idempotency_key'] = 'UC029|RIGHT|' . $id;
        }
        $lockName = 'sif:uc029:' . substr(hash('sha256', $id), 0, 48);
        $gateway = new PaymentActionGateway($this->db, new TransactionRunner($this->db), new PaymentActionEventRepository(new UuidGenerator()));
        $attempt = $gateway->begin($audit);
        $locked = false;
        try {
            $q = $this->db->prepare('SELECT GET_LOCK(?, 5)'); $q->execute([$lockName]);
            if ((int) $q->fetchColumn() !== 1) throw SifException::conflict('Credit case is being processed; consult its status');
            $locked = true;
            return $gateway->runStarted($attempt, function (PDO $db) use ($actor, $raw, $id, $audit): array {
                    $role = $this->authorize($actor);
                    $input = CreditCreationRequest::normalize($raw);
                    $context = $audit + ['effective_role' => $role];
                    $context['actor_role'] = $role;
                    return match ($input['action']) {
                        'preview_credit' => $this->preview($input, $id, $context),
                        'confirm_credit' => $this->confirm($input, $context),
                        'credit_status' => $this->status($input['case_id'], $context),
                        'review_credits' => $this->reviewList(),
                        'review_credit' => $this->review($input, $context),
                    };
                });
        } catch (\Throwable $error) {
            $attempt->fail($error);
            throw $error;
        } finally {
            if ($locked) {
                $q = $this->db->prepare('SELECT RELEASE_LOCK(?)'); $q->execute([$lockName]);
            }
        }
    }

    private function authorize(array $actor): string
    {
        $policy = $this->config['credit_creation'] ?? [];
        if (($policy['enabled'] ?? false) !== true) throw SifException::forbidden('Credit creation workflow disabled');
        if (!is_string($actor['actor_id'] ?? null) || trim($actor['actor_id']) === '') throw SifException::unauthorized('Authenticated credit approver required');
        $roles = array_map(static fn ($v) => strtoupper(trim((string) $v)), (array) ($actor['roles'] ?? []));
        $allowed = array_filter(array_map(static fn ($v) => strtoupper(trim((string) $v)), (array) ($policy['write_roles'] ?? [])));
        $granted = array_values(array_intersect($roles, $allowed));
        if ($granted === []) throw SifException::forbidden('Actor cannot approve monetary credit rights');
        return $granted[0];
    }

    private function preview(array $input, string $id, array $context): array
    {
        unset($input['action']);
        $old = $this->load($id);
        if ($old !== null) {
            $this->assertActor($old, $context);
            if ($old['state'] === 'COMPLETED') {
                if (!hash_equals($this->hash($old['input']), $this->hash($input))) throw SifException::conflict('This economic origin already has a different credit decision');
                return $this->view($old, true);
            }
        }
        $source = (new CreditCreationSourceResolver())->resolve($this->db, $input);
        $case = ['case_id' => $id, 'actor_id' => $context['actor_id'], 'environment' => $context['source_environment'],
            'input' => $input, 'state' => 'PREVIEWED', 'source_hash' => $this->hash($source),
            'ownership_approval' => ['evidence_source' => 'ACCOUNTING_APPROVED', 'verified_by' => $context['actor_id'],
                'verified_role' => $context['actor_role'], 'verified_at' => date('Y-m-d H:i:s'),
                'evidence_ref' => $input['ownership_evidence_ref'], 'consent_ref' => $input['consent_evidence_ref'],
                'source_payment_uuids' => $source['physical_payment_uuids']??array_values(array_unique(array_column($source['sources'], 'UUID_PAYMENT')))],
            'source_display' => ['num_visible' => $source['invoice']['NUM_VISIBLE'], 'available' => $source['available'],
                'effective_due' => $source['effective_due'], 'net_paid' => $source['net_paid']],
            'expires_at' => time() + 1800];
        $case['preview_hash'] = $this->hash($case);
        $this->save($case, 'PREVIEWED', $context);
        return $this->view($case, false);
    }

    private function confirm(array $input, array $context): array
    {
        $case = $this->load($input['case_id']);
        if ($case === null) throw SifException::validation('Credit proposal not found');
        $this->assertActor($case, $context);
        if (!hash_equals($case['preview_hash'], $input['preview_hash'])) throw SifException::conflict('Credit confirmation does not match the proposal');
        if ($case['state'] === 'COMPLETED') return $this->view($case, true);
        if ($case['expires_at'] < time()) throw SifException::conflict('Credit proposal expired; preview it again');
        $source = (new CreditCreationSourceResolver())->resolve($this->db, $case['input']);
        if (!hash_equals($case['source_hash'], $this->hash($source))) throw SifException::conflict('Source changed; preview the credit again');
        $data = $case['input'];
        $result = Uc004MultilineCreditOwner::create($this->db,$data,$source,fn()=> $this->credits->createCreditInTransaction($this->db, [
            'idempotency_key' => 'UC029|RIGHT|' . $case['case_id'], 'holder_type' => $data['holder_type'],
            'holder_name' => $data['holder_name'], 'holder_nif_cif' => $data['holder_nif_cif'],
            'amount' => $data['amount'], 'source_type' => 'RECTIFICATION',
            'source_enrollment_id' => $data['source_enrollment_id'],
            'uuid_factura_origen' => $data['uuid_factura_origen'],
            'uuid_factura_rectificativa' => $data['uuid_factura_rectificativa'],
            'correlation_id' => $case['case_id'],
        ]));
        $case['state'] = 'COMPLETED'; $case['result'] = $result;
        $case['completed_by'] = $context['actor_id'];
        $this->save($case, 'COMPLETED', $context);
        (new OperationalEventRepository(new UuidGenerator()))->append($this->db, [
            'operation_type' => 'CREDIT_BALANCE_CREATE', 'source_type' => 'INSCRIPCIO', 'source_id' => $data['source_enrollment_id'],
            'uuid_factura' => $data['uuid_factura_origen'], 'fiscal_impact' => 'NONE', 'economic_impact' => 'CREDIT_CREATED',
            'status' => 'COMPLETED', 'reason_code' => 'UC029_APPROVED_MONETARY_RIGHT',
            'actor_type' => $context['actor_type'], 'actor_id' => $context['actor_id'], 'actor_role' => $context['actor_role'],
            'source_channel' => $context['source_channel'], 'correlation_id' => $case['case_id'], 'occurred_at' => date('Y-m-d H:i:s'),
            'before_snapshot' => $case['source_display'], 'after_snapshot' => $result,
        ]);
        return $this->view($case, (bool) $result['idempotency_reused']);
    }

    private function status(string $id, array $context): array
    {
        $case = $this->load($id);
        if ($case === null) throw SifException::validation('Credit proposal not found');
        $this->assertActor($case, $context);
        return $this->view($case, $case['state'] === 'COMPLETED');
    }

    private function view(array $case, bool $reused): array
    {
        $data = $case['input'];
        $response = ['ok' => true, 'case_id' => $case['case_id'], 'state' => $case['state'],
            'preview_hash' => $case['preview_hash'], 'expires_at' => $case['expires_at'], 'idempotency_reused' => $reused,
            'proposal' => ['holder_type' => $data['holder_type'], 'holder_name' => $data['holder_name'],
                'holder_nif_cif' => $data['holder_nif_cif'], 'amount' => $data['amount'], 'currency' => 'EUR',
                'ownership_basis' => $data['ownership_basis'], 'reason' => $data['reason']] + $case['source_display']];
        if ($case['state'] === 'COMPLETED') {
            $credit = (new CreditBalanceRepository(new UuidGenerator()))->findByUuid($this->db, $case['result']['uuid_credit'], true);
            if (!$credit) throw SifException::conflict('Committed credit is missing; reconciliation required');
            $response += ['uuid_credit' => $credit['UUID_CREDIT'], 'import_disponible' => $credit['IMPORT_DISPONIBLE'], 'estat' => $credit['ESTAT']];
            if(($case['result']['uc004_projection_required']??false)===true)
                $response+=['uc004_projection_required'=>true,'uuid_factura'=>$data['uuid_factura_origen']];
            $response['payment_audit_changeset'] = ['operation' => 'UC029_CREDIT_CONFIRMED', 'uuid_credit' => $credit['UUID_CREDIT'], 'case_id' => $case['case_id']];
        }
        return $response;
    }

    private function load(string $id): ?array
    {
        $q = $this->db->prepare("SELECT CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE='CREDIT_CREATION_CASE' AND RESOURCE_ID=? ORDER BY ID DESC LIMIT 1 FOR UPDATE");
        $q->execute([$id]); $json = $q->fetchColumn();
        if ($json === false) return null;
        $stored = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        $case = $stored['case'] ?? null;
        if (!is_array($case) || ($case['case_id'] ?? null) !== $id
            || !in_array($case['state'] ?? null, ['PREVIEWED', 'COMPLETED'], true)
            || !is_string($case['preview_hash'] ?? null)) throw SifException::conflict('Invalid stored credit decision');
        $snapshot = $case;
        unset($snapshot['preview_hash'], $snapshot['result'], $snapshot['completed_by']);
        $snapshot['state'] = 'PREVIEWED';
        if (!hash_equals($case['preview_hash'], $this->hash($snapshot))) throw SifException::conflict('Stored credit proposal integrity check failed');
        return $case;
    }

    private function save(array $case, string $phase, array $context): void
    {
        (new SifAuditEventRepository())->append($this->db, array_replace($context, [
            'action' => 'CREDIT_CREATION_' . $phase, 'result' => 'SUCCEEDED',
            'resource_type' => 'CREDIT_CREATION_CASE', 'resource_id' => $case['case_id'],
            'correlation_id' => $case['case_id'], 'reason_code' => 'UC029_MONETARY_CREDIT', 'changeset' => ['schema_version' => 1, 'case' => $case],
        ]));
    }

    private function assertActor(array $case, array $context): void
    {
        if ($case['actor_id'] !== $context['actor_id'] || $case['environment'] !== $context['source_environment']) throw SifException::forbidden('Credit decision belongs to another approver or environment');
    }

    private function reviewList(): array
    {
        $q = $this->db->query("SELECT UUID_CREDIT, HOLDER_TYPE, HOLDER_NOM_RAO, IMPORT_DISPONIBLE, REVIEW_AFTER, CREATED_AT, ESTAT
            FROM credit_balance WHERE ESTAT='ACTIVE' AND IMPORT_DISPONIBLE > 0
            AND ((REVIEW_AFTER IS NOT NULL AND REVIEW_AFTER <= CURRENT_DATE) OR (REVIEW_AFTER IS NULL AND CREATED_AT < CURRENT_DATE - INTERVAL 5 YEAR))
            ORDER BY COALESCE(REVIEW_AFTER, CREATED_AT), ID LIMIT 100");
        return ['ok' => true, 'credits' => $q->fetchAll(PDO::FETCH_ASSOC), 'limit' => 100];
    }

    private function review(array $input, array $context): array
    {
        $credit = (new CreditBalanceRepository(new UuidGenerator()))->findByUuid($this->db, $input['uuid_credit'], true);
        if (!$credit) throw SifException::validation('Credit to review not found');
        $q = $this->db->prepare('UPDATE credit_balance SET REVIEW_AFTER=? WHERE UUID_CREDIT=?');
        $q->execute([$input['review_after'], $input['uuid_credit']]);
        (new SifAuditEventRepository())->append($this->db, array_replace($context, [
            'action' => 'CREDIT_MANUALLY_REVIEWED', 'result' => 'SUCCEEDED', 'resource_type' => 'CREDIT_BALANCE',
            'resource_id' => $input['uuid_credit'], 'before_snapshot' => ['review_after' => $credit['REVIEW_AFTER']],
            'after_snapshot' => ['review_after' => $input['review_after']],
            'changeset' => ['evidence_ref' => $input['review_evidence_ref'], 'available_unchanged' => $credit['IMPORT_DISPONIBLE']],
        ]));
        return ['ok' => true, 'uuid_credit' => $input['uuid_credit'], 'review_after' => $input['review_after'], 'estat' => $credit['ESTAT'], 'import_disponible' => $credit['IMPORT_DISPONIBLE']];
    }

    private function hash(array $data): string
    {
        return (new PayloadIdempotencyValidator())->calculateHash($data);
    }
}

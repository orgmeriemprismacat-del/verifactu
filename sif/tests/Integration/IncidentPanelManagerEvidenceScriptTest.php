<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\IncidentActionRepository;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Service\IncidentLifecycleService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\ScriptRunner;
use Prisma\Sif\Tests\Support\TestDatabase;

final class IncidentPanelManagerEvidenceScriptTest
{
    public function testResolvedSyntheticManagerFlowIsAcceptedWithoutMutation(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->manager();

        $opened = $service->open($actor, [
            'source_type' => 'UC008_E2E',
            'source_id' => 'TEST-MANAGER-POSITIVE',
            'type' => 'UC008_E2E_MANAGER',
            'message' => 'Synthetic UC-008 manager E2E evidence incident',
            'severity' => 'LOW',
            'reason_code' => 'E2E_OPEN',
            'idempotency_key' => 'UC008|MANAGER-E2E|TEST-MANAGER-POSITIVE',
            'correlation_id' => 'UC008-E2E-MANAGER:TEST-MANAGER-POSITIVE',
        ]);

        $assignOp = '11111111-1111-4111-8111-111111111111';
        $evidenceOp = '22222222-2222-4222-8222-222222222222';
        $resolveOp = '33333333-3333-4333-8333-333333333333';

        $service->assign($actor, $opened['incident_id'], [
            'assignee_id' => 'manager-e2e',
            'reason_code' => 'TRIAGE',
            'correlation_id' => $assignOp,
            'idempotency_key' => 'PANEL|ASSIGN|' . $opened['incident_id'] . '|' . $assignOp,
        ]);
        $service->addEvidence($actor, $opened['incident_id'], [
            'reason_code' => 'E2E_EVIDENCE',
            'correlation_id' => $evidenceOp,
            'idempotency_key' => 'PANEL|EVIDENCE|' . $opened['incident_id'] . '|' . $evidenceOp,
            'evidence' => ['reference' => 'UC008-E2E-EVIDENCE'],
        ]);
        $service->resolve($actor, $opened['incident_id'], [
            'reason_code' => 'E2E_VERIFIED',
            'correlation_id' => $resolveOp,
            'idempotency_key' => 'PANEL|RESOLVE|' . $opened['incident_id'] . '|' . $resolveOp,
            'closure_criteria' => 'Manager panel flow completed successfully.',
            'resolution_notes' => 'Synthetic preproduction-equivalent lifecycle verified.',
            'evidence' => ['reference' => 'UC008-E2E-RESOLVE'],
        ]);

        $incidentCountBefore = (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn();
        $actionCountBefore = (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn();

        $result = ScriptRunner::run(
            'scripts/verify-incident-manager-evidence.php',
            [
                'SIF_ENV' => 'test',
                'SIF_INCIDENT_READ_ROLES' => 'AUDITOR_FISCAL,SIF_ADMIN',
                'SIF_INCIDENT_MANAGE_ROLES' => 'SIF_ADMIN',
            ],
            [(string) $opened['incident_id']]
        );

        Assert::same(0, $result['exit_code']);
        Assert::same('', $result['stderr']);
        $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);

        Assert::same(true, $json['ok']);
        Assert::same(true, $json['read_only']);
        Assert::same('uc-008-manager-e2e-evidence', $json['scope']);
        Assert::same(true, $json['checks']['synthetic_manager_incident']);
        Assert::same(true, $json['checks']['synthetic_prepare_contract']);
        Assert::same(true, $json['checks']['assign_present']);
        Assert::same(true, $json['checks']['add_evidence_present']);
        Assert::same(true, $json['checks']['resolve_present']);
        Assert::same(true, $json['checks']['assign_manager_role']);
        Assert::same(true, $json['checks']['add_evidence_manager_role']);
        Assert::same(true, $json['checks']['resolve_manager_role']);
        Assert::same(true, $json['checks']['add_evidence_payload_present']);
        Assert::same(true, $json['checks']['resolve_evidence_payload_present']);
        Assert::same(true, $json['checks']['manager_flow_same_cycle']);
        Assert::same(true, $json['checks']['manager_flow_order_valid']);
        Assert::same(true, $json['checks']['manager_flow_same_actor']);
        Assert::same(true, $json['checks']['manager_flow_final_resolve_is_last_action']);
        Assert::same(true, $json['checks']['manager_flow_panel_origin_contract']);

        Assert::same(
            $incidentCountBefore,
            (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn()
        );
        Assert::same(
            $actionCountBefore,
            (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn()
        );
    }

    public function testManagerEvidenceRejectsEvidenceBeforeAssignment(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->manager();

        $opened = $service->open($actor, [
            'source_type' => 'UC008_E2E',
            'source_id' => 'TEST-MANAGER-ORDER',
            'type' => 'UC008_E2E_MANAGER',
            'message' => 'Synthetic UC-008 manager flow with invalid order',
            'severity' => 'LOW',
            'reason_code' => 'E2E_OPEN',
            'idempotency_key' => 'UC008|MANAGER-E2E|TEST-MANAGER-ORDER',
            'correlation_id' => 'UC008-E2E-MANAGER:TEST-MANAGER-ORDER',
        ]);

        $earlyEvidenceOp = '44444444-4444-4444-8444-444444444444';
        $assignOp = '55555555-5555-4555-8555-555555555555';
        $resolveOp = '66666666-6666-4666-8666-666666666666';

        $service->addEvidence($actor, $opened['incident_id'], [
            'reason_code' => 'EARLY_EVIDENCE',
            'correlation_id' => $earlyEvidenceOp,
            'idempotency_key' => 'PANEL|EVIDENCE|' . $opened['incident_id'] . '|' . $earlyEvidenceOp,
            'evidence' => ['reference' => 'EARLY-EVIDENCE'],
        ]);
        $service->assign($actor, $opened['incident_id'], [
            'assignee_id' => 'manager-e2e',
            'reason_code' => 'TRIAGE',
            'correlation_id' => $assignOp,
            'idempotency_key' => 'PANEL|ASSIGN|' . $opened['incident_id'] . '|' . $assignOp,
        ]);
        $service->resolve($actor, $opened['incident_id'], [
            'reason_code' => 'E2E_VERIFIED',
            'correlation_id' => $resolveOp,
            'idempotency_key' => 'PANEL|RESOLVE|' . $opened['incident_id'] . '|' . $resolveOp,
            'closure_criteria' => 'Final state is resolved but flow order is invalid.',
            'resolution_notes' => 'Evidence was added before assignment.',
            'evidence' => ['reference' => 'RESOLVE-EVIDENCE'],
        ]);

        $result = ScriptRunner::run(
            'scripts/verify-incident-manager-evidence.php',
            [
                'SIF_ENV' => 'test',
                'SIF_INCIDENT_READ_ROLES' => 'AUDITOR_FISCAL,SIF_ADMIN',
                'SIF_INCIDENT_MANAGE_ROLES' => 'SIF_ADMIN',
            ],
            [(string) $opened['incident_id']]
        );

        Assert::same(1, $result['exit_code']);
        $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same(false, $json['ok']);
        Assert::same(false, $json['checks']['manager_flow_same_cycle']);
        Assert::same(false, $json['checks']['manager_flow_order_valid']);
        Assert::same(true, $json['checks']['manager_flow_final_resolve_is_last_action']);
    }

    public function testManagerEvidenceRejectsFlowSplitAcrossActors(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $firstActor = $this->manager();
        $secondActor = [
            'actor_id' => 'manager-e2e-2',
            'roles' => ['SIF_ADMIN'],
            'request_id' => 'UC008-E2E-MANAGER:TEST:2',
        ];

        $opened = $service->open($firstActor, [
            'source_type' => 'UC008_E2E',
            'source_id' => 'TEST-MANAGER-ACTORS',
            'type' => 'UC008_E2E_MANAGER',
            'message' => 'Synthetic UC-008 manager flow split across actors',
            'severity' => 'LOW',
            'reason_code' => 'E2E_OPEN',
            'idempotency_key' => 'UC008|MANAGER-E2E|TEST-MANAGER-ACTORS',
            'correlation_id' => 'UC008-E2E-MANAGER:TEST-MANAGER-ACTORS',
        ]);

        $assignOp = '77777777-7777-4777-8777-777777777777';
        $evidenceOp = '88888888-8888-4888-8888-888888888888';
        $resolveOp = '99999999-9999-4999-8999-999999999999';

        $service->assign($firstActor, $opened['incident_id'], [
            'assignee_id' => 'manager-e2e',
            'reason_code' => 'TRIAGE',
            'correlation_id' => $assignOp,
            'idempotency_key' => 'PANEL|ASSIGN|' . $opened['incident_id'] . '|' . $assignOp,
        ]);
        $service->addEvidence($secondActor, $opened['incident_id'], [
            'reason_code' => 'E2E_EVIDENCE',
            'correlation_id' => $evidenceOp,
            'idempotency_key' => 'PANEL|EVIDENCE|' . $opened['incident_id'] . '|' . $evidenceOp,
            'evidence' => ['reference' => 'SECOND-ACTOR-EVIDENCE'],
        ]);
        $service->resolve($secondActor, $opened['incident_id'], [
            'reason_code' => 'E2E_VERIFIED',
            'correlation_id' => $resolveOp,
            'idempotency_key' => 'PANEL|RESOLVE|' . $opened['incident_id'] . '|' . $resolveOp,
            'closure_criteria' => 'Flow is ordered but not performed by one manager.',
            'resolution_notes' => 'Second actor completed the flow.',
            'evidence' => ['reference' => 'SECOND-ACTOR-RESOLVE'],
        ]);

        $result = ScriptRunner::run(
            'scripts/verify-incident-manager-evidence.php',
            [
                'SIF_ENV' => 'test',
                'SIF_INCIDENT_READ_ROLES' => 'AUDITOR_FISCAL,SIF_ADMIN',
                'SIF_INCIDENT_MANAGE_ROLES' => 'SIF_ADMIN',
            ],
            [(string) $opened['incident_id']]
        );

        Assert::same(1, $result['exit_code']);
        $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same(false, $json['ok']);
        Assert::same(true, $json['checks']['manager_flow_same_cycle']);
        Assert::same(true, $json['checks']['manager_flow_order_valid']);
        Assert::same(false, $json['checks']['manager_flow_same_actor']);
        Assert::same(true, $json['checks']['manager_flow_panel_origin_contract']);
    }

    public function testManagerEvidenceRejectsGenericServiceActionsAsPanelE2e(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->manager();

        $opened = $service->open($actor, [
            'source_type' => 'UC008_E2E',
            'source_id' => 'TEST-MANAGER-GENERIC',
            'type' => 'UC008_E2E_MANAGER',
            'message' => 'Synthetic incident completed outside official panel contract',
            'severity' => 'LOW',
            'reason_code' => 'E2E_OPEN',
            'idempotency_key' => 'UC008|MANAGER-E2E|TEST-MANAGER-GENERIC',
            'correlation_id' => 'UC008-E2E-MANAGER:TEST-MANAGER-GENERIC',
        ]);

        $service->assign($actor, $opened['incident_id'], [
            'assignee_id' => 'manager-e2e',
            'reason_code' => 'TRIAGE',
            'idempotency_key' => 'TEST|UC008|MANAGER|GENERIC|ASSIGN',
        ]);
        $service->addEvidence($actor, $opened['incident_id'], [
            'reason_code' => 'E2E_EVIDENCE',
            'idempotency_key' => 'TEST|UC008|MANAGER|GENERIC|EVIDENCE',
            'evidence' => ['reference' => 'GENERIC-EVIDENCE'],
        ]);
        $service->resolve($actor, $opened['incident_id'], [
            'reason_code' => 'E2E_VERIFIED',
            'idempotency_key' => 'TEST|UC008|MANAGER|GENERIC|RESOLVE',
            'closure_criteria' => 'Lifecycle is valid but not panel-origin.',
            'resolution_notes' => 'Generic service actions must not satisfy panel E2E.',
            'evidence' => ['reference' => 'GENERIC-RESOLVE'],
        ]);

        $result = ScriptRunner::run(
            'scripts/verify-incident-manager-evidence.php',
            [
                'SIF_ENV' => 'test',
                'SIF_INCIDENT_READ_ROLES' => 'AUDITOR_FISCAL,SIF_ADMIN',
                'SIF_INCIDENT_MANAGE_ROLES' => 'SIF_ADMIN',
            ],
            [(string) $opened['incident_id']]
        );

        Assert::same(1, $result['exit_code']);
        $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same(false, $json['ok']);
        Assert::same(true, $json['checks']['manager_flow_same_cycle']);
        Assert::same(true, $json['checks']['manager_flow_order_valid']);
        Assert::same(true, $json['checks']['manager_flow_same_actor']);
        Assert::same(true, $json['checks']['synthetic_prepare_contract']);
        Assert::same(false, $json['checks']['manager_flow_panel_origin_contract']);
    }

    public function testSyntheticLookalikeWithoutPrepareContractCannotCloseManagerEvidenceGate(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->manager();

        $opened = $service->open($actor, [
            'source_type' => 'UC008_E2E',
            'source_id' => 'LOOKALIKE-RUN',
            'type' => 'UC008_E2E_MANAGER',
            'message' => 'Synthetic-looking incident without prepare contract',
            'severity' => 'LOW',
            'reason_code' => 'E2E_OPEN',
            'idempotency_key' => 'WRONG|PREPARE|KEY',
            'correlation_id' => 'WRONG-CORRELATION',
        ]);

        $assignOp = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';
        $evidenceOp = 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee';
        $resolveOp = 'ffffffff-ffff-4fff-8fff-ffffffffffff';

        $service->assign($actor, $opened['incident_id'], [
            'assignee_id' => 'manager-e2e',
            'reason_code' => 'TRIAGE',
            'correlation_id' => $assignOp,
            'idempotency_key' => 'PANEL|ASSIGN|' . $opened['incident_id'] . '|' . $assignOp,
        ]);
        $service->addEvidence($actor, $opened['incident_id'], [
            'reason_code' => 'E2E_EVIDENCE',
            'correlation_id' => $evidenceOp,
            'idempotency_key' => 'PANEL|EVIDENCE|' . $opened['incident_id'] . '|' . $evidenceOp,
            'evidence' => ['reference' => 'LOOKALIKE-EVIDENCE'],
        ]);
        $service->resolve($actor, $opened['incident_id'], [
            'reason_code' => 'E2E_VERIFIED',
            'correlation_id' => $resolveOp,
            'idempotency_key' => 'PANEL|RESOLVE|' . $opened['incident_id'] . '|' . $resolveOp,
            'closure_criteria' => 'Flow is panel-origin but preparation contract is invalid.',
            'resolution_notes' => 'Must be rejected as synthetic lookalike.',
            'evidence' => ['reference' => 'LOOKALIKE-RESOLVE'],
        ]);

        $result = ScriptRunner::run(
            'scripts/verify-incident-manager-evidence.php',
            [
                'SIF_ENV' => 'test',
                'SIF_INCIDENT_READ_ROLES' => 'AUDITOR_FISCAL,SIF_ADMIN',
                'SIF_INCIDENT_MANAGE_ROLES' => 'SIF_ADMIN',
            ],
            [(string) $opened['incident_id']]
        );

        Assert::same(1, $result['exit_code']);
        $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same(false, $json['ok']);
        Assert::same(true, $json['checks']['synthetic_manager_incident']);
        Assert::same(false, $json['checks']['synthetic_prepare_contract']);
        Assert::same(true, $json['checks']['manager_flow_panel_origin_contract']);
    }

    public function testResolvedNonSyntheticIncidentCannotCloseManagerEvidenceGate(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $actor = $this->manager();

        $opened = $service->open($actor, [
            'source_type' => 'TEST',
            'source_id' => 'not-e2e',
            'type' => 'MANUAL_REVIEW',
            'message' => 'Not a dedicated UC-008 E2E incident',
            'severity' => 'LOW',
            'reason_code' => 'TEST_OPEN',
            'idempotency_key' => 'TEST|UC008|MANAGER|NON-SYNTHETIC|OPEN',
        ]);
        $assignOp = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $evidenceOp = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        $resolveOp = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';

        $service->assign($actor, $opened['incident_id'], [
            'assignee_id' => 'manager-e2e',
            'reason_code' => 'TRIAGE',
            'correlation_id' => $assignOp,
            'idempotency_key' => 'PANEL|ASSIGN|' . $opened['incident_id'] . '|' . $assignOp,
        ]);
        $service->addEvidence($actor, $opened['incident_id'], [
            'reason_code' => 'EVIDENCE',
            'correlation_id' => $evidenceOp,
            'idempotency_key' => 'PANEL|EVIDENCE|' . $opened['incident_id'] . '|' . $evidenceOp,
            'evidence' => ['reference' => 'NOT-E2E'],
        ]);
        $service->resolve($actor, $opened['incident_id'], [
            'reason_code' => 'VERIFIED',
            'correlation_id' => $resolveOp,
            'idempotency_key' => 'PANEL|RESOLVE|' . $opened['incident_id'] . '|' . $resolveOp,
            'closure_criteria' => 'Resolved.',
            'resolution_notes' => 'Resolved.',
            'evidence' => ['reference' => 'NOT-E2E'],
        ]);

        $result = ScriptRunner::run(
            'scripts/verify-incident-manager-evidence.php',
            [
                'SIF_ENV' => 'test',
                'SIF_INCIDENT_READ_ROLES' => 'AUDITOR_FISCAL,SIF_ADMIN',
                'SIF_INCIDENT_MANAGE_ROLES' => 'SIF_ADMIN',
            ],
            [(string) $opened['incident_id']]
        );

        Assert::same(1, $result['exit_code']);
        $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same(false, $json['ok']);
        Assert::same(false, $json['checks']['synthetic_manager_incident']);
    }

    public function testManagerEvidenceVerifierSourceRemainsReadOnly(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/verify-incident-manager-evidence.php'
        );
        if ($source === false) {
            Assert::fail('Could not read UC-008 manager evidence verifier');
        }

        Assert::stringContainsString("'read_only' => true", $source);
        Assert::stringContainsString('UC008_E2E_MANAGER', $source);
        Assert::stringContainsString('UC008_E2E', $source);
        Assert::stringContainsString('ADD_EVIDENCE', $source);
        Assert::stringContainsString('RESOLVE', $source);
        Assert::stringContainsString('manager_flow_same_cycle', $source);
        Assert::stringContainsString('manager_flow_order_valid', $source);
        Assert::stringContainsString('manager_flow_same_actor', $source);
        Assert::stringContainsString('manager_flow_final_resolve_is_last_action', $source);
        Assert::stringContainsString('manager_flow_panel_origin_contract', $source);
        Assert::stringContainsString('synthetic_prepare_contract', $source);
        Assert::stringContainsString('UC008|MANAGER-E2E|', $source);
        Assert::stringContainsString('UC008-E2E-MANAGER:', $source);
        Assert::stringContainsString("PANEL|", $source);

        foreach ([
            'INSERT INTO',
            'UPDATE errors_verifactu',
            'UPDATE sif_incident_action',
            'DELETE FROM',
            'issueInvoice(',
            'registerPayment(',
        ] as $forbidden) {
            if (stripos($source, $forbidden) !== false) {
                Assert::fail('Manager evidence verifier must remain read-only: ' . $forbidden);
            }
        }
    }

    private function service(\PDO $db): IncidentLifecycleService
    {
        return new IncidentLifecycleService(
            $db,
            new TransactionRunner($db),
            new IncidentRepository(),
            new IncidentActionRepository(),
            ['AUDITOR_FISCAL', 'SIF_ADMIN'],
            ['SIF_ADMIN']
        );
    }

    private function manager(): array
    {
        return [
            'actor_id' => 'manager-e2e',
            'roles' => ['SIF_ADMIN'],
            'request_id' => 'UC008-E2E-MANAGER:TEST',
        ];
    }
}

<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\{XmlCodec, ResponseParser};
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\{FiscalSubsanationWorkflow, FiscalRecordUc074ApiRequest, FiscalSubsanationAeatState};
use Prisma\Sif\Tests\Support\{SubsanationDatabase, Assert, AeatFixtures};

final class FiscalSubsanationWorkflowTest
{
    private function actor(string $role = 'FACTURACIO'): array
    {
        return ['actor_id' => 'synthetic-operator', 'request_id' => 'synthetic-hmac-request', 'roles' => [$role]];
    }

    private function workflow(SubsanationDatabase $db, array $policy = []): FiscalSubsanationWorkflow
    {
        return new FiscalSubsanationWorkflow($db, ['env' => 'test', 'fiscal_correction' => ['policy_version' => 'test-policy-v1']],
            array_replace(['approval_enabled' => true, 'execution_enabled' => true,
                'approval_roles' => ['FACTURACIO'], 'execution_roles' => ['FACTURACIO'],
                'allowed_record_types' => ['SUBSANACIO'], 'subsanacio_reason_codes' => ['TEST_REGISTRATION_ERROR']], $policy));
    }

    private function preview(SubsanationDatabase $db, string $kind = 'SIN_REGISTRO_PREVIO'): array
    {
        return ['action' => 'preview_record', 'uuid_factura' => $db->uuid, 'record_type' => 'SUBSANACIO',
            'input' => ['reason' => 'TEST_REGISTRATION_ERROR', 'reference' => 'TEST-UC076-001', 'subsanation_kind' => $kind]];
    }

    private function confirmation(SubsanationDatabase $db, string $kind = 'SIN_REGISTRO_PREVIO', string $suffix = '001'): array
    {
        $request = $this->preview($db, $kind);
        $request['input']['reference'] = 'TEST-UC076-' . $suffix;
        $preview = $this->workflow($db)->handle($this->actor(), $request);
        return array_replace($request, ['action' => 'approve_record',
            'approval_request_id' => 'test-approval-' . $suffix, 'expected_proposal_fingerprint' => $preview['proposal_fingerprint'],
            'approval_evidence' => ['legal_basis' => 'Synthetic approved registration-only correction',
                'business_facts' => 'The issued invoice is correct and its registration text is wrong']]);
    }

    private function execute(SubsanationDatabase $db, string $event, string $action = 'execute_record'): array
    {
        return ['action' => $action, 'uuid_factura' => $db->uuid, 'record_type' => 'SUBSANACIO', 'classification_event_uuid' => $event];
    }

    public function testPreviewReadsTheFrozenInvoiceWithoutCreatingAnyGraph(): void
    {
        $db = new SubsanationDatabase();
        $before = $db->query('SELECT * FROM factura')->fetchAll(\PDO::FETCH_ASSOC);
        $result = $this->workflow($db)->handle($this->actor(), $this->preview($db));
        Assert::same('PROPOSED', $result['state']);
        Assert::same('FROZEN_INVOICE_V1', $result['source']['contract']);
        Assert::same(false, isset($result['input']));
        Assert::same(1, $db->countRows('factura_registres'));
        Assert::same(0, $db->countRows('sif_audit_event'));
        Assert::same($before, $db->query('SELECT * FROM factura')->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function testApprovalExecutionAndRecoveryUseTheSameImmutableRecord(): void
    {
        $db = new SubsanationDatabase();
        $invoice = $db->query('SELECT * FROM factura')->fetch(\PDO::FETCH_ASSOC);
        $original = $db->query('SELECT * FROM factura_registres')->fetch(\PDO::FETCH_ASSOC);
        $confirmation = $this->confirmation($db);
        $approved = $this->workflow($db)->handle($this->actor(), $confirmation);
        Assert::same(1, $db->countRows('factura_registres'));
        $request = $this->execute($db, $approved['decision_event_uuid']);
        $first = $this->workflow($db)->handle($this->actor(), $request);
        $replay = $this->workflow($db)->handle($this->actor(), $request);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $replay['idempotency_reused']);
        Assert::same($first['fiscal_record']['hash'], $replay['fiscal_record']['hash']);
        Assert::same(2, $db->countRows('factura_registres'));
        Assert::same(2, $db->countRows('fiscal_queue'));
        Assert::same(1, $db->countRows('factura_registre_control'));
        Assert::same(3, $db->countRows('sif_audit_event'));
        Assert::same($invoice, $db->query('SELECT * FROM factura')->fetch(\PDO::FETCH_ASSOC));
        Assert::same($original, $db->query('SELECT * FROM factura_registres WHERE ID=1')->fetch(\PDO::FETCH_ASSOC));
        $record = $db->query('SELECT * FROM factura_registres WHERE ID=2')->fetch(\PDO::FETCH_ASSOC);
        $payload = json_decode($record['PAYLOAD_JSON'], true, 64, JSON_THROW_ON_ERROR);
        Assert::same('Formació', $payload['aeat']['record']['DescripcionOperacion']);
        Assert::same('S', $payload['aeat']['record']['Subsanacion']);
        Assert::same('X', $payload['aeat']['record']['RechazoPrevio']);
        Assert::same(FiscalSubsanationAeatState::PROTOCOL_VERSION, $payload['subsanation_state']['protocol_version']);
        Assert::same('ABSENT', $payload['subsanation_state']['remote_presence']);
        $xml = (new XmlCodec())->request($payload['aeat']);
        $control = $db->query('SELECT * FROM factura_registre_control')->fetch(\PDO::FETCH_ASSOC);
        Assert::same(hash('sha256', $xml), $control['XML_HASH']);
        Assert::same('ACCEPTED', (new ResponseParser())->parse(AeatFixtures::response($payload['aeat']), $payload['aeat'])['status']);
        Assert::same(true, $this->workflow($db)->handle($this->actor(), $confirmation)['idempotency_reused']);
    }

    public function testEveryCanonicalModeCanExecuteThroughTheSameService(): void
    {
        foreach (['SUBSANACION' => 'ACCEPTED', 'RECHAZO_PREVIO' => 'ACCEPTED',
            'SIN_REGISTRO_PREVIO' => 'REJECTED', 'SUBSANACION_RECHAZADA' => 'ACCEPTED'] as $kind => $state) {
            $db = new SubsanationDatabase($state);
            if (in_array($kind, ['RECHAZO_PREVIO', 'SUBSANACION_RECHAZADA'], true)) {
                $first = $this->workflow($db)->handle($this->actor(), $this->confirmation($db, 'SUBSANACION'));
                $this->workflow($db)->handle($this->actor(), $this->execute($db, $first['decision_event_uuid']));
                $db->setTerminal(2, 'REJECTED');
            }
            $approved = $this->workflow($db)->handle($this->actor(), $this->confirmation($db, $kind, '002'));
            $result = $this->workflow($db)->handle($this->actor(), $this->execute($db, $approved['decision_event_uuid']));
            Assert::same('QUEUED', $result['state']);
            $control = $db->query('SELECT * FROM factura_registre_control ORDER BY ID DESC LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
            Assert::same($kind, $control['CORRECTION_KIND']);
            Assert::same($kind === 'SIN_REGISTRO_PREVIO' ? 1 : 0, (int) $control['WITHOUT_PREVIOUS_RECORD']);
            Assert::same($kind === 'SUBSANACION' ? 0 : 1, (int) $control['REJECTION_PREVIOUS']);
        }
    }

    public function testRejectedSubsanationModeCannotBeUsedForAnOriginalAlta(): void
    {
        $db = new SubsanationDatabase();
        Assert::throws(SifException::class,
            fn () => $this->workflow($db)->handle($this->actor(), $this->preview($db, 'SUBSANACION_RECHAZADA')), 409);
    }

    public function testReadOnlyRecoveryStillWorksWhenWriteFlagsAreOff(): void
    {
        $db = new SubsanationDatabase();
        $approved = $this->workflow($db)->handle($this->actor(), $this->confirmation($db));
        $result = $this->workflow($db, ['approval_enabled' => false, 'execution_enabled' => false])
            ->handle($this->actor(), $this->execute($db, $approved['decision_event_uuid'], 'get_record'));
        Assert::same('APPROVED_PENDING_EXECUTION', $result['state']);
        Assert::same(1, $db->countRows('factura_registres'));
    }

    public function testNoPermissionOrDisabledFlagCanStartAnExecution(): void
    {
        $db = new SubsanationDatabase();
        Assert::throws(SifException::class,
            fn () => $this->workflow($db)->handle($this->actor('CONSULTA'), $this->preview($db)), 403);
        Assert::throws(SifException::class,
            fn () => $this->workflow($db, ['approval_enabled' => false])->handle($this->actor(), $this->preview($db)), 403);
        Assert::same(0, $db->countRows('sif_audit_event'));
    }

    public function testTheBrowserCannotSupplyFiscalTreesOrChangeTheExecutedCommand(): void
    {
        $db = new SubsanationDatabase();
        foreach (['aeat', 'corrected_fields', 'subsanation_source', 'subsanation_state'] as $field) {
            $request = $this->preview($db);
            $request['input'][$field] = [];
            Assert::throws(SifException::class, fn () => $this->workflow($db)->handle($this->actor(), $request), 422);
        }
        $execute = $this->execute($db, '22222222-2222-4222-8222-222222222222');
        Assert::throws(SifException::class, fn () => (new FiscalRecordUc074ApiRequest())->parse($execute + ['input' => ['reason' => 'OTHER']]), 422);
    }

    public function testAChangedProposalRequiresAnotherPreview(): void
    {
        $db = new SubsanationDatabase();
        $request = $this->confirmation($db);
        $request['input']['detail'] = 'Changed after preview';
        Assert::throws(SifException::class, fn () => $this->workflow($db)->handle($this->actor(), $request), 409);
        Assert::same(0, $db->countRows('sif_audit_event'));
    }

    public function testAStaleAeatStateBlocksExecutionOfAnExistingApproval(): void
    {
        $db = new SubsanationDatabase();
        $approved = $this->workflow($db)->handle($this->actor(), $this->confirmation($db));
        $db->exec("UPDATE fiscal_queue SET STATUS='REVIEW'");
        Assert::throws(SifException::class,
            fn () => $this->workflow($db)->handle($this->actor(), $this->execute($db, $approved['decision_event_uuid'])), 409);
        Assert::same(1, $db->countRows('factura_registres'));
    }

    public function testMissingOrAlteredSourceNeverBecomesASyntheticFiscalRecord(): void
    {
        foreach (['missing', 'altered'] as $case) {
            $db = new SubsanationDatabase();
            $record = json_decode($db->query('SELECT PAYLOAD_JSON FROM factura_registres')->fetchColumn(), true);
            if ($case === 'missing') {
                unset($record['fiscal_snapshot']);
            } else {
                $record['fiscal_snapshot']['invoice']['totals']['total'] = '999.00';
            }
            $db->prepare('UPDATE factura_registres SET PAYLOAD_JSON = ?')->execute([json_encode($record)]);
            Assert::throws(SifException::class, fn () => $this->workflow($db)->handle($this->actor(), $this->preview($db)), 409);
            Assert::same(0, $db->countRows('sif_audit_event'));
        }
    }

    public function testControlOrAuditSqlFailureRollsBackTheWholeCorrection(): void
    {
        foreach (['INSERT INTO factura_registre_control', 'INSERT INTO sif_audit_event'] as $sql) {
            $db = new SubsanationDatabase();
            $approved = $this->workflow($db)->handle($this->actor(), $this->confirmation($db));
            $db->failPrepareContaining = $sql;
            Assert::throws(\PDOException::class,
                fn () => $this->workflow($db)->handle($this->actor(), $this->execute($db, $approved['decision_event_uuid'])));
            Assert::same(1, $db->countRows('factura_registres'));
            Assert::same(1, $db->countRows('fiscal_queue'));
            Assert::same(0, $db->countRows('factura_registre_control'));
            Assert::same(1, $db->countRows('sif_audit_event'));
        }
    }

    public function testLostCommitAcknowledgementIsRecoveredWithoutAnotherFiscalRecord(): void
    {
        $db = new SubsanationDatabase();
        $approved = $this->workflow($db)->handle($this->actor(), $this->confirmation($db));
        $db->failCommitAt = $db->commits + 1;
        $db->durableOnFailure = true;
        $request = $this->execute($db, $approved['decision_event_uuid']);
        Assert::throws(SifException::class, fn () => $this->workflow($db)->handle($this->actor(), $request), 503);
        $status = $this->workflow($db)->handle($this->actor(), $this->execute($db, $approved['decision_event_uuid'], 'get_record'));
        Assert::same('QUEUED', $status['state']);
        Assert::same(true, $this->workflow($db)->handle($this->actor(), $request)['idempotency_reused']);
        Assert::same(2, $db->countRows('factura_registres'));
        Assert::same(3, $db->countRows('sif_audit_event'));
    }

    public function testACommitFailureBeforeDurabilityLeavesTheApprovalAvailable(): void
    {
        $db = new SubsanationDatabase();
        $approved = $this->workflow($db)->handle($this->actor(), $this->confirmation($db));
        $db->failCommitAt = $db->commits + 1;
        Assert::throws(SifException::class,
            fn () => $this->workflow($db)->handle($this->actor(), $this->execute($db, $approved['decision_event_uuid'])), 503);
        Assert::same(1, $db->countRows('factura_registres'));
        Assert::same('APPROVED_PENDING_EXECUTION', $this->workflow($db)->handle($this->actor(),
            $this->execute($db, $approved['decision_event_uuid'], 'get_record'))['state']);
    }

    public function testApprovalCommitWithLostAcknowledgementCanBeRecoveredByTheSameRequest(): void
    {
        $db = new SubsanationDatabase();
        $request = $this->confirmation($db);
        $db->failCommitAt = $db->commits + 2; // source read commits first, approval second
        $db->durableOnFailure = true;
        Assert::throws(SifException::class, fn () => $this->workflow($db)->handle($this->actor(), $request), 503);
        Assert::same(1, $db->countRows('sif_audit_event'));
        Assert::same(true, $this->workflow($db)->handle($this->actor(), $request)['idempotency_reused']);
        Assert::same(1, $db->countRows('sif_audit_event'));
    }

    public function testApprovalReplayRejectsChangedEvidenceOrActor(): void
    {
        $db = new SubsanationDatabase();
        $request = $this->confirmation($db);
        $this->workflow($db)->handle($this->actor(), $request);
        $changed = $request;
        $changed['approval_evidence']['business_facts'] = 'Different material facts after confirmation';
        Assert::throws(SifException::class, fn () => $this->workflow($db)->handle($this->actor(), $changed), 409);
        Assert::throws(SifException::class,
            fn () => $this->workflow($db)->handle(array_replace($this->actor(), ['actor_id' => 'another-user']), $request), 409);
        Assert::same(1, $db->countRows('sif_audit_event'));
    }

    public function testAnApprovalCannotBeUsedForAnotherInvoiceOrEnvironment(): void
    {
        $db = new SubsanationDatabase();
        $approved = $this->workflow($db)->handle($this->actor(), $this->confirmation($db));
        $request = $this->execute($db, $approved['decision_event_uuid']);
        $request['uuid_factura'] = '22222222-2222-4222-8222-222222222222';
        Assert::throws(SifException::class, fn () => $this->workflow($db)->handle($this->actor(), $request), 409);
        $db->exec("UPDATE sif_audit_event SET SOURCE_ENVIRONMENT='PRODUCTION'");
        Assert::throws(SifException::class, fn () => $this->workflow($db)->handle($this->actor(),
            $this->execute($db, $approved['decision_event_uuid'], 'get_record')), 409);
    }

    public function testRevokedApprovingRoleAndDifferentPolicyBlockNewExecution(): void
    {
        $db = new SubsanationDatabase();
        $approved = $this->workflow($db)->handle($this->actor(), $this->confirmation($db));
        $request = $this->execute($db, $approved['decision_event_uuid']);
        Assert::throws(SifException::class, fn () => $this->workflow($db,
            ['approval_roles' => ['SECRETARIA']])->handle($this->actor(), $request), 403);
        $data = json_decode($db->query('SELECT CHANGESET_JSON FROM sif_audit_event')->fetchColumn(), true);
        $data['classification']['policy_version'] = 'old-policy';
        $db->prepare('UPDATE sif_audit_event SET CHANGESET_JSON=?')->execute([json_encode($data)]);
        Assert::throws(SifException::class, fn () => $this->workflow($db)->handle($this->actor(), $request), 409);
        Assert::same(1, $db->countRows('factura_registres'));
    }

    public function testDeliveryIsReportedSeparatelyFromAeatAcceptance(): void
    {
        $db = new SubsanationDatabase();
        $approved = $this->workflow($db)->handle($this->actor(), $this->confirmation($db));
        $this->workflow($db)->handle($this->actor(), $this->execute($db, $approved['decision_event_uuid']));
        $db->setTerminal(2, 'REJECTED');
        $status = $this->workflow($db)->handle($this->actor(), $this->execute($db, $approved['decision_event_uuid'], 'get_record'));
        Assert::same('REQUIRES_REVIEW', $status['state']);
        Assert::same('DEAD_LETTER', $status['delivery']['STATUS']);
        Assert::same('REJECTED', $status['aeat']['ESTAT_AEAT']);
        Assert::same(2, $db->countRows('factura_registres'));
    }

    public function testSnapshotFingerprintIsCheckedEvenIfTheOuterRecordDigestIsValid(): void
    {
        $db = new SubsanationDatabase();
        $payload = json_decode($db->query('SELECT PAYLOAD_JSON FROM factura_registres')->fetchColumn(), true);
        $payload['fiscal_snapshot']['invoice']['totals']['total'] = '999.00';
        $db->prepare('UPDATE factura_registres SET PAYLOAD_JSON=?, HASH_FACT=?')->execute([
            json_encode($payload), (new \Prisma\Sif\Domain\HashCalculator())->calculate($payload, null)]);
        Assert::throws(SifException::class, fn () => $this->workflow($db)->handle($this->actor(), $this->preview($db)), 409);
        Assert::same(0, $db->countRows('sif_audit_event'));
    }

    public function testTheCorrectionChainsToTheGlobalHeadOfAnotherInvoice(): void
    {
        $db = new SubsanationDatabase();
        $original = json_decode($db->query('SELECT PAYLOAD_JSON FROM factura_registres')->fetchColumn(), true);
        $other = $original;
        $other['uuid_factura'] = '22222222-2222-4222-8222-222222222222';
        $other['num_visible'] = 'A2026/000002';
        $other['fiscal_order'] = 2;
        $other['fiscal_snapshot']['invoice']['number'] = $other['num_visible'];
        $other['fiscal_snapshot_sha256'] = (new \Prisma\Sif\Service\PayloadIdempotencyValidator())->calculateHash($other['fiscal_snapshot']);
        $fields = $original['aeat']['record'];
        $fields['IDFactura']['NumSerieFactura'] = $other['num_visible'];
        $other['aeat'] = (new \Prisma\Sif\Aeat\RecordFactory())->freeze('RegistroAlta', $original['aeat']['header'],
            $fields, $original['aeat'], new \DateTimeImmutable('2026-10-01T12:00:01+02:00'));
        $prior = $db->query('SELECT HASH_FACT FROM factura_registres')->fetchColumn();
        $hash = (new \Prisma\Sif\Domain\HashCalculator())->calculate($other, $prior);
        $db->prepare('INSERT INTO factura VALUES (?,?,?,?,?,?,?,?,?)')->execute([$other['uuid_factura'],
            $other['num_visible'], 'F1', 'ISSUED', 'ACCEPTED', '2026-10-01 12:00:01', 'Other test', '12345678Z', '120.00']);
        $db->prepare('INSERT INTO factura_registres (UUID_FACTURA,FISCAL_ORDER,TIPUS_REGISTRE,HASH_FACT,HASH_FACT_ANT,PAYLOAD_JSON,ESTAT_AEAT) VALUES (?,2,?,?,?,?,?)')
            ->execute([$other['uuid_factura'], 'ALTA', $hash, $prior, json_encode($other), 'ACCEPTED']);
        $db->prepare('UPDATE fiscal_chain_state SET LAST_FISCAL_ORDER=2,LAST_HASH=?')->execute([$hash]);
        $approved = $this->workflow($db)->handle($this->actor(), $this->confirmation($db));
        $this->workflow($db)->handle($this->actor(), $this->execute($db, $approved['decision_event_uuid']));
        $control = $db->query('SELECT * FROM factura_registre_control')->fetch(\PDO::FETCH_ASSOC);
        Assert::same(2, (int) $control['PREVIOUS_REGISTRE_ID']);
        Assert::same(3, (int) $control['FACTURA_REGISTRE_ID']);
        $record = $db->query('SELECT * FROM factura_registres WHERE ID=3')->fetch(\PDO::FETCH_ASSOC);
        Assert::same($hash, $record['HASH_FACT_ANT']);
        $native = json_decode($record['PAYLOAD_JSON'], true)['aeat'];
        Assert::same($other['aeat']['record']['Huella'], $native['record']['Encadenamiento']['RegistroAnterior']['Huella']);
        Assert::same('A2026/000001', $native['record']['IDFactura']['NumSerieFactura']);
    }

    public function testEvidenceWhitespaceDoesNotBreakApprovalRecovery(): void
    {
        $db = new SubsanationDatabase();
        $request = $this->confirmation($db);
        $request['approval_evidence']['legal_basis'] = '  ' . $request['approval_evidence']['legal_basis'] . '  ';
        $this->workflow($db)->handle($this->actor(), $request);
        Assert::same(true, $this->workflow($db)->handle($this->actor(), $request)['idempotency_reused']);
        Assert::same(1, $db->countRows('sif_audit_event'));
    }

    public function testInconsistentTerminalDeliveryCannotProduceAProposal(): void
    {
        foreach ([['RETRY', 1], ['SENT', 1], ['SENT', 0], ['DEAD_LETTER', 0]] as [$status, $attempts]) {
            $db = new SubsanationDatabase();
            $db->prepare('UPDATE fiscal_queue SET STATUS=?,ATTEMPTS=?')->execute([$status, $attempts]);
            Assert::throws(SifException::class, fn () => $this->workflow($db)->handle($this->actor(), $this->preview($db)), 409);
            Assert::same(0, $db->countRows('sif_audit_event'));
        }
    }

    public function testPendingZeroNeverCreatesAProposalApprovalOrCorrection(): void
    {
        $db = new SubsanationDatabase('PENDING');
        foreach (['SUBSANACION', 'RECHAZO_PREVIO', 'SIN_REGISTRO_PREVIO', 'SUBSANACION_RECHAZADA'] as $kind) {
            Assert::throws(SifException::class,
                fn () => $this->workflow($db)->handle($this->actor(), $this->preview($db, $kind)), 409);
        }
        Assert::same(1, $db->countRows('factura_registres'));
        Assert::same(1, $db->countRows('fiscal_queue'));
        Assert::same(0, $db->countRows('sif_audit_event'));
        Assert::same(0, $db->countRows('aeat_submission_attempt'));
    }

    public function testRepeatedRejectionWithoutAnyRegisteredVersionKeepsFlagX(): void
    {
        $db = new SubsanationDatabase();
        $first = $this->workflow($db)->handle($this->actor(), $this->confirmation($db));
        $this->workflow($db)->handle($this->actor(), $this->execute($db, $first['decision_event_uuid']));
        $db->setTerminal(2, 'REJECTED');
        foreach (['SUBSANACION_RECHAZADA', 'RECHAZO_PREVIO'] as $wrong) {
            Assert::throws(SifException::class,
                fn () => $this->workflow($db)->handle($this->actor(), $this->preview($db, $wrong)), 409);
        }
        $next = $this->workflow($db)->handle($this->actor(), $this->confirmation($db, 'SIN_REGISTRO_PREVIO', '002'));
        $this->workflow($db)->handle($this->actor(), $this->execute($db, $next['decision_event_uuid']));
        $payload = json_decode($db->query('SELECT PAYLOAD_JSON FROM factura_registres WHERE ID=3')->fetchColumn(), true);
        Assert::same('X', $payload['aeat']['record']['RechazoPrevio']);
        Assert::same('ABSENT', $payload['subsanation_state']['remote_presence']);
        Assert::same(2, $payload['subsanation_state']['latest_terminal']['record_id']);
    }

    public function testMissingContradictoryAndUncertainEvidenceCannotAuthorizeAbsence(): void
    {
        foreach ([
            "DELETE FROM aeat_submission_attempt",
            "UPDATE aeat_submission_attempt SET STATUS='UNCERTAIN'",
            "UPDATE aeat_submission_attempt SET REQUEST_HASH='altered'",
            "UPDATE aeat_submission_attempt SET EVIDENCE_RESPONSE_SHA256='altered'",
            "UPDATE aeat_submission_attempt SET EVIDENCE_HTTP_STATUS=500",
            "UPDATE aeat_submission_attempt SET FINISHED_AT=NULL",
            "UPDATE aeat_submission_attempt SET ATTEMPT_NO=2",
            "UPDATE aeat_submission_attempt SET ENVIRONMENT='production',RELEASE_ID=NULL",
            "UPDATE factura_registres SET AEAT_RESPONSE_JSON='{}'",
            "UPDATE factura_registres SET XML_PAYLOAD='altered'",
            "UPDATE fiscal_queue SET STATUS='REVIEW'",
            "UPDATE fiscal_queue SET STATUS='PROCESSING'",
            "UPDATE factura_registres SET ESTAT_AEAT='ERROR'",
        ] as $sql) {
            $db = new SubsanationDatabase();
            $db->exec($sql);
            Assert::throws(SifException::class, fn () => $this->workflow($db)->handle($this->actor(), $this->preview($db)), 409);
            Assert::same(1, $db->countRows('factura_registres'));
            Assert::same(0, $db->countRows('sif_audit_event'));
        }
        $db = new SubsanationDatabase();
        $db->setTerminal(1, 'REJECTED', ['duplicate' => true]);
        Assert::throws(SifException::class, fn () => $this->workflow($db)->handle($this->actor(), $this->preview($db)), 409);
    }

    public function testChangedLatestAttemptInvalidatesApprovalEvenWhenQueueStateStaysTerminal(): void
    {
        $db = new SubsanationDatabase();
        $approved = $this->workflow($db)->handle($this->actor(), $this->confirmation($db));
        $db->setTerminal(1, 'REJECTED');
        Assert::throws(SifException::class,
            fn () => $this->workflow($db)->handle($this->actor(), $this->execute($db, $approved['decision_event_uuid'])), 409);
        Assert::same(1, $db->countRows('factura_registres'));
    }

    public function testOldUnexecutedApprovalNeedsNewProposalWhileExecutedReplayStaysImmutable(): void
    {
        foreach ([false, true] as $executed) {
            $db = new SubsanationDatabase('ACCEPTED');
            $approved = $this->workflow($db)->handle($this->actor(), $this->confirmation($db, 'SUBSANACION'));
            $request = $this->execute($db, $approved['decision_event_uuid']);
            if ($executed) $this->workflow($db)->handle($this->actor(), $request);
            // Simulate a genuinely older, internally consistent approval command.
            $event = $db->query('SELECT * FROM sif_audit_event WHERE ID=1')->fetch(\PDO::FETCH_ASSOC);
            $data = json_decode($event['CHANGESET_JSON'], true);
            $data['approved_record_input']['subsanation_state'] = array_intersect_key(
                $data['approved_record_input']['subsanation_state'],
                array_flip(['source_fingerprint', 'queue_status', 'queue_attempts']));
            $data['request_fingerprint'] = (new \Prisma\Sif\Service\FiscalRecordUc074Fingerprint())
                ->calculate('SUBSANACIO', $data['approved_record_input']);
            if (!$executed) {
                $db->prepare('UPDATE sif_audit_event SET CHANGESET_JSON=? WHERE ID=1')->execute([json_encode($data)]);
                Assert::throws(SifException::class, fn () => $this->workflow($db)->handle($this->actor(), $request), 409);
                Assert::same(1, $db->countRows('factura_registres'));
            } else {
                // The immutable, already executed command is intentionally kept;
                // no current source proof is needed for an exact retry after ACK loss.
                $db->exec('DELETE FROM aeat_submission_attempt');
                Assert::same(true, $this->workflow($db)->handle($this->actor(), $request)['idempotency_reused']);
                Assert::same(2, $db->countRows('factura_registres'));
            }
        }
    }

    public function testTerminalProofReadOnlyModeAcquiresNoWriteLocks(): void
    {
        $db = new SubsanationDatabase();
        $record = $db->query('SELECT * FROM factura_registres')->fetch(\PDO::FETCH_ASSOC);
        $queue = $db->query('SELECT * FROM fiscal_queue')->fetch(\PDO::FETCH_ASSOC);
        $db->executedSql = [];
        $proof = (new FiscalSubsanationAeatState())->terminalProof($db, $record, $queue);
        Assert::same('REJECTED', $proof['status']);
        Assert::same(false, $db->inTransaction());
        foreach ($db->executedSql as $sql) {
            Assert::same(false, str_contains(strtoupper($sql), 'FOR UPDATE'));
            Assert::same(true, str_starts_with(ltrim(strtoupper($sql)), 'SELECT'));
        }
    }

    public function testTerminalProofRejectsAnAmbiguousLatestAttemptAndCrossRecordBinding(): void
    {
        foreach (['ambiguous', 'cross-record'] as $case) {
            $db = new SubsanationDatabase();
            $record = $db->query('SELECT * FROM factura_registres')->fetch(\PDO::FETCH_ASSOC);
            $queue = $db->query('SELECT * FROM fiscal_queue')->fetch(\PDO::FETCH_ASSOC);
            $db->prepare('INSERT INTO factura_registres (UUID_FACTURA,FISCAL_ORDER,TIPUS_REGISTRE,HASH_FACT,PAYLOAD_JSON,ESTAT_AEAT)
                VALUES (?,2,?,?,?,?)')->execute([$db->uuid, 'SUBSANACIO', str_repeat('a', 64), '{}', 'REJECTED']);
            if ($case === 'ambiguous') {
                // The real uniqueness key is (record, attempt_no), not (queue, attempt_no).
                $db->exec("INSERT INTO aeat_submission_attempt (UUID_ATTEMPT,FACTURA_REGISTRE_ID,FISCAL_QUEUE_ID,ATTEMPT_NO)
                    VALUES ('31000000-0000-4000-8000-000000999999',2,1,1)");
            } else {
                $db->exec('UPDATE aeat_submission_attempt SET FACTURA_REGISTRE_ID=2');
            }
            $error = Assert::throws(SifException::class,
                fn () => (new FiscalSubsanationAeatState())->terminalProof($db, $record, $queue), 409);
            Assert::stringContainsString($case === 'ambiguous' ? 'ambiguous' : 'not bound', $error->getMessage());
        }
    }

    public function testRegisteredHistoryDoesNotPermitMixedEnvironmentsOrDuplicateRejections(): void
    {
        foreach (['environment', 'duplicate'] as $case) {
            $db = new SubsanationDatabase('ACCEPTED');
            $approved = $this->workflow($db)->handle($this->actor(), $this->confirmation($db, 'SUBSANACION'));
            $this->workflow($db)->handle($this->actor(), $this->execute($db, $approved['decision_event_uuid']));
            $db->setTerminal(2, 'REJECTED', $case === 'duplicate' ? ['duplicate' => true] : []);
            if ($case === 'environment') {
                $db->exec("UPDATE aeat_submission_attempt SET ENVIRONMENT='production',RELEASE_ID='test-release-20261028'
                    WHERE FACTURA_REGISTRE_ID=2");
            }
            $error = Assert::throws(SifException::class,
                fn () => $this->workflow($db)->handle($this->actor(), $this->preview($db, 'SUBSANACION_RECHAZADA')), 409);
            Assert::stringContainsString($case === 'environment' ? 'environments' : 'Duplicate', $error->getMessage());
            Assert::same(2, $db->countRows('factura_registres'));
        }
    }
}

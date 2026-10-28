<?php

declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RefundRegistrationEvidenceVerifier;
use Prisma\Sif\Service\RefundRegistrationEvidenceSource;
use Prisma\Sif\Service\RefundRegistrationJournal;
use Prisma\Sif\Service\RefundRegistrationRequest;
use Prisma\Sif\Service\RefundRegistrationSourceResolver;
use Prisma\Sif\Service\RefundRegistrationWorkflow;
use Prisma\Sif\Service\RefundRegistrationMonetaryLineage;
use Prisma\Sif\Service\RefundRegistrationFundWriter;
use Prisma\Sif\Domain\CreditCompensationReceiptIdentity;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\RefundWorkflowPdo;

/** Real workflow, gateway, writers and repositories. PDO models selected SQL, transactions and savepoints only. */
final class RefundRegistrationWorkflowTest
{
    public function testPreviewDoesNotCreateAnyMoneyAndRedactsPrivateEvidence(): void
    {
        $f = $this->fixture(); $view = $this->preview($f);
        Assert::same('PREVIEWED', $view['state']);
        Assert::same([2, 2, 3, 0], $this->money($f->db));
        Assert::same('60.00', $view['proposal']['amount']);
        Assert::same(2, count($view['proposal']['allocations']));
        Assert::same(false, str_contains(json_encode($view), $f->evidence['beneficiary']['destination_sha256']));
        Assert::same(false, str_contains(json_encode($view), $f->evidence['source_evidence_sha256']));
        Assert::same(false, str_contains(json_encode($view), $f->evidence['beneficiary']['ref']));
        Assert::same(['REQUESTED', 'SUCCEEDED'], array_column($f->db->state['audit_events'], 'RESULT'));
        Assert::same(['acquire', 'release'], array_column($f->db->lockCalls, 0));
    }

    public function testConfirmCreatesOneRefundForNInvoicesAndCompleteProvenance(): void
    {
        $f = $this->fixture(); $preview = $this->preview($f); $result = $this->confirm($f, $preview);
        Assert::same('COMPLETED', $result['state']);
        Assert::same('QUEUED', $result['notification']['status']);
        Assert::same([3, 4, 5, 3], $this->money($f->db));
        Assert::same(1, $f->db->paymentInsertAttempts);
        Assert::same(2, $result['result']['allocation_count']);
        Assert::same(1, count($f->db->state['operational']));
        Assert::same(3, count($f->db->state['sif_audit']));
        $payment = $f->db->state['payments'][$result['uuid_payment']];
        Assert::same(null, $payment['DS_ORDER']);
        Assert::same($f->evidence['external_refund_id'], $payment['PROVIDER_REF']);
        Assert::same($f->evidence['reference'], $payment['REFERENCIA_BANCARIA']);
        $events = $f->db->state['audit_events'];
        Assert::same(['VIEW', 'VIEW', 'LINK_REFUND', 'LINK_REFUND', 'VIEW', 'VIEW'], array_column($events, 'ACTION'));
        Assert::same(3, count(array_unique(array_column($events, 'REQUEST_ID'))));
        foreach ([0, 2, 4] as $i) {
            $terminal = json_decode($events[$i + 1]['CHANGESET_JSON'], true);
            Assert::same($events[$i]['UUID_EVENT'], $terminal['_uc086']['request_event_uuid']);
        }
    }

    public function testMultipleEnrollmentsOfOneInvoiceAreAggregatedExactly(): void
    {
        $f = $this->fixture();
        $newSource = '99999999-9999-4999-8999-999999999999';
        $f->db->state['funds'][RefundWorkflowPdo::SOURCE_TWO]['IMPORT'] = '60.00';
        $f->db->state['funds'][$newSource] = array_replace($f->db->state['funds'][RefundWorkflowPdo::SOURCE_TWO],
            ['ID' => 4, 'UUID_MOVEMENT' => $newSource, 'IDEMPOTENCY_KEY' => 'SOURCE-4', 'ID_INSC_DESTI' => 30, 'IMPORT' => '20.00']);
        $f->evidence['allocations'][] = array_replace($f->evidence['allocations'][0], ['source_enrollment_id' => 30, 'amount' => '10.00']);
        $f->evidence['amount'] = '70.00';
        $r = $this->confirm($f, $this->preview($f));
        Assert::same(3, $r['result']['allocation_count']); Assert::same(2, $r['result']['invoice_count']);
        $rows = array_values(array_filter($f->db->state['allocations'], fn ($a) => $a['UUID_PAYMENT'] === $r['uuid_payment']));
        Assert::same(['50.00', '20.00'], array_column($rows, 'IMPORT_ASSIGNAT'));
    }

    public function testReplayAndStatusUseCommittedEffectsWithoutRecalculatingSpentFunds(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $first = $this->confirm($f, $p);
        $before = $this->money($f->db); $second = $this->confirm($f, $p);
        Assert::same($first['uuid_payment'], $second['uuid_payment']); Assert::same(true, $second['idempotency_reused']);
        Assert::same($before, $this->money($f->db)); Assert::same(1, $f->db->paymentInsertAttempts);
        $status = $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']]);
        Assert::same($first['uuid_payment'], $status['uuid_payment']);
        Assert::same(1, count($f->db->state['notices']));
        Assert::same(1, count($f->db->state['operational']));
    }

    public function testSourceDriftRejectsConfirmationAndCanBePreviewedAgain(): void
    {
        $f = $this->fixture(); $p = $this->preview($f);
        $f->db->state['funds'][RefundWorkflowPdo::SOURCE_TWO]['NOTES'] = 'reconciled source';
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 409);
        Assert::same(0, $f->db->paymentInsertAttempts);
        $next = $this->preview($f); Assert::notSame($p['preview_hash'], $next['preview_hash']);
        Assert::same('COMPLETED', $this->confirm($f, $next)['state']);
    }

    public function testExpiredPreviewRejectsBeforeMoney(): void
    {
        $f = $this->fixture(); $p = $this->preview($f);
        $this->mutateLatestCase($f->db, static function (&$case) { $case['expires_at'] = time() - 1; });
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 409);
        Assert::same(0, $f->db->paymentInsertAttempts);
    }

    public function testChangedEvidenceCannotRewriteFrozenDestinationOrDecision(): void
    {
        $f = $this->fixture(); $p = $this->preview($f);
        $f->evidence['beneficiary']['destination_sha256'] = str_repeat('9', 64);
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 409);
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        Assert::same(0, $f->db->paymentInsertAttempts);
    }

    public function testUnavailableEvidencePreservesFinancialStatusAndPreventsConfirmation(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $r = $this->confirm($f, $p); $f->evidenceUnavailable = true;
        $status = $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']]);
        Assert::same('COMPLETED', $status['state']); Assert::same($r['uuid_payment'], $status['uuid_payment']);
        Assert::same('UNAVAILABLE', $status['external_evidence_state']);
        Assert::same(false, $status['proposal']['beneficiary']['destination_verified']);
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 503);
        Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testWrongActorAndReadOnlyRoleAreAuditedRejections(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $f->actor['actor_id'] = 'another-operator';
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 403);
        $f->actor['actor_id'] = 'accounting-test'; $f->actor['roles'] = ['AUDITOR'];
        Assert::same('PREVIEWED', $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']])['state']);
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 403);
        Assert::same('REJECTED', end($f->db->state['audit_events'])['RESULT']);
        Assert::same(0, $f->db->paymentInsertAttempts);
    }

    public function testBrowserMoneyAndActorFieldsAreRejectedBeforeEvidenceRead(): void
    {
        foreach (['amount', 'actor_id', 'provider_verified', 'destination', 'idempotency_key'] as $field) {
            $f = $this->fixture(); $raw = $this->previewInput($f) + [$field => 'spoof'];
            Assert::throws(SifException::class, fn () => $this->command($f, $raw), 422);
            Assert::same(0, $f->evidenceReads); Assert::same(['REQUESTED', 'REJECTED'], array_column($f->db->state['audit_events'], 'RESULT'));
        }
    }

    public function testPlanRejectsUnbalancedMoneyDuplicateSourcesAndMoreThanFiftyParts(): void
    {
        $f = $this->fixture(); $resolver = new RefundRegistrationSourceResolver();
        $bad = $f->evidence; $bad['amount'] = '60.01'; Assert::throws(SifException::class, fn () => $resolver->plan($bad), 409);
        $bad = $f->evidence; $bad['allocations'][] = $bad['allocations'][0]; $bad['amount'] = '100.00';
        Assert::throws(SifException::class, fn () => $resolver->plan($bad), 409);
        $bad = $f->evidence; $bad['allocations'] = array_fill(0, 51, $bad['allocations'][0]);
        Assert::throws(SifException::class, fn () => $resolver->plan($bad), 409);
        foreach ([60, 60.0, '60.001', '6e1'] as $amount) {
            Assert::throws(SifException::class, fn () => RefundRegistrationSourceResolver::cents($amount), 409);
        }
    }

    public function testAttestedOwnerAndConsentAreRequiredWithoutFiscalRecipientInference(): void
    {
        $f = $this->fixture(); $f->evidence['beneficiary']['ref'] = 'different-owner';
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        foreach ($f->evidence['allocations'] as &$part) { $part['ownership_basis'] = 'ASSIGNMENT'; $part['consent_evidence_ref'] = 'SIGNED-CONSENT-28'; }
        unset($part);
        Assert::same('PREVIEWED', $this->preview($f)['state']);
    }

    public function testUnconfirmedChargeAndAnotherInvoiceCannotFundRefund(): void
    {
        $f = $this->fixture(); $f->db->state['payments'][RefundWorkflowPdo::CHARGE]['ESTAT'] = 'PENDING';
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        $f = $this->fixture(); $f->evidence['allocations'][0]['uuid_factura'] = RefundWorkflowPdo::INVOICE_TWO;
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
    }

    public function testTransferredSourcesAndIncompleteOriginalReceiptListAreRejected(): void
    {
        $f = $this->fixture(); $f->db->state['funds'][RefundWorkflowPdo::SOURCE_TWO]['MOVEMENT_TYPE'] = 'INTERNAL_TRANSFER';
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        $f = $this->fixture(); $f->evidence['allocations'][0]['origin_payment_uuids'] = [RefundWorkflowPdo::CHARGE_TWO];
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
    }

    public function testNthFundFailureRollsBackRefundAllocationsAndFirstProvenance(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $before = $this->money($f->db); $f->db->failure = 'second-fund';
        $error = Assert::throws(\RuntimeException::class, fn () => $this->confirm($f, $p));
        Assert::same('injected second fund failure', $error->getMessage());
        Assert::same($before, $this->money($f->db)); Assert::same([], $f->db->state['claims']);
        Assert::same(1, count($f->db->state['sif_audit'])); Assert::same([], $f->db->state['operational']);
        Assert::same(['REQUESTED', 'FAILED'], array_column(array_slice($f->db->state['audit_events'], -2), 'RESULT'));
        $f->db->failure = null; Assert::same('COMPLETED', $this->confirm($f, $p)['state']);
    }

    public function testPartialProvenanceAndSuccessTraceFailuresRollBackAllEconomicEffects(): void
    {
        foreach (['second-provenance' => 'injected second provenance failure', 'terminal' => 'injected refund terminal failure',
            'completed-journal' => 'injected case journal failure', 'operational' => 'injected operational event failure'] as $failure => $message) {
            $f = $this->fixture(); $p = $this->preview($f); $before = $this->money($f->db); $f->db->failure = $failure;
            $error = Assert::throws(\RuntimeException::class, fn () => $this->confirm($f, $p));
            Assert::same($message, $error->getMessage());
            Assert::same($before, $this->money($f->db)); Assert::same(1, count($f->db->state['sif_audit']));
            Assert::same([], $f->db->state['operational']); Assert::same(false, $f->db->inTransaction());
        }
    }

    public function testCheckedLockAndSourceSqlFailClosedForPrepareExecuteAndSqlstate(): void
    {
        foreach (['GET_LOCK', 'SELECT UUID_FACTURA, NUM_VISIBLE'] as $sql) {
            foreach (['prepare', 'execute', 'state'] as $mode) {
                $f = $this->fixture(); $f->db->failSql = $sql; $f->db->failMode = $mode;
                Assert::throws(SifException::class, fn () => $this->preview($f), 503);
                Assert::same([2, 2, 3, 0], $this->money($f->db));
            }
        }
    }

    public function testRejectedBeginAndCommitCannotReturnFinancialSuccess(): void
    {
        foreach (['refuseBegin', 'refuseCommit'] as $field) {
            $f = $this->fixture(); $p = $this->preview($f); $f->db->$field = true;
            Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 503);
            Assert::same([2, 2, 3, 0], $this->money($f->db)); Assert::same(false, $f->db->inTransaction());
        }
    }

    public function testLostCommitAcknowledgementRecoversStatusWithoutSecondRefund(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $f->db->loseCommitAck = true;
        $error = Assert::throws(\RuntimeException::class, fn () => $this->confirm($f, $p));
        Assert::same('lost commit acknowledgement', $error->getMessage());
        $status = $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']]);
        Assert::same('COMPLETED', $status['state']); Assert::same('PENDING', $status['notification']['status']);
        $replay = $this->confirm($f, $p); Assert::same($status['uuid_payment'], $replay['uuid_payment']);
        Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testPostCommitNoticeFailureIsRecoverableWithoutRepeatingMoney(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $f->failNotice = true; $r = $this->confirm($f, $p);
        Assert::same('COMPLETED', $r['state']); Assert::same('PENDING', $r['notification']['status']);
        Assert::same([], $f->db->state['notices']); $before = $this->money($f->db);
        $f->failNotice = false; $notice = $this->command($f, ['action' => 'queue_refund_notice', 'case_id' => $p['case_id']]);
        Assert::same('QUEUED', $notice['notification']['status']); Assert::same($before, $this->money($f->db));
        Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testQueueBeforeFinancialCompletionIsRejected(): void
    {
        $f = $this->fixture(); $p = $this->preview($f);
        Assert::throws(SifException::class, fn () => $this->command($f, ['action' => 'queue_refund_notice', 'case_id' => $p['case_id']]), 409);
        Assert::same([], $f->db->state['notices']);
    }

    public function testReleaseFailurePreservesConfirmedFinancialResultAndIsVisible(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $f->db->refuseRelease = true;
        $r = $this->confirm($f, $p); Assert::same('COMPLETED', $r['state']); Assert::same('REVIEW_REQUIRED', $r['lock_release_state']);
        Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testExternalReceiptReuseChecksMetadataAndEntirePlanBeforeAdoption(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $first = $this->confirm($f, $p);
        $uuid = $first['uuid_payment']; $f->db->state['sif_audit'] = []; $f->db->state['payments'][$uuid]['IDEMPOTENCY_KEY'] = 'REFUND|REF:' . $f->evidence['reference'];
        $p = $this->preview($f); $r = $this->confirm($f, $p);
        Assert::same($uuid, $r['uuid_payment']); Assert::same(true, $r['idempotency_reused']); Assert::same(1, $f->db->paymentInsertAttempts);
        Assert::same(false, str_contains(json_encode($r), $f->evidence['reference']));
        $terminals = array_values(array_filter($f->db->state['audit_events'], static fn ($e) => $e['ACTION'] === 'LINK_REFUND' && $e['RESULT'] === 'REUSED'));
        Assert::same('REFUND|REF:' . $f->evidence['reference'], end($terminals)['PAYMENT_IDEMPOTENCY_KEY']);
        $f->db->state['sif_audit'] = []; $f->db->state['payments'][$uuid]['METODE'] = 'MANUAL';
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
    }

    public function testCompletedCaseDoesNotHideMissingProvenanceOrExtraFundExits(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $this->confirm($f, $p); array_pop($f->db->state['provenance']);
        Assert::throws(SifException::class, fn () => $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']]), 409);
    }

    public function testExistingMonetaryCreditIsConsumedWithoutSecondEnrollmentExit(): void
    {
        $f = $this->creditFixture(); $p = $this->preview($f); $beforeFunds = count($f->db->state['funds']);
        $r = $this->confirm($f, $p);
        Assert::same('COMPLETED', $r['state']); Assert::same('30.00', $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE']);
        Assert::same($beforeFunds, count($f->db->state['funds']));
        Assert::same(0, count(array_filter($f->db->state['funds'], static fn ($m) => $m['MOVEMENT_TYPE'] === 'REFUND_EXIT')));
        $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE'] = '10.00';
        $replay = $this->confirm($f, $p); Assert::same($r['uuid_payment'], $replay['uuid_payment']);
        Assert::same('10.00', $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE']);
    }

    public function testCreditZeroRemainderBecomesUsedAndReplayRemainsReadable(): void
    {
        $f = $this->creditFixture(); $f->evidence['amount'] = '50.00'; $f->evidence['allocations'][0]['amount'] = '50.00';
        $p = $this->preview($f); $this->confirm($f, $p);
        Assert::same('USED', $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['ESTAT']);
        Assert::same('COMPLETED', $this->confirm($f, $p)['state']);
    }

    public function testPromotionalWrongOwnerAndInsufficientCreditAreRejected(): void
    {
        foreach (['no-backing', 'wrong-owner', 'insufficient'] as $defect) {
            $f = $this->creditFixture();
            if ($defect === 'no-backing') $f->db->state['funds'] = array_filter($f->db->state['funds'], static fn ($r) => $r['MOVEMENT_TYPE'] !== 'CREDIT_CREATE');
            if ($defect === 'wrong-owner') $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['HOLDER_ID'] = 'other-owner';
            if ($defect === 'insufficient') $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE'] = '10.00';
            Assert::throws(SifException::class, fn () => $this->preview($f), 409); Assert::same(0, $f->db->paymentInsertAttempts);
        }
    }

    public function testCreditUpdateMustAffectExactlyOneRowAndRollbackRefundOnFailure(): void
    {
        $f = $this->creditFixture(); $p = $this->preview($f); $before = $this->money($f->db); $f->db->failure = 'credit-update';
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 409);
        Assert::same($before, $this->money($f->db)); Assert::same('50.00', $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE']);
        Assert::same(1, count($f->db->state['sif_audit']));
    }

    public function testMixedDirectAndCreditPlanRollsBackCreditWhenLaterTraceFails(): void
    {
        $f = $this->creditFixture(); $other = $this->fixture()->evidence['allocations'][1];
        $f->evidence['allocations'][] = $other; $f->evidence['amount'] = '40.00';
        $p = $this->preview($f); $f->db->failure = 'operational';
        $error = Assert::throws(\RuntimeException::class, fn () => $this->confirm($f, $p));
        Assert::same('injected operational event failure', $error->getMessage());
        Assert::same('50.00', $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE']);
        Assert::same(2, count($f->db->state['payments'])); Assert::same(1, count($f->db->state['sif_audit']));
    }

    public function testCreditCannotUseProvenanceFromAnEqualOrFutureLedgerId(): void
    {
        foreach ([4, 5] as $sourceId) {
            $f = $this->creditFixture(); $f->db->state['funds'][RefundWorkflowPdo::SOURCE_TWO]['ID'] = $sourceId;
            Assert::throws(SifException::class, fn () => $this->preview($f), 409);
            Assert::same(0, $f->db->paymentInsertAttempts);
        }
    }

    public function testRealPrivateSignedSourceConnectsToWorkflowForTransferAndRedsys(): void
    {
        foreach (['TRANSFERENCIA', 'REDSYS'] as $method) {
            $f = $this->fixture();
            $directory = sys_get_temp_dir() . '/uc028-workflow-proof-' . bin2hex(random_bytes(8));
            if (!mkdir($directory, 0700)) throw new \RuntimeException('Could not create synthetic proof directory');
            $paths = [];
            try {
                $keyPair = sodium_crypto_sign_keypair(); $secret = sodium_crypto_sign_secretkey($keyPair);
                $public = sodium_crypto_sign_publickey($keyPair);
                $bytes = 'Synthetic settled refund source only; no bank or personal data.';
                $document = $f->evidence; unset($document['evidence_id']);
                $document['method'] = $method; $document['source_evidence_sha256'] = hash('sha256', $bytes);
                $document['signature'] = base64_encode(sodium_crypto_sign_detached(RefundRegistrationEvidenceVerifier::signingMessage($document), $secret));
                $f->config['refund_registration'] += ['private_evidence_dir' => $directory, 'evidence_import_enabled' => true,
                    'evidence_keys' => ['SYNTHETIC' => ['public_key_hex' => bin2hex($public), 'environment' => 'test',
                        'methods' => [$method], 'providers' => ['SYNTHETIC-BANK']]]];
                $source = new RefundRegistrationEvidenceSource($f->config);
                $imported = $source->import($document, $bytes);
                $id = $imported['evidence_id']; $paths = [$directory . '/' . $id . '.json', $directory . '/' . $id . '.source'];
                $f->evidence['evidence_id'] = $id; $f->readEvidence = null;
                $p = $this->preview($f); $r = $this->confirm($f, $p);
                Assert::same('COMPLETED', $r['state']); Assert::same($method, $r['proposal']['method']);
                Assert::same('VERIFIED', $r['external_evidence_state']);
                Assert::same(1, $f->db->paymentInsertAttempts); Assert::same(null, $f->db->state['payments'][$r['uuid_payment']]['DS_ORDER']);
                file_put_contents($paths[1], 'tampered synthetic source');
                $status = $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']]);
                Assert::same('REVIEW', $status['external_evidence_state']); Assert::same($r['uuid_payment'], $status['uuid_payment']);
                Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 409);
            } finally {
                foreach ($paths as $path) if (is_file($path)) unlink($path);
                rmdir($directory);
            }
        }
    }

    public function testSilentSharedReceiptClaimAndProvenanceWritesCannotCommitIncompleteMoney(): void
    {
        foreach (['INSERT INTO payment_external_receipt_claim', 'INSERT INTO enrollment_fund_movement_provenance'] as $sql) {
            $f = $this->fixture(); $p = $this->preview($f); $before = $this->money($f->db);
            $f->db->failSql = $sql; $f->db->failMode = 'execute';
            Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 503);
            Assert::same($before, $this->money($f->db)); Assert::same(1, count($f->db->state['sif_audit']));
            Assert::same([], $f->db->state['operational']);
        }
    }

    public function testTwoScopedTransfersPreservePartialAmountsAndConsumeOnlyImmediateSource(): void
    {
        $f = $this->transferFixture(); $f->db->beginTransaction();
        $part = $f->evidence['allocations'][0];
        $plan = (new RefundRegistrationMonetaryLineage($f->db, $part))->availableSources();
        Assert::same([['uuid_source_movement' => $f->transferTwo, 'amount' => '10.00']], $plan['selection']);
        Assert::same('30.00', $plan['sources'][0]['available']);
        $before = $f->db->state['provenance'];
        $payment = $this->seedRefund($f, '10.00');
        $caseId = str_repeat('b', 64);
        $written = (new RefundRegistrationFundWriter())->persist($f->db, $part, $payment, $caseId, 1);
        Assert::same($before, array_slice($f->db->state['provenance'], 0, count($before)));
        Assert::same($f->transferTwo, end($f->db->state['provenance'])['UUID_SOURCE_MOVEMENT']);
        Assert::same('10.00', end($f->db->state['provenance'])['IMPORT']);
        $after = (new RefundRegistrationMonetaryLineage($f->db, $part))->availableSources();
        Assert::same('20.00', $after['sources'][0]['available']);
        Assert::same('10.00', $written['amount']);
        $f->db->rollBack();
    }

    public function testIndirectWorkflowRollsBackAtRealSharedCompatibilityGateWithoutCommittingJournal(): void
    {
        $f = $this->transferFixture(); $p = $this->preview($f); $before = $this->money($f->db);
        $error = Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 409);
        Assert::stringContainsString('dependency PR #903', $error->getMessage());
        Assert::same($before, $this->money($f->db)); Assert::same(1, count($f->db->state['sif_audit']));
        Assert::same([], $f->db->state['operational']); Assert::same([], $f->db->state['notices']);
        Assert::same('REJECTED', end($f->db->state['audit_events'])['RESULT']);
        Assert::same('PREVIEWED', $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']])['state']);
    }

    public function testMissingTransferScopesReversedAncestorsAndCyclesAreRejected(): void
    {
        foreach (['missing-scope', 'reversed', 'cycle'] as $defect) {
            $f = $this->transferFixture();
            if ($defect === 'missing-scope') $f->db->state['funds'][$f->transferOne]['SOURCE_UUID_FACTURA'] = null;
            if ($defect === 'reversed') {
                $uuid = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';
                $f->db->state['funds'][$uuid] = array_replace($f->db->state['funds'][$f->transferOne],
                    ['ID' => 6, 'UUID_MOVEMENT' => $uuid, 'MOVEMENT_TYPE' => 'REVERSAL', 'REVERSES_UUID_MOVEMENT' => $f->transferOne]);
            }
            if ($defect === 'cycle') $f->db->state['provenance'][0]['UUID_SOURCE_MOVEMENT'] = $f->transferTwo;
            Assert::throws(SifException::class, fn () => $this->preview($f), 409);
            Assert::same(0, $f->db->paymentInsertAttempts);
        }
    }

    public function testAWholeForeignPayerLotIsPreservedWhileTheAttestedLotFundsTheReturn(): void
    {
        $f = $this->fixture();
        $f->db->state['funds'][RefundWorkflowPdo::SOURCE_THREE]['UUID_FACTURA'] = RefundWorkflowPdo::INVOICE;
        $f->db->state['funds'][RefundWorkflowPdo::SOURCE_THREE]['ID_INSC_DESTI'] = 28;
        $f->db->state['allocations'][1]['UUID_FACTURA'] = RefundWorkflowPdo::INVOICE;
        $f->evidence['allocations'] = [array_replace($f->evidence['allocations'][0], ['amount' => '10.00'])]; $f->evidence['amount'] = '10.00';
        $r = $this->confirm($f, $this->preview($f)); Assert::same('COMPLETED', $r['state']);
        Assert::same('60.00', $f->db->state['funds'][RefundWorkflowPdo::SOURCE_THREE]['IMPORT']);
        Assert::same(0, count(array_filter($f->db->state['provenance'], static fn ($r) => $r['UUID_SOURCE_MOVEMENT'] === RefundWorkflowPdo::SOURCE_THREE)));
    }

    public function testPartialRefundCannotAttributeAMixedTransferToOnlyItsFirstRoot(): void
    {
        $f = $this->transferFixture();
        $f->db->state['funds'][RefundWorkflowPdo::SOURCE_THREE]['UUID_FACTURA'] = RefundWorkflowPdo::INVOICE;
        $f->db->state['funds'][RefundWorkflowPdo::SOURCE_THREE]['ID_INSC_DESTI'] = 28;
        $f->db->state['allocations'][1]['UUID_FACTURA'] = RefundWorkflowPdo::INVOICE;
        $f->db->state['provenance'][1]['UUID_SOURCE_MOVEMENT'] = RefundWorkflowPdo::SOURCE_THREE;
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        $f->evidence['allocations'][0]['origin_payment_uuids'][] = RefundWorkflowPdo::CHARGE_TWO;
        Assert::same('PREVIEWED', $this->preview($f)['state']);
    }

    public function testCreditCreatedFromTransferredMoneyCanBeRefundedWithoutNewFundExit(): void
    {
        $f = $this->transferredCreditFixture(); $p = $this->preview($f); $funds = $f->db->state['funds']; $edges = $f->db->state['provenance'];
        $r = $this->confirm($f, $p);
        Assert::same('COMPLETED', $r['state']); Assert::same('20.00', $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE']);
        Assert::same($funds, $f->db->state['funds']); Assert::same($edges, $f->db->state['provenance']);
        Assert::same($r['uuid_payment'], $this->confirm($f, $p)['uuid_payment']);
    }

    public function testAppliedCreditBridgeUsesCanonicalReceiptIdentityAndPreservesAncestorDebit(): void
    {
        $f = $this->appliedCreditFixture(); $p = $this->preview($f); $before = $this->money($f->db);
        $error = Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 409);
        Assert::stringContainsString('dependency PR #903', $error->getMessage()); Assert::same($before, $this->money($f->db));
        Assert::same('30.00', $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE']);
        $f->db->state['payments'][$f->compensation]['PROVIDER_REF'] = RefundWorkflowPdo::CREDIT;
        Assert::same('PREVIEWED', $this->preview($f)['state']); // Historical canonical identity is still accepted.
    }

    public function testWrongCreditBridgeOverspentBalanceAndContradictoryAllocationCannotAuthorizeMoney(): void
    {
        foreach (['reference', 'balance', 'allocation', 'foreign-credit-owner'] as $defect) {
            $f = $this->appliedCreditFixture();
            if ($defect === 'reference') $f->db->state['payments'][$f->compensation]['PROVIDER_REF'] = 'WRONG-CREDIT';
            if ($defect === 'balance') $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE'] = '40.00';
            if ($defect === 'allocation') $f->db->state['allocations'][1]['TIPUS_ASSIGNACIO'] = 'INVOICE_REFUND';
            if ($defect === 'foreign-credit-owner') $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['HOLDER_ID'] = 'ANOTHER-OWNER';
            Assert::throws(SifException::class, fn () => $this->preview($f), 409); Assert::same(0, $f->db->paymentInsertAttempts);
        }
    }

    public function testUnattributedAndPartiallyAttributedHistoricalRefundsBlockAnotherReturn(): void
    {
        foreach (['no-exit', 'no-provenance', 'partial-provenance'] as $defect) {
            $f = $this->fixture(); $f->evidence['amount'] = '50.00';
            $f->evidence['allocations'] = [array_replace($f->evidence['allocations'][0], ['amount' => '50.00'])];
            $payment = $this->seedRefund($f, '40.00');
            if ($defect !== 'no-exit') {
                $uuid = 'ffffffff-ffff-4fff-8fff-ffffffffffff';
                $f->db->state['funds'][$uuid] = array_replace($f->db->state['funds'][RefundWorkflowPdo::SOURCE_ONE],
                    ['ID' => 4, 'UUID_MOVEMENT' => $uuid, 'MOVEMENT_TYPE' => 'REFUND_EXIT', 'UUID_PAYMENT' => $payment,
                        'ID_INSC_ORIGEN' => 28, 'ID_INSC_DESTI' => null, 'IMPORT' => '40.00']);
                if ($defect === 'partial-provenance') $this->edge($f, $uuid, RefundWorkflowPdo::SOURCE_ONE, '20.00');
            }
            $f->evidence['external_refund_id'] = 'NEW-RETURN'; $f->evidence['reference'] = 'NEW-RETURN-REF';
            Assert::throws(SifException::class, fn () => $this->preview($f), 409); Assert::same(0, $f->db->paymentInsertAttempts);
        }
    }

    public function testUnknownCurrentCreditStatePreservesHistoricalRefundButPreventsNewSpending(): void
    {
        $f = $this->creditFixture(); $p = $this->preview($f); $first = $this->confirm($f, $p);
        $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['ESTAT'] = 'LEGACY_UNRECOGNIZED';
        $status = $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']]);
        Assert::same('COMPLETED', $status['state']); Assert::same($first['uuid_payment'], $status['uuid_payment']);
        Assert::same(true, $status['credit_review_required']);
        Assert::same('LEGACY_UNRECOGNIZED', $status['credit_states'][0]['state']);
        $f->evidence['external_refund_id'] = 'SECOND-RETURN'; $f->evidence['reference'] = 'SECOND-REFERENCE'; $f->evidence['evidence_id'] = str_repeat('b', 64);
        Assert::throws(SifException::class, fn () => $this->preview($f), 409); Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testSharedApprovalSeamRequiresCompletedCaseAndWholeImmutableEffect(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $this->confirm($f, $p);
        $exits = array_values(array_filter($f->db->state['funds'], static fn ($r) => $r['MOVEMENT_TYPE'] === 'REFUND_EXIT'));
        $f->db->beginTransaction();
        Assert::same(true, RefundRegistrationMonetaryLineage::assertCompletedRefund($f->db, $exits[0]['UUID_MOVEMENT']));
        $this->mutateLatestCase($f->db, static function (&$case) { $case['state'] = 'PREVIEWED'; });
        Assert::same(false, RefundRegistrationMonetaryLineage::assertCompletedRefund($f->db, $exits[0]['UUID_MOVEMENT']));
        $this->mutateLatestCase($f->db, static function (&$case) { $case['state'] = 'COMPLETED'; $case['evidence_hash'] = str_repeat('0', 64); });
        Assert::throws(SifException::class, fn () => RefundRegistrationMonetaryLineage::assertCompletedRefund($f->db, $exits[0]['UUID_MOVEMENT']), 409);
        $f->db->rollBack(); $f->db->beginTransaction(); array_pop($f->db->state['provenance']);
        Assert::throws(SifException::class, fn () => RefundRegistrationMonetaryLineage::assertCompletedRefund($f->db, $exits[0]['UUID_MOVEMENT']), 409);
        $f->db->rollBack();
    }

    public function testSharedApprovalRejectsMissingMalformedJournalPaymentPlanAndDuplicateExit(): void
    {
        foreach (['absent', 'malformed', 'payment', 'plan', 'duplicate-exit'] as $defect) {
            $f = $this->fixture(); $this->confirm($f, $this->preview($f));
            $exits = array_values(array_filter($f->db->state['funds'], static fn ($r) => $r['MOVEMENT_TYPE'] === 'REFUND_EXIT'));
            $f->db->beginTransaction();
            if ($defect === 'absent') {
                $f->db->state['sif_audit'] = [];
                Assert::same(false, RefundRegistrationMonetaryLineage::assertCompletedRefund($f->db, $exits[0]['UUID_MOVEMENT']));
                $f->db->rollBack(); continue;
            }
            if ($defect === 'malformed') $f->db->state['sif_audit'][array_key_last($f->db->state['sif_audit'])]['CHANGESET_JSON'] = '{broken';
            if ($defect === 'payment') $this->mutateLatestCase($f->db, static function (&$case) { $case['result']['uuid_payment'] = RefundWorkflowPdo::CHARGE; });
            if ($defect === 'plan') $this->mutateLatestCase($f->db, static function (&$case) {
                $case['evidence']['allocations'][0]['source_enrollment_id'] = 99;
                $case['evidence_hash'] = (new RefundRegistrationJournal())->hash($case['evidence']);
            });
            if ($defect === 'duplicate-exit') {
                $uuid = 'ffffffff-ffff-4fff-8fff-ffffffffffff';
                $f->db->state['funds'][$uuid] = array_replace($exits[0], ['ID' => 99, 'UUID_MOVEMENT' => $uuid, 'IDEMPOTENCY_KEY' => 'UNAPPROVED-DUPLICATE']);
            }
            Assert::throws(SifException::class, fn () => RefundRegistrationMonetaryLineage::assertCompletedRefund($f->db, $exits[0]['UUID_MOVEMENT']), 409);
            $f->db->rollBack();
        }
    }

    private function transferFixture(): \stdClass
    {
        $f = $this->fixture(); $f->invoiceThree = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $f->transferOne = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'; $f->transferTwo = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
        $f->db->state['invoices'][$f->invoiceThree] = array_replace($f->db->state['invoices'][RefundWorkflowPdo::INVOICE_TWO], ['UUID_FACTURA' => $f->invoiceThree, 'NUM_VISIBLE' => 'A2026/30', 'TOTAL' => '30.00']);
        $base = $f->db->state['funds'][RefundWorkflowPdo::SOURCE_ONE];
        $f->db->state['funds'][$f->transferOne] = array_replace($base, ['ID' => 4, 'UUID_MOVEMENT' => $f->transferOne,
            'MOVEMENT_TYPE' => 'INTERNAL_TRANSFER', 'IDEMPOTENCY_KEY' => 'TRANSFER-1', 'UUID_PAYMENT' => null, 'UUID_FACTURA' => null,
            'ID_INSC_ORIGEN' => 28, 'ID_INSC_DESTI' => 29, 'IMPORT' => '80.00', 'SOURCE_UUID_FACTURA' => RefundWorkflowPdo::INVOICE, 'DESTINATION_UUID_FACTURA' => RefundWorkflowPdo::INVOICE_TWO]);
        $f->db->state['funds'][$f->transferTwo] = array_replace($f->db->state['funds'][$f->transferOne], ['ID' => 5,
            'UUID_MOVEMENT' => $f->transferTwo, 'IDEMPOTENCY_KEY' => 'TRANSFER-2', 'ID_INSC_ORIGEN' => 29, 'ID_INSC_DESTI' => 30,
            'IMPORT' => '30.00', 'SOURCE_UUID_FACTURA' => RefundWorkflowPdo::INVOICE_TWO, 'DESTINATION_UUID_FACTURA' => $f->invoiceThree]);
        $this->edge($f, $f->transferOne, RefundWorkflowPdo::SOURCE_ONE, '20.00');
        $this->edge($f, $f->transferOne, RefundWorkflowPdo::SOURCE_TWO, '60.00');
        $this->edge($f, $f->transferTwo, $f->transferOne, '30.00');
        $f->evidence['amount'] = '10.00'; $f->evidence['allocations'] = [array_replace($f->evidence['allocations'][0],
            ['uuid_factura' => $f->invoiceThree, 'source_enrollment_id' => 30, 'amount' => '10.00'])];
        return $f;
    }

    private function transferredCreditFixture(): \stdClass
    {
        $f = $this->transferFixture(); $uuid = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';
        $f->db->state['funds'][$uuid] = array_replace($f->db->state['funds'][RefundWorkflowPdo::SOURCE_ONE], ['ID' => 6,
            'UUID_MOVEMENT' => $uuid, 'IDEMPOTENCY_KEY' => 'TRANSFERRED-CREDIT', 'MOVEMENT_TYPE' => 'CREDIT_CREATE',
            'UUID_PAYMENT' => null, 'UUID_CREDIT' => RefundWorkflowPdo::CREDIT, 'UUID_FACTURA' => $f->invoiceThree,
            'ID_INSC_ORIGEN' => 30, 'ID_INSC_DESTI' => null, 'IMPORT' => '30.00']);
        $this->edge($f, $uuid, $f->transferTwo, '30.00');
        $f->db->state['credits'][RefundWorkflowPdo::CREDIT] = array_replace($this->creditFixture()->db->state['credits'][RefundWorkflowPdo::CREDIT],
            ['UUID_FACTURA_ORIGEN' => $f->invoiceThree, 'IMPORT_ORIGINAL' => '30.00', 'IMPORT_DISPONIBLE' => '30.00']);
        $f->evidence['allocations'][0]['uuid_credit'] = RefundWorkflowPdo::CREDIT;
        return $f;
    }

    private function appliedCreditFixture(): \stdClass
    {
        $f = $this->creditFixture(); $f->compensation = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        unset($f->db->state['funds'][RefundWorkflowPdo::SOURCE_THREE], $f->db->state['payments'][RefundWorkflowPdo::CHARGE_TWO]);
        $f->db->state['allocations'] = [$f->db->state['allocations'][0]];
        $key = 'COMPENSATION-APPLICATION';
        $f->db->state['payments'][$f->compensation] = ['UUID_PAYMENT' => $f->compensation, 'IDEMPOTENCY_KEY' => $key,
            'TIPUS_MOVIMENT' => 'COMPENSATION', 'METODE' => 'COMPENSACIO', 'IMPORT' => '20.00', 'ESTAT' => 'CONFIRMED',
            'PROVIDER_REF' => CreditCompensationReceiptIdentity::reference(RefundWorkflowPdo::CREDIT, $key)];
        $f->db->state['allocations'][] = ['ID' => 2, 'UUID_PAYMENT' => $f->compensation, 'UUID_FACTURA' => RefundWorkflowPdo::INVOICE_TWO,
            'IMPORT_ASSIGNAT' => '20.00', 'TIPUS_ASSIGNACIO' => 'CREDIT_COMPENSATION'];
        $uuid = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
        $f->db->state['funds'][$uuid] = array_replace($f->db->state['funds'][RefundWorkflowPdo::SOURCE_ONE], ['ID' => 5,
            'UUID_MOVEMENT' => $uuid, 'IDEMPOTENCY_KEY' => 'CREDIT-APPLICATION-LOT', 'MOVEMENT_TYPE' => 'COMPENSATION_ALLOCATION',
            'UUID_PAYMENT' => $f->compensation, 'UUID_CREDIT' => RefundWorkflowPdo::CREDIT, 'UUID_FACTURA' => RefundWorkflowPdo::INVOICE_TWO,
            'ID_INSC_DESTI' => 29, 'IMPORT' => '20.00']);
        $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE'] = '30.00';
        $f->evidence['amount'] = '10.00'; $f->evidence['allocations'][0] = array_replace($f->evidence['allocations'][0],
            ['uuid_factura' => RefundWorkflowPdo::INVOICE_TWO, 'source_enrollment_id' => 29, 'amount' => '10.00', 'uuid_credit' => null]);
        return $f;
    }

    private function edge(\stdClass $f, string $consumer, string $source, string $amount): void
    {
        $order = count(array_filter($f->db->state['provenance'], static fn ($r) => $r['UUID_MOVEMENT'] === $consumer)) + 1;
        $f->db->state['provenance'][] = ['ID' => count($f->db->state['provenance']) + 1, 'UUID_MOVEMENT' => $consumer,
            'UUID_SOURCE_MOVEMENT' => $source, 'RELATION_TYPE' => 'CONSUMES', 'ORDRE' => $order, 'IMPORT' => $amount];
    }

    private function seedRefund(\stdClass $f, string $amount): string
    {
        $uuid = 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee';
        $f->db->state['payments'][$uuid] = ['UUID_PAYMENT' => $uuid, 'IDEMPOTENCY_KEY' => 'LEGACY-REFUND', 'TIPUS_MOVIMENT' => 'REFUND',
            'METODE' => $f->evidence['method'], 'SOURCE_CHANNEL' => 'INTRANET', 'IMPORT' => $amount, 'ESTAT' => 'CONFIRMED',
            'DATA_MOVIMENT' => $f->evidence['settled_at'], 'PROVIDER_REF' => $f->evidence['external_refund_id'],
            'REFERENCIA_BANCARIA' => $f->evidence['reference'], 'BANK_NAME' => $f->evidence['bank'], 'DS_ORDER' => null];
        $f->db->state['allocations'][] = ['ID' => count($f->db->state['allocations']) + 1, 'UUID_PAYMENT' => $uuid,
            'UUID_FACTURA' => $f->evidence['allocations'][0]['uuid_factura'], 'IMPORT_ASSIGNAT' => $amount, 'TIPUS_ASSIGNACIO' => 'INVOICE_REFUND'];
        return $uuid;
    }

    private function fixture(): \stdClass
    {
        $f = new \stdClass(); $f->db = new RefundWorkflowPdo(); $f->evidenceUnavailable = false; $f->failNotice = false; $f->evidenceReads = 0;
        $f->actor = ['actor_id' => 'accounting-test', 'roles' => ['ACCOUNTING']];
        $f->config = ['env' => 'test', 'refund_registration' => ['enabled' => true, 'write_roles' => ['ACCOUNTING'], 'read_roles' => ['AUDITOR'], 'preview_ttl_seconds' => 1800]];
        $part = ['uuid_factura' => RefundWorkflowPdo::INVOICE, 'source_enrollment_id' => 28, 'amount' => '40.00',
            'origin_payment_uuids' => [RefundWorkflowPdo::CHARGE], 'owner_type' => 'PERSON', 'owner_ref' => 'PERSON-PRIVATE-28',
            'ownership_basis' => 'DIRECT', 'ownership_evidence_ref' => 'OWNERSHIP-PRIVATE-28', 'consent_evidence_ref' => null, 'uuid_credit' => null];
        $f->evidence = ['version' => 'UC028-EXTERNAL-REFUND-v1', 'key_id' => 'SYNTHETIC', 'environment' => 'test',
            'external_refund_id' => 'OUTGOING-RETURN-28', 'provider' => 'SYNTHETIC-BANK', 'method' => 'TRANSFERENCIA',
            'reference' => 'PRIVATE-RETURN-REFERENCE-2026-28', 'bank' => 'SYNTHETIC-BANK', 'status' => 'SETTLED',
            'amount' => '60.00', 'currency' => 'EUR', 'settled_at' => '2026-10-01 12:00:00',
            'source_evidence_sha256' => str_repeat('c', 64), 'verified_by' => 'independent-test-attestor', 'verified_at' => '2026-10-02 12:00:00',
            'beneficiary' => ['type' => 'PERSON', 'ref' => 'PERSON-PRIVATE-28', 'name' => 'Synthetic Beneficiary', 'destination_sha256' => str_repeat('d', 64)],
            'allocations' => [$part, array_replace($part, ['uuid_factura' => RefundWorkflowPdo::INVOICE_TWO, 'source_enrollment_id' => 29,
                'amount' => '20.00', 'origin_payment_uuids' => [RefundWorkflowPdo::CHARGE_TWO]])],
            'notification' => null, 'evidence_id' => str_repeat('a', 64)];
        $f->readEvidence = static function ($id) use ($f): array {
            ++$f->evidenceReads;
            if ($f->evidenceUnavailable) throw SifException::unavailable('synthetic evidence unavailable');
            return $f->evidence;
        };
        $f->queueNotice = static function ($db, $case, $context) use ($f): array {
            Assert::same(true, $db->inTransaction()); Assert::same('COMPLETED', $case['state']);
            $existing = isset($db->state['notices'][$case['case_id']]);
            $db->state['notices'][$case['case_id']] = $context['request_id'];
            if ($f->failNotice) throw SifException::unavailable('synthetic notification failure');
            return ['state' => 'QUEUED', 'uuid_notification' => 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee', 'outbox_status' => 'PENDING', 'idempotency_reused' => $existing];
        };
        return $f;
    }

    private function creditFixture(): \stdClass
    {
        $f = $this->fixture(); $f->evidence['amount'] = '20.00'; $f->evidence['allocations'] = [array_replace($f->evidence['allocations'][0], ['amount' => '20.00', 'uuid_credit' => RefundWorkflowPdo::CREDIT])];
        $f->db->state['credits'][RefundWorkflowPdo::CREDIT] = ['UUID_CREDIT' => RefundWorkflowPdo::CREDIT, 'HOLDER_TYPE' => 'PERSON',
            'HOLDER_ID' => 'PERSON-PRIVATE-28', 'HOLDER_NIF_CIF' => null, 'HOLDER_NOM_RAO' => 'Synthetic Beneficiary',
            'UUID_FACTURA_ORIGEN' => RefundWorkflowPdo::INVOICE, 'IMPORT_ORIGINAL' => '50.00', 'IMPORT_DISPONIBLE' => '50.00', 'ESTAT' => 'ACTIVE', 'SOURCE_TYPE' => 'RECTIFICATION'];
        $uuid = '99999999-9999-4999-8999-999999999999';
        $f->db->state['funds'][$uuid] = array_replace($f->db->state['funds'][RefundWorkflowPdo::SOURCE_ONE], ['ID' => 4,
            'UUID_MOVEMENT' => $uuid, 'MOVEMENT_TYPE' => 'CREDIT_CREATE', 'IDEMPOTENCY_KEY' => 'SYNTHETIC-CREDIT',
            'UUID_PAYMENT' => null, 'UUID_CREDIT' => RefundWorkflowPdo::CREDIT, 'ID_INSC_ORIGEN' => 28, 'ID_INSC_DESTI' => null, 'IMPORT' => '50.00']);
        foreach ([RefundWorkflowPdo::SOURCE_ONE => '20.00', RefundWorkflowPdo::SOURCE_TWO => '30.00'] as $source => $amount) {
            $f->db->state['provenance'][] = ['ID' => count($f->db->state['provenance']) + 1, 'UUID_MOVEMENT' => $uuid,
                'UUID_SOURCE_MOVEMENT' => $source, 'RELATION_TYPE' => 'CONSUMES', 'ORDRE' => count($f->db->state['provenance']) + 1, 'IMPORT' => $amount];
        }
        return $f;
    }

    private function command(\stdClass $f, array $input): array
    {
        $actor = $f->actor + ['request_id' => 'request-' . bin2hex(random_bytes(8))];
        return (new RefundRegistrationWorkflow($f->db, $f->config, $f->readEvidence, $f->queueNotice))->run($actor, $input);
    }
    private function previewInput(\stdClass $f): array { return ['action' => 'preview_refund', 'evidence_id' => $f->evidence['evidence_id'], 'reason_code' => 'VERIFIED_RETURN', 'reason' => 'Independent settled refund verified', 'decision_ref' => 'DEC-UC028/28']; }
    private function preview(\stdClass $f): array { return $this->command($f, $this->previewInput($f)); }
    private function confirm(\stdClass $f, array $p): array { return $this->command($f, ['action' => 'confirm_refund', 'case_id' => $p['case_id'], 'preview_hash' => $p['preview_hash']]); }
    private function money(RefundWorkflowPdo $db): array { return [count($db->state['payments']), count($db->state['allocations']), count($db->state['funds']), count($db->state['provenance'])]; }
    private function mutateLatestCase(RefundWorkflowPdo $db, callable $mutation): void
    {
        $i = array_key_last($db->state['sif_audit']); $stored = json_decode($db->state['sif_audit'][$i]['CHANGESET_JSON'], true);
        $mutation($stored['case']); $stored['case_sha256'] = (new RefundRegistrationJournal())->hash($stored['case']);
        $db->state['sif_audit'][$i]['CHANGESET_JSON'] = json_encode($stored, JSON_THROW_ON_ERROR);
    }
}

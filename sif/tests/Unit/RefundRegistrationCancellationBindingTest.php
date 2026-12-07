<?php

declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RefundRegistrationCancellationBinding as Binding;
use Prisma\Sif\Service\EnrollmentCancellationDecisionValidator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\RefundCancellationFixture as F;
use Prisma\Sif\Tests\Support\RefundCancellationPdo;

/** SQL simulated; actual validator and fiscal guards, synthetic persisted fiscal evidence. */
final class RefundRegistrationCancellationBindingTest
{
    public function testCreditUsesSignedOwnerDifferentFromFiscalRecipient(): void
    {
        $db = $this->fixture(); $before = serialize([$db->fixture, $db->credits, $db->movements, $db->invoices]);
        $origin = (new Binding($db))->inspectCredit($db->credits[F::CREDIT]);
        Assert::same(false, isset($origin['owner_ref']));
        $proof = $this->credit($db); Assert::same('PERSON', $proof['owner_type']); Assert::same('ECONOMIC-OWNER-028', $proof['owner_ref']);
        Assert::same(F::ORIGINAL, $proof['source_invoice']); Assert::same(28, $proof['source_enrollment_id']);
        Assert::same($before, serialize([$db->fixture, $db->credits, $db->movements, $db->invoices]));
        Assert::same(false, str_contains(json_encode($proof['evidence']), 'SYNTHETIC-FISCAL-027'));
        Assert::matchesRegularExpression('/^[a-f0-9]{64}$/D', $proof['binding_hash']);
    }
    public function testCreditWithoutFiscalNifPreservesCanonicalNullableLabel(): void
    {
        $db = $this->fixture(['credit' => '100.00'], ['billing_nif' => '']);
        Assert::same(null, $db->credits[F::CREDIT]['HOLDER_NIF_CIF']);
        Assert::same('ECONOMIC-OWNER-028', $this->credit($db)['owner_ref']);
    }
    public function testCurrentCreditBalanceAndLegacyStateDoNotChangeOriginFingerprint(): void
    {
        $db = $this->fixture(); $hash = $this->credit($db)['binding_hash'];
        $db->credits[F::CREDIT]['IMPORT_DISPONIBLE'] = '0.00'; $db->credits[F::CREDIT]['ESTAT'] = 'CANCELLED';
        $db->credits[F::CREDIT]['UPDATED_AT'] = '2026-10-28 12:00:00';
        Assert::same($hash, $this->credit($db)['binding_hash']);
    }
    public function testAcademicAndCommunicationProgressDoNotInvalidateMonetaryProof(): void
    {
        $db = $this->fixture(); $hash = $this->credit($db)['binding_hash'];
        foreach (['ACADEMIC_REVIEW_REQUIRED', 'ACADEMIC_APPLIED', 'COMMUNICATION_QUEUED', 'COMPLETED'] as $state) {
            $db->fixture['case']['STATE'] = $state; $db->fixture['case']['REVIEW_REASON'] = 'Synthetic academic-only review';
            $db->fixture['case']['UPDATED_AT'] = '2026-10-28 12:00:00'; $db->fixture['case']['COMPLETED_AT'] = '2026-10-28 12:00:00';
            $r = json_decode($db->fixture['case']['RESULT_JSON'], true); $r['academic'] = ['state' => $state]; $r['communication'] = ['state' => 'QUEUED'];
            $db->fixture['case']['RESULT_JSON'] = F::json($r); Assert::same($hash, $this->credit($db)['binding_hash']);
        }
    }
    public function testJsonNormalizationPreservesCanonicalBindingHash(): void
    {
        $db = $this->fixture(); $hash = $this->credit($db)['binding_hash'];
        $normalize = function (&$value) use (&$normalize): void {
            if (!is_array($value)) return;
            foreach ($value as $key => &$v) {
                if (is_string($key) && str_ends_with($key, '_JSON') && is_string($v)) {
                    $d = json_decode($v, true); $this->sortReverse($d); $v = json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                } elseif (is_array($v)) $normalize($v);
            }
        };
        $normalize($db->fixture); Assert::same($hash, $this->credit($db)['binding_hash']);
    }
    public function testPartialCreditMatchesItsPartInsteadOfWholeAvailableFunds(): void
    {
        $db = $this->fixture(['credit' => '40.00', 'compensation' => '60.00']);
        Assert::same('40.00', $db->credits[F::CREDIT]['IMPORT_ORIGINAL']); Assert::same(F::ORIGINAL, $this->credit($db)['source_invoice']);
        Assert::same(F::TARGET, $this->transfer($db)['destination_invoice']);
    }
    public function testPartialPlanVerifiesAllFourPhysicalEffects(): void
    {
        $db = $this->fixture(['credit' => '40.00', 'compensation' => '30.00', 'refund' => '10.00', 'non_return' => '20.00']);
        Assert::same(F::ORIGINAL, $this->credit($db)['source_invoice']);
        Assert::same(F::TARGET, $this->transfer($db)['destination_invoice']);
        Assert::same(false, array_key_exists('MONEDA', $db->payments[F::REFUND]));
    }
    public function testExistingExternallyReconciledRefundCanKeepItsOriginalPaymentKey(): void
    {
        $db = $this->fixture(['credit' => '90.00', 'refund' => '10.00']);
        $db->payments[F::REFUND]['IDEMPOTENCY_KEY'] = 'EXISTING-EXTERNAL-REFUND';
        Assert::same(F::ORIGINAL, $this->credit($db)['source_invoice']);
    }
    public function testTransferUsesExistingTargetInvoiceWithoutRequestedInvoiceInput(): void
    {
        $db = $this->fixture(['compensation' => '100.00']);
        $proof = $this->transfer($db); Assert::same(F::ORIGINAL, $proof['source_invoice']); Assert::same(F::TARGET, $proof['destination_invoice']);
        Assert::same([28, 29], [$proof['source_enrollment_id'], $proof['destination_enrollment_id']]);
    }
    public function testTransferCanUseAnExactFactRelsBinding(): void
    {
        $db = $this->fixture(['compensation' => '100.00']); $db->fixture['direct_lines'] = [];
        $db->fixture['relations'][] = $this->relation(); Assert::same(F::TARGET, $this->transfer($db)['destination_invoice']);
    }
    public function testSeveralLinesOnSameTargetInvoiceRemainOneInvoiceScope(): void
    {
        $db = $this->fixture(['compensation' => '100.00']);
        $db->fixture['relations'][] = $this->relation();
        $db->fixture['direct_lines'][] = ['ID' => 502, 'UUID_FACTURA' => F::TARGET, 'SOURCE_ID' => 29, 'ORDRE' => 2, 'TOTAL' => '5.00'];
        Assert::same(F::TARGET, $this->transfer($db)['destination_invoice']);
    }
    public function testNoTargetBindingRejectsWithoutOriginalInvoiceFallback(): void
    {
        $db = $this->fixture(['compensation' => '100.00']); $db->fixture['direct_lines'] = [];
        Assert::stringContainsString('no unique issued invoice binding', $this->fails(fn () => $this->transfer($db))->getMessage());
    }
    public function testTwoIssuedTargetInvoicesAreAmbiguous(): void
    {
        $db = $this->fixture(['compensation' => '100.00']);
        $db->fixture['direct_lines'][] = ['ID' => 503, 'UUID_FACTURA' => F::ORIGINAL, 'SOURCE_ID' => 29, 'ORDRE' => 1, 'TOTAL' => '100.00'];
        $this->fails(fn () => $this->transfer($db));
    }
    public function testOrphanOrWrongInvoiceRelationIsRejected(): void
    {
        foreach ([null, F::ORIGINAL] as $other) {
            $db = $this->fixture(['compensation' => '100.00']);
            $db->fixture['relations'][] = array_replace($this->relation(), ['LINE_UUID_FACTURA' => $other]);
            $this->fails(fn () => $this->transfer($db));
        }
    }
    public function testDraftOrUnnumberedTargetInvoiceCannotAuthorizeTransferScope(): void
    {
        foreach (['ESTAT_FACTURA' => 'DRAFT', 'NUM_VISIBLE' => '', 'DATA_EMISSIO' => null] as $field => $value) {
            $db = $this->fixture(['compensation' => '100.00']); $db->invoices[F::TARGET][$field] = $value;
            $this->fails(fn () => $this->transfer($db));
        }
    }
    public function testTargetCollectionProjectionCanEvolveWithoutChangingBinding(): void
    {
        $db = $this->fixture(['compensation' => '100.00']); $hash = $this->transfer($db)['binding_hash'];
        $db->invoices[F::TARGET]['ESTAT_COBRAMENT'] = 'PARTIAL'; $db->invoices[F::TARGET]['ESTAT_FACTURA'] = 'RECTIFIED';
        Assert::same($hash, $this->transfer($db)['binding_hash']);
    }
    public function testMissingOrDuplicateSignedCreditClaimRejects(): void
    {
        $db = $this->fixture(); $part = $this->claim(); unset($part['uuid_credit']);
        $this->fails(fn () => (new Binding($db))->resolveCredit($db->credits[F::CREDIT], $part));
        $part = $this->claim(); $part['credit_ownership_bindings'] = [$part];
        $this->fails(fn () => (new Binding($db))->resolveCredit($db->credits[F::CREDIT], $part));
    }
    public function testIntermediateCreditRequiresItsExplicitSignedUuidClaim(): void
    {
        $db = $this->fixture(); $claim = $this->claim(); $part = $claim; unset($part['uuid_credit']);
        $part['credit_ownership_bindings'] = [$claim];
        Assert::same('ECONOMIC-OWNER-028', (new Binding($db))->resolveCredit($db->credits[F::CREDIT], $part)['owner_ref']);
        $part['credit_ownership_bindings'][0]['uuid_credit'] = F::TRANSFER;
        $this->fails(fn () => (new Binding($db))->resolveCredit($db->credits[F::CREDIT], $part));
    }
    public function testClaimCannotChangeOwnerOrOmitAssignmentConsent(): void
    {
        foreach (['owner_ref' => 'ANOTHER-OWNER', 'ownership_evidence_ref' => '', 'ownership_basis' => 'BILLING_PARTY', 'consent_evidence_ref' => null] as $key => $value) {
            $db = $this->fixture(); $claim = $this->claim(); $claim['ownership_basis'] = 'ASSIGNMENT'; $claim['consent_evidence_ref'] = 'SYNTHETIC-CONSENT';
            $part = $claim; unset($part['uuid_credit']); $claim[$key] = $value; $part['credit_ownership_bindings'] = [$claim];
            $this->fails(fn () => (new Binding($db))->resolveCredit($db->credits[F::CREDIT], $part));
        }
    }
    public function testUnapprovedCaseStatesCannotAuthorizeMoney(): void
    {
        foreach (['ADMIN_REGISTERED', 'DECISION_REQUIRED', 'REVIEW_REQUIRED', 'UNKNOWN'] as $state) {
            $db = $this->fixture(); $db->fixture['case']['STATE'] = $state; $this->fails(fn () => $this->credit($db));
        }
    }
    public function testCaseIdentityAndLockedCreditAreNotCallerControlled(): void
    {
        foreach (['CORRELATION_ID' => 'WRONG', 'ENROLLMENT_ID' => 29, 'ACTOR_ID' => 'different-actor', 'REASON_CODE' => 'OTHER'] as $key => $value) {
            $db = $this->fixture(); $db->fixture['case'][$key] = $value; $this->fails(fn () => $this->credit($db));
        }
        $db = $this->fixture(); $passed = $db->credits[F::CREDIT]; $passed['IMPORT_ORIGINAL'] = '99.00';
        $this->fails(fn () => (new Binding($db))->inspectCredit($passed));
    }
    public function testMissingOrDuplicateCaseAndRevisionAreRejected(): void
    {
        $db = $this->fixture(); $db->fixture['cases'] = []; $this->fails(fn () => $this->credit($db));
        $db = $this->fixture(); $db->fixture['cases'] = [$db->fixture['case'], $db->fixture['case']]; $this->fails(fn () => $this->credit($db));
        $db = $this->fixture(); $db->fixture['revisions'] = []; $this->fails(fn () => $this->credit($db));
        $db = $this->fixture(); $db->fixture['revisions'][] = array_replace($db->fixture['revisions'][0], ['REVISION_NO' => 2]); $this->fails(fn () => $this->credit($db));
    }
    public function testEarlierReviewRevisionIsPreservedBeforeUniqueFinalApproval(): void
    {
        $db = $this->fixture(); $approved = $db->fixture['revisions'][0]; $approved['REVISION_NO'] = 2;
        $review = $db->fixture['revisions'][0]; $review['UUID_REVISION'] = F::TRANSFER; $review['REVIEW_REQUIRED'] = 1; $review['REVIEW_REASON'] = 'Pending original evidence';
        $db->fixture['revisions'] = [$review, $approved]; Assert::same(F::ORIGINAL, $this->credit($db)['source_invoice']);
    }
    public function testDecisionIsRevalidatedInsteadOfTrustingStoredHashShape(): void
    {
        $db = $this->fixture(['credit' => '40.00', 'compensation' => '60.00']);
        $d = json_decode($db->fixture['case']['DECISION_JSON'], true); $d['credit_amount'] = '41.00';
        $this->coherentDecision($db, $d); $this->fails(fn () => $this->credit($db));
    }
    public function testDifferentNormalizedDecisionOrHashCannotReplay(): void
    {
        $db = $this->fixture(); $db->fixture['case']['DECISION_HASH'] = str_repeat('a', 64); $this->fails(fn () => $this->credit($db));
        $db = $this->fixture(); $d = json_decode($db->fixture['case']['DECISION_JSON'], true); $d['unexpected_money_flag'] = true;
        $this->coherentDecision($db, $d); $this->fails(fn () => $this->credit($db));
    }
    public function testCorruptNestedDecisionRejectsBeforeLegacyScalarCasts(): void
    {
        foreach (['economic_action', 'administrative_reason', 'refund_method'] as $field) {
            $db = $this->fixture(); $d = json_decode($db->fixture['case']['DECISION_JSON'], true); $d[$field] = ['corrupt'];
            $this->coherentDecision($db, $d); $this->fails(fn () => $this->credit($db));
        }
    }
    public function testEconomicResultCopiesMustAgreeExactly(): void
    {
        foreach (['case', 'revision', 'operational'] as $where) {
            $db = $this->fixture();
            if ($where === 'case') $db->fixture['case']['RESULT_JSON'] = F::json(['changed' => true]);
            elseif ($where === 'revision') $db->fixture['revisions'][0]['RESULT_JSON'] = F::json(['changed' => true]);
            else $db->fixture['operational'][F::OPERATIONAL]['AFTER_SNAPSHOT_JSON'] = F::json(['changed' => true]);
            $this->fails(fn () => $this->credit($db));
        }
    }
    public function testPartialCounterpartCannotDisappearOrChangeAmount(): void
    {
        foreach (['compensation', 'refund', 'non_return'] as $kind) {
            $db = $this->fixture(['credit' => '40.00', 'compensation' => '30.00', 'refund' => '10.00', 'non_return' => '20.00']);
            $id = match ($kind) { 'compensation' => F::TRANSFER, 'refund' => F::REFUND_EXIT, 'non_return' => F::NON_RETURN };
            $db->movements[$id]['IMPORT'] = '1.00'; $this->fails(fn () => $this->credit($db));
        }
    }
    public function testPartialRefundReceiptAndWholeAllocationAreExact(): void
    {
        foreach (['METODE' => 'MANUAL', 'ESTAT' => 'PENDING', 'REFERENCIA_BANCARIA' => 'OTHER', 'DATA_MOVIMENT' => '2026-10-20 10:00:00.000001', 'IMPORT' => '9.99'] as $key => $value) {
            $db = $this->fixture(['credit' => '90.00', 'refund' => '10.00']); $db->payments[F::REFUND][$key] = $value; $this->fails(fn () => $this->credit($db));
        }
        $db = $this->fixture(['credit' => '90.00', 'refund' => '10.00']); $db->allocations[] = $db->allocations[0]; $this->fails(fn () => $this->credit($db));
    }
    public function testCreditProducerLabelAndSourceMustRemainExact(): void
    {
        foreach (['HOLDER_TYPE' => 'STUDENT', 'HOLDER_ID' => 28, 'HOLDER_NIF_CIF' => 'OTHER', 'SOURCE_TYPE' => 'COURSE_CHANGE', 'SOURCE_ID' => 29, 'IMPORT_ORIGINAL' => '99.00', 'UUID_FACTURA_ORIGEN' => F::TARGET] as $field => $value) {
            $db = $this->fixture(); $db->credits[F::CREDIT][$field] = $value; $this->fails(fn () => $this->credit($db));
        }
    }
    public function testCanonicalKeysAreRequiredWithoutGenericBillingPartyAlias(): void
    {
        foreach (['CANCEL|wrong-request|CREDIT', 'CANCEL|' . F::REQUEST . '|OTHER', 'UC071|' . F::CASE_ID . '|CREDIT_EXCESS'] as $key) {
            $db = $this->fixture(); $db->credits[F::CREDIT]['IDEMPOTENCY_KEY'] = $key; $this->fails(fn () => $this->credit($db));
        }
    }
    public function testCreationMovementCannotBeReversedOrRetagged(): void
    {
        foreach (['MOVEMENT_TYPE' => 'REFUND_EXIT', 'CURRENCY' => 'USD', 'ID_INSC_ORIGEN' => 29, 'IMPORT' => '90.00', 'CORRELATION_ID' => 'OTHER', 'SOURCE_UUID_FACTURA' => F::TARGET] as $field => $value) {
            $db = $this->fixture(); $db->movements[F::CREDIT_EXIT][$field] = $value; $this->fails(fn () => $this->credit($db));
        }
        $db = $this->fixture(); $db->movements[F::TRANSFER] = ['UUID_MOVEMENT' => F::TRANSFER, 'IDEMPOTENCY_KEY' => 'REVERSAL', 'MOVEMENT_TYPE' => 'REVERSAL', 'REVERSES_UUID_MOVEMENT' => F::CREDIT_EXIT];
        $this->fails(fn () => $this->credit($db));
    }
    public function testOperationalActorIdentityAndScopeAreRequired(): void
    {
        foreach (['ACTOR_ID' => 'OTHER', 'SOURCE_CHANNEL' => 'WEB', 'UUID_FACTURA' => F::TARGET, 'CORRELATION_ID' => 'OTHER', 'STATUS' => 'PENDING', 'REASON_CODE' => 'OTHER'] as $field => $value) {
            $db = $this->fixture(); $db->fixture['operational'][F::OPERATIONAL][$field] = $value; $this->fails(fn () => $this->credit($db));
        }
    }
    public function testCancellationEventMustIdentifyExactAmountsAndCredit(): void
    {
        foreach (['UUID_CREDIT' => F::TRANSFER, 'CREDIT_AMOUNT' => '99.00', 'ENROLLMENT_ID' => 29, 'FISCAL_DECISION' => 'PENDING', 'EFFECTIVE_AT' => '2026-10-21 10:01:00.000000'] as $field => $value) {
            $db = $this->fixture(); $db->fixture['cancellation_events'][0][$field] = $value; $this->fails(fn () => $this->credit($db));
        }
        $db = $this->fixture(); $db->fixture['cancellation_events'][] = $db->fixture['cancellation_events'][0]; $this->fails(fn () => $this->credit($db));
    }
    public function testCanonicalFiscalGuardRejectsWrongInvoiceDecisionOrMode(): void
    {
        foreach (['RESOURCE_ID' => F::TARGET, 'RESULT' => 'FAILED', 'ACTION' => 'OTHER'] as $field => $value) {
            $db = $this->fixture(); $db->fixture['audit'][F::CLASSIFICATION][$field] = $value; $this->fails(fn () => $this->credit($db));
        }
        $db = $this->fixture(); $db->fixture['rectifications'][0]['MODE_RECTIFICACIO'] = 'DIFERENCIES'; $this->fails(fn () => $this->credit($db));
        $db = $this->fixture(); $db->fixture['rectifications'] = []; $this->fails(fn () => $this->credit($db));
    }
    public function testRectificationApprovalCannotBeReinterpretedAsNoFiscalEffect(): void
    {
        $db = $this->fixture(); $d = json_decode($db->fixture['case']['DECISION_JSON'], true); $d['fiscal_action'] = 'NO_FISCAL_EFFECT'; $d['uuid_rectifying_invoice'] = null;
        $this->coherentDecision($db, $d, true); $this->fails(fn () => $this->credit($db));
    }
    public function testReaderDoesNotEquateRectifyingInvoiceTotalWithRefundableFunds(): void
    {
        $db = $this->fixture(['credit' => '100.00'], ['rectification_mode' => 'DIFERENCIES', 'rectification_total' => '-100.00']);
        Assert::same(F::ORIGINAL, $this->credit($db)['source_invoice']);
        // A persisted case is being consumed. This does not claim the current
        // CancellationSnapshotService can produce a new snapshot with a negative R total.
    }
    public function testSnapshotAndSourceInvoiceCannotBeSubstituted(): void
    {
        $db = $this->fixture(); $s = json_decode($db->fixture['case']['SNAPSHOT_JSON'], true); $s['fiscal_roots'][0]['uuid_factura'] = F::TARGET;
        $db->fixture['case']['SNAPSHOT_JSON'] = F::json($s); $this->fails(fn () => $this->credit($db));
        $db = $this->fixture(); $db->invoices[F::ORIGINAL]['TOTAL'] = '999.00'; $this->fails(fn () => $this->credit($db));
    }
    public function testMalformedJsonAndOversizedHistoryReject(): void
    {
        $db = $this->fixture(); $db->fixture['case']['DECISION_JSON'] = '{bad'; $this->fails(fn () => $this->credit($db));
        $db = $this->fixture(); $db->fixture['case']['REQUEST_JSON'] = str_repeat(' ', 1048577); $this->fails(fn () => $this->credit($db));
        $db = $this->fixture(); $db->fixture['revisions'] = array_fill(0, 101, $db->fixture['revisions'][0]); $this->fails(fn () => $this->credit($db));
    }
    public function testCoherentImmutableProducerChangeProducesDifferentFingerprint(): void
    {
        $db = $this->fixture(); $hash = $this->credit($db)['binding_hash'];
        $d = json_decode($db->fixture['case']['DECISION_JSON'], true); $d['economic_reason'] = 'Another approved economic reason';
        $this->coherentDecision($db, $d, true); Assert::notSame($hash, $this->credit($db)['binding_hash']);
    }
    public function testRequiresTransactionAndPropagatesSilentSqlFailure(): void
    {
        $db = $this->fixture(); $db->active = false; Assert::throws(\LogicException::class, fn () => new Binding($db)); Assert::same([], $db->queries);
        $db = $this->fixture(); $db->rejectExecute = true; Assert::throws(SifException::class, fn () => $this->credit($db), 503);
    }

    private function fixture(array $parts = ['credit' => '100.00'], array $options = []): RefundCancellationPdo
    {
        $executions = []; $source = 28; $target = 29; $base = 'CANCEL|' . F::REQUEST . '|';
        if (isset($parts['credit'])) $executions['credit'] = ['ok' => true, 'uuid_credit' => F::CREDIT, 'import_disponible' => $parts['credit'], 'estat' => 'ACTIVE', 'idempotency_reused' => false, 'credit_idempotency_key' => $base . 'CREDIT'];
        if (isset($parts['compensation'])) $executions['compensation'] = ['uuid_movement' => F::TRANSFER, 'id_insc_origin' => $source, 'id_insc_destination' => $target, 'amount' => $parts['compensation'], 'movement_type' => 'INTERNAL_TRANSFER', 'idempotency_reused' => false];
        if (isset($parts['non_return'])) $executions['non_return'] = ['uuid_movement' => F::NON_RETURN, 'id_insc_origin' => $source, 'amount' => $parts['non_return'], 'movement_type' => 'NON_RETURN_EXIT', 'idempotency_reused' => false];
        if (isset($parts['refund'])) $executions['refund'] = ['ok' => true, 'uuid_payment' => F::REFUND, 'uuid_factura' => F::ORIGINAL, 'num_visible' => 'A2026/CA28', 'payment_idempotency_key' => $base . 'REFUND', 'idempotency_reused' => false];
        $db = new RefundCancellationPdo(F::make($executions, ['return_amount' => $parts['refund'] ?? '0.00'] + $options));
        $root = json_decode($db->fixture['case']['SNAPSHOT_JSON'], true)['fiscal_roots'][0];
        $common = ['ORDRE' => 1, 'UUID_PAYMENT' => null, 'UUID_CREDIT' => null, 'UUID_FACTURA' => null, 'ID_INSC_ORIGEN' => 28,
            'ID_INSC_DESTI' => null, 'CURRENCY' => 'EUR', 'CORRELATION_ID' => 'CANCELLATION|' . F::REQUEST,
            'SOURCE_UUID_FACTURA' => null, 'DESTINATION_UUID_FACTURA' => null, 'REVERSES_UUID_MOVEMENT' => null];
        foreach ($parts as $kind => $amount) {
            [$uuid, $type, $suffix, $number] = match ($kind) { 'credit' => [F::CREDIT_EXIT, 'CREDIT_CREATE', 'CREDIT', 10],
                'compensation' => [F::TRANSFER, 'INTERNAL_TRANSFER', 'COMPENSATE', 11], 'refund' => [F::REFUND_EXIT, 'REFUND_EXIT', 'REFUND', 12],
                'non_return' => [F::NON_RETURN, 'NON_RETURN_EXIT', 'NON_RETURN', 13] };
            $key = in_array($kind, ['credit', 'refund'], true) ? 'FUND|' . $type . '|' . hash('sha256', $base . $suffix) . '|INSC:28' : $base . $suffix;
            $db->movements[$uuid] = ['ID' => $number, 'UUID_MOVEMENT' => $uuid, 'IDEMPOTENCY_KEY' => $key, 'MOVEMENT_TYPE' => $type, 'IMPORT' => $amount] + $common;
            if ($kind === 'credit') {
                $db->credits[F::CREDIT] = ['UUID_CREDIT' => F::CREDIT, 'IDEMPOTENCY_KEY' => $base . 'CREDIT', 'IDEMPOTENCY_PAYLOAD_HASH' => hash('sha256', 'synthetic-credit-payload'),
                    'HOLDER_TYPE' => 'BILLING_PARTY', 'HOLDER_ID' => null, 'HOLDER_NOM_RAO' => $root['billing_name'], 'HOLDER_NIF_CIF' => $root['billing_nif'] ?: null,
                    'IMPORT_ORIGINAL' => $amount, 'IMPORT_DISPONIBLE' => $amount, 'ESTAT' => 'ACTIVE', 'SOURCE_TYPE' => 'CANCELLATION', 'SOURCE_ID' => 28,
                    'UUID_FACTURA_ORIGEN' => F::ORIGINAL, 'UUID_FACTURA_RECTIFICATIVA' => null];
                $db->movements[$uuid]['UUID_CREDIT'] = F::CREDIT; $db->movements[$uuid]['UUID_FACTURA'] = F::ORIGINAL;
            } elseif ($kind === 'compensation') $db->movements[$uuid]['ID_INSC_DESTI'] = 29;
            elseif ($kind === 'refund') {
                $db->movements[$uuid]['UUID_PAYMENT'] = F::REFUND; $db->movements[$uuid]['UUID_FACTURA'] = F::ORIGINAL;
                $db->payments[F::REFUND] = ['UUID_PAYMENT' => F::REFUND, 'IDEMPOTENCY_KEY' => $base . 'REFUND', 'TIPUS_MOVIMENT' => 'REFUND',
                    'METODE' => 'TRANSFERENCIA', 'SOURCE_CHANNEL' => 'INTRANET', 'IMPORT' => $amount, 'ESTAT' => 'CONFIRMED',
                    'REFERENCIA_BANCARIA' => 'SYNTHETIC-CANCEL-REFUND', 'DATA_MOVIMENT' => '2026-10-20 10:00:00.000000'];
                $db->allocations[] = ['UUID_PAYMENT' => F::REFUND, 'UUID_FACTURA' => F::ORIGINAL, 'IMPORT_ASSIGNAT' => $amount, 'TIPUS_ASSIGNACIO' => 'INVOICE_REFUND'];
            }
        }
        if (isset($parts['compensation'])) {
            $db->invoices[F::TARGET] = array_replace($db->invoices[F::ORIGINAL], ['UUID_FACTURA' => F::TARGET, 'NUM_VISIBLE' => 'A2026/CA29']);
            $db->fixture['direct_lines'][] = ['ID' => 501, 'UUID_FACTURA' => F::TARGET, 'SOURCE_ID' => 29, 'ORDRE' => 1, 'TOTAL' => $parts['compensation']];
        }
        return $db;
    }
    private function relation(): array { return ['ID' => 700, 'UUID_FACTURA' => F::TARGET, 'ID_FACTURA_LINIA' => 501, 'RELATION_TYPE' => 'COURSE_CHANGE_TARGET', 'LINE_UUID_FACTURA' => F::TARGET, 'LINE_TOTAL' => '100.00', 'SOURCE_ID' => 29]; }
    private function claim(): array { return ['uuid_credit' => F::CREDIT, 'owner_type' => 'PERSON', 'owner_ref' => 'ECONOMIC-OWNER-028', 'ownership_basis' => 'DIRECT', 'ownership_evidence_ref' => 'SYNTHETIC-INDEPENDENT-RIGHT', 'consent_evidence_ref' => null]; }
    private function credit(RefundCancellationPdo $db): array { return (new Binding($db))->resolveCredit($db->credits[F::CREDIT], $this->claim()); }
    private function transfer(RefundCancellationPdo $db): array { return (new Binding($db))->resolveTransfer($db->movements[F::TRANSFER]); }
    private function fails(callable $fn): \Throwable { return Assert::throws(SifException::class, $fn, 409); }
    private function sortReverse(array &$v): void { if (!array_is_list($v)) krsort($v); foreach ($v as &$item) if (is_array($item)) $this->sortReverse($item); }
    private function coherentDecision(RefundCancellationPdo $db, array $d, bool $complete = false): void
    {
        $json = F::json($d); $hash = hash('sha256', $json);
        $db->fixture['case']['DECISION_JSON'] = $json; $db->fixture['case']['DECISION_HASH'] = $hash;
        $db->fixture['revisions'][0]['DECISION_JSON'] = $json; $db->fixture['revisions'][0]['DECISION_HASH'] = $hash;
        if (!$complete) return;
        $r = json_decode($db->fixture['case']['RESULT_JSON'], true); $r['fiscal']['action'] = $d['fiscal_action']; $r['fiscal']['uuid_rectifying_invoice'] = $d['uuid_rectifying_invoice'];
        $db->fixture['case']['RESULT_JSON'] = F::json($r); $db->fixture['revisions'][0]['RESULT_JSON'] = F::json($r);
        unset($r['uuid_operational_event']); $op = &$db->fixture['operational'][F::OPERATIONAL];
        $op['AFTER_SNAPSHOT_JSON'] = F::json(['decision' => $d, 'result' => $r]); $op['AFTER_HASH'] = hash('sha256', $op['AFTER_SNAPSHOT_JSON']);
        $op['FISCAL_IMPACT'] = $d['fiscal_action']; $op['ECONOMIC_IMPACT'] = $d['economic_action'];
        $db->fixture['cancellation_events'][0]['NON_RETURN_REASON'] = $d['economic_reason'];
        $db->fixture['cancellation_events'][0]['FISCAL_DECISION'] = $d['fiscal_action'];
        $db->fixture['cancellation_events'][0]['UUID_RECTIFYING_INVOICE'] = $d['uuid_rectifying_invoice'];
    }
}

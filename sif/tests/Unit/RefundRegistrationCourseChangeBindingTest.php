<?php

declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RefundRegistrationCourseChangeBinding;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\RefundCourseChangeFixture as F;
use Prisma\Sif\Tests\Support\RefundCourseChangePdo;

/** Unit proof checks over canonical row shapes. Real economic producers are tested by WorkflowTest. */
final class RefundRegistrationCourseChangeBindingTest
{
    public function testTransferUsesExactVerifiedReissueWithoutMaterializingInvoiceRelations(): void
    {
        $db = $this->fixture(); $before = serialize([$db->fixture, $db->movements, $db->credits, $db->invoices]);
        $proof = $this->transfer($db);
        Assert::same(F::ORIGINAL, $proof['source_invoice']); Assert::same(F::REPLACEMENT, $proof['destination_invoice']);
        Assert::same([28, 29], [$proof['source_enrollment_id'], $proof['destination_enrollment_id']]);
        Assert::same($before, serialize([$db->fixture, $db->movements, $db->credits, $db->invoices]));
        Assert::matchesRegularExpression('/^[a-f0-9]{64}$/D', $proof['binding_hash']);
    }
    public function testNoFiscalEffectPreservesOriginalInvoiceWhenExistingTargetRelationIsUnique(): void
    {
        $db = $this->fixture('NONE'); $this->bindTarget($db, false);
        Assert::same(F::ORIGINAL, $this->transfer($db)['destination_invoice']);
        Assert::same([], $db->fixture['fiscal_effects']);
    }
    public function testNoFiscalEffectAcceptsExistingDirectTargetLine(): void
    {
        $db = $this->fixture('NONE'); $this->bindTarget($db, true);
        Assert::same(F::ORIGINAL, $this->transfer($db)['destination_invoice']);
    }
    public function testDifferenceRectificationKeepsOriginalInvoiceWithExistingBinding(): void
    {
        $db = $this->fixture('RECTIFY_DIFFERENCE'); $this->bindTarget($db, false);
        Assert::same(F::ORIGINAL, $this->transfer($db)['destination_invoice']);
    }
    public function testUnprovenOrdinaryTargetIsAnExplicitUnsupportedProof(): void
    {
        $db = $this->fixture('NONE'); $p = json_decode($db->fixture['event']['PREVIEW_JSON'], true);
        unset($p['impact']['invoice_issued']); $db->fixture['event']['PREVIEW_JSON'] = F::json($p);
        $error = $this->fails(fn () => $this->transfer($db));
        Assert::stringContainsString('neither a unique existing binding nor a complete retained-invoice proof', $error->getMessage());
    }
    public function testCanonicalSameServiceAndAmountPreservesInvoiceWithoutTargetRelation(): void
    {
        $db = $this->fixture('NONE'); $proof = $this->transfer($db);
        Assert::same(F::ORIGINAL, $proof['destination_invoice']);
        Assert::same('CANONICAL_RETAINED_INVOICE', $proof['evidence']['target_binding']['kind']);
        Assert::same('0.00', $proof['evidence']['target_binding']['total_delta']);
        Assert::same([], $db->fixture['relations']); Assert::same([], $db->fixture['direct_lines']);
    }
    public function testCanonicalDifferenceRectificationPreservesInvoiceWithoutTargetRelation(): void
    {
        $db = $this->fixture('RECTIFY_DIFFERENCE'); $proof = $this->transfer($db);
        Assert::same(F::ORIGINAL, $proof['destination_invoice']);
        Assert::same('-50.00', $proof['evidence']['target_binding']['total_delta']);
        Assert::same('VERIFIED', $db->fixture['fiscal_effects'][0]['STATUS']);
        Assert::same(null, $db->fixture['fiscal_effects'][0]['UUID_FACTURA_REEMESA']);
    }
    public function testRetainedInvoiceRejectsEachMaterialClassifierContradiction(): void
    {
        foreach (['invoice_issued' => false, 'service_changed' => true, 'total_delta' => '+1.00',
            'fiscal_reason_code' => 'NO_ISSUED_INVOICE', 'fiscal_decision' => 'RECTIFY_AND_REISSUE',
            'standard_target_amount' => '49.00', 'effective_target_amount' => '49.00', 'original_amount' => '49.00',
            'management_fee' => '1.00', 'target_total' => '49.00', 'paid_amount' => '99.00'] as $key => $value) {
            $db = $this->fixture('NONE'); $p = json_decode($db->fixture['event']['PREVIEW_JSON'], true);
            $p['impact'][$key] = $value; $db->fixture['event']['PREVIEW_JSON'] = F::json($p);
            $this->fails(fn () => $this->transfer($db));
        }
    }
    public function testRetainedInvoiceRecomputesServiceIdentityFromFrozenCourseNames(): void
    {
        $db = $this->fixture('NONE'); $p = json_decode($db->fixture['event']['PREVIEW_JSON'], true);
        $p['target_course'] = 'ANOTHER-SERVICE'; $db->fixture['event']['TARGET_COURSE'] = $p['target_course'];
        $db->fixture['event']['PREVIEW_JSON'] = F::json($p);
        $d = json_decode($db->fixture['event']['DECISION_JSON'], true); $d['economic_plan']['movements'][0]['target_course'] = $p['target_course'];
        $db->fixture['event']['DECISION_JSON'] = F::json($d);
        $this->fails(fn () => $this->transfer($db));
    }
    public function testExistingTargetRelationCannotOverrideAContradictoryFiscalDecision(): void
    {
        $db = $this->fixture('NONE'); $this->bindTarget($db, false);
        $p = json_decode($db->fixture['event']['PREVIEW_JSON'], true); $p['impact']['service_changed'] = true;
        $db->fixture['event']['PREVIEW_JSON'] = F::json($p);
        $this->fails(fn () => $this->transfer($db));
    }
    public function testRetainedDifferenceRejectsZeroDeltaOrUnexpectedReplacement(): void
    {
        $db = $this->fixture('RECTIFY_DIFFERENCE'); $p = json_decode($db->fixture['event']['PREVIEW_JSON'], true);
        $p['impact']['total_delta'] = '0.00'; $db->fixture['event']['PREVIEW_JSON'] = F::json($p);
        $this->fails(fn () => $this->transfer($db));
        $db = $this->fixture('RECTIFY_DIFFERENCE'); $db->fixture['fiscal_effects'][0]['UUID_FACTURA_REEMESA'] = F::REPLACEMENT;
        $this->fails(fn () => $this->transfer($db));
    }
    public function testDuplicateTargetRelationsAreRejected(): void
    {
        $db = $this->fixture('NONE'); $this->bindTarget($db, false);
        $db->fixture['relations'][] = array_replace($db->fixture['relations'][0], ['ID' => 2]);
        $this->fails(fn () => $this->transfer($db));
    }
    public function testDisagreeingDirectAndRelatedTargetLinesAreRejected(): void
    {
        $db = $this->fixture('NONE'); $this->bindTarget($db, false); $this->bindTarget($db, true);
        $db->fixture['direct_lines'][0]['ID'] = 9002; $this->fails(fn () => $this->transfer($db));
    }
    public function testCreditOriginPreservesOriginalInvoiceAndDoesNotClaimAnOwner(): void
    {
        $db = $this->fixture(); $proof = $this->reader($db)->inspectCredit($db->credits[F::CREDIT]);
        Assert::same(F::ORIGINAL, $proof['source_invoice']); Assert::same(28, $proof['source_enrollment_id']);
        Assert::same(false, isset($proof['owner_type'])); Assert::same(false, isset($proof['owner_ref']));
    }
    public function testDirectCreditClaimHasIndependentOwnerDistinctFromFiscalRecipient(): void
    {
        $db = $this->fixture(); $proof = $this->reader($db)->resolveCredit($db->credits[F::CREDIT], $this->part());
        Assert::same('PERSON', $proof['owner_type']); Assert::same('SYNTHETIC-MONEY-OWNER', $proof['owner_ref']);
        Assert::same('BILLING_PARTY', $db->credits[F::CREDIT]['HOLDER_TYPE']);
        Assert::same('SYNTHETIC-FISCAL-071', $db->credits[F::CREDIT]['HOLDER_NIF_CIF']);
    }
    public function testAppliedCreditRequiresAndAcceptsItsExplicitIntermediateUuidClaim(): void
    {
        $db = $this->fixture(); $part = $this->part(); $claim = $part; $part['uuid_credit'] = null;
        $part['credit_ownership_bindings'] = [$claim];
        Assert::same('SYNTHETIC-MONEY-OWNER', $this->reader($db)->resolveCredit($db->credits[F::CREDIT], $part)['owner_ref']);
    }
    public function testAppliedCreditCannotInferOwnershipFromFiscalLabelOrRootsAlone(): void
    {
        $db = $this->fixture(); $part = $this->part(); $part['uuid_credit'] = null;
        $this->fails(fn () => $this->reader($db)->resolveCredit($db->credits[F::CREDIT], $part));
    }
    public function testDuplicateSignedCreditClaimsAreRejected(): void
    {
        $db = $this->fixture(); $part = $this->part(); $part['credit_ownership_bindings'] = [$part];
        $this->fails(fn () => $this->reader($db)->resolveCredit($db->credits[F::CREDIT], $part));
    }
    public function testIntermediateClaimMustMatchSignedPartOwner(): void
    {
        $db = $this->fixture(); $part = $this->part(); $claim = $part; $part['uuid_credit'] = null;
        $claim['owner_ref'] = 'OTHER-SYNTHETIC-OWNER'; $part['credit_ownership_bindings'] = [$claim];
        $this->fails(fn () => $this->reader($db)->resolveCredit($db->credits[F::CREDIT], $part));
    }
    public function testCreditRequiresExactCreatorIdentityAndFiscalLabelIntegrity(): void
    {
        $db = $this->fixture(); $db->credits[F::CREDIT]['HOLDER_NIF_CIF'] = 'CHANGED-FISCAL-LABEL';
        $this->fails(fn () => $this->reader($db)->inspectCredit($db->credits[F::CREDIT]));
    }
    public function testCurrentCreditBalanceAndStateDoNotRewriteItsImmutableOrigin(): void
    {
        $db = $this->fixture(); $first = $this->reader($db)->inspectCredit($db->credits[F::CREDIT]);
        $db->credits[F::CREDIT]['IMPORT_DISPONIBLE'] = '0.00'; $db->credits[F::CREDIT]['ESTAT'] = 'USED';
        Assert::same($first['binding_hash'], $this->reader($db)->inspectCredit($db->credits[F::CREDIT])['binding_hash']);
    }
    public function testCreditOriginWorksWithoutFiscalReissueOrTargetBinding(): void
    {
        foreach (['NONE', 'RECTIFY_DIFFERENCE'] as $action) {
            $db = $this->fixture($action);
            Assert::same(F::ORIGINAL, $this->reader($db)->inspectCredit($db->credits[F::CREDIT])['source_invoice']);
        }
    }
    public function testAnActiveCallerTransactionIsMandatory(): void
    {
        $db = $this->fixture(); $db->active = false;
        Assert::throws(\LogicException::class, fn () => $this->reader($db));
    }
    public function testPartiallyScopedTransferCannotUseTheFallback(): void
    {
        $db = $this->fixture(); $db->movements[F::TRANSFER]['SOURCE_UUID_FACTURA'] = F::ORIGINAL;
        $this->fails(fn () => $this->transfer($db));
    }
    public function testReversedProducerMovementCannotBeRefunded(): void
    {
        $db = $this->fixture(); $db->movements['synthetic-reversal'] = array_replace($db->movements[F::TRANSFER],
            ['MOVEMENT_TYPE' => 'REVERSAL', 'REVERSES_UUID_MOVEMENT' => F::TRANSFER]);
        $this->fails(fn () => $this->transfer($db));
    }
    public function testAmountDriftIsRejectedEvenIfRequestedRowMatchesCurrentDatabase(): void
    {
        $db = $this->fixture(); $db->movements[F::TRANSFER]['IMPORT'] = '49.00';
        $this->fails(fn () => $this->transfer($db));
    }
    public function testEventOriginMustMatchFrozenPreviewAndLedger(): void
    {
        $db = $this->fixture(); $db->fixture['event']['SOURCE_ENROLLMENT_ID'] = 999;
        $this->fails(fn () => $this->transfer($db));
    }
    public function testPreviewInvoiceArrayCannotContradictUniqueInvoiceContext(): void
    {
        $db = $this->fixture(); $p = json_decode($db->fixture['event']['PREVIEW_JSON'], true);
        $p['invoices'][0]['uuid_factura'] = F::REPLACEMENT; $db->fixture['event']['PREVIEW_JSON'] = F::json($p);
        $this->fails(fn () => $this->transfer($db));
    }
    public function testAllEconomicPlanRowsMustBeCommitted(): void
    {
        $db = $this->fixture(); $db->fixture['economic'][1]['STATUS'] = 'PLANNED';
        $this->fails(fn () => $this->transfer($db));
    }
    public function testEconomicPlanCardinalityAndIdentityAreExact(): void
    {
        $db = $this->fixture(); $db->fixture['economic'][] = $db->fixture['economic'][0];
        $this->fails(fn () => $this->transfer($db));
    }
    public function testEconomicPhaseExecutionCannotDisagreeWithTheLedger(): void
    {
        $db = $this->fixture(); foreach ($db->fixture['phases'] as &$p) {
            if ($p['PHASE'] === 'ECONOMIC' && $p['RESULT'] === 'COMPLETED') {
                $d = json_decode($p['DETAILS_JSON'], true); $d['executions']['REALLOCATE_COLLECTED_FUNDS']['amount'] = '49.00'; $p['DETAILS_JSON'] = F::json($d);
            }
        } unset($p); $this->fails(fn () => $this->transfer($db));
    }
    public function testAmbiguousCompletedPhasesAreRejected(): void
    {
        $db = $this->fixture(); $db->fixture['phases'][] = $db->fixture['phases'][count($db->fixture['phases']) - 1];
        $this->fails(fn () => $this->transfer($db));
    }
    public function testSemanticOperationalTargetDriftIsRejectedDespiteValidLegacyHash(): void
    {
        $db = $this->fixture(); $row = &$db->fixture['operational'][F::OPERATIONAL];
        $after = json_decode($row['AFTER_SNAPSHOT_JSON'], true); $after['target_enrollment_id'] = 999;
        $row['AFTER_SNAPSHOT_JSON'] = F::json($after); $row['AFTER_HASH'] = str_repeat('a', 64);
        $this->fails(fn () => $this->transfer($db));
    }
    public function testOperationalMetadataBindsExactInvoiceActionAndPurpose(): void
    {
        foreach (['UUID_FACTURA' => F::REPLACEMENT, 'REASON_CODE' => 'OTHER', 'ECONOMIC_IMPACT' => 'OTHER', 'FISCAL_IMPACT' => 'NONE'] as $key => $value) {
            $db = $this->fixture(); $db->fixture['operational'][F::OPERATIONAL][$key] = $value;
            $this->fails(fn () => $this->transfer($db));
        }
    }
    public function testFiscalEffectMustBeUniqueAndVerified(): void
    {
        $db = $this->fixture(); $db->fixture['fiscal_effects'][0]['STATUS'] = 'PENDING'; $this->fails(fn () => $this->transfer($db));
        $db = $this->fixture(); $db->fixture['fiscal_effects'][] = $db->fixture['fiscal_effects'][0]; $this->fails(fn () => $this->transfer($db));
    }
    public function testClassificationMustBelongToOriginalInvoiceAndUc074(): void
    {
        $db = $this->fixture(); $db->fixture['audit'][F::CLASSIFICATION]['RESOURCE_ID'] = F::REPLACEMENT;
        $this->fails(fn () => $this->transfer($db));
        $db = $this->fixture(); $r = &$db->fixture['audit'][F::CLASSIFICATION];
        $j = json_decode($r['CHANGESET_JSON'], true); $j['classification']['source_uc'] = 'OTHER'; $r['CHANGESET_JSON'] = F::json($j);
        $this->fails(fn () => $this->transfer($db));
    }
    public function testRectificationTerminalMustReferenceSameClassification(): void
    {
        $db = $this->fixture(); $r = &$db->fixture['audit'][F::RECT_AUDIT];
        $j = json_decode($r['CHANGESET_JSON'], true); $j['classification']['decision_event_uuid'] = F::EVENT; $r['CHANGESET_JSON'] = F::json($j);
        $this->fails(fn () => $this->transfer($db));
    }
    public function testReplacementMustBeIssuedNormalInvoiceForExactTargetAmount(): void
    {
        foreach (['ESTAT_FACTURA' => 'DRAFT', 'TIPUS_FACTURA' => 'R1', 'TOTAL' => '49.00'] as $key => $value) {
            $db = $this->fixture(); $db->invoices[F::REPLACEMENT][$key] = $value; $this->fails(fn () => $this->transfer($db));
        }
    }
    public function testMysqlJsonWhitespaceAndKeyOrderingPreserveSemanticBindingHash(): void
    {
        $db = $this->fixture(); $hash = $this->transfer($db)['binding_hash'];
        $normalise = static function (array $row): array {
            foreach ($row as $key => $value) if (str_ends_with($key, '_JSON') && is_string($value)) {
                $j = json_decode($value, true, 64, JSON_THROW_ON_ERROR); $j = self::reorder($j);
                $row[$key] = json_encode($j, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            return $row;
        };
        $db->fixture['event'] = $normalise($db->fixture['event']);
        foreach (['phases', 'economic', 'operational', 'audit'] as $key) $db->fixture[$key] = array_map($normalise, $db->fixture[$key]);
        Assert::same($hash, $this->transfer($db)['binding_hash']);
    }
    public function testAdditionalSnapshotContentDriftChangesTheFrozenHash(): void
    {
        $db = $this->fixture(); $first = $this->transfer($db)['binding_hash'];
        $p = json_decode($db->fixture['event']['PREVIEW_JSON'], true); $p['review_note'] = 'new-review-data';
        $db->fixture['event']['PREVIEW_JSON'] = F::json($p); Assert::notSame($first, $this->transfer($db)['binding_hash']);
    }
    public function testProofDoesNotDuplicateFiscalNamesIdentifiersOrFullPreview(): void
    {
        $db = $this->fixture(); $proof = json_encode($this->reader($db)->resolveCredit($db->credits[F::CREDIT], $this->part()));
        Assert::same(false, str_contains($proof, 'Synthetic fiscal recipient'));
        Assert::same(false, str_contains($proof, 'SYNTHETIC-FISCAL-071'));
        Assert::same(false, str_contains($proof, 'PREVIEW_JSON'));
    }
    public function testReadFailureCannotBecomeAnAbsentOptionalBinding(): void
    {
        $db = $this->fixture(); $db->rejectExecute = true;
        Assert::throws(SifException::class, fn () => $this->transfer($db), 503);
    }

    private function fixture(string $fiscal = 'RECTIFY_AND_REISSUE'): RefundCourseChangePdo
    {
        $transfer = ['uuid_movement' => F::TRANSFER, 'id_insc_origin' => 28, 'id_insc_destination' => 29,
            'amount' => '50.00', 'movement_type' => 'INTERNAL_TRANSFER', 'idempotency_reused' => false];
        $credit = ['ok' => true, 'uuid_credit' => F::CREDIT, 'import_disponible' => '50.00', 'estat' => 'ACTIVE',
            'idempotency_reused' => false, 'credit_idempotency_key' => 'UC071|' . F::EVENT . '|CREDIT_EXCESS'];
        $db = new RefundCourseChangePdo(F::make(['REALLOCATE_COLLECTED_FUNDS' => $transfer, 'CREATE_CREDIT_EXCESS' => $credit], ['fiscal_action' => $fiscal]));
        $db->movements[F::TRANSFER] = ['ID' => 3, 'UUID_MOVEMENT' => F::TRANSFER, 'IDEMPOTENCY_KEY' => 'UC071|' . F::EVENT . '|REALLOCATE',
            'MOVEMENT_TYPE' => 'INTERNAL_TRANSFER', 'ORDRE' => 1, 'UUID_PAYMENT' => null, 'UUID_CREDIT' => null, 'UUID_FACTURA' => null,
            'ID_INSC_ORIGEN' => 28, 'ID_INSC_DESTI' => 29, 'IMPORT' => '50.00', 'CURRENCY' => 'EUR', 'CORRELATION_ID' => F::EVENT,
            'SOURCE_UUID_FACTURA' => null, 'DESTINATION_UUID_FACTURA' => null, 'REVERSES_UUID_MOVEMENT' => null];
        $db->credits[F::CREDIT] = ['UUID_CREDIT' => F::CREDIT, 'IDEMPOTENCY_KEY' => $credit['credit_idempotency_key'],
            'IDEMPOTENCY_PAYLOAD_HASH' => hash('sha256', 'synthetic-credit-payload'), 'HOLDER_TYPE' => 'BILLING_PARTY', 'HOLDER_ID' => null,
            'HOLDER_NIF_CIF' => 'SYNTHETIC-FISCAL-071', 'HOLDER_NOM_RAO' => 'Synthetic fiscal recipient',
            'IMPORT_ORIGINAL' => '50.00', 'IMPORT_DISPONIBLE' => '50.00', 'ESTAT' => 'ACTIVE', 'SOURCE_TYPE' => 'COURSE_CHANGE',
            'SOURCE_ID' => 28, 'UUID_FACTURA_ORIGEN' => F::ORIGINAL, 'UUID_FACTURA_RECTIFICATIVA' => null];
        $db->movements[F::CREDIT_EXIT] = array_replace($db->movements[F::TRANSFER], ['ID' => 4, 'UUID_MOVEMENT' => F::CREDIT_EXIT,
            'IDEMPOTENCY_KEY' => 'FUND|CREDIT_CREATE|' . hash('sha256', $credit['credit_idempotency_key']) . '|INSC:28',
            'MOVEMENT_TYPE' => 'CREDIT_CREATE', 'UUID_CREDIT' => F::CREDIT, 'UUID_FACTURA' => F::ORIGINAL, 'ID_INSC_DESTI' => null]);
        return $db;
    }
    private function bindTarget(RefundCourseChangePdo $db, bool $direct): void
    {
        if ($direct) $db->fixture['direct_lines'][] = ['ID' => 9001, 'ORDRE' => 1, 'TOTAL' => '50.00', 'UUID_FACTURA' => F::ORIGINAL, 'SOURCE_ID' => 29];
        else $db->fixture['relations'][] = ['ID' => 1, 'ID_FACTURA_LINIA' => 9001, 'RELATION_TYPE' => 'ORIGIN', 'LINE_TOTAL' => '50.00',
            'UUID_FACTURA' => F::ORIGINAL, 'SOURCE_ID' => 29];
    }
    private function part(): array { return ['uuid_credit' => F::CREDIT, 'owner_type' => 'PERSON', 'owner_ref' => 'SYNTHETIC-MONEY-OWNER',
        'ownership_basis' => 'DIRECT', 'ownership_evidence_ref' => 'SYNTHETIC/PRIVATE/OWNER/071', 'consent_evidence_ref' => null]; }
    private function reader(RefundCourseChangePdo $db): RefundRegistrationCourseChangeBinding { return new RefundRegistrationCourseChangeBinding($db); }
    private function transfer(RefundCourseChangePdo $db): array { return $this->reader($db)->resolveTransfer($db->movements[F::TRANSFER]); }
    private function fails(callable $f): \Throwable { return Assert::throws(SifException::class, $f, 409); }
    private static function reorder(array $value): array
    {
        foreach ($value as &$v) if (is_array($v)) $v = self::reorder($v); unset($v);
        if (!array_is_list($value)) krsort($value); return $value;
    }
}

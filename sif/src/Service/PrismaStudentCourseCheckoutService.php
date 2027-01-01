<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\CommercialOperationPartyDocumentCapacityGuard;
use Prisma\Sif\Domain\PrismaStudentDiscountPolicy;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationLineRepository;
use Prisma\Sif\Repository\CommercialOperationPartyRepository;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\DiscountValidationRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;

use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\LegacyPrismaStudentHistoryRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/**
 * Trusted server-side UC-020 bridge.
 *
 * It stages the authoritative Alumne PrisMa commercial decision and creates
 * the CURS Redsys intent from the same frozen snapshot. Browser supplied
 * prices/discount types are not accepted as authoritative input.
 */
final class PrismaStudentCourseCheckoutService
{
    private CommercialOperationRepository $operations;
    private CommercialOperationPartyRepository $operationParties;
    private CommercialOperationLineRepository $operationLines;
    private DiscountValidationRepository $discounts;
    private RedsysPaymentIntentRepository $intentRecords;
    private OperationalEventRepository $events;

    public function __construct(
        private LegacyPrismaStudentHistoryRepository $history,
        private PrismaStudentDiscountPolicy $policy,
        private RedsysPaymentIntentService $intents,
        private UuidGenerator $uuids,
        ?CommercialOperationRepository $operations = null,
        ?DiscountValidationRepository $discounts = null,
        ?OperationalEventRepository $events = null,
        ?CommercialOperationPartyRepository $operationParties = null,
        ?CommercialOperationLineRepository $operationLines = null,
        ?RedsysPaymentIntentRepository $intentRecords = null
    ) {
        $this->operations = $operations ?? new CommercialOperationRepository();
        $this->operationParties = $operationParties ?? new CommercialOperationPartyRepository();
        $this->operationLines = $operationLines ?? new CommercialOperationLineRepository();
        $this->discounts = $discounts ?? new DiscountValidationRepository();
        $this->intentRecords = $intentRecords ?? new RedsysPaymentIntentRepository();
        $this->events = $events ?? new OperationalEventRepository($this->uuids);
    }

    public function stageAndCreateIntent(
        \PDO $sifDb,
        \PDO $legacyDb,
        int $enrollmentId,
        string $canonicalPartyKey,
        array $trustedPriceSnapshot,
        array $intentRequest,
        string $sourceChannel = 'WEB'
    ): array {
        if ($sifDb->inTransaction()) {
            throw new \LogicException('Prisma student checkout must start its own SIF transaction.');
        }
        if ($enrollmentId < 1 || trim($canonicalPartyKey) === ''
            || strlen($canonicalPartyKey) > 100
            || !in_array($sourceChannel, ['WEB', 'INTRANET'], true)
        ) {
            throw SifException::validation('Trusted course checkout identity or channel is invalid.');
        }

        $enrollment = $this->enrollment($legacyDb, $enrollmentId);
        // Revalidate the WEB source for internal callers as well as PAY:
        // a denied UC-019 AP enrollment cannot downgrade its rule version
        // to the ordinary historic AP evaluator to bypass the frozen offer.
        $documentaryRule=DocumentaryPrismaStudentDecisionPolicy::isDocumentaryRule($trustedPriceSnapshot['price_rule_version']??null);
        $apRoute=$documentaryRule?'DOCUMENTARY_AP':UsocPrismaStudentCheckoutStatePolicy::resolve(
            $enrollment, $trustedPriceSnapshot['price_rule_version'] ?? null
        );
        // Only the canonical ordinary WEB price routes may honour persisted
        // approval. Other internal pricing and specialist proofs stay strict.
        $approvedCheckout = $apRoute === UsocPrismaStudentCheckoutStatePolicy::ORDINARY
            && in_array($trustedPriceSnapshot['price_rule_version'] ?? null,
                ['LEGACY_AP_TARIFF_AT_ENROLLMENT_V1', 'LEGACY_AP_APPROVED_NET_V1'], true);
        if($documentaryRule){
            $documentaryProof=(new DiscountEvidenceCheckoutProvenanceGuard())->verify($sifDb,$legacyDb,$enrollment);
            $decision=DocumentaryPrismaStudentDecisionPolicy::fromProof($documentaryProof,$trustedPriceSnapshot,$enrollment);
        }elseif ($apRoute === UsocPrismaStudentCheckoutStatePolicy::DENIED_USOC) {
            // UC-019 reclassification: eligibility and price were frozen at
            // the secretary DENIAL decision, not at the older DATA_INSC.
            // This proof is reread from WEB and SIF, never from browser claims.
            $courseContext = (new LegacyCourseSnapshotRepository())
                ->loadCourseContextByIdpag($legacyDb, (int) $enrollment['IDPAG']);
            $denialProof = (new UsocDeniedOfferCheckoutProof())
                ->load($sifDb, $legacyDb, $courseContext, 1);
            $decision = UsocDeniedPrismaStudentDecisionPolicy::fromProof(
                $denialProof, $trustedPriceSnapshot, $enrollment
            );
        } elseif ($approvedCheckout) {
            $decision = $this->policy->approvedCheckout($enrollment);
        } else {
            // Non-canonical internal pricing retains its original eligibility policy.
            $history = $this->history->findByDocument(
                $legacyDb,
                (string) $enrollment['DNI'],
                $enrollmentId,
                (string) $enrollment['DATA_INSC'],
                $enrollment['TIPUS_DOCUMENT'] ?? null,
                $enrollment['PAIS_EMISSOR_DOCUMENT'] ?? null
            );
            $decision = $this->policy->evaluate($history);
        }
        if (($decision['eligible'] ?? false) !== true) {
            throw SifException::conflict('Enrollment is not eligible for Alumne PrisMa under the selected rule version.');
        }

        $price = $this->price($trustedPriceSnapshot, (string) $enrollment['A_PAGAR']);
        $requestedAmount = empty($intentRequest['fractional'])
            ? $price['net']
            : trim((string) ($intentRequest['expected_amount'] ?? $price['net']));
        $priorLegacyAmount = trim((string) ($intentRequest['paid_before'] ?? '0.00'));
        $requestedCents = $this->moneyToCents($requestedAmount);
        $priorLegacyCents = $this->moneyToCents($priorLegacyAmount);
        if ($requestedCents <= 0 || $priorLegacyCents < 0
            || $requestedCents > $price['net_cents'] - $priorLegacyCents) {
            throw SifException::conflict('Alumne PrisMa installment exceeds remaining contracted net price');
        }
        if (empty($intentRequest['fractional'])
            && ($requestedCents !== $price['net_cents'] || $priorLegacyCents !== 0)) {
            throw SifException::conflict('Non-fractional Alumne PrisMa checkout cannot stage an installment');
        }
        if ($apRoute === UsocPrismaStudentCheckoutStatePolicy::DENIED_USOC) {
            // A denied USOC route is a NEW bank entrypoint. Preserve exact
            // DS_ORDER bytes for direct/internal callers as the PAY producer
            // already does; the token/offer is never payment authorization.
            $rawDsOrder = $intentRequest['ds_order'] ?? null;
            if (!is_string($rawDsOrder) && !is_int($rawDsOrder)) {
                throw SifException::validation('Denied USOC AP checkout requires exact DS_ORDER');
            }
            $dsOrder = (string) $rawDsOrder;
            if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder) !== 1) {
                throw SifException::validation('Denied USOC AP DS_ORDER has invalid bank format');
            }
        } else {
            // Legacy UC-020 remains independently owned. Do not change its
            // established internal-call contract as part of UC-019.
            $dsOrder = trim((string) ($intentRequest['ds_order'] ?? ''));
            if ($dsOrder === '') {
                throw SifException::validation('Alumne PrisMa checkout requires immutable DS_ORDER');
            }
        }
        $operationKey = 'UC020|ALUMNE_PRISMA|INSCRIPCIO:' . $enrollmentId;
        $validationKey = $operationKey . '|VALIDATION|' . (string) $decision['rule_version'];

        $sifDb->beginTransaction();
        try {
            // UC-020 must share the UC-021/Redsys mutex even when its own
            // commercial and legacy pricing checks use different tables.
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($sifDb, $enrollmentId);
            if ($approvedCheckout) {
                $fresh = $this->enrollment($legacyDb, $enrollmentId);
                $this->policy->approvedCheckout($fresh);
                foreach (['ID','IDPAG','ANY','MES','CURS','DATA_INSC','DNI',
                    'TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','TIPUS_DESC','VALID_DESC',
                    'USOC_PAYMENT_MODEL','ENTITAT','A_PAGAR','PAGAMENT'] as $field) {
                    if (($fresh[$field] ?? null) !== ($enrollment[$field] ?? null)) {
                        throw SifException::conflict('Approved WEB enrollment changed during checkout');
                    }
                }
            }
            $replaced=RedsysLocalCheckoutRetry::scope($sifDb,'CURS',$enrollmentId,(int)$enrollment['IDPAG'],freshCheckout:($intentRequest['fresh_checkout']??false)===true);
            foreach($replaced as $old)if($dsOrder===$old['DS_ORDER'])$dsOrder=(new RedsysDsOrderGenerator())->generate();
            // UC-112 cross-channel recovery: a historical USOC or CURS order
            // may be retired yet receive a late signed callback or CHARGE.
            // Reuse the canonical five-source check while the enrollment lock
            // is still held, including direct internal AP callers.
            $this->intents->assertRetiredEnrollmentOrdersStillUnpaid(
                $sifDb, (int) $enrollment['IDPAG'], $enrollmentId
            );
            // UC116 documentary denial may now be TIPUS_DESC=1; recheck
            // its SIF and WEB provenance inside the AP/UC021 payment lock.
            $lockedDocumentary=(new DiscountEvidenceCheckoutProvenanceGuard())->verify(
                $sifDb, $legacyDb, $enrollment
            );
            if($documentaryRule){
                DocumentaryPrismaStudentDecisionPolicy::fromProof($lockedDocumentary,$trustedPriceSnapshot,$enrollment);
            }elseif(($lockedDocumentary['provenance']??null)==='UC020B_VERIFIED'
                ||isset($lockedDocumentary['projection_sha256'])){
                throw SifException::conflict('Documentary AP checkout cannot downgrade its reviewed price rule.');
            }
            (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable(
                $sifDb, $enrollmentId, (int) $enrollment['IDPAG']
            );
            $claims = (new InvoiceBeforePaymentCoverageRepository())->findClaims($sifDb, [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => $enrollmentId,
                'relation_type' => 'ORIGIN',
            ]], true);
            if ($claims !== []) {
                throw SifException::conflict(
                    'Alumne PrisMa checkout conflicts with invoice-before-payment coverage'
                );
            }


            // One commercial obligation, many *sequential* bank receipts.
            // The legacy PAGAMENT is only a projection: fail closed if it is
            // inconsistent with the authoritative SIF payment ledger.
            $balance = (new RedsysCourseSifBalanceGuard())->reconcile(
                $sifDb, $enrollmentId, (int) $enrollment['IDPAG'],
                $priorLegacyCents, $price['net_cents']
            );
            $existing = $this->operations->findByIdempotencyKey($sifDb, $operationKey, true);
            $sifPaidCents = $balance['paid_cents'];
            if ($sifPaidCents !== $priorLegacyCents
                || $requestedCents > $price['net_cents'] - $sifPaidCents) {
                throw SifException::conflict(
                    'Alumne PrisMa ledger and legacy payment projection require reconciliation'
                );
            }

            // Do not launch another checkout while an older DS_ORDER has no
            // notification: prevents concurrent oversubscription. The same
            // DS_ORDER is still accepted for the idempotent retry.
            $this->assertNoUnsettledIntent($sifDb, $enrollmentId, (int) $enrollment['IDPAG'], $dsOrder);
            // When the same DS_ORDER is being retried, supply its immutable UUID
            // for the narrow PENDING exception. All other CURS/USOC unnotified
            // attempts must block before commercial staging or fiscal issuance.
            $sameBankOrder = $this->intentRecords->findByDsOrder($sifDb, $dsOrder, true);
            $sameIntentUuid = is_array($sameBankOrder)
                && is_string($sameBankOrder['UUID_INTENT'] ?? null)
                && $sameBankOrder['UUID_INTENT'] !== ''
                ? $sameBankOrder['UUID_INTENT'] : null;
            $this->intents->assertNoCompetingUnnotifiedCourseIntent(
                $sifDb, (int) $enrollment['IDPAG'], $enrollmentId,
                'CURS', $sameIntentUuid
            );

            $linkedIntent = '';
            $createdOperation = false;
            if ($existing !== null) {
                if ($approvedCheckout) {
                    // A change in the discount catalogue can only change the
                    // provenance label, not a previously frozen operation.
                    $oldSnapshot = json_decode((string) $existing['PRICE_SNAPSHOT_JSON'], true, 512, JSON_THROW_ON_ERROR);
                    if (is_array($oldSnapshot)
                        && in_array($oldSnapshot['price_rule_version'] ?? null,
                            ['LEGACY_AP_TARIFF_AT_ENROLLMENT_V1','LEGACY_AP_APPROVED_NET_V1'], true)) {
                        $comparable = $trustedPriceSnapshot;
                        $comparable['price_rule_version'] = $oldSnapshot['price_rule_version'];
                        if ($this->canonicalJson(json_encode($comparable, JSON_THROW_ON_ERROR))
                            === $this->canonicalJson((string) $existing['PRICE_SNAPSHOT_JSON'])) {
                            $trustedPriceSnapshot = $oldSnapshot;
                            $price = $this->price($trustedPriceSnapshot, (string) $enrollment['A_PAGAR']);
                        }
                    }
                }
                if ($this->moneyToCents((string) $existing['NET_AMOUNT']) !== $price['net_cents']
                    || $this->canonicalJson((string) $existing['PRICE_SNAPSHOT_JSON'])
                        !== $this->canonicalJson($price['price_json'])
                ) {
                    throw SifException::conflict('A conflicting Alumne PrisMa commercial operation already exists.');
                }
                $uuidOperation = (string) $existing['UUID_OPERATION'];

                $linkedIntent = trim((string) ($existing['UUID_INTENT'] ?? ''));
                if ($linkedIntent !== '') {
                    $linkedOrder = $this->intentRecords->findByUuid(
                        $sifDb,
                        $linkedIntent,
                        true
                    );
                    if ($linkedOrder === null
                        || (int) $linkedOrder['IDPAG'] !== (int) $enrollment['IDPAG']
                        || (string) $linkedOrder['SOURCE_TYPE'] !== 'CURS'
                        || (string) $linkedOrder['SOURCE_ID'] !== (string) $enrollmentId
                    ) {
                        throw SifException::conflict(
                            'Primary Redsys intent does not belong to this commercial course'
                        );
                    }
                    // UUID_INTENT is the initial checkout pointer, not a
                    // uniqueness limit on later confirmed fractions.
                }
            } else {
                $createdOperation = true;
                CommercialOperationPartyDocumentCapacityGuard::assertParticipantFits(
                    $sifDb,
                    (string) $enrollment['DNI']
                );
                $uuidOperation = $this->uuids->generate();
                $this->operations->insert($sifDb, [
                    'uuid_operation' => $uuidOperation,
                    'idempotency_key' => $operationKey,
                    'operation_type' => 'ENROLLMENT',
                    'source_channel' => $sourceChannel,
                    'source_type' => 'CURS',
                    'source_id' => (string) $enrollmentId,
                    'product_type' => 'CURS',
                    'product_code' => (string) $enrollment['CURS'],
                    'product_edition' => (string) $enrollment['ANY'] . '/' . (string) $enrollment['MES'],
                    'classification' => 'BILLABLE',
                    'classification_reason' => 'ALUMNE_PRISMA_VALIDATED',
                    'status' => 'READY_FOR_PAYMENT',
                    'currency' => 'EUR',
                    'gross_amount' => $price['gross'],
                    'discount_amount' => $price['discount'],
                    'net_amount' => $price['net'],
                    'price_snapshot_json' => $price['price_json'],
                    'capacity_snapshot_json' => null,
                    'tax_snapshot_json' => $price['tax_json'],
                    'expires_at' => null,
                    'created_by' => trim((string) ($intentRequest['created_by'] ?? 'uc-020-checkout')),
                ]);

            }

            $this->ensureParticipant(
                $sifDb,
                $uuidOperation,
                $canonicalPartyKey,
                $enrollment,
                $price
            );

            $uuidOperationLine = $this->ensureOperationLine(
                $sifDb,
                $uuidOperation,
                $canonicalPartyKey,
                $enrollment,
                $price
            );

            $validation = $this->discounts->findByIdempotencyKey($sifDb, $validationKey, true);
            if ($approvedCheckout) {
                // Preserve an existing UC020 validation and its signed intent
                // identity; never create a second approval on retry.
                $legacyValidation = $this->discounts->findByIdempotencyKey(
                    $sifDb, $operationKey . '|VALIDATION|' . PrismaStudentDiscountPolicy::RULE_VERSION, true
                );
                if ($legacyValidation !== null) {
                    if ($validation !== null || $createdOperation
                        || (string) $legacyValidation['UUID_OPERATION'] !== $uuidOperation) {
                        throw SifException::conflict('Conflicting approved WEB discount validation lineage');
                    }
                    $validation = $legacyValidation;
                    $decision['rule_version'] = PrismaStudentDiscountPolicy::RULE_VERSION;
                    // The original validation row is not rewritten.
                }
            }
            if ($validation === null) {
                $uuidValidation = $this->uuids->generate();
                $ruleSnapshot = json_encode([
                    'decision' => 'ELIGIBLE',
                    'reason' => $decision['reason'] ?? null,
                    'evidence' => $decision['evidence'] ?? null,
                    'rule_version' => $decision['rule_version'],
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

                $now = date('Y-m-d H:i:s');
                $this->discounts->insert($sifDb, [
                    'uuid_validation' => $uuidValidation,
                    'uuid_operation' => $uuidOperation,
                    'discount_type' => 'ALUMNE_PRISMA',
                    'subject_party_key' => $canonicalPartyKey,
                    'status' => 'VALIDATED',
                    'rule_version' => (string) $decision['rule_version'],
                    'rule_snapshot_json' => $ruleSnapshot,
                    'evidence_storage_ref' => null,
                    'evidence_hash' => null,
                    'requested_at' => $now,
                    'validated_at' => $now,
                    'validated_by' => $approvedCheckout ? 'WEB_PERSISTED_APPROVAL' : 'PrismaStudentDiscountPolicy',
                    'rejection_reason' => null,
                    'result_discount_amount' => $price['discount'],
                    'future_entitlement_ref' => null,
                    'idempotency_key' => $validationKey,
                ]);
            } else {
                $uuidValidation = (string) $validation['UUID_VALIDATION'];
                if ((string) $validation['RULE_VERSION'] !== (string) $decision['rule_version']
                    || (string) $validation['STATUS'] !== 'VALIDATED'
                    || (string) $validation['UUID_OPERATION'] !== $uuidOperation
                    || (string) $validation['SUBJECT_PARTY_KEY'] !== $canonicalPartyKey
                    || (string) $validation['DISCOUNT_TYPE'] !== 'ALUMNE_PRISMA'
                    || $this->moneyToCents((string) $validation['RESULT_DISCOUNT_AMOUNT']) !== $price['discount_cents']
                ) {
                    throw SifException::conflict('A conflicting Alumne PrisMa validation already exists.');
                }
            }

            $snapshot = [
                'operation' => [
                    'uuid' => $uuidOperation,
                    'line_uuid' => $uuidOperationLine,
                ],
                'inscription' => [
                    'ID' => (int) $enrollment['ID'],
                    'IDPAG' => (int) $enrollment['IDPAG'],
                    'ANY' => (int) $enrollment['ANY'],
                    'MES' => (string) $enrollment['MES'],
                    'CURS' => (string) $enrollment['CURS'],
                    'NOM' => (string) $enrollment['NOM'],
                    'COGNOMS' => (string) ($enrollment['COGNOMS'] ?? ''),
                    'DNI' => (string) $enrollment['DNI'],
                    'A_PAGAR' => $price['net'],
                ],
                'course' => [
                    'NOM_CURS' => (string) $trustedPriceSnapshot['course_title'],
                    // Loaded from trusted legacy context, never the browser.
                    'DATAI' => (string) ($intentRequest['course_start_date'] ?? ''),
                ],
                'payment' => [
                    'idpag' => (int) $enrollment['IDPAG'],
                    'amount' => $this->centsToMoney($requestedCents),
                    'contract_total' => $price['net'],
                    'paid_before' => $this->centsToMoney($sifPaidCents),
                    'fractional' => !empty($intentRequest['fractional']),
                ],
                'discount' => [
                    'origin' => 'ALUMNE_PRISMA',
                    'mode' => 'FIXED_PRICE',
                    'base' => $price['gross'],
                    'amount' => $price['discount'],
                    'rule_version' => (string) $decision['rule_version'],
                    'validation_uuid' => $uuidValidation,
                    'text' => 'Descompte Alumne PrisMa',
                    'internal_reason' => 'discount_validation:' . $uuidValidation,
                ],
            ];

            // Typed academic identity is independent of billing and payer.
            // Keep the shape of unclassified historical intents unchanged.
            if (($enrollment['TIPUS_DOCUMENT'] ?? null) !== null) {
                $snapshot['inscription']['TIPUS_DOCUMENT'] = $enrollment['TIPUS_DOCUMENT'];
                $snapshot['inscription']['PAIS_EMISSOR_DOCUMENT'] = $enrollment['PAIS_EMISSOR_DOCUMENT'];
            }

            // UC-020 used to freeze only DATAI and NOM_CURS even though
            // LegacyCourseSnapshotRepository read DATAF, HORES and ID_PREU.
            // New PAY intents now freeze the complete edition. Legacy direct
            // callers without these optional fields keep their old contract.
            foreach ([
                'course_end_date' => 'DATAF',
                'course_hours' => 'HORES',
                'course_price_id' => 'ID_PREU',
            ] as $inputField => $frozenField) {
                $value = $intentRequest[$inputField] ?? null;
                if ($value === null) {
                    continue;
                }
                if (!is_string($value) && !is_int($value)) {
                    throw SifException::validation('Invalid trusted academic course field');
                }
                $snapshot['course'][$frozenField] = (string) $value;
            }

            // Enrollment state is part of the original campus wording. It
            // comes from trusted WEB inscription context, not browser data.
            $enrollmentState = $intentRequest['enrollment_state'] ?? null;
            if ($enrollmentState !== null) {
                if (!is_string($enrollmentState)
                    || !in_array($enrollmentState, ['0', '1', 'M'], true)) {
                    throw SifException::validation('Invalid frozen course enrollment state');
                }
                $snapshot['inscription']['INSC CURS'] = $enrollmentState;
            }

            // On a replay, the *existing* bank intent is immutable. Keep its
            // historical key shape, without adding data to a signed record.
            // Redesigned fields are frozen only on fresh DS_ORDER intents.
            if (is_array($sameBankOrder)) {
                $prior = json_decode((string) ($sameBankOrder['SNAPSHOT_JSON'] ?? ''), true);
                if (is_array($prior) && is_array($prior['course'] ?? null)) {
                    foreach (['DATAF', 'HORES', 'ID_PREU'] as $field) {
                        if (!array_key_exists($field, $prior['course'])) {
                            unset($snapshot['course'][$field]);
                        }
                    }
                }
                if (is_array($prior) && is_array($prior['inscription'] ?? null)
                    && !array_key_exists('INSC CURS', $prior['inscription'])) {
                    unset($snapshot['inscription']['INSC CURS']);
                }
            }

            if ($documentaryRule) {
                // Keep the already revalidated price lineage in the immutable
                // CURS intent. Post-payment novice reconciliation must not
                // recover this contract from a later mutable WEB amount.
                $snapshot['documentary_price_projection'] = $lockedDocumentary;
                $snapshot['inscription']['TIPUS_DESC'] = (int)$enrollment['TIPUS_DESC'];
                $snapshot['inscription']['VALID_DESC'] = (int)$enrollment['VALID_DESC'];
            }

            if (isset($intentRequest['confirmed_billing'])) {
                if (!is_array($intentRequest['confirmed_billing'])
                    || !is_array($intentRequest['declared_payer'] ?? null)
                    || !is_string($intentRequest['billing_confirmed_at'] ?? null)) {
                    throw SifException::validation('Alumne PrisMa billing confirmation is incomplete');
                }
                $snapshot['confirmed_billing'] = $intentRequest['confirmed_billing'];
                $snapshot['declared_payer'] = $intentRequest['declared_payer'];
                $snapshot['billing_confirmed_at'] = $intentRequest['billing_confirmed_at'];
            }

            $intentInput = $intentRequest;
            $intentInput['idpag'] = (int) $enrollment['IDPAG'];
            $intentInput['source_type'] = 'CURS';
            $intentInput['source_id'] = (string) $enrollmentId;
            $intentInput['expected_amount'] = $this->centsToMoney($requestedCents);
            $intentInput['currency'] = 'EUR';
            $intentInput['snapshot'] = $snapshot;

            $intent = $this->intents->create($sifDb, $intentInput);
            if ($linkedIntent === '') {
                $this->operations->linkIntent(
                    $sifDb, $uuidOperation, (string) $intent['uuid_intent'], null
                );
            }
            // Further intents are attached by their immutable source and
            // operation UUID in SNAPSHOT_JSON; do not overwrite the primary.
            $this->operations->updateStatus($sifDb, $uuidOperation, 'INTENT_CREATED');

            if ($createdOperation) {
                $this->events->append($sifDb, [
                    'operation_type' => 'COMMERCIAL_OFFER',
                    'source_type' => 'CURS',
                    'source_id' => (string) $enrollmentId,
                    'fiscal_impact' => 'NONE',
                    'economic_impact' => 'COMMERCIAL_PRICE_ONLY',
                    'status' => 'INTENT_CREATED',
                    'reason_code' => 'ALUMNE_PRISMA_CHECKOUT_STAGED',
                    'before_snapshot' => null,
                    'after_snapshot' => [
                        'uuid_operation' => $uuidOperation,
                        'uuid_validation' => $uuidValidation,
                        'uuid_intent' => (string) $intent['uuid_intent'],
                        'rule_version' => (string) $decision['rule_version'],
                        'decision_reason' => $decision['reason'] ?? null,
                        'evidence' => $decision['evidence'] ?? null,
                        'gross_amount' => $price['gross'],
                        'discount_amount' => $price['discount'],
                        'net_amount' => $price['net'],
                    ],
                    'actor_type' => 'SYSTEM',
                    'actor_id' => trim((string) ($intentRequest['created_by'] ?? 'uc-020-checkout')),
                    'actor_role' => 'PAYMENT_CHANNEL',
                    'source_channel' => $sourceChannel,
                    'correlation_id' => trim((string) ($intentRequest['correlation_id'] ?? $operationKey)),
                    'occurred_at' => date('Y-m-d H:i:s'),
                ]);
            }

            $sifDb->commit();

            return [
                'uuid_operation' => $uuidOperation,
                'uuid_operation_line' => $uuidOperationLine,
                'uuid_validation' => $uuidValidation,
                'uuid_intent' => (string) $intent['uuid_intent'],
                'ds_order' => (string) $intent['ds_order'],
                'status' => 'INTENT_CREATED',
                'idempotency_reused' => (bool) $intent['idempotency_reused'],
                'rule_version' => (string) $decision['rule_version'],
                'amount' => $this->centsToMoney($requestedCents),
            ];
        } catch (\Throwable $exception) {
            if ($sifDb->inTransaction()) {
                $sifDb->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Sum only CONFIRMED SIF economic movements, under row locks.
     * Do not use the browser, pending bank intents or the legacy balance as
     * the fiscal source of truth for a new Alumne PrisMa installment.
     */
    /**
     * A notification alone is not paid money. Require every earlier validated
     * bank notification to have a confirmed SIF CHARGE before staging a new
     * installment; reject unknown callback outcomes for manual reconciliation.
     */
    private function assertNoUnsettledIntent(
        \PDO $db, int $enrollmentId, int $idpag, string $requestedDsOrder
    ): void {
        // PDO::ERRMODE_SILENT may return false without raising an exception.
        // Never treat a failed bank-evidence read as an empty enrollment ledger.
        try {
            $stmt = $db->prepare(
            "SELECT i.DS_ORDER, i.IDPAG, i.SOURCE_TYPE, i.STATUS AS INTENT_STATUS,
                    n.STATUS AS NOTIFICATION_STATUS, n.ID AS NOTIFICATION_ID,
                    n.SIGNATURE_VALID AS NOTIFICATION_SIGNATURE_VALID,
                    n.IDPAG AS NOTIFICATION_IDPAG,
                    r.UUID_INTENT AS VERIFIED_RETIRED_UUID,
                    r.VERIFIED_BY AS RETIREMENT_VERIFIED_BY,
                    (SELECT COUNT(*)
                       FROM payment_transaction p
                      WHERE p.DS_ORDER = i.DS_ORDER
                        AND BINARY p.DS_ORDER = BINARY i.DS_ORDER
                        AND p.IDPAG = i.IDPAG
                        AND p.METODE = 'REDSYS'
                        AND p.ESTAT = 'CONFIRMED'
                        AND p.TIPUS_MOVIMENT = 'CHARGE') AS CONFIRMED_RECEIPTS
             FROM redsys_payment_intent i
             LEFT JOIN redsys_notifications n
                    ON n.DS_ORDER = i.DS_ORDER
                   AND BINARY n.DS_ORDER = BINARY i.DS_ORDER
             LEFT JOIN redsys_verified_intent_retirement r ON r.UUID_INTENT = i.UUID_INTENT
             WHERE i.SOURCE_TYPE IN ('CURS', 'USOC_ALUMNE') AND i.SOURCE_ID = ?
             ORDER BY i.DS_ORDER FOR UPDATE"
            );
            if ($stmt === false || $stmt->execute([(string) $enrollmentId]) !== true) {
                throw SifException::unavailable('Course bank ledger query did not complete');
            }
            $intents = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($intents)) {
                throw SifException::unavailable('Course bank ledger result is unavailable');
            }
        } catch (\PDOException $error) {
            // No raw SQL/credentials in a public API error; the caller's
            // transaction is rolled back before another DS_ORDER can exist.
            throw SifException::unavailable('Course bank ledger cannot be verified');
        }
        foreach ($intents as $intent) {
            if ((int) $intent['IDPAG'] !== $idpag) {
                throw SifException::conflict('Redsys intent IDPAG differs from enrollment');
            }
            $sameDsOrder = (string) $intent['DS_ORDER'] === $requestedDsOrder;
            $notificationId = $intent['NOTIFICATION_ID'] ?? null;
            $recorded = (int) $intent['CONFIRMED_RECEIPTS'];
            $sourceType = (string) ($intent['SOURCE_TYPE'] ?? '');
            // A verified-retired order was rechecked against the bank journal
            // under the same enrollment lock above. A merely CANCELLED intent,
            // or a previously notified USOC payment, is NOT clearance for AP.
            if (($intent['INTENT_STATUS'] ?? null) === RedsysLocalCheckoutRetry::STATE && $recorded===0) {
                $local=$this->intentRecords->findByDsOrder($db,(string)$intent['DS_ORDER'],true);
                if(!$local)throw SifException::conflict('Superseded checkout disappeared');
                RedsysLocalCheckoutRetry::assertNoLocalReceipt($db,$local);continue;
            }
            if (($intent['INTENT_STATUS'] ?? null) === 'CANCELLED'
                && is_string($intent['VERIFIED_RETIRED_UUID'] ?? null)
                && $intent['VERIFIED_RETIRED_UUID'] !== ''
                && $recorded === 0
                && ($notificationId === null
                    || (($intent['RETIREMENT_VERIFIED_BY'] ?? null) === SignedDeniedCourseIntentProof::VERIFIED_BY
                        && $sourceType === 'CURS'
                        && ($intent['NOTIFICATION_STATUS'] ?? null) === 'ERROR'
                        && in_array($intent['NOTIFICATION_SIGNATURE_VALID'] ?? null, [1, '1', true], true)))) {
                continue;
            }
            // A recorded charge cannot authorize another AP checkout when
            // the bank intent was quarantined in REVIEW. A cancelled intent
            // without its immutable verified-retirement proof is equally
            // unresolved, even if DS_ORDER matches an idempotent retry.
            // Settled older fractions remain eligible only in PENDING with
            // a validated notification and one confirmed SIF CHARGE.
            if (($intent['INTENT_STATUS'] ?? null) !== 'PENDING') {
                throw SifException::conflict(
                    'Previous course bank intent is not payable; reconcile its terminal or review state'
                );
            }
            if ($sourceType === 'USOC_ALUMNE') {
                throw SifException::conflict(
                    'Previous USOC bank operation requires reconciliation before Alumne PrisMa checkout'
                );
            }
            if ($sourceType !== 'CURS') {
                throw SifException::conflict('Unknown course bank origin requires reconciliation');
            }
            if ($sameDsOrder && $notificationId === null && $recorded === 0) {
                continue; // Idempotent retry of the same pending checkout.
            }
            // A validated label alone is not proof of a signed bank receipt.
            // Mirror the UC-063 status reader: a legacy signed callback may
            // have NULL IDPAG; an explicit payer must be canonical and exact.
            $notificationIdpag = $intent['NOTIFICATION_IDPAG'] ?? null;
            $notificationPayerMatches = $notificationIdpag === null
                || ((is_int($notificationIdpag) && $notificationIdpag > 0)
                    || (is_string($notificationIdpag)
                        && preg_match('/^[1-9][0-9]*$/D', $notificationIdpag) === 1))
                    && (string) $notificationIdpag === (string) $idpag;
            if (!$sameDsOrder && $notificationId !== null
                && (string) $intent['NOTIFICATION_STATUS'] === 'VALIDATED'
                && in_array($intent['NOTIFICATION_SIGNATURE_VALID'] ?? null, [1, '1', true], true)
                && $notificationPayerMatches
                && $recorded === 1) {
                continue; // Earlier signed installment settled in SIF.
            }
            throw SifException::conflict(
                'Existing course bank intent is not reconciled; no new fiscal checkout allowed'
            );
        }
    }

    private function enrollment(\PDO $legacyDb, int $enrollmentId): array
    {
        $row = $this->one(
            $legacyDb,
            'SELECT ID, IDPAG, `ANY`, MES, CURS, DATA_INSC, NOM, COGNOMS, DNI, TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT, A_PAGAR, PAGAMENT,
                    TIPUS_DESC, VALID_DESC, USOC_PAYMENT_MODEL, ENTITAT
             FROM inscripcions WHERE ID = ? AND `INSC CURS` IN (\'0\', \'1\', \'M\')',
            [$enrollmentId]
        );
        if ($row === null || !is_numeric($row['IDPAG'] ?? null) || (int) $row['IDPAG'] <= 0) {
            throw SifException::conflict('A payable legacy enrollment with IDPAG is required.');
        }

        return $row;
    }


    private function ensureParticipant(
        \PDO $db,
        string $uuidOperation,
        string $partyKey,
        array $enrollment,
        array $price
    ): void {
        $role = 'PARTICIPANT';
        $existing = $this->operationParties->findByOperationAndRole(
            $db,
            $uuidOperation,
            $role,
            true
        );
        $name = trim((string) $enrollment['NOM'] . ' ' . (string) ($enrollment['COGNOMS'] ?? ''));
        $edition = (string) $enrollment['ANY'] . '/' . (string) $enrollment['MES'];
        $partySnapshot = CommercialParticipantDocumentEvidence::freeze([
            'source' => 'legacy_inscription',
            'source_id' => (int) $enrollment['ID'],
        ], $enrollment, (int) $enrollment['ID']);

        if ($existing !== null) {
            CommercialParticipantDocumentEvidence::assertMatches($existing['SNAPSHOT_JSON'] ?? null, $partySnapshot);
            if ((string) $existing['PARTY_KEY'] !== $partyKey
                || (string) $existing['NIF_CIF'] !== (string) $enrollment['DNI']
                || (string) $existing['NOM_RAO'] !== $name
                || (string) $existing['PRODUCT_CODE'] !== (string) $enrollment['CURS']
                || (string) $existing['PRODUCT_EDITION'] !== $edition
                || $this->moneyToCents((string) $existing['LINE_AMOUNT']) !== $price['net_cents']
            ) {
                throw SifException::conflict(
                    'Commercial operation participant conflicts with the trusted checkout snapshot.'
                );
            }

            return;
        }

        $this->operationParties->insert($db, [
            'uuid_operation' => $uuidOperation,
            'party_key' => $partyKey,
            'party_role' => $role,
            'legacy_person_id' => null,
            'nif_cif' => (string) $enrollment['DNI'],
            'nom_rao' => $name,
            'email' => null,
            'product_code' => (string) $enrollment['CURS'],
            'product_edition' => $edition,
            'line_amount' => $price['net'],
            'snapshot_json' => json_encode($partySnapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        ]);
    }

    private function ensureOperationLine(
        \PDO $db,
        string $uuidOperation,
        string $participantPartyKey,
        array $enrollment,
        array $price
    ): string {
        $existing = $this->operationLines->findByOperationAndOrder(
            $db,
            $uuidOperation,
            1,
            true
        );
        if ($existing !== null) {
            if ((string) $existing['PRODUCT_CODE'] !== (string) $enrollment['CURS']
                || (string) $existing['PARTICIPANT_PARTY_KEY'] !== $participantPartyKey
                || $this->moneyToCents((string) $existing['NET_AMOUNT']) !== $price['net_cents']
                || (string) $existing['PRICE_RULE_VERSION'] !== $price['price_rule_version']
            ) {
                throw SifException::conflict(
                    'Commercial operation line conflicts with the trusted checkout snapshot.'
                );
            }

            return (string) $existing['UUID_LINE'];
        }

        $tax = $price['tax_snapshot'];
        $taxRegime = strtoupper(trim((string) ($tax['regime'] ?? '')));
        if ($taxRegime === '') {
            throw SifException::validation('Trusted checkout tax regime is required.');
        }
        $taxRate = $this->centsToMoney(
            $this->moneyToCents((string) ($tax['iva_pct'] ?? $tax['tax_rate'] ?? '0.00'))
        );
        $taxAmount = $this->centsToMoney(
            $this->moneyToCents((string) ($tax['iva_import'] ?? $tax['tax'] ?? '0.00'))
        );
        $exemptionReason = trim((string) ($tax['exemption_reason'] ?? ''));
        $uuidLine = $this->uuids->generate();

        $this->operationLines->insert($db, [
            'uuid_line' => $uuidLine,
            'uuid_operation' => $uuidOperation,
            'parent_uuid_line' => null,
            'line_type' => 'PRODUCT',
            'order' => 1,
            'product_type' => 'CURS',
            'product_code' => (string) $enrollment['CURS'],
            'product_edition' => (string) $enrollment['ANY'] . '/' . (string) $enrollment['MES'],
            'participant_party_key' => $participantPartyKey,
            'description' => $price['course_title'],
            'quantity' => '1.00',
            'unit_price' => $price['gross'],
            'gross_amount' => $price['gross'],
            'discount_amount' => $price['discount'],
            'net_amount' => $price['net'],
            'tax_regime' => $taxRegime,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'exemption_reason' => $exemptionReason === '' ? null : $exemptionReason,
            'price_rule_version' => $price['price_rule_version'],
            'snapshot_json' => $price['price_json'],
            'status' => 'READY_FOR_PAYMENT',
        ]);

        return $uuidLine;
    }

    private function price(array $snapshot, string $legacyNet): array
    {
        foreach (['gross_amount', 'discount_amount', 'net_amount', 'course_title', 'price_rule_version', 'tax_snapshot'] as $required) {
            if (!array_key_exists($required, $snapshot)) {
                throw SifException::validation('Trusted Alumne PrisMa price snapshot is incomplete.');
            }
        }
        if (!is_array($snapshot['tax_snapshot']) || $snapshot['tax_snapshot'] === []
            || trim((string) $snapshot['course_title']) === ''
        ) {
            throw SifException::validation('Trusted Alumne PrisMa price/tax snapshot is incomplete.');
        }

        $gross = $this->moneyToCents((string) $snapshot['gross_amount']);
        $discount = $this->moneyToCents((string) $snapshot['discount_amount']);
        $net = $this->moneyToCents((string) $snapshot['net_amount']);
        $legacy = $this->moneyToCents($legacyNet);
        if ($gross <= 0 || $discount <= 0 || $net <= 0 || $gross - $discount !== $net || $net !== $legacy) {
            throw SifException::conflict('Trusted Alumne PrisMa price does not match the real enrollment.');
        }

        $priceJson = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $taxJson = json_encode($snapshot['tax_snapshot'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return [
            'gross_cents' => $gross,
            'discount_cents' => $discount,
            'net_cents' => $net,
            'gross' => $this->centsToMoney($gross),
            'discount' => $this->centsToMoney($discount),
            'net' => $this->centsToMoney($net),
            'course_title' => trim((string) $snapshot['course_title']),
            'price_rule_version' => trim((string) $snapshot['price_rule_version']),
            'tax_snapshot' => $snapshot['tax_snapshot'],
            'price_json' => $priceJson,
            'tax_json' => $taxJson,
        ];
    }

    private function moneyToCents(string $value): int
    {
        if (!preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/D', trim($value), $m)) {
            throw SifException::validation('Invalid trusted monetary amount.');
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    private function centsToMoney(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function canonicalJson(string $json): string
    {
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        return json_encode($this->canonicalize($data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    private function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }

    private function one(\PDO $db, string $sql, array $parameters): ?array
    {
        $statement = $db->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    private function execute(\PDO $db, string $sql, array $parameters): void
    {
        $statement = $db->prepare($sql);
        $statement->execute($parameters);
    }
}


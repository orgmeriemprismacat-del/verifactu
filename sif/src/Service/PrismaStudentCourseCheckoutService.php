<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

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
        $apRoute = UsocPrismaStudentCheckoutStatePolicy::resolve(
            $enrollment, $trustedPriceSnapshot['price_rule_version'] ?? null
        );
        if ($apRoute === UsocPrismaStudentCheckoutStatePolicy::DENIED_USOC) {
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
        } else {
            // Normal Alumne PrisMa keeps the original enrollment-time policy.
            $history = $this->history->findByDocument(
                $legacyDb,
                (string) $enrollment['DNI'],
                $enrollmentId,
                (string) $enrollment['DATA_INSC']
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
        $dsOrder = trim((string) ($intentRequest['ds_order'] ?? ''));
        if ($dsOrder === '') {
            throw SifException::validation('Alumne PrisMa checkout requires immutable DS_ORDER');
        }
        $operationKey = 'UC020|ALUMNE_PRISMA|INSCRIPCIO:' . $enrollmentId;
        $validationKey = $operationKey . '|VALIDATION|' . (string) $decision['rule_version'];

        $this->beginTransactionRequired($sifDb);
        try {
            // UC-020 must share the UC-021/Redsys mutex even when its own
            // commercial and legacy pricing checks use different tables.
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($sifDb, $enrollmentId);
            // UC116 documentary denial may now be TIPUS_DESC=1; the legacy
            // AP policy alone does not prove that the prior proof was
            // reviewed, projected and expressly reaccepted. Validate inside
            // this service's own SIF/UC021 payment lock before any new intent.
            (new DiscountEvidenceCheckoutProvenanceGuard())->verify(
                $sifDb, $legacyDb, $enrollment
            );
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

            $linkedIntent = '';
            $createdOperation = false;
            if ($existing !== null) {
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
                    'validated_by' => 'PrismaStudentDiscountPolicy',
                    'rejection_reason' => null,
                    'result_discount_amount' => $price['discount'],
                    'future_entitlement_ref' => null,
                    'idempotency_key' => $validationKey,
                ]);
            } else {
                $uuidValidation = (string) $validation['UUID_VALIDATION'];
                if ((string) $validation['RULE_VERSION'] !== (string) $decision['rule_version']
                    || (string) $validation['STATUS'] !== 'VALIDATED'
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

            $this->commitRequired($sifDb);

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
                $this->rollBackRequired($sifDb);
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
        try {
            $stmt = $db->prepare(
            "SELECT i.DS_ORDER, i.IDPAG, n.STATUS AS NOTIFICATION_STATUS,
                    n.ID AS NOTIFICATION_ID,
                    (SELECT COUNT(*)
                       FROM payment_transaction p
                      WHERE p.DS_ORDER = i.DS_ORDER
                        AND p.IDPAG = i.IDPAG
                        AND p.METODE = 'REDSYS'
                        AND p.ESTAT = 'CONFIRMED'
                        AND p.TIPUS_MOVIMENT = 'CHARGE') AS CONFIRMED_RECEIPTS
             FROM redsys_payment_intent i
             LEFT JOIN redsys_notifications n ON n.DS_ORDER = i.DS_ORDER
             WHERE i.SOURCE_TYPE = 'CURS' AND i.SOURCE_ID = ?
             ORDER BY i.DS_ORDER FOR UPDATE"
        );
            if ($stmt === false || $stmt->execute([(string) $enrollmentId]) !== true) {
                throw SifException::unavailable('Alumne PrisMa Redsys intent reconciliation unavailable');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows)) {
                throw SifException::unavailable('Alumne PrisMa Redsys intent reconciliation unavailable');
            }
        } catch (\PDOException $e) {
            throw SifException::unavailable('Alumne PrisMa Redsys intent reconciliation unavailable');
        }

        foreach ($rows as $intent) {
            // An unreadable receipt count is not evidence of no bank charge.
            $rawCount = is_array($intent) ? ($intent['CONFIRMED_RECEIPTS'] ?? null) : null;
            if ((!is_int($rawCount) && !is_string($rawCount))
                || preg_match('/^(0|[1-9][0-9]*)$/D', (string) $rawCount) !== 1
                || strlen((string) $rawCount) > strlen((string) PHP_INT_MAX)
                || (strlen((string) $rawCount) === strlen((string) PHP_INT_MAX)
                    && strcmp((string) $rawCount, (string) PHP_INT_MAX) > 0)
            ) {
                throw SifException::unavailable('Alumne PrisMa Redsys receipt count unavailable');
            }
            if ((int) $intent['IDPAG'] !== $idpag) {
                throw SifException::conflict('Redsys intent IDPAG differs from enrollment');
            }
            $sameDsOrder = (string) $intent['DS_ORDER'] === $requestedDsOrder;
            $notificationId = $intent['NOTIFICATION_ID'] ?? null;
            $recorded = (int) $rawCount;
            if ($sameDsOrder && $notificationId === null && $recorded === 0) {
                continue; // Idempotent retry of the same pending checkout.
            }
            if (!$sameDsOrder && $notificationId !== null
                && (string) $intent['NOTIFICATION_STATUS'] === 'VALIDATED'
                && $recorded === 1) {
                continue; // An earlier installment was settled in SIF.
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
            'SELECT ID, IDPAG, ANY, MES, CURS, DATA_INSC, NOM, COGNOMS, DNI, A_PAGAR, PAGAMENT,
                    TIPUS_DESC, VALID_DESC, USOC_PAYMENT_MODEL, ENTITAT
             FROM inscripcions WHERE ID = ?',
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

        if ($existing !== null) {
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
            'snapshot_json' => json_encode([
                'source' => 'legacy_inscription',
                'source_id' => (int) $enrollment['ID'],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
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

    /** Never report a created Redsys intent if a transaction returned false. */
    private function beginTransactionRequired(\PDO $db): void
    {
        try {
            if ($db->beginTransaction() !== true) {
                throw SifException::unavailable('Alumne PrisMa transaction could not start');
            }
        } catch (\PDOException $e) {
            throw SifException::unavailable('Alumne PrisMa transaction could not start');
        }
    }

    private function commitRequired(\PDO $db): void
    {
        try {
            if ($db->commit() !== true) {
                // The outcome may be ambiguous. Reconcile before retrying.
                throw SifException::unavailable('Alumne PrisMa checkout commit requires reconciliation');
            }
        } catch (\PDOException $e) {
            throw SifException::unavailable('Alumne PrisMa checkout commit requires reconciliation');
        }
    }

    private function rollBackRequired(\PDO $db): void
    {
        try {
            if ($db->rollBack() !== true) {
                throw SifException::unavailable('Alumne PrisMa rollback requires reconciliation');
            }
        } catch (\PDOException $e) {
            throw SifException::unavailable('Alumne PrisMa rollback requires reconciliation');
        }
    }

    private function one(\PDO $db, string $sql, array $parameters): ?array
    {
        try {
            $statement = $db->prepare($sql);
            if ($statement === false || $statement->execute($parameters) !== true) {
                throw SifException::unavailable('Alumne PrisMa source query unavailable');
            }
            $row = $statement->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                if (!in_array($statement->errorCode(), ['00000', '02000'], true)) {
                    throw SifException::unavailable('Alumne PrisMa source query unavailable');
                }
                return null;
            }
            if (!is_array($row)) {
                throw SifException::unavailable('Alumne PrisMa source query unavailable');
            }
            return $row;
        } catch (\PDOException $e) {
            throw SifException::unavailable('Alumne PrisMa source query unavailable');
        }
    }

    private function execute(\PDO $db, string $sql, array $parameters): void
    {
        try {
            $statement = $db->prepare($sql);
            if ($statement === false || $statement->execute($parameters) !== true) {
                throw SifException::unavailable('Alumne PrisMa source command unavailable');
            }
        } catch (\PDOException $e) {
            throw SifException::unavailable('Alumne PrisMa source command unavailable');
        }
    }
}


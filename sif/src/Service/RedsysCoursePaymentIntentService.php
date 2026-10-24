<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;

use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class RedsysCoursePaymentIntentService
{
    private CoursePaymentCommercialStager $commercialStager;
    private ?LegacyUsocPriceSnapshotResolver $usocPrices;
    private ?LegacyUsocInvoicePayloadBuilder $usocPayloads;
    private ?UsocCommercialStager $usocCommercialStager;
    private CommercialOperationRepository $commercialOperations;
    private RedsysPaymentIntentRepository $intentRecords;
    private RedsysNotificationRepository $notifications;
    private RedsysCourseSifBalanceGuard $sifBalance;
    private EnrollmentPaymentFlowLockRepository $paymentFlowLocks;
    private InvoiceBeforePaymentCoverageRepository $beforePaymentCoverage;


    public function __construct(
        private LegacyCourseSnapshotRepository $legacySnapshots,
        private RedsysPaymentIntentService $intents,
        private RedsysDsOrderGenerator $orders,
        private ?PrismaStudentCourseCheckoutService $prismaStudentCheckout = null,
        private ?LegacyPrismaStudentPriceSnapshotResolver $prismaStudentPrices = null,
        ?CoursePaymentCommercialStager $commercialStager = null,
        ?RedsysPaymentIntentRepository $intentRecords = null,
        ?RedsysNotificationRepository $notifications = null,
        ?LegacyUsocPriceSnapshotResolver $usocPrices = null,
        ?LegacyUsocInvoicePayloadBuilder $usocPayloads = null,
        ?UsocCommercialStager $usocCommercialStager = null,
        ?CommercialOperationRepository $commercialOperations = null,
        ?RedsysCourseSifBalanceGuard $sifBalance = null
    ) {
        $this->commercialStager = $commercialStager
            ?? new CoursePaymentCommercialStager(new UuidGenerator());
        $this->intentRecords = $intentRecords ?? new RedsysPaymentIntentRepository();
        $this->notifications = $notifications ?? new RedsysNotificationRepository();
        $this->usocPrices = $usocPrices;
        $this->usocPayloads = $usocPayloads;
        $this->usocCommercialStager = $usocCommercialStager;
        $this->commercialOperations = $commercialOperations
            ?? new CommercialOperationRepository();
        $this->sifBalance = $sifBalance ?? new RedsysCourseSifBalanceGuard();
        $this->paymentFlowLocks = new EnrollmentPaymentFlowLockRepository();
        $this->beforePaymentCoverage = new InvoiceBeforePaymentCoverageRepository();

    }

    /**
     * Canonical PAY entrypoint. Serialise by enrollment (not browser request)
     * and bind retries to the persisted, still-unnotified SIF order.
     * This wrapper does not replace the #655 invoice/receipt settlement logic.
     */
    public function createForPayCheckout(
        \PDO $sifDb,
        \PDO $legacyDb,
        array $input,
        int $intentTtlSeconds = 1800
    ): array {
        return Uc130LegacyCheckoutOwnershipGuard::withLegacyIdpag($sifDb,$legacyDb,$input['idpag']??null,
            fn():array=>$this->createForPayCheckoutInternal($sifDb,$legacyDb,$input,$intentTtlSeconds));
    }

    private function createForPayCheckoutInternal(
        \PDO $sifDb,\PDO $legacyDb,array $input,int $intentTtlSeconds
    ): array {
        if ($sifDb->inTransaction()) {
            throw new \LogicException('Canonical course checkout needs its own SIF transaction boundary');
        }
        if ($intentTtlSeconds < 300 || $intentTtlSeconds > 86400) {
            throw SifException::validation('Invalid Redsys course intent TTL');
        }
        $confirmation = CourseBillingConfirmationPolicy::normalize($input['billing_confirmation'] ?? null);
        $idpag = $this->positiveInt($input['idpag'] ?? null, 'IDPAG');
        $context = $this->legacySnapshots->loadCourseContextByIdpag($legacyDb, $idpag);
        return $this->createCheckoutUsingContext($sifDb, $legacyDb, $input, $context, $confirmation, $intentTtlSeconds);
    }

    /** UC130 proof is constructed from locked, committed server records only. */
    public function createForUc130Checkout(
        \PDO $sifDb,
        \PDO $legacyDb,
        Uc130CourseCheckoutContext $proof,
        int $intentTtlSeconds = 1800
    ): array {
        if ($sifDb->inTransaction() || $intentTtlSeconds < 300 || $intentTtlSeconds > 86400) {
            throw SifException::validation('UC130 checkout requires an independent SIF transaction and valid TTL');
        }
        $context = $proof->context($legacyDb);
        $input = $proof->input();
        $confirmation = CourseBillingConfirmationPolicy::normalize($input['billing_confirmation'] ?? null);
        return $this->createCheckoutUsingContext($sifDb, $legacyDb, $input, $context, $confirmation, $intentTtlSeconds);
    }

    /** Shared owner lock/reuse path; UC130 does not introduce a payment lifecycle. */
    private function createCheckoutUsingContext(
        \PDO $sifDb, \PDO $legacyDb, array $input, array $context, array $confirmation, int $intentTtlSeconds
    ): array {
        $idpag = $this->positiveInt($input['idpag'] ?? null, 'IDPAG');
        $context['confirmed_billing'] = $confirmation['billing'];
        $context['declared_payer'] = $confirmation['payer'];
        $context['billing_confirmed_at'] = $confirmation['confirmed_at'];
        $sourceId = (string) $this->positiveInt($context['inscription']['ID'] ?? null, 'inscription.ID');
        $lockName = 'sif:uc014:course:' . $sourceId;
        // MySQL GET_LOCK returns 1 on success, 0 when busy, NULL on error.
        // A failed PDO call or NULL is not a legitimate lock contention.
        $lockValue = $this->columnRequired($this->queryRequired(
            $sifDb, 'SELECT GET_LOCK(?, 8)', [$lockName]
        ));
        if ($lockValue === 0 || $lockValue === '0') {
            throw SifException::conflict('Course checkout is already being prepared');
        }
        if ($lockValue !== 1 && $lockValue !== '1') {
            throw SifException::unavailable('Course checkout source lock unavailable');
        }

        try {
            (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable(
                $sifDb, (int) $sourceId, $idpag
            );
            $unnotified = array_merge(
                $this->intentRecords->findUnnotifiedBySource($sifDb, 'CURS', $sourceId, true),
                $this->intentRecords->findUnnotifiedBySource($sifDb, 'USOC_ALUMNE', $sourceId, true)
            );
            if (count($unnotified) > 1) {
                throw SifException::conflict('Multiple unsettled course intents require reconciliation');
            }

            $requested = $this->cents($input['requested_amount'] ?? null, 'requested amount');
            $terminal = trim((string) ($input['terminal'] ?? ''));
            if ($requested <= 0 || !preg_match('/^[0-9]{1,3}$/D', $terminal)) {
                throw SifException::validation('Invalid course payment amount or terminal');
            }
            if ($unnotified !== []) {
                $existing = $unnotified[0];
                // The signed bank order must be compared byte for byte.
                $existingOrder = (string) ($existing['DS_ORDER'] ?? '');
                $existingExpiry = trim((string) ($existing['EXPIRES_AT'] ?? ''));
                // An unresolved/expired PAY order must never be resumed.
                // This enforces the same strict UTC calendar as generic Redsys.
                $this->assertPrePayIntentReusable($existing, $existingOrder);
                $requestedOrder = (string) ($input['ds_order'] ?? '');
                if (($requestedOrder !== '' && !hash_equals($existingOrder, $requestedOrder))
                    || (int) ($existing['IDPAG'] ?? 0) !== $idpag
                    || (string) ($existing['SOURCE_ID'] ?? '') !== $sourceId
                    || (string) ($existing['CURRENCY'] ?? '') !== 'EUR'
                    || (string) ($existing['TERMINAL'] ?? '') !== $terminal
                    || $this->cents($existing['EXPECTED_AMOUNT'] ?? null, 'stored amount') !== $requested
                ) {
                    throw SifException::conflict('Course retry does not match persisted SIF intent');
                }
                $storedSnapshot = json_decode((string) ($existing['SNAPSHOT_JSON'] ?? ''), true);
                if (!is_array($storedSnapshot)) {
                    throw SifException::conflict('Pending course intent snapshot is unavailable');
                }
                CourseBillingConfirmationPolicy::assertSameFrozen($storedSnapshot, $confirmation);
                if (array_key_exists('uc130_commercial_snapshot', $context)
                    && ($this->canonicalJson($storedSnapshot['uc130_commercial_snapshot'] ?? [])
                        !== $this->canonicalJson($context['uc130_commercial_snapshot'])
                        || $this->canonicalJson($storedSnapshot['uc130_handoff'] ?? [])
                        !== $this->canonicalJson($context['uc130_handoff'] ?? [])
                        || $this->canonicalJson($storedSnapshot['uc130_checkout'] ?? [])
                        !== $this->canonicalJson($context['uc130_checkout'] ?? []))) {
                    throw SifException::conflict('UC130 pending intent belongs to a different commercial snapshot');
                }
                // Re-confirming materially identical data must not rewrite the first frozen timestamp.
                $context['billing_confirmed_at'] = (string) ($storedSnapshot['billing_confirmed_at'] ?? '');
                if ($context['billing_confirmed_at'] === '') {
                    throw SifException::conflict('Pending course intent lacks original billing confirmation');
                }
                $input['ds_order'] = $existingOrder;
                $input['expires_at'] = $existingExpiry;
            } else {
                $input['expires_at'] = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
                    ->modify('+' . $intentTtlSeconds . ' seconds')
                    ->format('Y-m-d H:i:s');
            }

            // The existing business/fiscal gates still run and compare the
            // complete frozen snapshot on a duplicate DS_ORDER.
            return $this->createUsingTrustedContext($sifDb, $legacyDb, $input, $context);
        } finally {
            $released = $this->columnRequired($this->queryRequired(
                $sifDb, 'SELECT RELEASE_LOCK(?)', [$lockName]
            ));
            if ($released !== 1 && $released !== '1') {
                throw SifException::unavailable('Course checkout source lock release unavailable');
            }
        }
    }

    public function create(\PDO $sifDb, \PDO $legacyDb, array $input): array
    {
        return Uc130LegacyCheckoutOwnershipGuard::withLegacyIdpag($sifDb,$legacyDb,$input['idpag']??null,
            fn():array=>$this->createUsingTrustedContext($sifDb,$legacyDb,$input,null));
    }

    /** @param ?array<string,mixed> $trustedContext Already reread from authoritative legacy DB. */
    private function createUsingTrustedContext(
        \PDO $sifDb,
        \PDO $legacyDb,
        array $input,
        ?array $trustedContext
    ): array {
        $idpag = $this->positiveInt($input['idpag'] ?? null, 'IDPAG');
        $terminal = trim((string) ($input['terminal'] ?? ''));
        if (!preg_match('/^[0-9]{1,3}$/D', $terminal)) {
            throw SifException::validation('Invalid Redsys course terminal');
        }

        $rawOrder = $input['ds_order'] ?? '';
        if (!is_string($rawOrder) && !is_int($rawOrder)) {
            throw SifException::validation('Invalid Redsys course DS_ORDER');
        }
        $requestedDsOrder = (string) $rawOrder;
        if ($requestedDsOrder !== '') {
            // Validate the public producer input before reading/staging. The
            // helper alone cannot protect it if the caller trims beforehand.
            $this->dsOrder($requestedDsOrder);
        }

        $context = $trustedContext ?? $this->legacySnapshots->loadCourseContextByIdpag($legacyDb, $idpag);
        $inscription = $context['inscription'];
        // Includes direct internal callers that do not use the PAY named lock.
        // Source-level revocations must not be bypassed by a fresh DS_ORDER.
        (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable(
            $sifDb,
            $this->positiveInt($inscription['ID'] ?? null, 'inscription.ID'),
            $idpag
        );

        $totalCents = $this->cents($inscription['A_PAGAR'] ?? null, 'A_PAGAR');
        $paidCents = $this->cents($inscription['PAGAMENT'] ?? 0, 'PAGAMENT');
        $pendingCents = max(0, $totalCents - $paidCents);

        if ($pendingCents <= 0) {
            throw SifException::conflict('Course inscription is already fully paid');
        }

        $requestedCents = array_key_exists('requested_amount', $input)
            ? $this->cents($input['requested_amount'], 'requested amount')
            : $pendingCents;

        if ($requestedCents <= 0 || $requestedCents > $pendingCents) {
            throw SifException::validation('Requested course payment amount is outside the pending balance');
        }

        $total = $this->amount($totalCents);
        $paid = $this->amount($paidCents);
        $pending = $this->amount($pendingCents);
        $requested = $this->amount($requestedCents);

        $fractional = (int) ($inscription['FRACCIONAT'] ?? 0) === 1;
        if (!$fractional && $requestedCents !== $pendingCents) {
            throw SifException::conflict('Partial payment is not enabled for this course inscription');
        }

        // Special discount/USOC handlers are not authorized to collect a
        // UC-004 invoice through their separate fiscal workflows.
        if (in_array((int) ($inscription['TIPUS_DESC'] ?? 0), [1, 4], true)
            && $this->beforePaymentCoverage->findClaims($sifDb, [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => (int) $inscription['ID'],
                'relation_type' => 'ORIGIN',
            ]]) !== []) {
            throw SifException::conflict('Special course checkout with pre-issued invoice requires reconciliation');
        }

        if ((int) ($inscription['TIPUS_DESC'] ?? 0) === 4) {
            // TIPUS_DESC=4 alone does NOT prove that USOC is the other
            // contractual payer. Resolve only from trusted server data.
            // Missing/ambiguous classification must fail before creating
            // any Redsys order, fiscal invoice or entity debt.
            $usocPolicy = new UsocCheckoutModelPolicy();
            $usocKind = $usocPolicy->resolve($context);
            if ($usocKind === UsocCheckoutModelPolicy::ENTITY_FINANCING) {
                $context['usoc_checkout_model'] = $usocKind;
                return $this->createUsocIntent(
                    $sifDb, $legacyDb, $context, $idpag, $terminal,
                    $this->dsOrder($requestedDsOrder), $fractional,
                    $paidCents, $pendingCents, $requestedCents, $input
                );
            }

            // Affiliation works as any other validated discount; do not
            // stage an invoice or payment obligation for USOC itself.
            $context['discount'] = $usocPolicy->affiliateDiscount($context);
        }

        if ((int) ($inscription['TIPUS_DESC'] ?? 0) === 1) {
            $dsOrder = $this->dsOrder($requestedDsOrder);
            if ($this->prismaStudentCheckout === null || $this->prismaStudentPrices === null) {
                throw SifException::conflict('Alumne PrisMa checkout staging is not configured.');
            }
            if ((int) ($inscription['VALID_DESC'] ?? 0) !== 1) {
                throw SifException::conflict('Alumne PrisMa discount is not in a payable state.');
            }
            // Alumne PrisMa is a frozen NET course price, not an all-at-once
            // payment restriction. The checkout service reconciles the
            // authoritative SIF ledger before permitting each DS_ORDER.
            if (!$fractional && $paidCents > 0) {
                throw SifException::conflict(
                    'A non-fractional Alumne PrisMa course has previous payments requiring reconciliation'
                );
            }

            $trustedPrice = $this->prismaStudentPrices->resolve($legacyDb, $context);
            $canonicalPartyKey = 'legacy-dni-sha256:' . hash(
                'sha256',
                strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim((string) $inscription['DNI'])))
            );

            $staged = $this->prismaStudentCheckout->stageAndCreateIntent(
                $sifDb,
                $legacyDb,
                (int) $inscription['ID'],
                $canonicalPartyKey,
                $trustedPrice,
                [
                    'ds_order' => $dsOrder,
                    'terminal' => $terminal,
                    'expected_amount' => $requested,
                    'contract_total' => $total,
                    'paid_before' => $paid,
                    'course_start_date' => $context['course']['DATAI'] ?? null,
                    'fractional' => $fractional,
                    'confirmed_billing' => $context['confirmed_billing'] ?? null,
                    'declared_payer' => $context['declared_payer'] ?? null,
                    'billing_confirmed_at' => $context['billing_confirmed_at'] ?? null,
                    'created_by' => trim((string) ($input['created_by'] ?? 'pay-prisma-cat')),
                    'expires_at' => isset($input['expires_at']) ? trim((string) $input['expires_at']) : null,
                ]
            );

            return $staged + [
                'idpag' => $idpag,
                'source_id' => (int) $inscription['ID'],
                'amount' => $requested,
                'pending_before' => $pending,
                'currency' => 'EUR',
                'terminal' => $terminal,
            ];
        }

        $createdBy = trim((string) ($input['created_by'] ?? 'pay-prisma-cat'));
        $ownsTransaction = !$sifDb->inTransaction();
        if ($ownsTransaction) {
            $this->beginRequired($sifDb);
        }

        try {
            $this->lockAndAssertUnclaimed($sifDb, (int) $inscription['ID'], true, $requestedCents);
            (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable(
                $sifDb, (int) $inscription['ID'], $idpag
            );
            $balance = $this->sifBalance->reconcile(
                $sifDb,
                $this->positiveInt($inscription['ID'] ?? null, 'inscription.ID'),
                $idpag,
                $paidCents,
                $totalCents,
                isset($context['uc130_commercial_snapshot']) ? $context : null
            );
            if ($requestedCents > $balance['pending_cents']) {
                throw SifException::conflict('Course installment exceeds the reconciled SIF pending balance.');
            }

            // UC-004 coverage is not permission to emit another F1. Verify
            // the invoice and original recipient BEFORE redirecting to Redsys.
            $priorInvoiceUuid = (new CourseBeforePaymentCollectionGuard())->resolve(
                $sifDb,
                (int) $inscription['ID'],
                $totalCents,
                (int) $balance['paid_cents'],
                $requestedCents,
                is_array($context['confirmed_billing'] ?? null) ? $context['confirmed_billing'] : []
            );

            // PAY and Redsys now use the exact same fiscal coverage planner.
            // Run before creating the external payment order; settlement
            // reruns it under its own lock after the signed callback.
            $preflightPlan = (new CourseReceiptCoveragePlanner())->selectReceiptPlan(
                $sifDb,
                (int) $inscription['ID'],
                $idpag,
                'UC014-PREFLIGHT-IDPAG-' . $idpag,
                $requestedCents,
                $totalCents,
                $balance['paid_cents']
            );
            // An invoice-before-payment claim must never fall back to issuing
            // a new invoice, even if other coverage rows were reconciled.
            $preissuedClaims = $this->beforePaymentCoverage->findClaims($sifDb, [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => (int) $inscription['ID'],
                'relation_type' => 'ORIGIN',
            ]], true);
            if ($preissuedClaims !== []) {
                $claimedUuid = strtolower(trim((string) ($preissuedClaims[0]['UUID_FACTURA'] ?? '')));
                $allocations = $preflightPlan['invoice_allocations'] ?? [];
                if (count($preissuedClaims) !== 1
                    || ($preflightPlan['new_invoice_amount'] ?? null) !== null
                    || count($allocations) !== 1
                    || strtolower((string) ($allocations[0]['uuid_factura'] ?? '')) !== $claimedUuid
                    || (string) ($allocations[0]['amount'] ?? '') !== $requested
                ) {
                    throw SifException::conflict(
                        'Preissued course invoice cannot cover the requested receipt without new issuance'
                    );
                }
            }

            (new CourseBeforePaymentCollectionGuard())->assertFrozenRoute(
                $priorInvoiceUuid, $priorInvoiceUuid, $preflightPlan, $requestedCents
            );

            $staged = $this->commercialStager->stage(
                $sifDb,
                $context,
                $idpag,
                $requested,
                $paid,
                $total,
                $fractional,
                $createdBy
            );

            if ($staged['uuid_intent'] !== null) {
                $existingIntent = $this->intentRecords->findByUuid(
                    $sifDb,
                    (string) $staged['uuid_intent'],
                    true
                );
                $result = $this->existingIntentResult(
                    $sifDb,
                    $existingIntent,
                    $requestedDsOrder,
                    $idpag,
                    (int) $inscription['ID'],
                    $requested,
                    $terminal,
                    $staged
                );
                $storedSnapshot = is_array($existingIntent)
                    ? json_decode((string) ($existingIntent['SNAPSHOT_JSON'] ?? ''), true) : null;
                $storedPriorUuid = is_array($storedSnapshot)
                    ? ($storedSnapshot['payment']['before_payment_invoice_uuid'] ?? null) : null;
                if ($storedPriorUuid !== $priorInvoiceUuid) {
                    throw SifException::conflict('Course retry changed the original prior-invoice collection route');
                }


                if ($ownsTransaction) {
                    $this->commitRequired($sifDb);
                }

                return $result + [
                    'idpag' => $idpag,
                    'source_id' => (int) $inscription['ID'],
                    'amount' => $requested,
                    'pending_before' => $pending,
                    'currency' => 'EUR',
                    'terminal' => $terminal,
                ];
            }

            $dsOrder = $this->dsOrder($requestedDsOrder);
            $snapshot = $context;
            $snapshot['payment'] = [
                'idpag' => $idpag,
                'amount' => $requested,
                'pending_before' => $pending,
                'paid_before' => $paid,
                'contract_total' => $total,
                'fractional' => $fractional,
                'sif_confirmed_before' => $balance['sif_confirmed_before'],
                'opening_legacy_paid' => $balance['opening_legacy_paid'],
                'historical_opening_unmigrated' => $balance['historical_opening_unmigrated'],
                'before_payment_invoice_uuid' => $priorInvoiceUuid,
            ];
            $snapshot['operation'] = [
                'uuid' => $staged['uuid_operation'],
                'line_uuid' => $staged['uuid_operation_line'],
            ];

            $result = $this->intents->create($sifDb, [
                'ds_order' => $dsOrder,
                'idpag' => $idpag,
                'source_type' => 'CURS',
                'source_id' => (string) $this->positiveInt($inscription['ID'] ?? null, 'inscription.ID'),
                'expected_amount' => $requested,
                'currency' => 'EUR',
                'terminal' => $terminal,
                'snapshot' => $snapshot,
                'created_by' => $createdBy,
                'expires_at' => isset($input['expires_at']) ? trim((string) $input['expires_at']) : null,
            ]);
            $this->commercialStager->attachIntent(
                $sifDb,
                (string) $staged['uuid_operation'],
                (string) $result['uuid_intent']
            );

            if ($ownsTransaction) {
                $this->commitRequired($sifDb);
            }

            return $result + [
                'uuid_operation' => $staged['uuid_operation'],
                'uuid_operation_line' => $staged['uuid_operation_line'],
                'idpag' => $idpag,
                'source_id' => (int) $inscription['ID'],
                'amount' => $requested,
                'pending_before' => $pending,
                'currency' => 'EUR',
                'terminal' => $terminal,
            ];
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $sifDb->inTransaction()) {
                $this->rollBackRequired($sifDb);
            }
            throw $exception;
        }
    }

    /**
     * Same ordered InnoDB lock as UC-021 invoice confirmation. A zero-row
     * SELECT on coverage alone cannot serialize concurrent first writes.
     */
    private function lockAndAssertUnclaimed(\PDO $sifDb, int $sourceId, bool $allowExistingCourseInvoice = false, int $requestedCents = 0): void
    {
        $this->paymentFlowLocks->lockInscription($sifDb, $sourceId);
        $claims = $this->beforePaymentCoverage->findClaims($sifDb, [[
            'source_type' => 'INSCRIPCIO',
            'source_id' => $sourceId,
            'relation_type' => 'ORIGIN',
        ]], true);
        if ($claims === []) {
            return;
        }

        // Only ordinary CURS receipts may collect an invoice already issued
        // before payment. USOC retains the stricter no-claim preflight.
        // The settlement worker independently validates invoice lines,
        // balance and allocations under the same enrolment lock.
        if ($allowExistingCourseInvoice && count($claims) === 1) {
            $uuid = trim((string) ($claims[0]['UUID_FACTURA'] ?? ''));
            if ($uuid !== '') {
                $stmt = $this->queryRequired(
                    $sifDb,
                    "SELECT f.UUID_FACTURA
                     FROM factura f
                     JOIN fact_rels r ON r.UUID_FACTURA = f.UUID_FACTURA
                     WHERE f.UUID_FACTURA = ?
                       AND r.SOURCE_TYPE = 'INSCRIPCIO'
                       AND r.SOURCE_ID = ?
                       AND r.RELATION_TYPE = 'ORIGIN'
                       AND NOT EXISTS (
                           SELECT 1 FROM fact_rels other_rel
                           WHERE other_rel.UUID_FACTURA = f.UUID_FACTURA
                             AND (
                                 other_rel.SOURCE_TYPE <> 'INSCRIPCIO'
                                 OR other_rel.SOURCE_ID <> ?
                                 OR other_rel.RELATION_TYPE <> 'ORIGIN'
                             )
                       )
                       AND f.TIPUS_SERIE = 'A'
                       AND f.TIPUS_FACTURA = 'F1'
                       AND f.ESTAT_FACTURA = 'ISSUED'
                       AND NOT EXISTS (
                           SELECT 1 FROM factura_rectificacio x
                           WHERE x.UUID_FACTURA_RECTIFICADA = f.UUID_FACTURA
                       )
                     LIMIT 1 FOR UPDATE",
                    [$uuid, $sourceId, $sourceId]
                );
                if ($this->columnRequired($stmt) !== false) {
                    // The card payment must not be launched against a fiscal
                    // invoice that cannot accept another allocation. All
                    // economic amounts remain authoritative in SIF.
                    $this->assertPreissuedCourseInvoiceAllocatable($sifDb, $uuid, $sourceId, $requestedCents);
                    return;
                }
            }
        }

        throw SifException::conflict(
            'Redsys intent conflicts with invoice-before-payment enrollment coverage'
        );
    }

    /**
     * Fail closed before redirecting to Redsys if an already issued course
     * invoice cannot be reconciled to one enrolment or its net total.
     * Final allocation still takes place in the settlement transaction.
     */
    private function assertPreissuedCourseInvoiceAllocatable(\PDO $db, string $uuid, int $sourceId, int $requestedCents): void
    {
        $totalValue = $this->columnRequired($this->queryRequired(
            $db, 'SELECT TOTAL FROM factura WHERE UUID_FACTURA = ? FOR UPDATE', [$uuid]
        ));
        if ($totalValue === false) {
            throw SifException::conflict('Preissued course invoice does not exist');
        }
        $total = $this->cents($totalValue, 'preissued invoice total');
        if ($total <= 0) {
            throw SifException::conflict('Preissued course invoice has no collectable total');
        }

        $lines = $this->rowsRequired($this->queryRequired(
            $db,
            'SELECT TOTAL, DESC_IMPORT, SOURCE_TYPE, SOURCE_ID
             FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ORDRE FOR UPDATE',
            [$uuid]
        ));
        if (count($lines) < 1 || count($lines) > 21) {
            throw SifException::conflict('Missing or ambiguous preissued course lines');
        }
        $net = 0;
        $products = 0;
        foreach ($lines as $line) {
            $raw = trim((string) ($line['TOTAL'] ?? ''));
            if (!preg_match('/^-?(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw)) {
                throw SifException::conflict('Preissued course line has invalid money precision');
            }
            $negative = str_starts_with($raw, '-');
            $lineCents = $this->cents(ltrim($raw, '-'), 'preissued line total') * ($negative ? -1 : 1);
            if ((string) ($line['SOURCE_TYPE'] ?? '') === 'INSCRIPCIO'
                && (string) ($line['SOURCE_ID'] ?? '') === (string) $sourceId) {
                if ($lineCents <= 0 || ++$products !== 1) {
                    throw SifException::conflict('Preissued course has ambiguous product lines');
                }
            } else {
                if ($lineCents >= 0 || trim((string) ($line['SOURCE_TYPE'] ?? '')) !== ''
                    || trim((string) ($line['SOURCE_ID'] ?? '')) !== ''
                    || $this->cents($line['DESC_IMPORT'] ?? null, 'preissued discount') !== -$lineCents) {
                    throw SifException::conflict('Preissued course discount is not reconcilable');
                }
            }
            $net += $lineCents;
        }
        if ($products !== 1 || $net !== $total) {
            throw SifException::conflict('Preissued course lines do not match invoice total');
        }

        $payments = $this->rowsRequired($this->queryRequired(
            $db,
            "SELECT pt.TIPUS_MOVIMENT, pa.IMPORT_ASSIGNAT
             FROM payment_allocation pa
             JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ? AND pt.ESTAT = 'CONFIRMED'
             FOR UPDATE",
            [$uuid]
        ));
        $allocated = 0;
        foreach ($payments as $payment) {
            $type = (string) $payment['TIPUS_MOVIMENT'];
            if (!in_array($type, ['CHARGE', 'COMPENSATION', 'REFUND'], true)) {
                throw SifException::conflict('Preissued invoice has unresolved payment movement');
            }
            $amount = $this->cents($payment['IMPORT_ASSIGNAT'], 'preissued allocation');
            $allocated += $type === 'REFUND' ? -$amount : $amount;
        }
        if ($requestedCents <= 0 || $allocated < 0 || $allocated >= $total
            || $requestedCents > $total - $allocated) {
            throw SifException::conflict('Requested Redsys amount exceeds preissued invoice pending balance');
        }
    }

    /**
     * Verify the original PAY order before resuming its checkout.
     * A missing deadline remains a conflict here: this new PAY wrapper
     * requires a bounded intent, unlike explicit legacy internal callers.
     */
    private function assertPrePayIntentReusable(array $existing, string $dsOrder): void
    {
        if ((string) ($existing['STATUS'] ?? '') !== 'PENDING'
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder) !== 1
            || !$this->futureUtcExpiry(trim((string) ($existing['EXPIRES_AT'] ?? '')))
        ) {
            throw SifException::conflict('Unresolved or expired course intent requires reconciliation');
        }
    }

    /** Never let DateTime silently normalize invalid calendar dates. */
    private function futureUtcExpiry(string $raw): bool
    {
        if ($raw === '') {
            return false;
        }
        $utc = new \DateTimeZone('UTC');
        $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw, $utc);
        return $expiry instanceof \DateTimeImmutable
            && $expiry->format('Y-m-d H:i:s') === $raw
            && $expiry > new \DateTimeImmutable('now', $utc);
    }

    private function existingIntentResult(
        \PDO $db,
        ?array $intent,
        string $requestedDsOrder,
        int $idpag,
        int $inscriptionId,
        string $amount,
        string $terminal,
        array $staged
    ): array {
        if ($intent === null) {
            throw SifException::conflict(
                'Course commercial operation references a missing Redsys intent'
            );
        }

        $dsOrder = (string) ($intent['DS_ORDER'] ?? '');
        if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder) !== 1) {
            throw SifException::conflict('Stored course bank order is not safe to reuse');
        }
        if ($requestedDsOrder !== '' && !hash_equals($dsOrder, $requestedDsOrder)) {
            throw SifException::conflict(
                'Course payment event is already linked to another Redsys order'
            );
        }

        $matches = (int) ($intent['IDPAG'] ?? 0) === $idpag
            && (string) ($intent['SOURCE_TYPE'] ?? '') === 'CURS'
            && (string) ($intent['SOURCE_ID'] ?? '') === (string) $inscriptionId
            && $this->amountEquals($intent['EXPECTED_AMOUNT'] ?? null, $amount)
            && (string) ($intent['CURRENCY'] ?? '') === 'EUR'
            && (string) ($intent['TERMINAL'] ?? '') === $terminal;
        if (!$matches) {
            throw SifException::conflict(
                'Existing Redsys intent conflicts with the staged course payment event'
            );
        }

        // Reuse is safe only while the original intent is still pending.
        // A failed/cancelled/completed intent without a local notification must
        // never be returned as a fresh checkout. Reconciliation comes first.
        if (strtoupper(trim((string) ($intent['STATUS'] ?? ''))) !== 'PENDING') {
            throw SifException::conflict(
                'Course payment intent is not pending and requires reconciliation before retry'
            );
        }

        $notification = $this->notifications->findByDsOrder($db, $dsOrder);
        if ($notification !== null) {
            throw SifException::conflict(
                'Course payment event already has a Redsys callback and requires reconciliation'
            );
        }

        $expiresAt = trim((string) ($intent['EXPIRES_AT'] ?? ''));
        if ($expiresAt !== '') {
            if (!$this->futureUtcExpiry($expiresAt)) {
                throw SifException::conflict(
                    'Course payment intent expired and requires reconciliation before retry'
                );
            }
        }

        return [
            'uuid_intent' => (string) $intent['UUID_INTENT'],
            'ds_order' => $dsOrder,
            'status' => (string) ($intent['STATUS'] ?? 'PENDING'),
            'idempotency_reused' => true,
            'uuid_operation' => (string) $staged['uuid_operation'],
            'uuid_operation_line' => (string) $staged['uuid_operation_line'],
        ];
    }

    private function createUsocIntent(
        \PDO $sifDb,
        \PDO $legacyDb,
        array $context,
        int $idpag,
        string $terminal,
        string $dsOrder,
        bool $fractional,
        int $paidCents,
        int $pendingCents,
        int $requestedCents,
        array $input
    ): array {
        $inscription = $context['inscription'] ?? null;
        if (!is_array($inscription)) {
            throw SifException::validation('USOC checkout requires inscription context');
        }
        if ((int) ($inscription['VALID_DESC'] ?? 0) !== 1) {
            throw SifException::conflict('USOC discount is not in a payable state');
        }
        if ($fractional || $paidCents > 0 || $requestedCents !== $pendingCents) {
            throw SifException::conflict(
                'USOC student payment must be completed in one validated checkout'
            );
        }
        if ($this->usocPrices === null
            || $this->usocPayloads === null
            || $this->usocCommercialStager === null
        ) {
            throw SifException::conflict('USOC checkout staging is not configured');
        }

        $price = $this->usocPrices->resolve($legacyDb, $context);
        $studentCents = $this->cents($price['student_amount'], 'USOC student amount');
        if ($studentCents !== $pendingCents || $studentCents !== $requestedCents) {
            throw SifException::conflict(
                'USOC authorised student amount differs from the pending checkout amount'
            );
        }

        $snapshot = $context;
        $snapshot['usoc'] = [
            'student_amount' => $price['student_amount'],
            'entity_amount' => $price['entity_amount'],
            'base_amount' => $price['base_amount'],
            'discount_amount' => $price['discount_amount'],
            'contract_amount' => $price['contract_amount'],
            'contract_ref' => $price['contract_ref'],
            'approval_ref' => $price['approval_ref'],
            'price_id' => $price['price_id'],
            'tipus_desc' => 4,
            'valid_desc' => 1,
        ];
        $snapshot['payment'] = [
            'idpag' => $idpag,
            'amount' => $price['student_amount'],
        ];

        // Reject a missing, stale or altered discount/financing split before
        // preparing any commercial operation or bank payment intent.
        (new UsocIntentSnapshotValidator())->validateFrozenForEmission($snapshot);
        $payload = $this->usocPayloads->buildStudentPayload($snapshot);
        $ownsTransaction = !$sifDb->inTransaction();
        if ($ownsTransaction) {
            $this->beginRequired($sifDb);
        }

        try {
            $this->lockAndAssertUnclaimed($sifDb, (int) $inscription['ID']);
            (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable(
                $sifDb, (int) $inscription['ID'], $idpag
            );
            $payload = $this->usocCommercialStager->stageStudent(
                $sifDb,
                $snapshot,
                $payload
            );
            $uuidOperation = trim((string) ($payload['uuid_operation'] ?? ''));
            $uuidLine = trim((string) ($payload['lines'][0]['uuid_operation_line'] ?? ''));
            if ($uuidOperation === '' || $uuidLine === '') {
                throw SifException::conflict('USOC commercial staging is incomplete');
            }

            $operation = $this->commercialOperations->findByUuid(
                $sifDb,
                $uuidOperation,
                true
            );
            if ($operation === null) {
                throw SifException::conflict('USOC commercial operation disappeared');
            }
            if (trim((string) ($operation['UUID_FACTURA'] ?? '')) !== '') {
                throw SifException::conflict('USOC student obligation is already invoiced');
            }

            $snapshot['operation'] = [
                'uuid' => $uuidOperation,
                'line_uuid' => $uuidLine,
            ];

            $existingIntentUuid = trim((string) ($operation['UUID_INTENT'] ?? ''));
            if ($existingIntentUuid !== '') {
                $intent = $this->intentRecords->findByUuid(
                    $sifDb,
                    $existingIntentUuid,
                    true
                );
                $result = $this->reuseUsocIntent(
                    $sifDb,
                    $intent,
                    $idpag,
                    (int) ($inscription['ID'] ?? 0),
                    (string) $price['student_amount'],
                    $terminal,
                    $snapshot
                );

                if ($ownsTransaction) {
                    $this->commitRequired($sifDb);
                }

                return $result + [
                    'uuid_operation' => $uuidOperation,
                    'uuid_operation_line' => $uuidLine,
                    'idpag' => $idpag,
                    'source_id' => (int) $inscription['ID'],
                    'amount' => $price['student_amount'],
                    'entity_amount' => $price['entity_amount'],
                    'base_amount' => $price['base_amount'],
                    'billing' => $payload['billing'],
                    'currency' => 'EUR',
                    'terminal' => $terminal,
                ];
            }

            $result = $this->intents->create($sifDb, [
                'ds_order' => $dsOrder,
                'idpag' => $idpag,
                'source_type' => 'USOC_ALUMNE',
                'source_id' => (string) $this->positiveInt(
                    $inscription['ID'] ?? null,
                    'inscription.ID'
                ),
                'expected_amount' => $price['student_amount'],
                'currency' => 'EUR',
                'terminal' => $terminal,
                'snapshot' => $snapshot,
                'created_by' => trim((string) ($input['created_by'] ?? 'pay-prisma-cat')),
                'expires_at' => isset($input['expires_at'])
                    ? trim((string) $input['expires_at'])
                    : null,
            ]);
            $this->usocCommercialStager->attachIntent(
                $sifDb,
                $uuidOperation,
                (string) $result['uuid_intent']
            );

            if ($ownsTransaction) {
                $this->commitRequired($sifDb);
            }

            return $result + [
                'uuid_operation' => $uuidOperation,
                'uuid_operation_line' => $uuidLine,
                'idpag' => $idpag,
                'source_id' => (int) $inscription['ID'],
                'amount' => $price['student_amount'],
                'entity_amount' => $price['entity_amount'],
                'base_amount' => $price['base_amount'],
                'billing' => $payload['billing'],
                'currency' => 'EUR',
                'terminal' => $terminal,
            ];
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $sifDb->inTransaction()) {
                $this->rollBackRequired($sifDb);
            }
            throw $exception;
        }
    }

    private function reuseUsocIntent(
        \PDO $db,
        ?array $intent,
        int $idpag,
        int $inscriptionId,
        string $amount,
        string $terminal,
        array $snapshot
    ): array {
        if ($intent === null) {
            throw SifException::conflict(
                'USOC commercial operation references a missing Redsys intent'
            );
        }

        $matches = (int) ($intent['IDPAG'] ?? 0) === $idpag
            && (string) ($intent['SOURCE_TYPE'] ?? '') === 'USOC_ALUMNE'
            && (string) ($intent['SOURCE_ID'] ?? '') === (string) $inscriptionId
            && $this->amountEquals($intent['EXPECTED_AMOUNT'] ?? null, $amount)
            && (string) ($intent['CURRENCY'] ?? '') === 'EUR'
            && (string) ($intent['TERMINAL'] ?? '') === $terminal;

        if (!$matches) {
            throw SifException::conflict(
                'Existing USOC Redsys intent conflicts with authoritative checkout'
            );
        }

        $storedSnapshot = json_decode(
            (string) ($intent['SNAPSHOT_JSON'] ?? ''),
            true
        );
        if (!is_array($storedSnapshot)
            || $this->canonicalJson($storedSnapshot) !== $this->canonicalJson($snapshot)
        ) {
            throw SifException::conflict(
                'Existing USOC Redsys intent snapshot differs from authoritative checkout'
            );
        }

        $dsOrder = (string) ($intent['DS_ORDER'] ?? '');
        if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder) !== 1) {
            throw SifException::conflict('Existing USOC Redsys intent has invalid DS_ORDER');
        }
        if ($this->notifications->findByDsOrder($db, $dsOrder) !== null) {
            throw SifException::conflict(
                'USOC Redsys callback already exists and requires reconciliation'
            );
        }
        if (strtoupper(trim((string) ($intent['STATUS'] ?? ''))) !== 'PENDING') {
            throw SifException::conflict(
                'Existing USOC Redsys intent is not pending'
            );
        }

        $expiresAt = trim((string) ($intent['EXPIRES_AT'] ?? ''));
        if ($expiresAt !== '') {
            if (!$this->futureUtcExpiry($expiresAt)) {
                throw SifException::conflict(
                    'Existing USOC Redsys intent expired and requires reconciliation'
                );
            }
        }

        return [
            'uuid_intent' => (string) $intent['UUID_INTENT'],
            'ds_order' => $dsOrder,
            'status' => (string) $intent['STATUS'],
            'idempotency_reused' => true,
        ];
    }

    private function canonicalJson(array $value): string
    {
        $normalized = $this->canonicalize($value);

        return json_encode(
            $normalized,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    private function canonicalize(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->canonicalize($item);
            }
        }
        if (!$this->isList($value)) {
            ksort($value);
        }

        return $value;
    }

    private function isList(array $value): bool
    {
        $expected = 0;
        foreach (array_keys($value) as $key) {
            if ($key !== $expected) {
                return false;
            }
            $expected++;
        }

        return true;
    }

    private function dsOrder(string $requested): string
    {
        // Never silently trim a signed bank identity supplied by a caller.
        $dsOrder = $requested === '' ? $this->orders->generate() : $requested;
        if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder) !== 1) {
            throw SifException::validation(
                'Redsys course DS_ORDER must be 4-12 alphanumeric characters and start with four digits'
            );
        }

        return $dsOrder;
    }

    private function amountEquals(mixed $left, mixed $right): bool
    {
        if ((!is_string($left) && !is_int($left))
            || (!is_string($right) && !is_int($right))) {
            return false;
        }
        try {
            return $this->cents($left, 'stored intent amount')
                === $this->cents($right, 'requested intent amount');
        } catch (SifException $exception) {
            return false;
        }
    }

    private function positiveInt(mixed $value, string $label): int
    {
        $raw = trim((string) $value);
        if ($raw === '' || !ctype_digit($raw) || (int) $raw < 1) {
            throw SifException::validation("Invalid {$label}");
        }

        return (int) $raw;
    }

    private function cents(mixed $value, string $label): int
    {
        // Never turn a JSON float into an apparently exact monetary string:
        // its original decimal precision may already have been lost.
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation("Invalid {$label}: exact decimal required");
        }
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation("Invalid {$label}");
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');

        return (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** PDO in silent mode returns false instead of throwing for SQL failures. */
    private function queryRequired(\PDO $db, string $sql, array $params): \PDOStatement
    {
        try {
            $statement = $db->prepare($sql);
            if ($statement === false || $statement->execute($params) !== true) {
                throw SifException::unavailable('Course Redsys SIF query unavailable');
            }
            return $statement;
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Course Redsys SIF query unavailable');
        }
    }

    private function columnRequired(\PDOStatement $stmt): mixed
    {
        try {
            $value = $stmt->fetchColumn();
            if ($value === false && !in_array($stmt->errorCode(), ['00000', '02000'], true)) {
                throw SifException::unavailable('Course Redsys SIF column unavailable');
            }
            return $value;
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Course Redsys SIF column unavailable');
        }
    }

    private function rowsRequired(\PDOStatement $stmt): array
    {
        try {
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows)) {
                throw SifException::unavailable('Course Redsys SIF rows unavailable');
            }
            return $rows;
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Course Redsys SIF rows unavailable');
        }
    }

    /** An unknown commit is never proof that a new bank order was persisted. */
    private function beginRequired(\PDO $db): void
    {
        try {
            if ($db->beginTransaction() !== true) {
                throw SifException::unavailable('Course Redsys SIF transaction begin unavailable');
            }
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Course Redsys SIF transaction begin unavailable');
        }
    }

    private function commitRequired(\PDO $db): void
    {
        try {
            if ($db->commit() !== true) {
                throw SifException::unavailable('Course Redsys commit requires reconciliation');
            }
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Course Redsys commit requires reconciliation');
        }
    }

    private function rollBackRequired(\PDO $db): void
    {
        try {
            if ($db->rollBack() !== true) {
                throw SifException::unavailable('Course Redsys rollback requires reconciliation');
            }
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Course Redsys rollback requires reconciliation');
        }
    }


}

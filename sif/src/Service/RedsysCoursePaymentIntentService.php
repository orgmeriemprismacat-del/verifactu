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
        $id = $this->positiveInt($context['inscription']['ID'] ?? null, 'inscription.ID');
        return CourseCancellationIngressFence::withEnrollment($sifDb,$legacyDb,$id,$idpag,$context['inscription'],
            fn():array=>$this->createCheckoutUnderEdition($sifDb,$legacyDb,$input,$context,$confirmation,$intentTtlSeconds));
    }

    private function createCheckoutUnderEdition(
        \PDO $sifDb, \PDO $legacyDb, array $input, array $context, array $confirmation, int $intentTtlSeconds
    ): array {
        $this->assertDocumentaryDiscountPayable($context['inscription']);
        $idpag = $this->positiveInt($input['idpag'] ?? null, 'IDPAG');
        $context['confirmed_billing'] = $confirmation['billing'];
        $context['declared_payer'] = $confirmation['payer'];
        $context['billing_confirmed_at'] = $confirmation['confirmed_at'];
        $sourceId = (string) $this->positiveInt($context['inscription']['ID'] ?? null, 'inscription.ID');
        $lockName = 'sif:uc014:course:' . $sourceId;
        $lock = $sifDb->prepare('SELECT GET_LOCK(?, 8)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw SifException::conflict('Course checkout is already being prepared');
        }

        try {
            (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable(
                $sifDb, (int) $sourceId, $idpag
            );
            // Reject malformed payment requests before retiring a validly denied bank order.
            $requested = $this->cents($input['requested_amount'] ?? null, 'requested amount');
            $terminal = trim((string) ($input['terminal'] ?? ''));
            if ($requested <= 0 || !preg_match('/^[0-9]{1,3}$/D', $terminal)) {
                throw SifException::validation('Invalid course payment amount or terminal');
            }

            // Final signed Redsys refusal: end the old attempt under BOTH
            // source and bank advisory locks, then allow the ordinary checkout
            // to create a brand-new DS_ORDER. An unsigned, reviewed, pending
            // or settled bank result NEVER qualifies.
            //
            // Qualified PROD uses the identical signed/refused proof and
            // original source/order locks; PRE retains the existing review path.
            if (SignedDeniedCourseIntentRetirement::automaticEnabled()) {
                (new SignedDeniedCourseIntentRetirement())->reconcile(
                    $sifDb, $idpag, (int) $sourceId
                );
            }
            $unnotified = array_merge(
                $this->intentRecords->findUnnotifiedBySource($sifDb, 'CURS', $sourceId, true, null, false, true),
                $this->intentRecords->findUnnotifiedBySource($sifDb, 'USOC_ALUMNE', $sourceId, true, null, false, true)
            );
            // A new signed confirmation replaces an active local attempt too.
            // Filter here only; the owner transaction checks custody and supersedes.
            if(RedsysLocalCheckoutRetry::enabled()){
                $freshCheckout = ($input['fresh_checkout']??false)===true;
                $replaceable = static fn(array $i):bool=>RedsysLocalCheckoutRetry::replaceable($i,$freshCheckout);
                foreach(array_filter($unnotified,$replaceable) as $old)if(($input['ds_order']??null)===$old['DS_ORDER'])unset($input['ds_order']);
                $unnotified = array_values(array_filter($unnotified,static fn(array $i):bool=>!$replaceable($i)));
            }
            if (count($unnotified) > 1) {
                throw SifException::conflict('Multiple unsettled course intents require reconciliation');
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
                if (array_key_exists('uc130_commercial_snapshot', $context)) {
                    Uc130CourseCheckoutContext::assertSameAcademicDocument($storedSnapshot['inscription'] ?? [], $context['inscription']);
                }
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
            $release = $sifDb->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
            if ((int) $release->fetchColumn() !== 1) {
                throw new \RuntimeException('Course checkout source lock was not released');
            }
        }
    }

    /** UC-116: authoritative snapshot only; a browser claim never approves proof. */
    private function assertDocumentaryDiscountPayable(array $inscription): void
    {
        if (in_array((int) ($inscription['TIPUS_DESC'] ?? 0), [5, 6, 7, 8], true)
            && !in_array($inscription['VALID_DESC'] ?? null, [1, '1'], true)) {
            throw SifException::conflict('Documentary discount is not in a payable state.');
        }
    }

    public function create(\PDO $sifDb, \PDO $legacyDb, array $input): array
    {
        return AcademicIdentityCheckoutFence::withNativeAdmission($sifDb,$legacyDb,
            fn():array=>Uc130LegacyCheckoutOwnershipGuard::withLegacyIdpag($sifDb,$legacyDb,$input['idpag']??null,
                function()use($sifDb,$legacyDb,$input):array {
                    if (getenv('SIF_ENV')!=='development') return $this->createUsingTrustedContext($sifDb,$legacyDb,$input,null);
                    $idpag=$this->positiveInt($input['idpag']??null,'IDPAG');
                    $context=$this->legacySnapshots->loadCourseContextByIdpag($legacyDb,$idpag);
                    $id=$this->positiveInt($context['inscription']['ID']??null,'inscription.ID');
                    return CourseCancellationIngressFence::withEnrollment($sifDb,$legacyDb,$id,$idpag,$context['inscription'],
                        fn():array=>$this->createUsingTrustedContext($sifDb,$legacyDb,$input,$context));
                }));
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

        $context = $trustedContext ?? $this->legacySnapshots->loadCourseContextByIdpag($legacyDb, $idpag);
        $inscription = $context['inscription'];
        $this->assertDocumentaryDiscountPayable($inscription);
        // UC-116: the final price/status alone is not documentary proof.
        // Always preflight SIF case lineage, including a reclassified 0/1,
        // before any DS_ORDER, commercial staging or payment-intent write.
        // A missing or ambiguous origin fails closed for 5-8.
        $documentaryQualification=(new DiscountEvidenceCheckoutProvenanceGuard())->verify(
            $sifDb, $legacyDb, $inscription
        );
        if(($documentaryQualification['provenance']??null)==='UC020B_VERIFIED'
            || (($documentaryQualification['provenance']??null)==='UC116_VERIFIED'
                && isset($documentaryQualification['projection_sha256']))){
            // Backend-only provenance, freshly read from SIF+WEB; never POST.
            $context['documentary_price_projection']=$documentaryQualification;
        }
        if(($documentaryQualification['provenance']??null)==='UC020B_VERIFIED'
            &&($documentaryQualification['decision']??null)==='APPROVED'){
            if(isset($context['discount']))throw SifException::conflict('Documentary discount cannot stack another frozen promotion.');
            // Existing fiscal splitter/rounding handles the component. The
            // safe factory exposes no category, cause or private document ID.
            $context['discount']=$documentaryQualification['public_discount'];
        }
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
        if(($documentaryQualification['provenance']??null)==='NOT_DOCUMENTARY'&&!isset($context['discount'])
            &&!$fractional){
            $historical=HistoricalCourseDiscountResolver::read($legacyDb,$context);
            if($historical!==null)$context['discount']=HistoricalCourseDiscountResolver::snapshot($historical);
        }
        if (!$fractional && $requestedCents !== $pendingCents) {
            throw SifException::conflict('Partial payment is not enabled for this course inscription');
        }

        $rawOrder = $input['ds_order'] ?? '';
        if (!is_string($rawOrder) && !is_int($rawOrder)) {
            throw SifException::validation('Invalid Redsys course DS_ORDER');
        }
        $requestedDsOrder = (string) $rawOrder;
        if ($requestedDsOrder !== '') {
            // Validate the producer's exact bytes before touching fiscal
            // staging: silently trimming a signed/linked DS_ORDER is unsafe.
            $this->dsOrder($requestedDsOrder);
        }

        // Special fiscal handlers may not collect a preissued UC004 invoice.
        // Narrow exception: UC071 independently proves the exact transferred
        // funds on an existing destination F1 for a currently approved AP
        // enrollment. Use the already-existing invoice collection route,
        // never the AP new-invoice path. USOC and ordinary AP remain unchanged.
        $studentChangeInvoice = null;
        $nativeStudentChange = false;
        $discountType = (int) ($inscription['TIPUS_DESC'] ?? 0);
        if (in_array($discountType, [1, 4], true)) {
            $specialClaims = $this->beforePaymentCoverage->findClaims($sifDb, [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => (int) $inscription['ID'],
                'relation_type' => 'ORIGIN',
            ]]);
            if ($specialClaims === [] && $discountType === 1
                && TransitionalCourseChangeCollectionEvidence::hasNativeDestination($sifDb,(int)$inscription['ID'])) {
                $native=TransitionalCourseChangeCollectionEvidence::forCollection($sifDb,(int)$inscription['ID'],$idpag);
                if ((int)($inscription['VALID_DESC']??0)!==1||!isset($native['native_invoice_coverage'])
                    ||array_sum($native['native_invoice_coverage'])!==$totalCents
                    ||$paidCents<$native['already_paid_cents'])
                    throw SifException::conflict('Native UC071 Alumne PrisMa invoice collection requires reconciliation');
                // The independently approved net obligation is already
                // invoiced. Do not enter the AP issuer or create a claim.
                $nativeStudentChange=true;
            }
            if ($specialClaims !== []) {
                $affiliate=$discountType===4
                    &&(int)($inscription['VALID_DESC']??0)===1
                    &&(new UsocCheckoutModelPolicy())->resolve($context)===UsocCheckoutModelPolicy::AFFILIATE_DISCOUNT
                    &&PartialInvoiceLinkRemainder::forClaim($sifDb,(int)$inscription['ID'],$requestedCents,$totalCents,$paidCents,$idpag)!==null;
                $nativeUsoc=$discountType===4&&getenv('SIF_ENV')==='development'&&ManualLinkedRuntime::fenceEnabled()
                    &&count($specialClaims)===1&&(new UsocCheckoutModelPolicy())->resolve($context)===UsocCheckoutModelPolicy::ENTITY_FINANCING
                    &&\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($sifDb,$specialClaims[0]['UUID_FACTURA'])!==null;
                if (!$affiliate&&!$nativeUsoc) {
                    if ($discountType!==1||(int)($inscription['VALID_DESC']??0)!==1
                        ||!TransitionalCourseChangeCollectionEvidence::enabled())
                        throw SifException::conflict('Special course checkout with pre-issued invoice requires reconciliation');
                    $studentChangeInvoice=TransitionalCourseChangeCollectionEvidence::preissuedStudentClaim(
                        TransitionalCourseChangeCollectionEvidence::forCollection($sifDb,(int)$inscription['ID'],$idpag),
                        $specialClaims,(int)$inscription['ID'],$idpag,$paidCents,$totalCents);
                }
            }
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

        if ($discountType === 1 && $studentChangeInvoice === null && !$nativeStudentChange) {
            if ($this->prismaStudentCheckout === null || $this->prismaStudentPrices === null) {
                throw SifException::conflict('Alumne PrisMa checkout staging is not configured.');
            }
            $uc019DenialProof = null;
            if ((int) ($inscription['VALID_DESC'] ?? 0) === 2
                &&($documentaryQualification['provenance']??null)!=='UC020B_VERIFIED') {
                // UC-019 denial is NOT an ordinary discount approval. Only
                // the immutable WEB offer and latest actor-bound COMMITTED
                // SIF decision allow the special path. This is shared by
                // PAY and direct internal callers before any DS_ORDER.
                $uc019DenialProof = (new UsocDeniedOfferCheckoutProof())
                    ->load($sifDb, $legacyDb, $context, 1);
            } elseif ((int) ($inscription['VALID_DESC'] ?? 0) !== 1
                &&($documentaryQualification['provenance']??null)!=='UC020B_VERIFIED') {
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

            $trustedPrice = $this->prismaStudentPrices->resolve($legacyDb, $context, true);
            if ($uc019DenialProof !== null) {
                // Snapshot is still only a server-side commercial proof;
                // the AP checkout service performs its own re-read and
                // SIF source/ledger/coverage preflight under its locks.
                UsocDeniedPrismaStudentDecisionPolicy::fromProof(
                    $uc019DenialProof, $trustedPrice, $inscription
                );
            }
            $dsOrder = $this->dsOrder($requestedDsOrder);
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
                    'fresh_checkout' => ($input['fresh_checkout']??false)===true,
                    // All academic fields come from the same trusted WEB
                    // course edition read for this bank intent.
                    'course_start_date' => $context['course']['DATAI'] ?? null,
                    'course_end_date' => $context['course']['DATAF'] ?? null,
                    'course_hours' => $context['course']['HORES'] ?? null,
                    'course_price_id' => $context['course']['ID_PREU'] ?? null,
                    'enrollment_state' => $inscription['INSC CURS'] ?? null,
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

        if ((int) ($inscription['TIPUS_DESC'] ?? 0) === 0
            && (int) ($inscription['VALID_DESC'] ?? 1) === 2
            &&($documentaryQualification['provenance']??null)!=='UC020B_VERIFIED') {
            // UC-019 rejected affiliate/funded course reclassified to
            // ordinary: full current WEB payable, no entity obligation.
            // The generic course stager and SIF locks still apply; a
            // forged browser price, token or unknown denial fails 409.
            $ordinaryProof = (new UsocDeniedOfferCheckoutProof())
                ->load($sifDb, $legacyDb, $context, 0);
            $context['uc019_denied_ordinary_price'] =
                UsocDeniedOrdinaryPricePolicy::fromProof($ordinaryProof, $context);
        }

        $createdBy = trim((string) ($input['created_by'] ?? 'pay-prisma-cat'));
        $ownsTransaction = !$sifDb->inTransaction();
        if ($ownsTransaction) {
            $sifDb->beginTransaction();
        }

        try {
            $this->lockAndAssertUnclaimed($sifDb, (int) $inscription['ID'], true, $requestedCents, $idpag);
            $superseded=RedsysLocalCheckoutRetry::scope($sifDb,'CURS',(int)$inscription['ID'],$idpag,freshCheckout:($input['fresh_checkout']??false)===true);
            foreach($superseded as $old)if($requestedDsOrder===$old['DS_ORDER'])$requestedDsOrder='';
            // A newly staged payment event may differ from the operation
            // previously retired for this enrollment. Recheck ALL retired
            // bank orders before a fresh CURS checkout, not only this event.
            $this->assertRetiredEnrollmentOrdersStillUnpaid(
                $sifDb, $idpag, (int) $inscription['ID']
            );
            // Repeat UC116 lineage under this owner-held SIF transaction and
            // enrollment payment lock. The earlier read-only preflight alone
            // must not authorize a new bank intent after a concurrent change.
            (new DiscountEvidenceCheckoutProvenanceGuard())->verify(
                $sifDb, $legacyDb, $inscription
            );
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

            if ($studentChangeInvoice !== null) {
                // Recheck the exact UC071 evidence and claim under the
                // original FLOW/checkout mutex before the fiscal planner.
                $currentContext = $this->legacySnapshots->loadCourseContextByIdpag($legacyDb,$idpag);
                $currentInscription = $currentContext['inscription'];
                if ((int)($currentInscription['ID']??0)!==(int)$inscription['ID']
                    ||(int)($currentInscription['IDPAG']??0)!==$idpag
                    ||(int)($currentInscription['TIPUS_DESC']??-1)!==1
                    ||(int)($currentInscription['VALID_DESC']??0)!==1
                    ||!in_array((string)($currentInscription['INSC CURS']??''),['0','1'],true)
                    ||$this->cents($currentInscription['A_PAGAR']??null,'A_PAGAR')!==$totalCents
                    ||$this->cents($currentInscription['PAGAMENT']??null,'PAGAMENT')!==$paidCents) {
                    throw SifException::conflict('UC071 Alumne PrisMa enrollment changed before collection');
                }
                $currentClaims = $this->beforePaymentCoverage->findClaims($sifDb, [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => (int) $inscription['ID'],
                    'relation_type' => 'ORIGIN',
                ]], true);
                $currentInvoice = TransitionalCourseChangeCollectionEvidence::preissuedStudentClaim(
                    TransitionalCourseChangeCollectionEvidence::locked($sifDb,(int)$inscription['ID'],$idpag),
                    $currentClaims,(int)$inscription['ID'],$idpag,(int)$balance['paid_cents'],$totalCents
                );
                if ($currentInvoice !== $studentChangeInvoice) {
                    throw SifException::conflict('UC071 Alumne PrisMa invoice changed before collection');
                }
            }

            if ($nativeStudentChange) {
                $currentContext=$this->legacySnapshots->loadCourseContextByIdpag($legacyDb,$idpag);
                $currentInscription=$currentContext['inscription'];
                $native=TransitionalCourseChangeCollectionEvidence::locked($sifDb,(int)$inscription['ID'],$idpag);
                if ((int)($currentInscription['ID']??0)!==(int)$inscription['ID']
                    ||(int)($currentInscription['IDPAG']??0)!==$idpag
                    ||(int)($currentInscription['TIPUS_DESC']??-1)!==1
                    ||(int)($currentInscription['VALID_DESC']??0)!==1
                    ||!in_array((string)($currentInscription['INSC CURS']??''),['0','1'],true)
                    ||$this->cents($currentInscription['A_PAGAR']??null,'A_PAGAR')!==$totalCents
                    ||$this->cents($currentInscription['PAGAMENT']??null,'PAGAMENT')!==$paidCents
                    ||!isset($native['native_invoice_coverage'])||array_sum($native['native_invoice_coverage'])!==$totalCents
                    ||$balance['paid_cents']<$native['already_paid_cents'])
                    throw SifException::conflict('Native UC071 Alumne PrisMa enrollment changed before collection');
            }

            // UC-004 coverage is not permission to emit another F1. Verify
            // the invoice and original recipient BEFORE redirecting to Redsys.
            $priorInvoiceUuid = (new CourseBeforePaymentCollectionGuard())->resolve(
                $sifDb,
                (int) $inscription['ID'],
                $totalCents,
                (int) $balance['paid_cents'],
                $requestedCents,
                is_array($context['confirmed_billing'] ?? null) ? $context['confirmed_billing'] : [],
                idpag: $idpag
            );

            if ($studentChangeInvoice !== null && $priorInvoiceUuid !== $studentChangeInvoice) {
                throw SifException::conflict('UC071 Alumne PrisMa cannot issue a replacement invoice during collection');
            }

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
                $balance['paid_cents'],
                is_array($context['confirmed_billing'] ?? null)
                    ? $context['confirmed_billing'] : null
            );
            if ($nativeStudentChange && ($preflightPlan['new_invoice_amount']??null)!==null)
                throw SifException::conflict('Native UC071 Alumne PrisMa cannot issue another invoice');
            // An invoice-before-payment claim must never fall back to issuing
            // a new invoice, even if other coverage rows were reconciled.
            $preissuedClaims = $this->beforePaymentCoverage->findClaims($sifDb, [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => (int) $inscription['ID'],
                'relation_type' => 'ORIGIN',
            ]], true);
            if ($preissuedClaims !== [] && $priorInvoiceUuid===null) {
                if(($preflightPlan['new_invoice_amount']??null)!==$requested||($preflightPlan['invoice_allocations']??null)!==[])throw SifException::conflict('Residual receipt must issue exactly the uncovered amount');
            } elseif ($preissuedClaims !== []) {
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

            (new LateDiscountPendingReviewFence())->assertReady(
                $sifDb, (string) $staged['uuid_operation']
            );
            (new LateDiscountPendingReviewFence())->assertEnrollmentReady(
                $sifDb, (int) $inscription['ID']
            );

            // Direct internal callers of create() bypass the PAY named-lock
            // preflight. Under the enrollment transaction, reject a different
            // unnotified CURS/USOC bank order before any NEW DS_ORDER.
            // A matching saved PENDING intent may proceed only to the
            // independent five-source bank-custody gate below.
            $this->assertNoCompetingUnnotifiedCourseIntent(
                $sifDb, $idpag, (int) $inscription['ID'],
                'CURS', $staged['uuid_intent'] ?? null
            );

            // A reused CURS commercial operation may be READY_FOR_PAYMENT
            // only after a definitively bank-verified unpaid retirement.
            // Check every retired DS_ORDER for late evidence before creating
            // a replacement: source-state alone does not authorize renewal.
            if (($staged['operation_created'] ?? null) === false
                && ($staged['uuid_intent'] ?? null) === null) {
                $previous = $this->commercialOperations->findByUuid(
                    $sifDb, (string) $staged['uuid_operation'], true
                );
                if ($previous === null
                    || (string) ($previous['STATUS'] ?? '') !== 'READY_FOR_PAYMENT'
                    || trim((string) ($previous['UUID_INTENT'] ?? '')) !== '') {
                    throw SifException::conflict('CURS bank renewal state requires reconciliation');
                }
                $this->assertVerifiedIndividualRetirementStillUnpaid(
                    $sifDb, $previous, $idpag, (int) $inscription['ID'], 'CURS'
                );
            }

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
                    $sifDb->commit();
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
                $sifDb->commit();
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
                $sifDb->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Same ordered InnoDB lock as UC-021 invoice confirmation. A zero-row
     * SELECT on coverage alone cannot serialize concurrent first writes.
     */
    private function lockAndAssertUnclaimed(\PDO $sifDb, int $sourceId, bool $allowExistingCourseInvoice = false, int $requestedCents = 0, ?int $idpag = null): void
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
                if(PartialInvoiceLinkRemainder::forClaim($sifDb,$sourceId,$requestedCents)!==null)return;
                $stmt = $sifDb->prepare(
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
                     LIMIT 1 FOR UPDATE"
                );
                $stmt->execute([$uuid, $sourceId, $sourceId]);
                if ($stmt->fetchColumn() !== false) {
                    // The card payment must not be launched against a fiscal
                    // invoice that cannot accept another allocation. All
                    // economic amounts remain authoritative in SIF.
                    $this->assertPreissuedCourseInvoiceAllocatable($sifDb, $uuid, $sourceId, $requestedCents, $idpag);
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
    private function assertPreissuedCourseInvoiceAllocatable(\PDO $db, string $uuid, int $sourceId, int $requestedCents, ?int $idpag = null): void
    {
        $invoice = $db->prepare('SELECT TOTAL FROM factura WHERE UUID_FACTURA = ? FOR UPDATE');
        $invoice->execute([$uuid]);
        $total = $this->cents($invoice->fetchColumn(), 'preissued invoice total');
        if ($total <= 0) {
            throw SifException::conflict('Preissued course invoice has no collectable total');
        }

        $stmt = $db->prepare(
            'SELECT ID, CONCEPTE, TOTAL, DESC_IMPORT, SOURCE_TYPE, SOURCE_ID, IMPORT_BASE
             FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ORDRE FOR UPDATE'
        );
        $stmt->execute([$uuid]);
        $lines = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($lines) < 1 || count($lines) > 21) {
            throw SifException::conflict('Missing or ambiguous preissued course lines');
        }
        $courseChange=$idpag===null?null:TransitionalCourseChangeCollectionEvidence::forCollection($db,$sourceId,$idpag);
        $feeAnchor=TransitionalCourseChangeCollectionEvidence::collectibleFeeLine(
            $courseChange,$uuid,$sourceId,$total,$lines);
        if ($feeAnchor!==null) {
            TransitionalCourseChangeCollectionEvidence::assertFeeExistingReceipts($db,$courseChange);
        } else {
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
        }

        $balance = $db->prepare(
            "SELECT pt.TIPUS_MOVIMENT, pa.IMPORT_ASSIGNAT
             FROM payment_allocation pa
             JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ? AND pt.ESTAT = 'CONFIRMED'
             FOR UPDATE"
        );
        $balance->execute([$uuid]);
        $allocated = 0;
        foreach ($balance->fetchAll(\PDO::FETCH_ASSOC) as $payment) {
            $type = (string) $payment['TIPUS_MOVIMENT'];
            if (!in_array($type, ['CHARGE', 'COMPENSATION', 'REFUND'], true)) {
                throw SifException::conflict('Preissued invoice has unresolved payment movement');
            }
            $amount = $this->cents($payment['IMPORT_ASSIGNAT'], 'preissued allocation');
            $allocated += $type === 'REFUND' ? -$amount : $amount;
        }
        if ($feeAnchor!==null) $allocated=TransitionalCourseChangeCollectionEvidence::invoicePaid(
            $courseChange,$uuid,$allocated,$total);
        if($courseChange===null&&$allocated===$total&&$requestedCents>0&&PartialInvoiceLinkRemainder::forClaim($db,$sourceId,$requestedCents)!==null)return;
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
        if ((string) ($existing['STATUS'] ?? '') !== 'PENDING') {
            throw SifException::conflict('Previous course checkout intent is not pending');
        }
        if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder) !== 1) {
            throw SifException::conflict('Previous course checkout bank order is invalid');
        }
        // Classify the existing deadline, without interpreting a local expiry
        // or missing callback as evidence that the bank did not charge.
        $state = $this->utcExpiryState(trim((string) ($existing['EXPIRES_AT'] ?? '')));
        if ($state !== 'VALID') {
            throw SifException::conflict(match ($state) {
                'MISSING' => 'Previous course checkout intent has no UTC deadline',
                'INVALID' => 'Previous course checkout intent has an invalid UTC deadline',
                'EXPIRED' => 'Previous course checkout intent has expired; bank verification required',
            });
        }
    }

    /** Never let DateTime silently normalize invalid calendar dates. */
    private function futureUtcExpiry(string $raw): bool
    {
        return $this->utcExpiryState($raw) === 'VALID';
    }

    private function utcExpiryState(string $raw): string
    {
        if ($raw === '') {
            return 'MISSING';
        }
        $utc = new \DateTimeZone('UTC');
        $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw, $utc);
        if (!$expiry instanceof \DateTimeImmutable || $expiry->format('Y-m-d H:i:s') !== $raw) {
            return 'INVALID';
        }
        return $expiry > new \DateTimeImmutable('now', $utc) ? 'VALID' : 'EXPIRED';
    }

    /**
     * UC-112: only an explicit historical SQL NULL may omit an expiry.
     * Missing, empty or malformed values cannot silently become legacy NULL.
     * The PAY checkout wrapper remains stricter: it requires a bounded TTL.
     */
    private function assertSpecializedReuseExpiry(array $intent): void
    {
        if (!array_key_exists('EXPIRES_AT', $intent)) {
            throw SifException::conflict('Stored course bank intent has no expiry field');
        }
        $expiry = $intent['EXPIRES_AT'];
        if ($expiry === null) {
            return;
        }
        if (!is_string($expiry) || !$this->futureUtcExpiry($expiry)) {
            throw SifException::conflict(
                'Stored course bank intent expired or has an invalid UTC deadline'
            );
        }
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

        // UC-112: apply the canonical five-source bank-custody guard before
        // either specialized CURS/USOC idempotent checkout response.
        $this->intents->assertNoBankEvidenceForCourseReuse($db, $intent);

        $this->assertSpecializedReuseExpiry($intent);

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
        if ($this->usocPrices === null
            || $this->usocPayloads === null
            || $this->usocCommercialStager === null
        ) {
            throw SifException::conflict('USOC checkout staging is not configured');
        }

        $price = $this->usocPrices->resolve($legacyDb, $context);
        $studentCents = $this->cents($price['student_amount'], 'USOC student amount');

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

        $ownsTransaction = !$sifDb->inTransaction();
        if ($ownsTransaction) {
            $sifDb->beginTransaction();
        }

        try {
            $id=(int)$inscription['ID'];
            $claims=$this->beforePaymentCoverage->findClaims($sifDb,[['source_type'=>'INSCRIPCIO','source_id'=>$id,'relation_type'=>'ORIGIN']]);
            if(getenv('SIF_ENV')==='development'&&ManualLinkedRuntime::fenceEnabled()&&count($claims)===1
                &&($targets=\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($sifDb,$claims[0]['UUID_FACTURA']))!==null){
                $uuid=$claims[0]['UUID_FACTURA'];
                $members=Uc004MultilinePaymentOwner::memberIds($targets);
                if(!in_array($id,$members,true))throw SifException::conflict('UC004 USOC claim does not contain its student member');
                SensitiveDiscountPaymentFence::lockAndAssertIds($sifDb,$members);
                foreach($members as $member)TransitionalProjectionIngress::assertNoForeignOwner($sifDb,$member);
                $account=(new \Prisma\Sif\Repository\Uc004MultilineEconomicJournal())->account($sifDb,$uuid);
                if($account['targets']!==$targets)throw SifException::conflict('UC004 USOC member topology changed');
                $snapshot['payment']=['idpag'=>$idpag,'amount'=>$this->amount($requestedCents),'contract_total'=>$price['student_amount'],
                    'paid_before'=>$this->amount($paidCents),'before_payment_invoice_uuid'=>$uuid,'uc004_student_collection'=>'V7'];
                if($studentCents!==1000||$pendingCents!==$studentCents-$paidCents||$requestedCents>$pendingCents
                    ||ManualUsocStudentInstallment::familyExists($sifDb,$id,$idpag))
                    throw SifException::conflict('UC004 USOC card quota requires exact independent outstanding balance');
                Uc004MultilineUsocQuota::assertCardBinding($sifDb,$account,$id,$snapshot);
                Uc004MultilineMemberAccount::assertMember($sifDb,$account,$id,$idpag,$studentCents,$paidCents);
                $replaced=RedsysLocalCheckoutRetry::supersedeDirectStudent($sifDb,$id,$idpag,($input['fresh_checkout']??false)===true);
                foreach($replaced as $old)if($dsOrder===$old['DS_ORDER'])$dsOrder=$this->orders->generate();
                Uc004MultilineWebProjection::assertCurrentStudent($sifDb,$legacyDb,$account,$id,$idpag,$paidCents,$dsOrder,$snapshot);
                $this->assertRetiredEnrollmentOrdersStillUnpaid($sifDb,$idpag,$id);
                $existing=$this->intentRecords->findByDsOrder($sifDb,$dsOrder,true);
                $this->assertNoCompetingUnnotifiedCourseIntent($sifDb,$idpag,$id,'USOC_ALUMNE',$existing['UUID_INTENT']??null);
                $result=$this->intents->create($sifDb,['ds_order'=>$dsOrder,'idpag'=>$idpag,'source_type'=>'USOC_ALUMNE',
                    'source_id'=>(string)$id,'expected_amount'=>$snapshot['payment']['amount'],'currency'=>'EUR','terminal'=>$terminal,
                    'snapshot'=>$snapshot,'created_by'=>trim((string)($input['created_by']??'pay-prisma-cat')),
                    'expires_at'=>$input['expires_at']??null]);
                if($ownsTransaction)$sifDb->commit();
                return $result+['idpag'=>$idpag,'source_id'=>$id,'amount'=>$snapshot['payment']['amount'],
                    'pending_before'=>$this->amount($pendingCents),'entity_amount'=>$price['entity_amount'],'base_amount'=>$price['base_amount'],
                    'billing'=>$snapshot['confirmed_billing'],'currency'=>'EUR','terminal'=>$terminal];
            }
            $this->lockAndAssertUnclaimed($sifDb, (int) $inscription['ID']);
            $superseded=RedsysLocalCheckoutRetry::scope($sifDb,'USOC_ALUMNE',(int)$inscription['ID'],$idpag,freshCheckout:($input['fresh_checkout']??false)===true);
            foreach($superseded as $old)if($dsOrder===$old['DS_ORDER'])$dsOrder=$this->orders->generate();
            // The same enrollment may have prior CURS or USOC_ALUMNE orders.
            // Any late signed receipt on a bank-verified retirement blocks
            // this USOC checkout, even with a newly staged commercial UUID.
            $this->assertRetiredEnrollmentOrdersStillUnpaid(
                $sifDb, $idpag, (int) $inscription['ID']
            );
            (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable(
                $sifDb, (int) $inscription['ID'], $idpag
            );
            $id=(int)$inscription['ID'];
            $installment=$fractional||$paidCents>0||$requestedCents!==$pendingCents
                ||ManualUsocStudentInstallment::familyExists($sifDb,$id,$idpag);
            if($installment){
                if(!ManualUsocStudentInstallment::cardEnabled()||$studentCents!==1000)
                    throw SifException::conflict('USOC partial student checkout unavailable');
                SensitiveDiscountPaymentFence::lockAndAssertIds($sifDb,[$id]);
                TransitionalProjectionIngress::assertNoForeignOwner($sifDb,$id);
                (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sifDb,[$id]);
                $observed=ManualUsocStudentInstallment::observe($sifDb,$legacyDb,$id,true,$dsOrder);
                $ledger=$observed['ledger'];
                if($observed['snapshot']['payment']['idpag']!==$idpag
                    ||$this->canonicalJson($observed['snapshot']['usoc'])!==$this->canonicalJson($snapshot['usoc'])
                    ||$this->cents($ledger['paid'],'student paid')!==$paidCents
                    ||$this->cents($ledger['pending'],'student pending')!==$pendingCents)
                    throw SifException::conflict('USOC student balance changed; restart checkout');
                $snapshot['payment']['amount']=$this->amount($requestedCents);
                $snapshot['student_installment']=['version'=>'UC019A_V1','before_cents'=>$paidCents,
                    'ledger_hash'=>ManualUsocStudentInstallment::fingerprint($ledger)];
                $payload=$this->usocPayloads->buildCardStudentInstallment($snapshot);
                $recipient=\Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository::billingIdentity($payload['billing']);
                if(($ledger['recipient']!==null&&$ledger['recipient']!==$recipient)
                    ||(isset($ledger['pending_card'])&&($ledger['pending_card']['recipient']!==$recipient
                        ||$ledger['pending_card']['amount']!==$requestedCents))
                    ||(isset($ledger['retired_card'])&&$ledger['retired_card']['recipient']!==$recipient))
                    throw SifException::conflict('USOC student payer or pending fraction changed');
                $payload=$this->usocCommercialStager->stageCardStudentInstallment($sifDb,$snapshot,$payload,$paidCents,ManualUsocStudentInstallment::nextAttempt($ledger));
            }else{
                if($studentCents!==$pendingCents||$studentCents!==$requestedCents)
                    throw SifException::conflict('USOC authorised student amount differs from pending checkout');
                (new UsocIntentSnapshotValidator())->validateFrozenForEmission($snapshot);
                $payload=$this->usocCommercialStager->stageStudent($sifDb,$snapshot,$this->usocPayloads->buildStudentPayload($snapshot));
            }
            $chargeAmount=$snapshot['payment']['amount'];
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
            (new LateDiscountPendingReviewFence())->assertReady(
                $sifDb, (string) $operation['UUID_OPERATION']
            );
            (new LateDiscountPendingReviewFence())->assertEnrollmentReady(
                $sifDb, (int) $inscription['ID']
            );
            // A confirmed USOC receipt can exist while its fiscal invoice is
            // still in REVIEW. An empty UUID_FACTURA is not proof of no charge.
            $this->assertUsocCommercialUnsettled($operation);
            if ((string) ($operation['STATUS'] ?? '') === 'READY_FOR_PAYMENT') {
                // A syntactically payable state is not proof of an unpaid
                // retired bank order. Require the immutable bank-verification
                // ledger and recheck EVERY retired DS_ORDER before renewal.
                $this->assertVerifiedIndividualRetirementStillUnpaid(
                    $sifDb, $operation, $idpag, (int) $inscription['ID'], 'USOC_ALUMNE'
                );
            }

            $snapshot['operation'] = [
                'uuid' => $uuidOperation,
                'line_uuid' => $uuidLine,
            ];

            $existingIntentUuid = trim((string) ($operation['UUID_INTENT'] ?? ''));
            $this->assertNoCompetingUnnotifiedCourseIntent(
                $sifDb, $idpag, (int) $inscription['ID'],
                'USOC_ALUMNE', $existingIntentUuid === '' ? null : $existingIntentUuid
            );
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
                    $chargeAmount,
                    $terminal,
                    $snapshot
                );

                if ($ownsTransaction) {
                    $sifDb->commit();
                }

                return $result + [
                    'uuid_operation' => $uuidOperation,
                    'uuid_operation_line' => $uuidLine,
                    'idpag' => $idpag,
                    'source_id' => (int) $inscription['ID'],
                    'amount' => $chargeAmount,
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
                'expected_amount' => $chargeAmount,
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
                $sifDb->commit();
            }

            return $result + [
                'uuid_operation' => $uuidOperation,
                'uuid_operation_line' => $uuidLine,
                'idpag' => $idpag,
                'source_id' => (int) $inscription['ID'],
                'amount' => $chargeAmount,
                'entity_amount' => $price['entity_amount'],
                'base_amount' => $price['base_amount'],
                'billing' => $payload['billing'],
                'currency' => 'EUR',
                'terminal' => $terminal,
            ];
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $sifDb->inTransaction()) {
                $sifDb->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * UC-112: do not reissue a USOC student bank checkout after any
     * confirmed commercial payment or invoice, including invoice REVIEW.
     * This is checked under the existing operation FOR UPDATE transaction.
     */
    private function assertUsocCommercialUnsettled(array $operation): void
    {
        if (trim((string) ($operation['UUID_FACTURA'] ?? '')) !== ''
            || trim((string) ($operation['UUID_PAYMENT'] ?? '')) !== '') {
            throw SifException::conflict(
                'USOC student obligation already paid or invoiced; reconcile before retry'
            );
        }

        // New USOC staging uses READY_FOR_INVOICE. A bank-verified retired
        // attempt is reset to READY_FOR_PAYMENT. Only INTENT_CREATED may
        // still refer to an active saved Redsys intent. REVIEW, terminal
        // states or a mismatched pointer must never restart checkout.
        $status = (string) ($operation['STATUS'] ?? '');
        $intentUuid = trim((string) ($operation['UUID_INTENT'] ?? ''));
        if (!in_array($status, [
            'READY_FOR_INVOICE', 'READY_FOR_PAYMENT', 'INTENT_CREATED',
        ], true)
            || ($status === 'INTENT_CREATED' && $intentUuid === '')
            || ($status !== 'INTENT_CREATED' && $intentUuid !== '')) {
            throw SifException::conflict(
                'USOC commercial state and intent pointer require reconciliation'
            );
        }
    }

    /**
     * The public create() entrypoint does not run the PAY named-lock query.
     * Do not create a competing DS_ORDER while another CURS/USOC intent for
     * the same enrollment remains unnotified and not verified-retired.
     *
     * Keep the exact enrollment transaction/lock held by the caller. A
     * confirmed historic receipt with a legacy notification is not an
     * unresolved order here: it is reconciled by the SIF balance/fiscal
     * checks, preserving legitimate later installments. A same-UUID PENDING
     * replay continues to the stricter five-source bank custody verifier.
     */
    private function assertNoCompetingUnnotifiedCourseIntent(
        \PDO $db,
        int $idpag,
        int $inscriptionId,
        string $expectedSourceType,
        ?string $linkedIntentUuid
    ): void {
        $this->intents->assertNoCompetingUnnotifiedCourseIntent(
            $db, $idpag, $inscriptionId, $expectedSourceType, $linkedIntentUuid
        );
    }

    /**
     * Audit every retired CURS/USOC bank order for this enrollment, even
     * if a commercial price change creates a different operation UUID.
     * The source lock + canonical enrollment row must already be held.
     *
     * Select via the indexed (SOURCE_TYPE, SOURCE_ID) intent scope and
     * the immutable retirement's UUID_INTENT PK. Never scan and lock the
     * full retirement ledger or infer bank clearance from a missing row.
     */
    private function assertRetiredEnrollmentOrdersStillUnpaid(
        \PDO $db,
        int $idpag,
        int $inscriptionId
    ): void {
        $this->intents->assertRetiredEnrollmentOrdersStillUnpaid($db, $idpag, $inscriptionId);
    }

    private function assertVerifiedIndividualRetirementStillUnpaid(
        \PDO $db,
        array $operation,
        int $idpag,
        int $inscriptionId,
        string $sourceType
    ): void {
        $this->intents->assertIndividualCheckoutRenewal(
            $db, $operation, $idpag, $inscriptionId, $sourceType
        );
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

        // UC-112: apply the canonical five-source bank-custody guard before
        // either specialized CURS/USOC idempotent checkout response.
        $this->intents->assertNoBankEvidenceForCourseReuse($db, $intent);

        $this->assertSpecializedReuseExpiry($intent);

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
        // Persisted enrollment IDs and signed PAY IDs must be canonical.
        // Never fold bool/float/whitespace/zero padding/overflow into an ID.
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (!is_string($value) || preg_match('/^[1-9][0-9]*$/D', $value) !== 1) {
            throw SifException::validation("Invalid {$label}");
        }
        $max = (string) PHP_INT_MAX;
        if (strlen($value) > strlen($max)
            || (strlen($value) === strlen($max) && strcmp($value, $max) > 0)) {
            throw SifException::validation("Invalid {$label}: integer overflow");
        }
        return (int) $value;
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
}




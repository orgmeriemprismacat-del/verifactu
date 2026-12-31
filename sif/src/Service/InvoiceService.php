<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\PayloadIdempotencyValidatorInterface;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\CommercialCourseInvoiceCoverageRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentRedsysGuardRepository;

use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository;
use Prisma\Sif\Repository\SharedReceiptFundCoverageRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;


final class InvoiceService
{
    private bool $operationalEventsExplicitlyProvided = false;
    private EnrollmentPaymentFlowLockRepository $paymentFlowLocks;
    private InvoiceBeforePaymentRedsysGuardRepository $beforePaymentRedsysGuard;
    private ?PaymentActionGateway $paymentAuditGateway = null;
    private ?array $paymentAuditContext = null;


    public function __construct(
        private TransactionRunner $transactions,
        private InvoicePayloadValidator $validator,
        private FiscalSequenceRepository $sequences,
        private InvoiceRepository $invoices,
        private ?PaymentPayloadValidator $paymentValidator = null,
        private ?PaymentRepository $payments = null,
        private ?PayloadIdempotencyValidatorInterface $idempotency = null,
        private ?InvoiceBeforePaymentCoverageRepository $beforePaymentCoverage = null,
        private ?OperationalEventRepository $operationalEvents = null,
        private ?SifAuditEventRepository $auditEvents = null,
        private ?CommercialOperationRepository $commercialOperations = null,
        private ?AeatFiscalMapper $aeatFiscalMapper = null,
        private ?FiscalYearResolver $fiscalYears = null,
        private ?CommercialCourseInvoiceCoverageRepository $courseInvoiceCoverage = null,
        private ?DocumentJobRepository $documentJobs = null,
        private ?string $documentGeneratorVersion = null,
        ?PaymentActionGateway $paymentAuditGateway = null,
        ?array $paymentAuditContext = null
    ) {
        $this->paymentAuditGateway = $paymentAuditGateway;
        $this->paymentAuditContext = $paymentAuditContext;
        $this->operationalEventsExplicitlyProvided = $this->operationalEvents !== null;
        $this->idempotency ??= new PayloadIdempotencyValidator();
        $this->operationalEvents ??= new OperationalEventRepository(new UuidGenerator());
        $this->auditEvents ??= new SifAuditEventRepository(new UuidGenerator());
        $this->commercialOperations ??= new CommercialOperationRepository();
        $this->fiscalYears ??= new FiscalYearResolver();
        $this->paymentFlowLocks = new EnrollmentPaymentFlowLockRepository();
        $this->beforePaymentRedsysGuard = new InvoiceBeforePaymentRedsysGuardRepository();

        $this->documentJobs ??= new DocumentJobRepository();
        $this->documentGeneratorVersion = trim((string) (
            $this->documentGeneratorVersion ?? (getenv('SIF_DOCUMENT_GENERATOR_VERSION') ?: 'uc004-fiscal-pdf-v1')
        ));
        if ($this->documentGeneratorVersion === '' || strlen($this->documentGeneratorVersion) > 80) {
            throw new \RuntimeException('Invoice PDF generator version is not configured');
        }

        // BC only: legacy mapper constructor argument is retained but never used.
        // AEAT mappings are produced by FiscalSnapshotFactory/RegistrationSnapshot.
    }

    public function issueInvoice(array $payload, ?callable $beforeCommit = null, ?Uc004MultilineInitialIssue $initialOwner=null): array
    {
        if ($this->paymentAuditGateway !== null && isset($payload['payment'])) {
            if ($this->paymentAuditContext === null) {
                throw new \LogicException('Invoice payment audit context is required');
            }
            return $this->paymentAuditGateway->runWithCommitHook($this->paymentAuditContext,
                fn (callable $complete): array => $this->issueInvoiceCommand($payload,
                    static function (\PDO $db, array $result) use ($complete, $beforeCommit): void {
                        if ($beforeCommit !== null) { $beforeCommit($db, $result); }
                        $complete($db, $result);
                    },$initialOwner));
        }
        return $this->issueInvoiceCommand($payload, $beforeCommit,$initialOwner);
    }

    private function issueInvoiceCommand(array $payload, ?callable $beforeCommit, ?Uc004MultilineInitialIssue $initialOwner=null): array
    {
        Fac044UsocStudentTransfer::assertIssue($payload);
        Uc004MultilineModel::assertIssueSupported($payload,$initialOwner);
        if(ManualUsocStudentInstallment::isKey($payload['idempotency_key']??null))
            throw SifException::conflict('USOC installment requires its atomic native terminal');
        // UC-069: the central UC-004 issuer must not be bypassed by a direct
        // caller. The recorder/gate belongs to PR944; fail closed until that
        // dependency is installed. Other invoice families keep their contract.
        if ($this->requiresBeforePaymentCoverage($payload)) {
            $environment = (string) (getenv('SIF_ENV') ?: '');
            if (class_exists(InvoiceBeforePaymentFiscalConsentGate::class)
                && method_exists(InvoiceBeforePaymentFiscalConsentGate::class, 'wrapForIssuer')) {
                $beforeCommit = InvoiceBeforePaymentFiscalConsentGate::wrapForIssuer(
                    $payload, $beforeCommit, $environment
                );
            } elseif (!self::allowsMissingUc004GateForSyntheticCli($environment, PHP_SAPI)) {
                throw SifException::forbidden('UC069 fiscal confirmation dependency is not installed');
            }
        }

        if($initialOwner!==null){
            if(!$this->requiresBeforePaymentCoverage($payload)||($payload['uc004_context']['line_schema']??null)!==Uc004MultilineModel::SCHEMA||$beforeCommit===null)
                throw SifException::conflict('UC004 initial owner requires the native fiscal consent route');
            $writer=$beforeCommit;
            $acceptedPayload=$payload;
            $beforeCommit=static function(\PDO $db,array $invoice)use($writer,$initialOwner,$acceptedPayload):void{
                $writer($db,$invoice);
                $initialOwner->bind($db,$invoice,$acceptedPayload,(string)$acceptedPayload['created_by']);
            };
        }

        // A shared installment carries NET commercial links that the legacy
        // graph writer cannot yet persist per positive product/discount pair.
        // Never silently ignore those links and issue a fiscally incorrect F1.
        if (array_key_exists('net_line_links', $payload)) {
            throw SifException::conflict(
                'Shared installment needs explicit atomic net commercial line linkage; legacy invoice issue blocked'
            );
        }
        if (isset($payload['course_receipt_existing_allocations'])) {
            throw SifException::validation('Mixed course receipt requires the explicit course installment issuer');
        }
        $payload = $this->validator->validate($payload);

        if ($this->requiresBeforePaymentCoverage($payload) && $this->beforePaymentCoverage === null) {
            throw new \RuntimeException(
                'Invoice-before-payment payload requires the UC-004 coverage repository.'
            );
        }

        if ($this->requiresBeforePaymentCoverage($payload) && !$this->operationalEventsExplicitlyProvided) {
            throw new \RuntimeException(
                'Invoice-before-payment payload requires the UC-004 operational audit repository.'
            );
        }

        try {
            return $this->createOrReuseInvoice($payload, $beforeCommit,false,$initialOwner);
        } catch (\PDOException $exception) {
            if (!$this->isDuplicateKeyException($exception)) {
                throw $exception;
            }

            if ($this->isBeforePaymentCoverageConflict($exception)) {
                throw SifException::conflict(
                    'One or more INSCRIPCIO origins are already claimed by another invoice-before-payment operation'
                );
            }

            if($initialOwner!==null)throw $exception; // direct recovery verifies the committed UC069 snapshot
            return $this->reuseInvoiceAfterDuplicateKey($payload, $beforeCommit);
        }
    }

    /**
     * Opt-in SIF-only path for one confirmed COURSE receipt requiring a new
     * partial F1. The verified receipt may also collect existing invoices;
     * its full charge, all allocations and fiscal coverage commit together.
     * The course coverage repository recomputes the allocation plan under locks.
     */
    public function issueCourseInstallmentInvoice(
        array $payload,
        ?callable $beforeCommit = null,
        array $existingInvoiceAllocations = []
    ): array {
        if ($existingInvoiceAllocations !== []) {
            $payload['course_receipt_existing_allocations'] = $existingInvoiceAllocations;
        }
        if ($this->courseInvoiceCoverage === null) {
            throw new \RuntimeException('Course installment coverage migration and repository are required');
        }

        $payload = $this->validator->validate($payload);
        $payment = $payload['payment'] ?? null;
        if (!is_array($payment)
            || strtoupper(trim((string) ($payment['movement_type'] ?? 'CHARGE'))) !== 'CHARGE'
            || !is_string($payment['amount'] ?? null)
            || !is_string($payload['totals']['total'] ?? null)
            || !preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D', $payment['amount'])
            || !preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D', $payload['totals']['total'])
            || $this->exactMoneyCents($payment['amount'])
                !== $this->exactMoneyCents($payload['totals']['total'])
                    + $this->existingCourseAllocationCents($existingInvoiceAllocations)
            || trim((string) ($payment['ds_order'] ?? $payment['reference'] ?? '')) === '') {
            throw SifException::validation(
                'Course receipt must equal new invoice plus existing invoice allocations'
            );
        }
        if ($this->paymentValidator === null || $this->payments === null) {
            throw new \RuntimeException('Course installment requires atomic payment dependencies');
        }

        try {
            return $this->createOrReuseInvoice($payload, $beforeCommit, true);
        } catch (\PDOException $exception) {
            if (!$this->isDuplicateKeyException($exception)) {
                throw $exception;
            }
            return $this->reuseInvoiceAfterDuplicateKey($payload, $beforeCommit, true);
        }
    }


    /**
     * One independently reserved PACK/GRUP payment for a confirmed fiscal
     * recipient. Reuses the central fiscal/payment repositories and commits
     * invoices, net links, CHARGE, fund ownership and outbox atomically.
     */
    public function settleRecipientScopedConfirmedReceipt(
        string $uuidOperation,
        string $dsOrder,
        ?callable $beforeCommit = null
    ): array {
        if ($this->paymentValidator === null || $this->payments === null) {
            throw new \RuntimeException('Recipient settlement requires atomic payment dependencies');
        }
        return (new RecipientScopedReceiptSettlementService(
            $this->transactions, $this->validator, $this->sequences, $this->invoices,
            $this->paymentValidator, $this->payments, $this->commercialOperations, $this->fiscalYears,
            function (\PDO $db, array $payload, array $result): void {
                $audit = $this->withStatusProjection($db, $result);
                $audit = $this->withPdfJob($db, $audit);
                $this->appendIssueAudit($db, $payload, $audit, false);
                $result['document_status'] = $audit['document_status'];
                $result['document_job'] = $audit['document_job'];
            },
            function (\PDO $db, array $result): array {
                $jobs = [];
                foreach ($result['invoice_allocations'] as $allocation) {
                    $job = $this->withPdfJob($db, [
                        'uuid_factura' => $allocation['uuid_factura'],
                        'idempotency_reused' => (bool) $result['idempotency_reused'],
                    ]);
                    $jobs[] = ['uuid_factura' => $allocation['uuid_factura']] + $job;
                }
                return $jobs;
            }
        ))->settle($uuidOperation, $dsOrder, $beforeCommit);
    }

    /**
     * ONE atomic, opt-in settlement of an authenticated PACK/GRUP Redsys
     * receipt. This method owns the transaction and its only COMMIT.
     *
     * The ownership resolver MUST read a SIF-frozen, authenticated channel
     * source inside the locked transaction (PAY checkout declaration or
     * independently verified legacy/transfer evidence). It must return:
     *   ['payer'=>['type'=>'PERSON|ENTITY','ref'=>'...'],
     *    'owners'=>[ID_INSC=>['type','ref','ownership_basis','evidence_ref']]]
     * A PAY_CHECKOUT_DECLARED provenance is operational payer information,
     * NOT bank/provider verification. Never infer a payer from the fiscal
     * recipient or silently treat a browser field as verified evidence.
     *
     * There is deliberately no nested issueInvoice()/registerPayment() call.
     */
    public function settleSharedConfirmedReceipt(
        string $uuidOperation,
        string $dsOrder,
        array $trustedBilling,
        callable $verifiedOwnershipResolver,
        string $fiscalTiming = 'ON_RECEIPT',
        ?callable $onSettledInTransaction = null
    ): array {
        $settlementEnvironment = strtoupper(trim((string) (getenv('SIF_ENV') ?: '')));
        if (!in_array($settlementEnvironment, ['DEV', 'DEVELOPMENT', 'TEST', 'TESTING', 'PREPRODUCTION'], true)) {
            throw SifException::conflict(
                'Shared PACK/GRUP atomic issuance is not authorized in this fiscal environment'
            );
        }
        if ($this->payments === null || $this->paymentValidator === null
            || !in_array($fiscalTiming, ['ON_RECEIPT', 'PREINVOICE_REQUIRED'], true)
            || trim($uuidOperation) === '' || trim($dsOrder) === '') {
            throw SifException::validation('Shared receipt is missing atomic fiscal dependencies');
        }

        return $this->transactions->run(function (\PDO $db) use (
            $uuidOperation, $dsOrder, $trustedBilling,
            $verifiedOwnershipResolver, $fiscalTiming, $onSettledInTransaction
        ): array {
            (new SharedReceiptRuntimePolicy())->assertDevelopmentDatabase($db);
            // Strictly validate the Redsys signature, approved response and
            // frozen intent EVEN during replay. Untrusted callbacks never
            // cause fiscal or economic writes.
            $notification = (new RedsysNotificationRepository())->findByDsOrder($db, $dsOrder, true);
            $intent = (new RedsysPaymentIntentRepository())->findByDsOrder($db, $dsOrder, true);
            $response = trim((string) ($notification['RESPONSE_CODE'] ?? ''));
            if (!is_array($notification) || !is_array($intent)
                || (string) ($notification['STATUS'] ?? '') !== 'VALIDATED'
                || (int) ($notification['SIGNATURE_VALID'] ?? 0) !== 1
                || !preg_match('/^[0-9]{1,4}$/D', $response)
                || (int) $response >= 100
                || !in_array((string) ($intent['SOURCE_TYPE'] ?? ''), ['PACK', 'GRUP'], true)
                || (int) ($intent['IDPAG'] ?? 0) <= 0
                || (int) ($intent['IDPAG'] ?? 0) !== (int) ($notification['IDPAG'] ?? 0)
                || (string) ($intent['CURRENCY'] ?? '') !== 'EUR'
                || $this->sharedCents($notification['IMPORT'] ?? null)
                    !== $this->sharedCents($intent['EXPECTED_AMOUNT'] ?? null)) {
                throw SifException::conflict('Shared payment lacks an approved matching signed Redsys intent');
            }
            $idpag = (int) $intent['IDPAG'];
            if ((string) $intent['SOURCE_TYPE'] === 'GRUP') {
                // A callback signed before takeover is evidence, not a new CHARGE.
                (new GroupSchoolPayerTakeoverGuard())
                    ->assertOriginalGroupReceiptReplayOnly($db, $idpag, $dsOrder);
            }
            $receiptAmount = (string) $notification['IMPORT'];
            $currency = trim((string) ($notification['CURRENCY_CODE'] ?? ''));
            $terminal = trim((string) ($notification['TERMINAL'] ?? ''));
            $intentSnapshot = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
            if (($currency !== '' && $currency !== '978')
                || ($terminal !== ''
                    && $terminal !== (string) ($intent['TERMINAL'] ?? ''))
                || !is_array($intentSnapshot)
                || !is_array($intentSnapshot['operation'] ?? null)
                || !is_array($intentSnapshot['payment'] ?? null)
                || strtolower((string) ($intentSnapshot['operation']['uuid'] ?? ''))
                    !== strtolower(trim($uuidOperation))
                || (int) ($intentSnapshot['payment']['idpag'] ?? 0) !== $idpag
                || $this->sharedCents($intentSnapshot['payment']['amount'] ?? null)
                    !== $this->sharedCents($receiptAmount)) {
                throw SifException::conflict(
                    'Shared Redsys replay/receipt is not bound to its signed commercial operation'
                );
            }
            // The worker may have reconstructed a legacy payload before
            // locking this intent. Never permit a stale or substituted fiscal
            // recipient to enter the atomic settlement after confirmation.
            if (array_key_exists('confirmed_billing', $intentSnapshot)
                && (!is_array($intentSnapshot['confirmed_billing'])
                    || $trustedBilling !== $intentSnapshot['confirmed_billing'])) {
                throw SifException::conflict(
                    'Shared fiscal recipient differs from the locked PAY confirmation'
                );
            }
            $existingStmt = $db->prepare(
                'SELECT UUID_PAYMENT, IMPORT, DS_ORDER, IDPAG, PROVIDER_REF,
                        METODE, SOURCE_CHANNEL, TIPUS_MOVIMENT, ESTAT
                 FROM payment_transaction WHERE DS_ORDER = ? FOR UPDATE'
            );
            $existingStmt->execute([$dsOrder]);
            $existing = $existingStmt->fetchAll(\PDO::FETCH_ASSOC);
            if (count($existing) > 1) {
                throw SifException::conflict('One DS_ORDER has multiple confirmed CHARGEs');
            }
            if ($existing !== []) {
                $payment = $existing[0];
                if ((string) $payment['METODE'] !== 'REDSYS'
                    || (string) $payment['SOURCE_CHANNEL'] !== 'REDSYS'
                    || (string) $payment['TIPUS_MOVIMENT'] !== 'CHARGE'
                    || (string) $payment['ESTAT'] !== 'CONFIRMED'
                    || (int) $payment['IDPAG'] !== $idpag
                    || (string) $payment['PROVIDER_REF'] !== $dsOrder
                    || $this->sharedCents($payment['IMPORT'])
                        !== $this->sharedCents($receiptAmount)) {
                    throw SifException::conflict('Redsys receipt replay does not match the stored CHARGE');
                }
                $uuidPayment = (string) $payment['UUID_PAYMENT'];
                (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db, $uuidPayment);
                $proof = $db->prepare(
                    "SELECT COUNT(*) FROM enrollment_fund_movement m
                     LEFT JOIN shared_receipt_fund_ownership o
                        ON o.UUID_MOVEMENT = m.UUID_MOVEMENT
                       AND o.UUID_PAYMENT = m.UUID_PAYMENT
                     WHERE m.UUID_PAYMENT = ?
                       AND m.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
                       AND (o.UUID_MOVEMENT IS NULL OR o.SOURCE_TYPE <> ?)"
                );
                $proof->execute([$uuidPayment, (string) $intent['SOURCE_TYPE']]);
                if ((int) $proof->fetchColumn() > 0) {
                    throw SifException::conflict('Shared receipt replay lacks immutable original fund ownership');
                }
                // Ownership rows may exist yet refer to a different payer or
                // different checkout receipt. Re-read original, locked fund
                // evidence without mutating an already confirmed CHARGE.
                (new SharedReceiptCheckoutPayerResolver())->assertReplayEvidence(
                    $db, $intent, $uuidOperation, $dsOrder,
                    $uuidPayment, $receiptAmount
                );
                $allocations = [];
                foreach ($this->payments->findAllocations($db, $uuidPayment) as $row) {
                    $allocations[] = [
                        'uuid_factura' => strtolower((string) $row['UUID_FACTURA']),
                        'amount' => (string) $row['IMPORT_ASSIGNAT'],
                    ];
                }
                $family = (new \Prisma\Sif\Repository\SharedCommercialInvoiceCoverageRepository())
                    ->lockCoverage($db, $uuidOperation);
                if ($family['source_type'] !== (string) $intent['SOURCE_TYPE']) {
                    throw SifException::conflict('Replayed payment belongs to another commercial source');
                }
                $known = [];
                foreach ($family['issued_coverage'] as $coveredInvoice) {
                    $known[strtolower((string) $coveredInvoice['uuid_factura'])] = true;
                }
                foreach ($allocations as $allocation) {
                    if (!isset($known[$allocation['uuid_factura']])) {
                        throw SifException::conflict('Replayed payment has a foreign invoice allocation');
                    }
                }
                $newKey = 'SIF|ISSUE|IDPAG:' . $idpag
                    . '|RECEIPT:' . hash('sha256', $dsOrder);
                $newInvoice = $this->invoices->findByIdempotencyKey($db, $newKey, true);
                $newUuid = $newInvoice['UUID_FACTURA'] ?? null;
                if ($newUuid !== null && !in_array(strtolower((string) $newUuid),
                    array_column($allocations, 'uuid_factura'), true)) {
                    throw SifException::conflict('Shared replay invoice is not paid by its original receipt');
                }
                $result = [
                    'ok' => true, 'idempotency_reused' => true,
                    'uuid_payment' => $uuidPayment,
                    'invoice_allocations' => $allocations,
                    'new_invoice_uuid' => $newUuid,
                ];
                if ($onSettledInTransaction !== null) {
                    // Idempotent replay repairs legacy omissions without a new CHARGE.
                    $result['notification_outbox'] = $onSettledInTransaction($db, $result);
                }
                return $result;
            }

            // A first callback may have been VALIDATED before a concurrent
            // revoke/change marked the intent REVIEW. Do not post new money
            // just because a queued worker still holds the signed DS_ORDER.
            // The already-committed CHARGE replay above remains immutable.
            (new SharedReceiptFirstSettlementIntentGate())->assertPending($intent);

            $route = (new SharedSifReceiptRoutePreparationService())->prepare(
                $db, $uuidOperation, $dsOrder, $fiscalTiming
            );
            if (($route['source_type'] ?? null) !== $intent['SOURCE_TYPE']
                || (int) ($route['idpag'] ?? 0) !== $idpag) {
                throw SifException::conflict('Frozen shared obligation differs from signed intent');
            }

            $newInvoiceUuid = null;
            $newInvoice = null;
            $paidBefore = [];
            $allFiscalFamily = [];
            foreach ($route['invoice_allocations'] as $allocation) {
                // Filled using the LOCKED fiscal coverage, not the current
                // partial payment plan (which may omit an already paid invoice).
                if (!is_array($allocation)) {
                    throw SifException::conflict('Invalid previous invoice assignment');
                }
            }
            $allPrior = (new \Prisma\Sif\Repository\SharedCommercialInvoiceCoverageRepository())
                ->lockCoverage($db, $uuidOperation);
            foreach ($allPrior['issued_coverage'] as $coverage) {
                $fiscalUuid = strtolower((string) $coverage['uuid_factura']);
                $paidBefore[$fiscalUuid] = (string) $coverage['allocated_before'];
                // Include also fully paid prior invoices: incomplete old fund
                // lineage must not be hidden by a new receipt's narrow route.
                $allFiscalFamily[] = ['uuid_factura' => $fiscalUuid];
            }

            // Read EVERY commercial enrollment, even if its portion has not
            // yet been materialized as a fiscal invoice. Needed to prevent
            // paying a later issued invoice while an earlier inscription
            // remains unbilled; the browser cannot define this scope.
            $frozenGlobal = (new SharedInstallmentCommercialCoverageRepository())
                ->lockForNewInvoice($db, $uuidOperation, $idpag);
            if ($frozenGlobal['recipient_key'] !== $route['fiscal_recipient_key']) {
                throw SifException::conflict('Recipient changed during shared fiscal routing');
            }
            if (is_string($route['new_invoice_amount'] ?? null)) {
                $frozen = $frozenGlobal;
                (new SharedCheckoutFiscalRecipientPreflightGuard())->assertLockedCompatible(
                    $db,$uuidOperation,$trustedBilling,$route['fiscal_recipient_key']
                );
                $built = (new SharedInstallmentFiscalLineBuilder())->buildOrderedFromLockedCoverage(
                    $frozen['lines'],
                    $route['new_invoice_amount'],
                    $route['fiscal_recipient_key']
                );
                $relations = $this->sharedReceiptRelations(
                    $db, $uuidOperation, $route['source_type'],
                    $idpag, $dsOrder, $frozen['lines']
                );
                $payload = [
                    'idempotency_key' => $route['invoice_idempotency_key'],
                    'series' => 'A', 'type' => 'F1',
                    'source_channel' => 'REDSYS',
                    'source_type' => $route['source_type'],
                    'created_by' => 'redsys-shared',
                    'billing' => $trustedBilling,
                    'totals' => $built['totals'],
                    'lines' => $built['lines'],
                    'shared_net_line_links' => $built['shared_net_line_links'],
                    'relations' => $relations,
                    'uuid_operation' => strtolower($uuidOperation),
                ];
                $payload = $this->validator->validate($payload);
                (new SharedInstallmentFiscalLinkPolicy())->validate($payload);
                $preexistingInvoice = $this->invoices->findByIdempotencyKey(
                    $db, $payload['idempotency_key'], true
                );
                if ($preexistingInvoice !== null) {
                    // A successful invoice+CHARGE transaction cannot leave
                    // an invoice without its DS_ORDER; do not repair by
                    // manufacturing a second payment or invoice.
                    throw SifException::conflict('Shared receipt has preexisting unmatched fiscal invoice');
                }
                $payload['year'] = $this->fiscalYears->resolveNewInvoiceYear(null);
                $seq = $this->sequences->next($db, 'A', (int) $payload['year']);
                $chain = $this->invoices->lockChainState($db);
                $newInvoice = $this->invoices->createInvoiceGraph(
                    $db, $payload, $seq, $chain, true
                );
                $newInvoiceUuid = (string) $newInvoice['uuid_factura'];
                $this->commercialOperations->linkOrVerifyFiscalInvoice(
                    $db, $uuidOperation, $newInvoiceUuid
                );
                $paidBefore[$newInvoiceUuid] = '0.00';
                $allFiscalFamily[] = ['uuid_factura' => $newInvoiceUuid];
            }

            $expected = $route['invoice_allocations'];
            if ($newInvoiceUuid !== null) {
                $expected[] = [
                    'uuid_factura' => $newInvoiceUuid,
                    'amount' => $route['new_invoice_amount'],
                ];
            }
            if ($expected === []) {
                throw SifException::conflict('Shared confirmed receipt has no valid invoice');
            }

            $lockedFunds = (new SharedReceiptFundCoverageRepository())->lockForSettlement(
                $db, $uuidOperation, $allFiscalFamily, $paidBefore
            );
            // Resolver reads immutable, authenticated channel provenance
            // (online PAY declaration or separately verified legacy evidence).
            // Neither is inferred from the fiscal PAYER.
            $owners = $verifiedOwnershipResolver($db, $route, $lockedFunds['rows']);
            if (!is_array($owners) || !is_array($owners['payer'] ?? null)
                || !is_array($owners['owners'] ?? null)) {
                throw SifException::conflict('Verified original fund ownership is unavailable');
            }
            $attributions = [];
            foreach ($expected as $allocation) {
                $invoice = strtolower((string) $allocation['uuid_factura']);
                $shares = (new SharedEnrollmentOrderedNetSharePlanner())->plan(
                    $lockedFunds['products_by_invoice'][$invoice],
                    (string) $allocation['amount']
                );
                foreach ($lockedFunds['products_by_invoice'][$invoice] as $product) {
                    $amount = $shares[$product['uuid_line']];
                    if ($this->sharedCents($amount) === 0) {
                        continue;
                    }
                    $idInsc = $product['id_insc'];
                    $owner = $owners['owners'][$idInsc] ?? null;
                    if (!is_array($owner)) {
                        throw SifException::conflict('Missing independent money-owner evidence for inscription');
                    }
                    $attributions[] = [
                        'uuid_factura' => $invoice,
                        'invoice_line_id' => $product['invoice_line_id'],
                        'id_insc' => $idInsc,
                        'amount' => $amount,
                        'owner_type' => $owner['type'] ?? null,
                        'owner_ref' => $owner['ref'] ?? null,
                        'ownership_basis' => $owner['ownership_basis'] ?? null,
                        'evidence_ref' => $owner['evidence_ref'] ?? null,
                    ];
                }
            }

            $coordinator = new SharedReceiptDistributionCoordinator();
            $plan = $coordinator->verifyDistribution(
                $route, $lockedFunds['rows'], $attributions,
                $owners['payer'], $newInvoiceUuid
            );
            // Route, new fiscal materialization, and money-owner partitions
            // must all honor the SAME approved global ID_INSC priority.
            // No CHARGE/AEAT record is written if older invoice routing
            // would skip an earlier enrollment on another invoice.
            (new SharedOrderedReceiptAttributionGuard())->assertConsistent(
                $lockedFunds['rows'],
                $plan['attributions'],
                (string) $route['receipt_amount']
            );
            (new SharedOrderedReceiptCommercialGuard())->assertConsistent(
                $frozenGlobal['lines'],
                $lockedFunds['rows'],
                $plan['attributions'],
                (string) $route['receipt_amount']
            );
            $paymentPayload = [
                'idempotency_key' => 'PAYMENT|REDSYS|ORDER:' . $dsOrder,
                'movement_type' => 'CHARGE', 'method' => 'REDSYS',
                'source_channel' => 'REDSYS',
                'amount' => $route['receipt_amount'],
                'movement_date' => (new ConfirmedRedsysReceiptDate())->fromNotification($notification)
                    ?? (string) $notification['CREATED_AT'],
                'provider_ref' => $dsOrder, 'ds_order' => $dsOrder,
                'idpag' => $idpag,
                'allocations' => array_map(static fn (array $a): array => [
                    'uuid_factura' => $a['uuid_factura'],
                    'amount' => $a['amount'],
                    'allocation_type' => 'INVOICE_PAYMENT',
                ], $plan['invoice_allocations']),
            ];

            $payment = Uc004MultilinePaymentOwner::registerSharedCharge(
                $db,new PaymentService(new TransactionRunner($db),$this->paymentValidator,$this->payments),
                $paymentPayload,$plan['attributions'],$route['source_type'],$uuidOperation,
                static function (\PDO $tx, array $command, array $recorded) use (
                    $route, $lockedFunds, $attributions, $owners,
                    $newInvoiceUuid, $uuidOperation, $dsOrder
                ): void {
                    (new SharedReceiptFundPersistenceService())->persist(
                        $tx, (string) $recorded['uuid_payment'], $dsOrder,
                        $route, $lockedFunds['rows'], $attributions,
                        $owners['payer'], $newInvoiceUuid, $uuidOperation
                    );
                }
            );

            $result = [
                'ok' => true, 'idempotency_reused' => false,
                'uuid_payment' => (string) $payment['uuid_payment'],
                'new_invoice_uuid' => $newInvoiceUuid,
                'invoice_allocations' => $plan['invoice_allocations'],
            ];
            if ($newInvoice !== null) {
                $result['uuid_factura'] = $newInvoiceUuid;
                $result['num_visible'] = $newInvoice['num_visible'];
                $audit = $this->withStatusProjection($db, [
                    'ok' => true, 'idempotency_reused' => false,
                    'uuid_factura' => $newInvoiceUuid,
                    'num_visible' => $newInvoice['num_visible'],
                    'uuid_payment' => (string) $payment['uuid_payment'],
                ]);
                $this->appendIssueAudit($db, $payload, $audit, false);
            }

            if ($onSettledInTransaction !== null) {
                // The outbox and the invoice/CHARGE/fund allocations share
                // the same COMMIT. Never send email or project WEB here.
                $result['notification_outbox'] = $onSettledInTransaction($db, $result);
            }

            return $result;
        });
    }

    /** New complete PACK/GRUP coverage ordered by an authenticated manual
     * command. The command owns the transaction (including any CHARGE);
     * use the same fiscal graph, sequence, chain and document queue as Redsys. */
    public function issueManualSharedFullInTransaction(\PDO $db,array $config,array $payload,
        array $scope,array $shares,?array $confirmation,callable $settle):array
    {
        return $this->issueManualSharedInTransaction($db,$config,$payload,$scope,$shares,$confirmation,$settle,false);
    }

    public function issueManualSharedFractionInTransaction(\PDO $db,array $config,array $payload,
        array $scope,array $fullDraft,callable $settle):array
    {
        return $this->issueManualSharedInTransaction($db,$config,$payload,$scope,$fullDraft,null,$settle,true);
    }

    /** One dedicated specialist transfer; the caller owns the audited SIF transaction.
     * All commercial, fiscal, payment and fund roots roll back together. */
    public function issueManualUsocStudentInTransaction(\PDO $db,\PDO $web,array $config,int $id,array $expected,array $billing,array $transfer,string $actor,string $command,?ManualExternalTpvFirstIssue $external=null):array
    {
        if(!ManualLinkedRuntime::active('SPECIALIST',true)||!ManualLinkedRuntime::devWriteEnabled('SPECIALIST',$config)
            ||!$db->inTransaction()||$db===$web||$web->inTransaction())
            throw SifException::unavailable('Manual USOC student terminal disabled');
        $q=$db->prepare('SELECT IS_USED_LOCK(?)=CONNECTION_ID()');
        $q->execute(['sif:uc014:course:'.$id]);
        if((int)$q->fetchColumn()!==1)throw SifException::conflict('Original student checkout lock not owned');
        $this->paymentFlowLocks->lockInscription($db,$id);
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$id]);
        TransitionalProjectionIngress::assertNoForeignOwner($db,$id);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$id]);
        $current=ManualUsocStudentInstallment::observe($db,$web,$id,true);
        if($current['snapshot']!==$expected['snapshot']||$current['ledger']!==$expected['ledger'])
            throw SifException::conflict('USOC student preview changed under FLOW lock');
        $before=\Prisma\Sif\Domain\DecimalAmount::cents($current['ledger']['paid']);
        $snapshot=$current['snapshot'];
        $payload=(new LegacyUsocInvoicePayloadBuilder())->buildManualStudentInstallment($snapshot,$billing,$transfer,$before,$actor,$external);
        if($payload!==$expected['payload']||$this->invoices->findByIdempotencyKey($db,$payload['idempotency_key'],true)!==null)
            throw SifException::conflict('Recover original USOC student command');
        if($this->payments===null||$this->paymentValidator===null||$this->payments->findByExternalReceipt($db,$payload['payment'],true)!==null)
            throw SifException::conflict('Original student bank reference already exists');
        $payload['request_id']=$command;$payload['correlation_id']=$command;
        $payload=(new UsocCommercialStager(new UuidGenerator()))->stageManualStudentInstallment($db,$snapshot,$payload,$before,ManualUsocStudentInstallment::nextAttempt($current['ledger']));
        return $this->settleUsocStudentInstallment($db,$payload,$snapshot,$before,$command);
    }

    /** Native bank worker only. The exact signed order, frozen intent, FLOW
     * fence and commercial interval authorize a single atomic F1 + CHARGE. */
    public function issueRedsysUsocStudentInstallment(\PDO $db,string $order,array $snapshot,RedsysInvoicePayloadBuilder $builder):array
    {
        if(!ManualUsocStudentInstallment::cardEnabled()||$db->inTransaction()
            ||!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$order))
            throw SifException::unavailable('USOC card installment terminal unavailable');
        $q=$db->prepare('SELECT IS_USED_LOCK(?)=CONNECTION_ID()');
        $q->execute(['sif:redsys:order:'.substr(hash('sha256',$order),0,40)]);
        if((int)$q->fetchColumn()!==1)throw SifException::conflict('Original Redsys order lock not owned');
        (new \Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$order);
        (new UsocIntentSnapshotValidator())->validateFrozenForEmission($snapshot);
        $id=(int)$snapshot['inscription']['ID'];$idpag=(int)$snapshot['payment']['idpag'];
        $cap=$snapshot['usoc']['student_amount'];$before=$snapshot['student_installment']['before_cents'];
        $key=ManualUsocStudentInstallment::cardKey($idpag,$before,$order);
        if(!$db->beginTransaction())throw SifException::unavailable('USOC fiscal transaction unavailable');
        try{
            $this->paymentFlowLocks->lockInscription($db,$id);
            SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$id]);
            TransitionalProjectionIngress::assertNoForeignOwner($db,$id);
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$id]);
            $intent=(new RedsysPaymentIntentRepository())->findByDsOrder($db,$order,true);
            if(!$intent||$intent['DS_ORDER']!==$order||$intent['SOURCE_TYPE']!=='USOC_ALUMNE'||(int)$intent['IDPAG']!==$idpag
                ||(string)$intent['SOURCE_ID']!==(string)$id||$intent['EXPECTED_AMOUNT']!==$snapshot['payment']['amount']
                ||json_decode($intent['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR)!==$snapshot)
                throw SifException::conflict('USOC original signed intent differs');
            $ledger=ManualUsocStudentInstallment::ledger($db,$id,$idpag,$cap,true,true,$order);
            $payload=(new LegacyUsocInvoicePayloadBuilder())->buildCardStudentInstallment($snapshot);
            $payload=$builder->buildFromValidatedNotification($db,$order,$payload);
            $payload['idempotency_key']=$key;
            $payload['payment']['allocation_type']='INVOICE_PAYMENT';
            if(($payload['uuid_operation']??null)!==($snapshot['operation']['uuid']??null)
                ||($payload['lines'][0]['uuid_operation_line']??null)!==($snapshot['operation']['line_uuid']??null)
                ||$payload['payment']['amount']!==$snapshot['payment']['amount']
                ||(int)$payload['payment']['idpag']!==$idpag)
                throw SifException::conflict('USOC bank amount or commercial line differs');
            $original=$this->invoices->findByIdempotencyKey($db,$key,true);
            if($original!==null){
                $index=array_search($original['UUID_FACTURA'],$ledger['invoices'],true);
                if($index===false)throw SifException::conflict('USOC replay not in original ledger');
                $result=['ok'=>true,'idempotency_reused'=>true,'uuid_factura'=>$original['UUID_FACTURA'],
                    'uuid_payment'=>$ledger['payments'][$index],'num_visible'=>$original['NUM_VISIBLE'],
                    'student_ledger'=>['paid'=>$ledger['paid'],'pending'=>$ledger['pending']]];
                $result=$this->appendIssueAudit($db,$payload,$this->withStatusProjection($db,$this->withPdfJob($db,$result)),true);
            }else{
                $pending=$ledger['pending_card']??null;
                if(!$pending||$pending['order']!==$order||$pending['before']!==$before
                    ||$pending['uuid_intent']!==$intent['UUID_INTENT']||$pending['uuid_operation']!==$payload['uuid_operation']
                    ||$pending['ledger_hash']!==ManualUsocStudentInstallment::fingerprint($ledger)
                    ||$this->payments===null||$this->paymentValidator===null
                    ||$this->payments->findByExternalReceipt($db,$payload['payment'],true)!==null)
                    throw SifException::conflict('USOC reserved bank interval conflicts with ledger');
                // A verified, immutably captured bank timestamp is mandatory.
                $note=(new RedsysNotificationRepository())->findByDsOrder($db,$order);
                if(!$note||(new ConfirmedRedsysReceiptDate())->fromNotification($note)===null)
                    throw SifException::conflict('USOC signed receipt lacks bank date');
                // Revalidate the actual commercial party/line under FLOW.
                $staged=(new UsocCommercialStager(new UuidGenerator()))->stageCardStudentInstallment(
                    $db,$snapshot,(new LegacyUsocInvoicePayloadBuilder())->buildCardStudentInstallment($snapshot),$before,ManualUsocStudentInstallment::nextAttempt($ledger));
                if($staged['uuid_operation']!==$payload['uuid_operation']
                    ||$staged['lines'][0]['uuid_operation_line']!==$payload['lines'][0]['uuid_operation_line'])
                    throw SifException::conflict('USOC staged commercial ownership changed');
                (new LateDiscountPendingReviewFence())->assertReady($db,$payload['uuid_operation']);
                (new LateDiscountPendingReviewFence())->assertEnrollmentReady($db,$id);
                $result=$this->settleUsocStudentInstallment($db,$payload,$snapshot,$before,'REDSYS|'.$order,$intent['UUID_INTENT'],$order);
            }
            SensitiveDiscountCommitAcknowledgement::commit($db,'USOC installment commit requires reconciliation');
            return $result;
        }catch(\Throwable $e){
            SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($db);
            throw $e;
        }
    }

    private function settleUsocStudentInstallment(\PDO $db,array $payload,array $snapshot,int $before,string $command,?string $intent=null,?string $order=null):array
    {
        $id=(int)$snapshot['inscription']['ID'];
        $payload=$this->validator->validate($payload);
        $this->assertCommercialCoverageAvailable($db,$payload);
        $payload['year']=$this->fiscalYears->resolveNewInvoiceYear($payload['year']??null);
        $seq=$this->sequences->next($db,'A',(int)$payload['year']);
        $created=$this->invoices->createInvoiceGraph($db,$payload,$seq,$this->invoices->lockChainState($db));
        $uuid=$created['uuid_factura'];
        $this->linkCommercialOperationIfPresent($db,$payload,$uuid);
        $payment=$this->createInitialPaymentIfPresent($db,$payload,$uuid);
        $receipt=$payment['uuid_payment']??null;
        if(!is_string($receipt)||$receipt==='')throw SifException::conflict('USOC student receipt not created');
        $q=$db->prepare("SELECT ID FROM factura_linia WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? FOR UPDATE");
        $q->execute([$uuid,$id]);$lines=$q->fetchAll(\PDO::FETCH_COLUMN);
        if(count($lines)!==1)throw SifException::conflict('USOC student fiscal line not unique');
        $root=(new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new UuidGenerator()))->insertOrReuseExternalAllocation($db,[
            'idempotency_key'=>'USOC_STUDENT_INSTALLMENT|'.$receipt,'order'=>1,'uuid_payment'=>$receipt,'uuid_factura'=>$uuid,
            'invoice_line_id'=>(int)$lines[0],'id_insc'=>$id,'amount'=>$payload['totals']['total'],'currency'=>'EUR',
            'uuid_operation'=>$payload['uuid_operation'],'correlation_id'=>$command,
        ]);
        if($root['idempotency_reused'])throw SifException::conflict('USOC student root already exists');
        (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$receipt);
        $q=$db->prepare("UPDATE commercial_operation SET UUID_PAYMENT=?,STATUS='INVOICED',UPDATED_AT=CURRENT_TIMESTAMP
            WHERE UUID_OPERATION=? AND UUID_FACTURA=? AND UUID_PAYMENT IS NULL AND ".
            ($intent===null?"UUID_INTENT IS NULL AND STATUS='READY_FOR_INVOICE'":"UUID_INTENT=? AND STATUS='INTENT_CREATED'"));
        $q->execute($intent===null?[$receipt,$payload['uuid_operation'],$uuid]:[$receipt,$payload['uuid_operation'],$uuid,$intent]);
        if($q->rowCount()!==1)throw SifException::conflict('USOC student commercial receipt binding changed');
        $idpag=(int)$snapshot['payment']['idpag'];$cap=$snapshot['usoc']['student_amount'];
        $ledger=ManualUsocStudentInstallment::ledger($db,$id,$idpag,$cap,true,false,$order);
        if(\Prisma\Sif\Domain\DecimalAmount::cents($ledger['paid'])!==$before+\Prisma\Sif\Domain\DecimalAmount::cents($payload['totals']['total'])
            ||end($ledger['invoices'])!==$uuid||end($ledger['payments'])!==$receipt)
            throw SifException::conflict('USOC student ledger did not conserve new receipt');
        if($ledger['pending']==='0.00')
            (new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new UuidGenerator()))->recordStudentInvoice($db,$id,$idpag,$ledger['invoices'][0],$cap,$snapshot['usoc']['entity_amount'],$command);
        $result=['ok'=>true,'idempotency_reused'=>false,'uuid_factura'=>$uuid,'uuid_payment'=>$receipt,'num_visible'=>$created['num_visible'],'student_ledger'=>['paid'=>$ledger['paid'],'pending'=>$ledger['pending']]];
        return $this->appendIssueAudit($db,$payload,$this->withStatusProjection($db,$this->withPdfJob($db,$result)),false);
    }

    /** First historical fiscal coverage: existing verified CHARGE and original
     * enrollment lots are linked by the command's atomic settlement callback.
     * No payment block or new monetary writer is accepted by this entrypoint. */
    public function issueHistoricalReceiptInTransaction(\PDO $db,array $config,array $payload,
        array $fiscalScope,array $commercial,callable $settle):array
    {
        if(!ManualWorkspaceHistoricalFiscalCommand::enabled($config)||!$db->inTransaction()
            ||isset($payload['payment'])||($payload['type']??null)!=='F1'||($payload['source_channel']??null)!=='INTRANET'
            ||$this->requiresBeforePaymentCoverage($payload))
            throw SifException::unavailable('Historical receipt fiscal terminal disabled');
        \Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::assertInstalled($db);
        if(in_array($fiscalScope['kind'],['PACK','GRUP'],true))
            return $this->issueManualSharedInTransaction($db,$config,$payload,$fiscalScope,$commercial,null,$settle,true,true);
        if($fiscalScope['kind']!=='CURS'||count($fiscalScope['member_ids'])!==1||count($payload['relations']??[])!==1
            ||($payload['relations'][0]['source_type']??null)!=='INSCRIPCIO'
            ||(int)$payload['relations'][0]['source_id']!==$fiscalScope['member_ids'][0])
            throw SifException::conflict('Invalid historical course fiscal scope');
        $this->paymentFlowLocks->lockRelations($db,$payload['relations']);
        SensitiveDiscountPaymentFence::lockAndAssertRelations($db,$payload['relations']);
        if($fiscalScope['paid']==='0.00')$this->beforePaymentRedsysGuard->assertNoExistingSifInvoices($db,$payload['relations'],true);
        if(($this->beforePaymentCoverage??new InvoiceBeforePaymentCoverageRepository())->findClaims($db,$payload['relations'],true)!==[]
            ||$this->invoices->findByIdempotencyKey($db,$payload['idempotency_key'],true)!==null)
            throw SifException::conflict('Historical course already fiscally covered');
        $op=$this->commercialOperations->findByUuid($db,$payload['uuid_operation'],true);
        if(!$op)throw SifException::conflict('Original historical commercial operation missing');
        $handoff=$commercial['tpv_handoff']??null;
        $actualOperation=$op;
        $op=ManualWorkspaceHistoricalFiscalCommand::verifiedCourseOperation($db,$op,$payload['request_id'],$payload['created_by'],$commercial['uuid_payment'],$handoff);
        $price=json_decode($op['PRICE_SNAPSHOT_JSON']??'null',true,32,JSON_THROW_ON_ERROR);
        if($handoff!==null){
            if(!ManualHistoricalTpvHandoff::enabled($config)||$handoff['uuid_payment']!==$commercial['uuid_payment']
                ||$handoff['member_ids']!==$fiscalScope['member_ids']||$handoff['idpag']!==$fiscalScope['idpag']
                ||$handoff['contract_total']!==$fiscalScope['net']
                ||ManualLinkedSettlementPolicy::cents($payload['totals']['total'])>ManualLinkedSettlementPolicy::cents($handoff['amount']))
                throw SifException::conflict('Historical TPV fiscal residual differs from original charge');
            ManualHistoricalTpvHandoff::assertOperation($handoff,$actualOperation);
            $resolved=(new CourseCommercialReceiptScope())->resolve($actualOperation,$fiscalScope['member_ids'][0],$fiscalScope['idpag'],$handoff['amount']);
        }else{
            if(!$op||!is_array($price)||($price['historical_payment_uuid']??null)!==($commercial['uuid_payment']??null)
                ||($price['contract_total']??null)!==$fiscalScope['net']||($price['paid_before']??null)!==$fiscalScope['paid']
                ||($price['requested_amount']??null)!==$payload['totals']['total'])
                throw SifException::conflict('Historical course commercial evidence changed');
            $resolved=(new CourseCommercialReceiptScope())->resolve($op,$fiscalScope['member_ids'][0],$fiscalScope['idpag'],$payload['totals']['total']);
        }
        if($resolved['contract_total']!==$fiscalScope['net'])
            throw SifException::conflict('Historical course commercial scope differs');
        $products=array_values(array_filter($payload['lines'],static fn($l)=>($l['source_type']??null)==='INSCRIPCIO'));
        if(count($products)!==1||empty($products[0]['uuid_operation_line'])
            ||(int)$products[0]['source_id']!==$fiscalScope['member_ids'][0])
            throw SifException::conflict('Historical course has no exact commercial product line');
        $payload=$this->validator->validate($payload);
        $payload['year']=$this->fiscalYears->resolveNewInvoiceYear($payload['year']??null);
        $seq=$this->sequences->next($db,'A',(int)$payload['year']);
        $created=$this->invoices->createInvoiceGraph($db,$payload,$seq,$this->invoices->lockChainState($db),true);
        (new CommercialCourseInvoiceCoverageRepository($this->commercialOperations))->claim($db,[
            'uuid_operation'=>$payload['uuid_operation'],'source_type'=>'CURS','source_id'=>(string)$fiscalScope['member_ids'][0],
            'amount'=>$payload['totals']['total'],'billing_nif'=>$payload['billing']['nif'],'issue_key'=>$payload['idempotency_key'],
        ],$created['uuid_factura']);
        $this->commercialOperations->linkFirstInvoiceIfAbsent($db,$payload['uuid_operation'],$created['uuid_factura']);
        $result=$settle($db,['ok'=>true,'idempotency_reused'=>false,'uuid_factura'=>$created['uuid_factura'],'num_visible'=>$created['num_visible']]);
        if(($result['uuid_payment']??null)!==$commercial['uuid_payment'])
            throw SifException::conflict('Historical fiscal command did not conserve original payment');
        return $this->appendIssueAudit($db,$payload,$this->withStatusProjection($db,$this->withPdfJob($db,$result)),false);
    }

    /** Private multi-F1 historical external receipt owner. The caller must
     * settle every partition in the same transaction before committing. */
    public function issueExternalMultifiscalPartition(\PDO $db,array $config,ManualExternalTpvFirstIssue $owner,array $payload):array
    {
        $owner->assertMultifiscalInvoice($db,$payload);
        if(!ManualWorkspaceSharedFiscalCommand::enabled($config)||$this->requiresBeforePaymentCoverage($payload))
            throw SifException::conflict('External multifiscal partition is not an invoice before payment');
        (new SharedReceiptRuntimePolicy())->assertDevelopmentDatabase($db);
        $this->paymentFlowLocks->lockRelations($db,$payload['relations']);
        SensitiveDiscountPaymentFence::lockAndAssertRelations($db,$payload['relations']);
        // The complete locked UC088 graph proved zero existing fiscal coverage
        // before any partition was issued; group relation is shared across F1s.
        if(($this->beforePaymentCoverage??new InvoiceBeforePaymentCoverageRepository())->findClaims($db,$payload['relations'],true)!==[]
            ||$this->invoices->findByIdempotencyKey($db,$payload['idempotency_key'],true)!==null)
            throw SifException::conflict('External multifiscal partition already covered');
        $payload=$this->validator->validate($payload);
        (new SharedInstallmentFiscalLinkPolicy())->validate($payload);
        $payload['year']=$this->fiscalYears->resolveNewInvoiceYear($payload['year']??null);
        $seq=$this->sequences->next($db,'A',(int)$payload['year']);
        $f=$this->invoices->createInvoiceGraph($db,$payload,$seq,$this->invoices->lockChainState($db),true);
        $this->commercialOperations->linkOrVerifyFiscalInvoice($db,$payload['uuid_operation'],$f['uuid_factura']);
        $result=['ok'=>true,'idempotency_reused'=>false,'uuid_factura'=>$f['uuid_factura'],'num_visible'=>$f['num_visible']];
        return $this->appendIssueAudit($db,$payload,$this->withPdfJob($db,$result),false);
    }

    private function issueManualSharedInTransaction(\PDO $db,array $config,array $payload,
        array $scope,array $commercial,?array $confirmation,callable $settle,bool $fraction,bool $historical=false):array
    {
        if(!($historical?ManualWorkspaceHistoricalFiscalCommand::enabled($config):ManualWorkspaceSharedFiscalCommand::enabled($config))||!$db->inTransaction())
            throw SifException::unavailable('Manual shared fiscal terminal disabled');
        (new SharedReceiptRuntimePolicy())->assertDevelopmentDatabase($db);
        if(isset($payload['payment'])||($payload['type']??null)!=='F1'||($payload['source_channel']??null)!=='INTRANET'
            ||($payload['source_type']??null)!==$scope['kind'])
            throw SifException::conflict('Invalid shared manual fiscal scope');
        $this->paymentFlowLocks->lockRelations($db,$payload['relations']);
        SensitiveDiscountPaymentFence::lockAndAssertRelations($db,$payload['relations']);
        if(!$fraction)$this->beforePaymentRedsysGuard->assertNoExistingSifInvoices($db,$payload['relations'],true);
        $coverage=$this->beforePaymentCoverage??new InvoiceBeforePaymentCoverageRepository();
        if($coverage->findClaims($db,$payload['relations'],true)!==[])
            throw SifException::conflict('Existing invoice before payment claim');
        $frozen=(new SharedInstallmentCommercialCoverageRepository())->lockForNewInvoice($db,$payload['uuid_operation'],$scope['idpag']);
        if(SharedInstallmentCommercialCoverageRepository::billingIdentity($payload['billing'])!==$frozen['recipient_identity'])
            throw SifException::conflict('Manual shared command fiscal identity differs from bound commercial scope');
        $payload=$fraction?ManualWorkspaceSharedFiscalCommand::bindFraction($payload,$scope,$commercial,$frozen)
            :ManualWorkspaceSharedFiscalCommand::bindFullCoverage($payload,$scope,$commercial,$frozen);
        $payload=$this->validator->validate($payload);
        (new SharedInstallmentFiscalLinkPolicy())->validate($payload);
        $before=$this->requiresBeforePaymentCoverage($payload);
        // Consent is bound to the exact materialized graph, not to an
        // earlier preview without the server-generated operation UUIDs.
        if($before!==($confirmation!==null))throw SifException::conflict('Missing shared preinvoice confirmation');
        if($this->invoices->findByIdempotencyKey($db,$payload['idempotency_key'],true)!==null)
            throw SifException::conflict('Original shared fiscal command already issued');
        if($before){
            $confirmation=InvoiceBeforePaymentFiscalConfirmation::fromPreview(
                ['payload'=>$payload,'fingerprint'=>(new PayloadIdempotencyValidator())->calculateHash($payload)],
                (new PayloadIdempotencyValidator())->calculateHash($payload),$confirmation['actor_id'],
                ['actor_role'=>$confirmation['actor_role'],'request_id'=>$confirmation['request_id']]);
        }
        $payload['year']=$this->fiscalYears->resolveNewInvoiceYear($payload['year']??null);
        $seq=$this->sequences->next($db,'A',(int)$payload['year']);
        $created=$this->invoices->createInvoiceGraph($db,$payload,$seq,$this->invoices->lockChainState($db),true);
        $this->commercialOperations->linkOrVerifyFiscalInvoice($db,$payload['uuid_operation'],$created['uuid_factura']);
        $result=['ok'=>true,'idempotency_reused'=>false,'uuid_factura'=>$created['uuid_factura'],'num_visible'=>$created['num_visible']];
        if($before){
            $coverage->claim($db,$payload['relations'],$created['uuid_factura'],$payload['idempotency_key']);
            $consents=new \Prisma\Sif\Repository\InvoiceBeforePaymentFiscalConfirmationRepository();
            $consents->record($db,$confirmation,$result);
            $consents->assertRecorded($db,$result,$confirmation['snapshot_hash']);
        }
        $result=$settle($db,$result);
        if($before?isset($result['uuid_payment']):!isset($result['uuid_payment']))
            throw SifException::conflict('Shared command did not settle the selected collection mode');
        $result=$this->withPdfJob($db,$result);
        $result=$this->withStatusProjection($db,$result);
        return $this->appendIssueAudit($db,$payload,$result,false);
    }

    /**
     * Build group/pack links exclusively from locked SIF operation and lines.
     */
    private function sharedReceiptRelations(
        \PDO $db,
        string $uuidOperation,
        string $sourceType,
        int $idpag,
        string $dsOrder,
        array $commercialLines
    ): array {
        $stmt = $db->prepare(
            'SELECT SOURCE_ID FROM commercial_operation WHERE UUID_OPERATION = ? FOR UPDATE'
        );
        $stmt->execute([$uuidOperation]);
        $sourceId = (string) $stmt->fetchColumn();
        if ($sourceType === 'GRUP' && $sourceId !== 'IDPAG:' . $idpag) {
            throw SifException::conflict('Group relation differs from immutable commercial operation');
        }
        if ($sourceType === 'PACK'
            && !preg_match('/^IDPAG:' . $idpag . '\|PACK:([1-9][0-9]*)$/D', $sourceId, $m)) {
            throw SifException::conflict('Pack relation differs from immutable commercial operation');
        }
        $relations = [[
            'source_type' => $sourceType,
            'source_id' => $sourceType === 'GRUP' ? $idpag : (int) $m[1],
            'idpag' => $idpag, 'ds_order' => $dsOrder,
            'visible_alumne' => $sourceType === 'GRUP' ? 0 : 1,
        ]];
        $seen = [];
        foreach ($commercialLines as $row) {
            $idInsc = (int) $row['id_insc'];
            if ($idInsc <= 0 || isset($seen[$idInsc])) {
                throw SifException::conflict('Duplicated invoice enrollment relation');
            }
            $seen[$idInsc] = true;
            $relations[] = [
                'source_type' => 'INSCRIPCIO',
                'source_id' => $idInsc,
                'idpag' => $idpag, 'ds_order' => $dsOrder,
                'visible_alumne' => $sourceType === 'GRUP' ? 0 : 1,
            ];
        }
        return $relations;
    }

    private function sharedCents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Shared payment must be an exact EUR decimal');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function existingCourseAllocationCents(array $allocations): int
    {
        $seen = [];
        $sum = 0;
        foreach ($allocations as $allocation) {
            $uuid = $allocation['uuid_factura'] ?? null;
            $amount = $allocation['amount'] ?? null;
            if (!is_string($uuid) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1
                || isset($seen[$uuid]) || !is_string($amount)
                || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $amount) !== 1
                || $this->exactMoneyCents($amount) <= 0) {
                throw SifException::validation('Invalid existing invoice allocation for course receipt');
            }
            $seen[$uuid] = true;
            $sum += $this->exactMoneyCents($amount);
        }
        return $sum;
    }

    private function exactMoneyCents(string $money): int
    {
        [$whole, $fraction] = array_pad(explode('.', $money, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function createOrReuseInvoice(array $payload, ?callable $beforeCommit = null, bool $courseInstallment = false, ?Uc004MultilineInitialIssue $initialOwner=null): array
    {
        return $this->transactions->run(function (\PDO $db) use ($payload, $beforeCommit, $courseInstallment,$initialOwner): array {
            if($initialOwner!==null)$initialOwner->lockInitialScope($db,$payload);
            // UC-021 and confirmed Redsys COURSE issuance must serialize on
            // exactly the same enrollment keys before any coverage read.
            $beforePayment = $this->requiresBeforePaymentCoverage($payload);
            $redsysCourse = $this->isRedsysCourseInvoice($payload);
            $enrollmentOrigins=array_filter($payload['relations']??[],static fn($r)=>is_array($r)
                &&strtoupper((string)($r['source_type']??''))==='INSCRIPCIO'
                &&strtoupper((string)($r['relation_type']??'ORIGIN'))==='ORIGIN');
            if ($beforePayment || $redsysCourse || $enrollmentOrigins!==[]) {
                foreach($enrollmentOrigins as $origin)SensitiveDiscountPaymentFence::assertOpen($db,(int)$origin['source_id'],false);
                $this->paymentFlowLocks->lockRelations($db, $payload['relations'] ?? []);
                SensitiveDiscountPaymentFence::lockAndAssertRelations($db,$payload['relations']??[]);
            }


            $existing = $this->invoices->findByIdempotencyKey($db, $payload['idempotency_key'], true);
            if ($existing !== null) {
                $replayPayload = $this->withOriginalInvoiceFiscalYear($payload, $existing);
                $result = $this->existingResultWithPaymentIfPresent($db, $replayPayload, $existing, $courseInstallment);
                $this->runBeforeCommit($beforeCommit, $db, $result);
            $this->assertGroupedCorrectionCommitted($db,$payload,$result);

                return $result;
            }

            // Keep both sides of the UC-021 / Redsys conflict check INSIDE
            // the same transaction as the enrollment locks and fiscal write.
            if ($beforePayment) {
                $this->beforePaymentRedsysGuard->assertNoExistingSifInvoices(
                    $db, $payload['relations'] ?? [], true
                );
                $this->beforePaymentRedsysGuard->assertNoBlockingCourseIntents(
                    $db, $payload['relations'] ?? [], true
                );
            }
            if ($redsysCourse
                && ($this->beforePaymentCoverage ?? new InvoiceBeforePaymentCoverageRepository())
                    ->findClaims($db, $payload['relations'] ?? [], true) !== []
                && !($courseInstallment&&PartialInvoiceLinkRemainder::forIssue($db,$payload)!==null)
            ) {
                throw SifException::conflict(
                    'Redsys course invoice conflicts with existing invoice-before-payment coverage'
                );
            }

            // The legacy single-invoice guard is unchanged for all existing callers.
            // Only explicit SIF-only installment issuance enters the coverage ledger.
            $lockedCoverage = $courseInstallment
                ? $this->courseInvoiceCoverage->lockAndAssertCanIssue($db, $payload)
                : null;
            if (!$courseInstallment) {
                $this->assertCommercialCoverageAvailable($db, $payload);
            }

            $payload['year'] = $this->fiscalYears->resolveNewInvoiceYear($payload['year'] ?? null);
            $year = (int) $payload['year'];
            $seq = $this->sequences->next($db, $payload['series'], $year);
            $chainState = $this->invoices->lockChainState($db);
            $created = $this->invoices->createInvoiceGraph($db, $payload, $seq, $chainState, $courseInstallment, $initialOwner);
            if ($courseInstallment) {
                $this->courseInvoiceCoverage->claim($db, $lockedCoverage, $created['uuid_factura']);
                $this->commercialOperations->linkFirstInvoiceIfAbsent(
                    $db, (string) $lockedCoverage['uuid_operation'], (string) $created['uuid_factura']
                );
            } else {
                $this->linkCommercialOperationIfPresent($db, $payload, $created['uuid_factura']);
            }

            if ($this->requiresBeforePaymentCoverage($payload)) {
                $this->beforePaymentCoverage->claim(
                    $db,
                    $payload['relations'] ?? [],
                    $created['uuid_factura'],
                    $payload['idempotency_key']
                );
            }

            $payment = $this->createInitialPaymentIfPresent($db, $payload, $created['uuid_factura']);

            $result = [
                'ok' => true,
                'idempotency_reused' => false,
                'uuid_factura' => $created['uuid_factura'],
                'num_visible' => $created['num_visible'],
            ];

            if ($payment !== null) {
                $result['uuid_payment'] = $payment['uuid_payment'];
            }

            $result = $this->withPdfJob($db, $result);
            $result = $this->withStatusProjection($db, $result);

            $result = $this->appendIssueAudit($db, $payload, $result, false);
            $this->runBeforeCommit($beforeCommit, $db, $result);
            $this->assertGroupedCorrectionCommitted($db,$payload,$result);

            return $result;
        });
    }

    private function assertGroupedCorrectionCommitted(\PDO $db,array $payload,array $result):void
    {
        SpecialistRectificationHistory::assertCommitted($db,$payload,$result);
        $scope=$payload['grouped_uc004_correction']??null;
        $uuid=$payload['rectification']['original_invoice_uuid']??null;
        if(!is_string($uuid)||$uuid===''){
            if($scope!==null)throw SifException::conflict('Grouped correction requires original invoice');
            return;
        }
        if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$uuid)!==null){
            Uc004MultilineRectificationOwner::assertCommitted($db,$uuid,$payload,$result);
            return;
        }
        if(!GroupedUc004Coverage::isShared($db,$uuid,true)){
            if($scope!==null)throw SifException::conflict('Grouped correction requires grouped original');
            return;
        }
        $members=GroupedUc004Coverage::readAll($db,$uuid,true,true);
        $state=GroupedUc004Coverage::correctionState($db,$uuid,$members,true);
        $committed=$state['history'][$result['uuid_factura']]??null;
        if(!$committed||($scope===null?($committed['schema']??null)!=='LEGACY_FULL':!GroupedUc004Coverage::sameCorrection($committed,$scope)))
            throw SifException::conflict('Grouped rectification requires atomic original link and fiscal evidence');
        if($scope!==null){
            $q=$db->prepare("SELECT CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE='FACTURA'
                AND RESOURCE_ID=? AND ACTION='RECTIFICATION_CONFIRM' AND RESULT='SUCCEEDED' LIMIT 2 FOR UPDATE");
            $q->execute([$result['uuid_factura']]);$rows=$q->fetchAll(\PDO::FETCH_COLUMN);
            if(count($rows)!==1)throw SifException::conflict('Grouped scoped rectification requires canonical confirmation');
            $audit=json_decode((string)$rows[0],true,64,JSON_THROW_ON_ERROR);
            if(!GroupedUc004Coverage::sameCorrection($audit['grouped_uc004_correction']??null,$scope)
                ||!is_string($audit['classification']['correction_fingerprint']??null))
                throw SifException::conflict('Grouped scoped rectification requires scope-bound approval');
        }
    }

    private function runBeforeCommit(?callable $beforeCommit, \PDO $db, array $result): void
    {
        if ($beforeCommit !== null) {
            $beforeCommit($db, $result);
        }
    }

    private function assertCommercialCoverageAvailable(\PDO $db, array $payload): void
    {
        $uuidOperation = strtolower(trim((string) ($payload['uuid_operation'] ?? '')));
        if ($uuidOperation === '') {
            return;
        }

        // First resolve the source without a lock. Locking one operation before
        // the whole source set could deadlock two concurrent operations A/B
        // for the same source. The source-range lock below is the canonical lock.
        $operation = $this->commercialOperations->findByUuid($db, $uuidOperation, false);
        if ($operation === null) {
            throw SifException::notFound('Commercial operation not found');
        }

        $sourceType = trim((string) ($operation['SOURCE_TYPE'] ?? ''));
        $sourceId = trim((string) ($operation['SOURCE_ID'] ?? ''));
        if($sourceType==='USOC_ALUMNE'&&str_contains($sourceId,'|FRACTION:')
            &&!ManualUsocStudentInstallment::isKey($payload['idempotency_key']??null))
            throw SifException::conflict('USOC installment requires its atomic native terminal');

        if ($sourceType === '' || $sourceId === '') {
            // Operations without a canonical source cannot participate in the
            // cross-key coverage guard; still fail closed if this exact
            // operation is already linked to an invoice.
            $locked = $this->commercialOperations->findByUuid($db, $uuidOperation, true);
            if ($locked === null) {
                throw SifException::notFound('Commercial operation not found');
            }
            if (trim((string) ($locked['UUID_FACTURA'] ?? '')) !== '') {
                throw SifException::conflict(
                    'Commercial operation is already covered by an invoice'
                );
            }

            return;
        }

        $sourceOperations = $this->commercialOperations->findBySource(
            $db,
            $sourceType,
            $sourceId,
            true
        );

        $currentFound = false;
        foreach ($sourceOperations as $candidate) {
            $candidateUuid = strtolower(trim((string) ($candidate['UUID_OPERATION'] ?? '')));
            if ($candidateUuid === $uuidOperation) {
                $currentFound = true;
            }

            $coveredInvoice = trim((string) ($candidate['UUID_FACTURA'] ?? ''));
            if ($coveredInvoice === '') {
                continue;
            }

            if ($candidateUuid === $uuidOperation) {
                throw SifException::conflict(
                    'Commercial operation is already covered by an invoice'
                );
            }

            throw SifException::conflict(
                'Commercial source is already covered by another invoiced operation'
            );
        }

        if (!$currentFound) {
            throw SifException::conflict(
                'Commercial operation source changed before invoice issuance'
            );
        }
    }

    private function linkCommercialOperationIfPresent(
        \PDO $db,
        array $payload,
        string $uuidFactura
    ): void {
        $uuidOperation = trim((string) ($payload['uuid_operation'] ?? ''));
        if ($uuidOperation === '') {
            return;
        }

        $this->commercialOperations->linkInvoice(
            $db,
            $uuidOperation,
            $uuidFactura
        );
    }

    private function createInitialPaymentIfPresent(\PDO $db, array $payload, string $uuidFactura): ?array
    {
        if (!array_key_exists('payment', $payload) || $payload['payment'] === null) {
            return null;
        }

        if (!is_array($payload['payment'])) {
            throw SifException::validation('Invalid invoice payment block');
        }

        if ($this->paymentValidator === null || $this->payments === null) {
            throw new \RuntimeException('Invoice payment block requires payment dependencies.');
        }

        $paymentPayload = $this->paymentValidator->validate(
            $this->buildInitialPaymentPayload($payload, $uuidFactura)
        );

        if(ManualExternalTpvFirstIssue::ownsInitialIssue($payload))
            return ManualExternalTpvFirstIssue::initialPayment($db,$payload,$paymentPayload,$uuidFactura,$this->payments);
        if(($payload['payment']['source_channel']??null)==='RECONCILIATION'&&ManualIndependentHistoricalTpvService::ownsInitialIssue($payload))
            return ManualIndependentHistoricalTpvService::initialPayment($db,$payload,$paymentPayload,$uuidFactura,$this->payments);
        return $this->payments->createPayment($db, $paymentPayload);
    }

    private function buildInitialPaymentPayload(array $payload, string $uuidFactura): array
    {
        $payment = $payload['payment'];
        // Check the original block before the canonical allocation builder
        // can discard unsupported checkout selectors, including on replays.
        PaymentSingleRecipientGuard::assertSupportedRequest(
            $payment + ['movement_type' => 'CHARGE']
        );
        $firstRelation = $payload['relations'][0] ?? [];

        $allocations = $payload['course_receipt_existing_allocations'] ?? [];
        foreach ($allocations as &$allocation) {
            $allocation['allocation_type'] = 'INSTALLMENT_PAYMENT';
        }
        unset($allocation);
        $allocations[] = [
            'uuid_factura' => $uuidFactura,
            'amount' => isset($payload['course_receipt_existing_allocations'])
                ? $payload['totals']['total'] : ($payment['amount'] ?? $payload['totals']['total']),
            'allocation_type' => $payment['allocation_type'] ?? 'INVOICE_PAYMENT',
        ];

        $result = [
            'idempotency_key' => $payment['idempotency_key'] ?? 'PAYMENT|' . $payload['idempotency_key'],
            'movement_type' => $payment['movement_type'] ?? 'CHARGE',
            'method' => $payment['method'] ?? $payload['source_channel'],
            'source_channel' => $payment['source_channel'] ?? $payload['source_channel'],
            'amount' => $payment['amount'] ?? $payload['totals']['total'],
            'movement_date' => $this->requiredInitialPaymentMovementDate($payment),
            'provider_ref' => $payment['provider_ref'] ?? null,
            'ds_order' => $payment['ds_order'] ?? ($firstRelation['ds_order'] ?? null),
            'idpag' => $payment['idpag'] ?? ($firstRelation['idpag'] ?? null),
            'reference' => $payment['reference'] ?? null,
            'notes' => $payment['notes'] ?? null,
            'allocations' => $allocations,
        ];
        if (isset($payload['course_receipt_existing_allocations'])) {
            $result['inscription_id'] = (int) ($firstRelation['source_id'] ?? 0);
        }
        // Independent manual F1 is a NEW gated invoice family. Retain the
        // human-reviewed bank name in payment_transaction.BANK_NAME without
        // changing payload hashes for existing CURS/PACK/GRUP or historic
        // InvoiceService callers that do not belong to this family.
        $manualKey=$payload['idempotency_key']??null;
        if (ManualUsocStudentInstallment::isKey($manualKey) || (($payload['source_channel']??null)==='INTRANET'
            && ($payload['source_type']??null)==='MANUAL'
            && is_string($manualKey)
            && preg_match(
                '/^INTRANET\\|INDEPENDENT\\|[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
                $manualKey
            )===1)) {
            if (ManualIndependentTpvService::isNativeIssue($payload)||(($payment['source_channel']??null)==='RECONCILIATION'&&ManualIndependentHistoricalTpvService::ownsInitialIssue($payload))) return $result;
            $bank=$payment['bank']??null;
            if (!in_array($bank,['BBVA','CAIXA'],true)) {
                throw SifException::validation('Independent bank receipt lacks reviewed bank identity');
            }
            $result['bank']=$bank;
        }
        return $result;
    }

    private function requiredInitialPaymentMovementDate(array $payment): string
    {
        if (!array_key_exists('movement_date', $payment)) {
            throw SifException::validation(
                'Invoice initial payment requires movement_date for deterministic idempotency'
            );
        }

        $movementDate = trim((string) $payment['movement_date']);
        if ($movementDate === '') {
            throw SifException::validation(
                'Invoice initial payment requires a non-empty movement_date for deterministic idempotency'
            );
        }

        return $movementDate;
    }

    private function reuseInvoiceAfterDuplicateKey(array $payload, ?callable $beforeCommit = null, bool $courseInstallment = false): array
    {
        return $this->transactions->run(function (\PDO $db) use ($payload, $beforeCommit, $courseInstallment): array {
            $existing = $this->invoices->findByIdempotencyKey($db, $payload['idempotency_key'], true);

            if ($existing === null) {
                throw SifException::conflict(
                    'Invoice uniqueness conflict could not be resolved as an idempotent retry'
                );
            }

            $replayPayload = $this->withOriginalInvoiceFiscalYear($payload, $existing);
            $result = $this->existingResultWithPaymentIfPresent($db, $replayPayload, $existing, $courseInstallment);
            $this->runBeforeCommit($beforeCommit, $db, $result);
            $this->assertGroupedCorrectionCommitted($db,$payload,$result);

            return $result;
        });
    }

    /**
     * Replays after a year rollover may be rebuilt by a legacy builder using
     * the NEW server year. Restore the original fiscal year ONLY for this
     * expected case (or for an omitted/same year) and let the persisted full
     * idempotency hash reject any other changes to the original command.
     */
    private function withOriginalInvoiceFiscalYear(array $payload, array $existing): array
    {
        $recordedYear = (int) ($existing['ANY_FACT'] ?? 0);
        if ($recordedYear < 1900 || $recordedYear > 9999) {
            throw SifException::conflict('Existing invoice fiscal year is invalid');
        }

        $requestedYear = $payload['year'] ?? null;
        if ($requestedYear === null || $requestedYear === ''
            || (is_int($requestedYear) && (
                $requestedYear === $recordedYear
                || $requestedYear === $this->fiscalYears->currentIssueYear()
            ))
            || (is_string($requestedYear) && (
                trim($requestedYear) === (string) $recordedYear
                || trim($requestedYear) === (string) $this->fiscalYears->currentIssueYear()
            ))
        ) {
            $payload['year'] = $recordedYear;
        }

        return $payload;
    }

    private function existingResultWithPaymentIfPresent(\PDO $db, array $payload, array $existing, bool $courseInstallment = false): array
    {
        // Fail closed for pre-migration invoices: the complete original request
        // cannot be recovered from the fiscal payload (e.g. the payment block).
        $this->idempotency->assertMatches($payload, (string) ($existing['IDEMPOTENCY_PAYLOAD_HASH'] ?? ''));
        if ($courseInstallment) {
            $this->courseInvoiceCoverage->assertReplay($db, $payload, (string) $existing['UUID_FACTURA']);
        } else {
            $this->linkCommercialOperationIfPresent($db, $payload, (string) $existing['UUID_FACTURA']);
        }
        $result = $this->withPdfJob($db, $this->existingResult($existing));

        if (!array_key_exists('payment', $payload) || $payload['payment'] === null) {
            $result = $this->withStatusProjection($db, $result);

            return $this->appendIssueAudit($db, $payload, $result, true);
        }

        if (!is_array($payload['payment'])) {
            throw SifException::validation('Invalid invoice payment block');
        }

        if ($this->paymentValidator === null || $this->payments === null) {
            throw new \RuntimeException('Invoice payment block requires payment dependencies.');
        }

        $paymentPayload = $this->paymentValidator->validate(
            $this->buildInitialPaymentPayload($payload, $existing['UUID_FACTURA'])
        );
        $payment = $this->payments->findByIdempotencyKey($db, $paymentPayload['idempotency_key'], true);

        if ($payment === null) {
            throw SifException::conflict(
                'Invoice retry expected the original initial payment, but the payment record is missing'
            );
        }

        $this->assertInitialPaymentStillMatches(
            $db,
            $paymentPayload,
            $payment,
            (string) $existing['UUID_FACTURA']
        );

        $result['uuid_payment'] = $payment['UUID_PAYMENT'];

        $result = $this->withStatusProjection($db, $result);

        return $this->appendIssueAudit($db, $payload, $result, true);
    }

    /**
     * Persist the PDF outbox within the same invoice transaction.
     * The uniqueness key belongs to UUID_FACTURA + document type + renderer
     * version, never the source channel or retry request. Replays only
     * recover the existing job and cannot create another fiscal invoice.
     */
    private function withPdfJob(\PDO $db, array $result): array
    {
        $uuid = (string) $result['uuid_factura'];

        // Pre-existing immutable PDFs may have been custodied before the
        // document-job ledger existed. Do not regenerate those on replay.
        if (($result['idempotency_reused'] ?? false) === true
            && $this->documentJobs->findByInvoiceAndType($db, $uuid, 'PDF') === []
        ) {
            $ready = $db->prepare(
                "SELECT ID FROM factura_documents
                 WHERE UUID_FACTURA = ? AND TIPUS = 'PDF' AND ESTAT = 'READY'
                 ORDER BY ID DESC LIMIT 1"
            );
            $ready->execute([$uuid]);
            if ($ready->fetchColumn() !== false) {
                $result['document_status'] = 'READY';
                return $result;
            }
        }

        $job = $this->documentJobs->ensurePending(
            $db,
            $uuid,
            'PDF',
            $this->documentGeneratorVersion,
            'INVOICE-PDF:' . hash('sha256', strtolower($uuid))
        );
        $result['document_status'] = (string) $job['status'];
        $result['document_job'] = [
            'id' => (int) $job['document_job_id'],
            'uuid_job' => (string) $job['uuid_job'],
            'type' => (string) $job['document_type'],
            'generator_version' => (string) $job['generator_version'],
            'status' => (string) $job['status'],
            'reused' => (bool) $job['reused'],
        ];

        return $result;
    }

    private function withStatusProjection(\PDO $db, array $result): array
    {
        $projection = $this->invoices->statusProjection($db, (string) $result['uuid_factura']);
        $result['status'] = [
            'invoice' => $projection['invoice_status'],
            'payment' => $projection['payment_status'],
            'aeat' => $projection['aeat_status'],
            'fiscal_queue' => $projection['fiscal_queue_status'],
            'document' => $projection['document_status'],
            'document_type' => $projection['document_type'],
            'pdf' => $projection['pdf_status'],
        ];
        $result['fiscal_order'] = $projection['fiscal_order'];

        return $result;
    }


    private function appendIssueAudit(
        \PDO $db,
        array $payload,
        array $result,
        bool $reused
    ): array {
        $isBeforePayment = $this->requiresBeforePaymentCoverage($payload);
        $requestId = $this->contextId($payload['request_id'] ?? null, (string) $payload['idempotency_key']);
        $correlationId = $isBeforePayment
            ? 'UC004:' . hash('sha256', (string) $payload['idempotency_key'])
            : $this->contextId($payload['correlation_id'] ?? null, $requestId);
        $occurredAt = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))
            ->format('Y-m-d H:i:s.u');
        $firstRelation = $payload['relations'][0] ?? [];
        $sourceType = strtoupper(trim((string) (
            $payload['source_type'] ?? $firstRelation['source_type'] ?? 'INVOICE'
        )));
        if ($sourceType === '') {
            $sourceType = 'INVOICE';
        }
        if ($isBeforePayment) {
            $sourceType = 'UC004_SELECTION';
        }
        $sourceId = $isBeforePayment
            ? $correlationId
            : ($firstRelation['source_id'] ?? $payload['source_id'] ?? null);
        $actorType = strtoupper(trim((string) ($payload['actor_type'] ?? 'SYSTEM')));
        if (!in_array($actorType, ['HUMAN', 'SYSTEM', 'PROCESS'], true)) {
            $actorType = 'SYSTEM';
        }
        $actorId = $this->nullableContextString($payload['created_by'] ?? null);
        $actorRole = $this->nullableContextString($payload['actor_role'] ?? null);
        $reasonCode = $reused ? 'INVOICE_IDEMPOTENCY_REUSED' : 'INVOICE_ISSUED';
        $operationalReasonCode = $isBeforePayment ? 'UC004_CONFIRMED' : $reasonCode;
        $operationType = $isBeforePayment ? 'ISSUE_INVOICE_BEFORE_PAYMENT' : 'ISSUE_INVOICE';
        $economicImpact = $isBeforePayment
            ? 'PENDING_PAYMENT'
            : (isset($result['uuid_payment']) ? 'PAYMENT_RECORDED' : 'NONE');
        $afterSnapshot = [
            'uuid_factura' => $result['uuid_factura'],
            'num_visible' => $result['num_visible'],
            'uuid_payment' => $result['uuid_payment'] ?? null,
            'status' => $result['status'] ?? [],
            'fiscal_order' => $result['fiscal_order'] ?? null,
            'idempotency_reused' => $reused,
        ];

        if (!$isBeforePayment || !$reused) {
            $this->operationalEvents->append($db, [
                'operation_type' => $operationType,
                'source_type' => $sourceType,
                'source_id' => $sourceId === null ? null : (string) $sourceId,
                'uuid_factura' => (string) $result['uuid_factura'],
                'uuid_payment' => isset($result['uuid_payment']) ? (string) $result['uuid_payment'] : null,
                'fiscal_impact' => 'INVOICE_ISSUED',
                'economic_impact' => $economicImpact,
                'status' => 'COMPLETED',
                'reason_code' => $operationalReasonCode,
                'before_snapshot' => null,
                'after_snapshot' => $afterSnapshot,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'actor_role' => $actorRole,
                'source_channel' => (string) $payload['source_channel'],
                'correlation_id' => $correlationId,
                'occurred_at' => $occurredAt,
            ]);
        }

        $afterJson = json_encode(
            $afterSnapshot,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
        $this->auditEvents->append($db, [
            'request_id' => $requestId,
            'correlation_id' => $correlationId,
            'action' => 'ISSUE_INVOICE',
            'result' => $reused ? 'REUSED' : 'SUCCEEDED',
            'resource_type' => 'FACTURA',
            'resource_id' => (string) $result['uuid_factura'],
            'source_environment' => $this->sourceEnvironment(),
            'source_channel' => (string) $payload['source_channel'],
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'actor_role' => $actorRole,
            'reason_code' => $reasonCode,
            'before_hash' => null,
            'after_hash' => hash('sha256', $afterJson),
            'changeset' => [
                'idempotency_key' => (string) $payload['idempotency_key'],
                'status' => $result['status'] ?? [],
                'fiscal_order' => $result['fiscal_order'] ?? null,
                'idempotency_reused' => $reused,
            ],
            'occurred_at' => $occurredAt,
        ]);

        $result['correlation_id'] = $correlationId;

        return $result;
    }

    private function contextId(mixed $value, string $fallback): string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? $fallback : $value;
    }

    private function nullableContextString(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }

    private function sourceEnvironment(): string
    {
        return match (strtoupper(trim((string) (getenv('SIF_ENV') ?: 'DEVELOPMENT')))) {
            'PROD', 'PRODUCTION' => 'PRODUCTION',
            'PREPROD', 'PREPRODUCTION' => 'PREPRODUCTION',
            'TEST', 'TESTING' => 'TEST',
            'MIGRATION' => 'MIGRATION',
            default => 'DEVELOPMENT',
        };
    }

    private function assertInitialPaymentStillMatches(
        \PDO $db,
        array $paymentPayload,
        array $payment,
        string $uuidFactura
    ): void {
        $storedHash = (string) ($payment['PAYLOAD_HASH'] ?? '');
        $hashVersion = (int) ($payment['PAYLOAD_HASH_VERSION'] ?? 1);

        if ($hashVersion === 1) {
            try {
                $legacyPayload = json_encode(
                    $paymentPayload,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                        | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
                );
            } catch (\JsonException $exception) {
                throw SifException::validation('Invalid payment payload encoding');
            }
            $this->idempotency->assertMatches($legacyPayload, $storedHash);
        } elseif ($hashVersion === 2) {
            $this->idempotency->assertMatches($paymentPayload, $storedHash);
        } else {
            throw SifException::conflict('Unknown payment idempotency hash version');
        }

        $sameTransaction = (string) ($payment['TIPUS_MOVIMENT'] ?? '') === (string) $paymentPayload['movement_type']
            && (string) ($payment['METODE'] ?? '') === (string) $paymentPayload['method']
            && (string) ($payment['SOURCE_CHANNEL'] ?? '') === (string) $paymentPayload['source_channel']
            && $this->moneyEquals($payment['IMPORT'] ?? null, $paymentPayload['amount'])
            && (string) ($payment['DATA_MOVIMENT'] ?? '') === (string) $paymentPayload['movement_date']
            && $this->nullableString($payment['PROVIDER_REF'] ?? null)
                === $this->nullableString($paymentPayload['provider_ref'] ?? null)
            && $this->nullableString($payment['DS_ORDER'] ?? null)
                === $this->nullableString($paymentPayload['ds_order'] ?? null)
            && $this->nullableInt($payment['IDPAG'] ?? null)
                === $this->nullableInt($paymentPayload['idpag'] ?? null)
            && $this->nullableString($payment['REFERENCIA_BANCARIA'] ?? null)
                === $this->nullableString($paymentPayload['reference'] ?? null)
            && $this->nullableString($payment['NOTES'] ?? null)
                === $this->nullableString($paymentPayload['notes'] ?? null)
            && (string) ($payment['ESTAT'] ?? '') === 'CONFIRMED';

        if (!$sameTransaction) {
            throw SifException::conflict(
                'Invoice retry initial payment no longer matches the recorded payment transaction'
            );
        }

        $actual = $this->payments->findAllocations($db, (string) $payment['UUID_PAYMENT']);
        $normalize = function (array $rows, bool $stored): array {
            $result = [];
            foreach ($rows as $row) {
                $result[] = [
                    (string) $row[$stored ? 'UUID_FACTURA' : 'uuid_factura'],
                    $this->exactMoneyCents((string) $row[$stored ? 'IMPORT_ASSIGNAT' : 'amount']),
                    (string) $row[$stored ? 'TIPUS_ASSIGNACIO' : 'allocation_type'],
                ];
            }
            sort($result);
            return $result;
        };
        if ($normalize($actual, true) !== $normalize($paymentPayload['allocations'], false)) {
            throw SifException::conflict('Invoice retry receipt allocations differ from the original');
        }
        // The atomic invoice issuer reuses its initial payment directly,
        // without PaymentService. Apply the same UC-088 recipient boundary
        // after proving that the stored allocation family is unchanged.
        (new PaymentSingleRecipientGuard())->assertLocked($db, $paymentPayload);
    }

    private function moneyEquals(mixed $left, mixed $right): bool
    {
        if (!is_numeric($left) || !is_numeric($right)) {
            return false;
        }

        return number_format((float) $left, 2, '.', '') === number_format((float) $right, 2, '.', '');
    }

    private function nullableString(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    private function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    private function existingResult(array $existing): array
    {
        return [
            'ok' => true,
            'idempotency_reused' => true,
            'uuid_factura' => $existing['UUID_FACTURA'],
            'num_visible' => $existing['NUM_VISIBLE'],
        ];
    }

    private function isRedsysCourseInvoice(array $payload): bool
    {
        return strtoupper(trim((string) ($payload['source_channel'] ?? ''))) === 'REDSYS'
            && str_starts_with(
                strtoupper(trim((string) ($payload['idempotency_key'] ?? ''))),
                'REDSYS|CURS|'
            );
    }

    private static function allowsMissingUc004GateForSyntheticCli(string $environment, string $sapi): bool
    {
        return $sapi === 'cli'
            && in_array(strtolower(trim($environment)), ['test', 'testing'], true);
    }

    private function requiresBeforePaymentCoverage(array $payload): bool
    {
        return (int) ($payload['uc004_invoice_before_payment'] ?? 0) === 1;
    }

    private function isDuplicateKeyException(\PDOException $exception): bool
    {
        return (string) $exception->getCode() === '23000';
    }

    private function isBeforePaymentCoverageConflict(\PDOException $exception): bool
    {
        $detail = (string) ($exception->errorInfo[2] ?? $exception->getMessage());

        return str_contains($detail, 'uq_invoice_before_payment_source');
    }
}




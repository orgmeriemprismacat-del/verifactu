<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class RedsysGroupPaymentIntentService
{
    private RedsysPaymentIntentRepository $intentRecords;
    private RedsysNotificationRepository $notifications;
    private CommercialOperationRepository $operations;

    public function __construct(
        private LegacyGroupSnapshotRepository $legacySnapshots,
        private LegacyGroupInvoicePayloadBuilder $legacyPayloads,
        private GroupInvoiceCommercialStager $commercialStager,
        private RedsysPaymentIntentService $intents,
        private RedsysDsOrderGenerator $orders,
        ?RedsysPaymentIntentRepository $intentRecords = null,
        ?RedsysNotificationRepository $notifications = null,
        ?CommercialOperationRepository $operations = null
    ) {
        $this->intentRecords = $intentRecords ?? new RedsysPaymentIntentRepository();
        $this->notifications = $notifications ?? new RedsysNotificationRepository();
        $this->operations = $operations ?? new CommercialOperationRepository();
    }

    public function create(\PDO $sifDb, \PDO $legacyDb, array $input): array
    {
        // This legacy entrypoint is GRUP-only. An explicit different source
        // type must never acquire UC-130 ownership locks or be silently
        // transformed into a GRUP bank instruction.
        if (array_key_exists('source_type', $input) && $input['source_type'] !== 'GRUP') {
            throw SifException::validation('GRUP legacy payment intent requires source_type GRUP');
        }
        // Reject an unsupported fiscal selection before UC-130 takes owner
        // locks or connects to its commercial authority. This validation does
        // not select a fiscal recipient or bypass the UC-130 ownership gate.
        SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection($input);
        SharedSingleRecipientWorkerBoundary::assertSupported($input, 'GRUP');
        // Opt-in is checked before UC-130 authorization or SQL, including
        // rejection of attempted activation in PRE/PROD.
        $uc091Enabled = Uc091GroupLockedPreIntentBoundary::enabled();
        return Uc130LegacyCheckoutOwnershipGuard::withLegacyIdpag(
            $sifDb,
            $legacyDb,
            $input['idpag'] ?? null,
            fn (): array => CourseCancellationIngressFence::withIdpag($sifDb,$legacyDb,
                $this->positiveInt($input['idpag']??null,'group IDPAG'),
                fn():array=>$this->createInternal($sifDb,$legacyDb,$input,$uc091Enabled))
        );
    }

    /** Separate UC-088 command; legacy group checkout retains its contract. */
    public function createRecipientScoped(
        \PDO $sifDb, \PDO $legacyDb, array $input, array $authoritativeSnapshot
    ): array {
        if (($input['source_type'] ?? null) !== 'GRUP') {
            throw SifException::validation('GRUP recipient intent requires source_type GRUP');
        }
        return Uc130LegacyCheckoutOwnershipGuard::withLegacyIdpag(
            $sifDb, $legacyDb, $input['idpag'] ?? null,
            fn (): array => CourseCancellationIngressFence::withIdpag($sifDb,$legacyDb,
                $this->positiveInt($input['idpag']??null,'group IDPAG'),
                fn():array=>(new SharedRecipientPaymentIntentService($this->intents))->create($sifDb,$input,$authoritativeSnapshot),
                is_array($authoritativeSnapshot['items']??null)?$authoritativeSnapshot['items']:[])
        );
    }

    private function createInternal(\PDO $sifDb, \PDO $legacyDb, array $input, bool $uc091Enabled): array
    {
        // UC-088: cannot silently turn a selected recipient fraction into
        // an operation-wide GRUP charge.
        SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection($input);
        SharedSingleRecipientWorkerBoundary::assertSupported($input, 'GRUP');
        $idpag = $this->positiveInt($input['idpag'] ?? null, 'group IDPAG');
        $requestedAmount = $this->positiveMoney(
            $input['requested_amount'] ?? null,
            'group requested amount'
        );
        $terminal = trim((string) ($input['terminal'] ?? ''));
        if (!preg_match('/^[0-9]{1,3}$/D', $terminal)) {
            throw SifException::validation('Invalid group Redsys terminal');
        }
        $createdBy = trim((string) ($input['created_by'] ?? 'pay-prisma-cat'));

        // An accepted WEB quote is required for the ORIGINAL group price
        // even when the optional UC091 bank-event preflight is not enabled.
        // Read it transactionally; never reconstruct past tariffs from today.
        $ownsWebRead = false;
        if ($sifDb === $legacyDb) {
            throw SifException::conflict('GRUP frozen quote requires independent SIF and WEB connections');
        }
        if (!$legacyDb->inTransaction()) {
            if ($legacyDb->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ') === false
                || !$legacyDb->beginTransaction()) {
                throw SifException::conflict('GRUP frozen quote WEB read transaction is unavailable');
            }
            $ownsWebRead = true;
        }
        try {
        $snapshot = $this->legacySnapshots->loadByIdpag(
            $legacyDb,
            $idpag,
            $requestedAmount
        );
        SharedSingleRecipientWorkerBoundary::assertSupported($snapshot, 'GRUP');
        $confirmation = null;
        if (array_key_exists('billing_confirmation', $input)) {
            $confirmation = GroupBillingConfirmationPolicy::normalize(
                $input['billing_confirmation'], $snapshot, $idpag, $requestedAmount
            );
            $snapshot['confirmed_billing'] = $confirmation['billing'];
            $snapshot['declared_payer'] = $confirmation['payer'];
            $snapshot['billing_confirmed_at'] = $confirmation['confirmed_at'];
            $snapshot['confirmed_group_scope'] = $confirmation['group_scope'];
        }
        // Commercial-only preflight: the actual member set, accepted original
        // unit price and discounted group price are read from UC091's
        // immutable quote journal, not the mutable current pricing table.
        // The WEB price can now be lower than the accepted group tariff.
        // Discover the actual SIF fiscal coverage, never trust the mutable
        // physical price as a new tariff. Recheck under FLOW before staging.
        $nativePricing=getenv('SIF_ENV')==='development'&&ManualLinkedRuntime::fenceEnabled()
            &&(new SharedReceiptRuntimePolicy())->enabled();
        $history=null;
        if($nativePricing){
            $ownRead=!$sifDb->inTransaction();
            if($ownRead&&!$sifDb->beginTransaction())throw SifException::unavailable('GRUP original pricing snapshot unavailable');
            try{$history=Uc004MultilineCommercialBinding::existingDebt($sifDb,'GRUP',$idpag);}
            finally{if($ownRead&&$sifDb->inTransaction())$sifDb->rollBack();}
        }
        $preStage = Uc091GroupCommercialPreflight::previewAndBuild(
            $legacyDb, $snapshot, $idpag, $requestedAmount,
            fn (array $trusted): array => $this->legacyPayloads->build($trusted),$history['debt']??null
        );
        $snapshot = $preStage['snapshot'];
        $invoicePayload = $preStage['invoice_payload'];

        if (!$uc091Enabled) {
            // A frozen commercial quote is NOT proof of a SIF-locked bank
            // event. Keep its price custody for invoice generation without
            // claiming UC091's optional fraction-specific authorizations.
            $snapshot['group_discount_quote_sha256'] =
                $snapshot['uc091_accepted_quote_sha256'];
            foreach (array_keys($snapshot) as $key) {
                if (is_string($key) && str_starts_with($key, 'uc091_')) {
                    unset($snapshot[$key]);
                }
            }
        }

        $totalCents = $this->moneyToCents(
            (string) ($invoicePayload['totals']['total'] ?? '0.00')
        );
        if($history!==null)$totalCents=array_sum(array_column($history['debt'],'cap'));
        $paidBeforeCents = $this->paidBeforeCents($snapshot);
        $pendingBeforeCents = max(0, $totalCents - $paidBeforeCents);
        $requestedCents = $this->moneyToCents($requestedAmount);

        if ($pendingBeforeCents <= 0) {
            throw SifException::conflict('Group obligation is already fully paid');
        }
        if ($requestedCents > $pendingBeforeCents) {
            throw SifException::conflict(
                'Group payment exceeds current pending obligation'
            );
        }

        $ownsTransaction = !$sifDb->inTransaction();
        $uc091Savepoint = null;
        if ($ownsTransaction) {
            if (!$sifDb->beginTransaction()) {
                throw SifException::unavailable('Group SIF transaction could not be started');
            }
        } elseif ($uc091Enabled) {
            // Preserve the caller's earlier work, but never leave an
            // unverified UC091 stage available for an accidental outer COMMIT.
            $uc091Savepoint = 'uc091_group_' . bin2hex(random_bytes(8));
            if ($sifDb->exec('SAVEPOINT ' . $uc091Savepoint) === false) {
                throw SifException::unavailable('UC091 transaction savepoint is unavailable');
            }
        }

        try {
            SensitiveDiscountPaymentFence::beforeIntent($sifDb,['source_type'=>'GRUP','idpag'=>$idpag,'snapshot'=>$snapshot]);
            if($nativePricing&&Uc004MultilineCommercialBinding::existingDebt($sifDb,'GRUP',$idpag)!==$history)
                throw SifException::conflict('GRUP verified fiscal coverage changed before intent');
            (new PaymentLinkSourceBlockGuard())->assertSharedLinkUsable($sifDb,$idpag,$snapshot);
            $invoicePayload = $this->commercialStager->stageAndEnrich(
                $sifDb,
                $snapshot,
                $invoicePayload,
                $idpag,
                (new SharedReceiptRuntimePolicy())->enabled()
            );
            $snapshot = $this->withCommercialReferences(
                $snapshot,
                $invoicePayload,
                $idpag,
                $requestedAmount,
                $this->amount($totalCents),
                $this->amount($paidBeforeCents),
                $this->amount($pendingBeforeCents)
            );

            $uuidOperation = trim((string) ($invoicePayload['uuid_operation'] ?? ''));
            if ($uuidOperation === '') {
                throw SifException::conflict(
                    'Group commercial operation was not staged'
                );
            }
            $operation = $this->operations->findByUuid(
                $sifDb,
                $uuidOperation,
                true
            );
            if ($operation === null) {
                throw SifException::conflict(
                    'Group commercial operation disappeared during intent creation'
                );
            }
            (new LateDiscountPendingReviewFence())->assertReady(
                $sifDb, (string) $operation['UUID_OPERATION']
            );
            (new LateDiscountPendingReviewFence())->assertSnapshotItemsReady(
                $sifDb, $snapshot['items'] ?? [], $idpag
            );

            // Do not offer new TPV sessions after an atomic school takeover.
            (new GroupSchoolPayerTakeoverGuard())
                ->assertOriginalGroupCheckoutAllowed($sifDb, $idpag);

            $replaced=RedsysLocalCheckoutRetry::scope($sifDb,'GRUP',$idpag,null,$uuidOperation,($input['fresh_checkout']??false)===true);
            foreach($replaced as $old)if(($operation['UUID_INTENT']??null)===$old['UUID_INTENT'])$operation['UUID_INTENT']=null;
            $linkedInvoice = trim((string) ($operation['UUID_FACTURA'] ?? ''));
            if ($linkedInvoice === '' && $paidBeforeCents > 0) {
                throw SifException::conflict(
                    'Group has legacy payments before the first SIF invoice and requires reconciliation'
                );
            }

            $sharedEnabled = (new SharedReceiptRuntimePolicy())->enabled();
            if ($sharedEnabled) {
                // The shared atomic worker cannot derive an online payer
                // from respGrups, invoice PAYER or legacy POST. Stop before
                // generating a Redsys order if PAY was not confirmed.
                if ($confirmation === null) {
                    throw SifException::conflict('Atomic GRUP checkout requires SIF-validated PAY fiscal confirmation');
                }
                (new SharedAtomicIntentConfirmationGate())->assertConfirmed(
                    $snapshot, 'GRUP', $idpag, $requestedAmount
                );
                // Reject an invalid responsible/contact BEFORE Redsys can charge.
                // The notification must not be the first post-charge failure.
                GroupPaymentNotificationService::assertFrozenSourceReady($snapshot);
                (new SharedReceiptRuntimePolicy())->assertDevelopmentDatabase($sifDb);
                // This is only a pre-Redsys guard. The callback will re-read
                // the signed intent, fiscal family and money under its own
                // single transaction. Never approve from the legacy balance.
                $scope = (new \Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository())
                    ->lockForNewInvoice($sifDb, $uuidOperation, $idpag);
                $fiscal = $scope['fiscal'];
                if ($this->moneyToCents($fiscal['contract_total']) !== $totalCents
                    || $this->moneyToCents($fiscal['paid_before']) !== $paidBeforeCents) {
                    throw SifException::conflict('Legacy and locked SIF group balances differ before Redsys');
                }
                if ($uc091Enabled) {
                    // Inside uncommitted SIF staging and locked invoice graph.
                    // On failure no DS_ORDER or external banking effect exists.
                    $snapshot = Uc091GroupLockedPreIntentBoundary::verify(
                        $sifDb, $legacyDb, $snapshot, $invoicePayload, $fiscal,
                        $idpag, $requestedAmount,
                        fn (array $verified): array => $this->legacyPayloads->build($verified)
                    );
                }
                // The operation's historical PAYER is a fiscal recipient,
                // never the PAY-declared bank payer. Reject conflicts before
                // opening Redsys instead of failing after a confirmed charge.
                (new SharedCheckoutFiscalRecipientPreflightGuard())->assertLockedCompatible(
                    $sifDb, $uuidOperation, $confirmation['billing'],
                    $scope['recipient_key']
                );
                (new ConfirmedReceiptInvoiceRoutingPolicy())->plan(
                    $fiscal['contract_total'],
                    $fiscal['paid_before'],
                    $requestedAmount,
                    $fiscal['issued_coverage'],
                    $idpag,
                    'GROUP_INTENT_PREFLIGHT:' . $idpag,
                    'ON_RECEIPT'
                );
                (new \Prisma\Sif\Repository\SharedReceiptFundCoverageRepository())
                    ->assertPriorCoverageForCheckout($sifDb, $uuidOperation, $fiscal);
            } else {
                // Preserve the legacy full-invoice rule when the new route
                // is disabled (always disabled in PRE/PROD).
                $coverageGuard = new GroupLegacyFullInvoiceGuard();
                if ($linkedInvoice === '') {
                    $coverageGuard->assertNewInvoiceWouldBeFullCoverage(
                        $this->amount($totalCents), $requestedAmount
                    );
                } else {
                    $coverageGuard->assertExistingInvoiceHasFullCoverage(
                        $sifDb, $uuidOperation, $linkedInvoice,
                        $this->amount($totalCents)
                    );
                }
            }

            if ($linkedInvoice !== '' && !$sharedEnabled) {
                $sifPaidBeforeCents = $this->moneyToCents(
                    $this->paidTotalForInvoice($sifDb, $linkedInvoice)
                );
                if ($sifPaidBeforeCents !== $paidBeforeCents) {
                    throw SifException::conflict(
                        'Group legacy payment projection differs from SIF invoice and requires reconciliation'
                    );
                }

                $paidBeforeCents = $sifPaidBeforeCents;
                $pendingBeforeCents = max(0, $totalCents - $paidBeforeCents);
                if ($pendingBeforeCents <= 0) {
                    throw SifException::conflict('Group obligation is already fully paid');
                }
                if ($requestedCents > $pendingBeforeCents) {
                    throw SifException::conflict(
                        'Group payment exceeds current SIF invoice pending balance'
                    );
                }

                $snapshot = $this->withCommercialReferences(
                    $snapshot,
                    $invoicePayload,
                    $idpag,
                    $requestedAmount,
                    $this->amount($totalCents),
                    $this->amount($paidBeforeCents),
                    $this->amount($pendingBeforeCents)
                );
            }

            $eventSourceId = 'IDPAG:' . $idpag
                . '|PAID_BEFORE:' . $paidBeforeCents;
            if ($uc091Enabled) {
                // Last immutable snapshot boundary, for BOTH new and reused
                // bank orders. A fraction is not the full commercial price.
                (new GroupIntentSnapshotValidator())->validate(
                    $snapshot, $idpag, $eventSourceId, $requestedAmount
                );
            }

            // Balance may have changed through a manual or historic receipt.
            // Inspect the entire IDPAG, not just this PAID_BEFORE state.
            $this->intents->assertRetiredSharedOrdersStillUnpaid($sifDb, 'GRUP', $idpag);
            if ($this->intentRecords->hasUnsettledValidatedByIdpag($sifDb, 'GRUP', $idpag)) {
                throw SifException::conflict('Earlier group Redsys callback must settle before another receipt');
            }
            $unnotified = $this->intentRecords->findUnnotifiedByIdpag(
                $sifDb, 'GRUP', $idpag, true, true, true
            );
            if (count($unnotified) > 1) {
                throw SifException::conflict(
                    'Multiple pending Redsys intents exist for the same group payment state'
                );
            }
            if (count($unnotified) === 1) {
                if (($unnotified[0]['SOURCE_ID'] ?? null) !== $eventSourceId) {
                    throw SifException::conflict('Earlier group Redsys order requires reconciliation after balance change');
                }
                // The signed ingress journal commits independently BEFORE
                // redsys_notifications is written. A still-unnotified order
                // can therefore already have an irrevocable bank outcome.
                // Never hand that DS_ORDER back to the TPV as a safe retry.
                $this->assertNoBankEvidenceForReuse($sifDb, $unnotified[0]);
                if ($confirmation !== null) {
                    $oldSnapshot = json_decode((string) ($unnotified[0]['SNAPSHOT_JSON'] ?? ''), true);
                    if (!is_array($oldSnapshot)) {
                        throw SifException::conflict('Pending group intent has no immutable snapshot');
                    }
                    GroupBillingConfirmationPolicy::assertSameFrozen($oldSnapshot, $confirmation);
                    $originalConfirmedAt = trim((string) ($oldSnapshot['billing_confirmed_at'] ?? ''));
                    if ($originalConfirmedAt === '') {
                        throw SifException::conflict('Pending group intent lacks original billing confirmation');
                    }
                    $snapshot['billing_confirmed_at'] = $originalConfirmedAt;
                }
                $result = $this->reuseIntent(
                    $unnotified[0],
                    $idpag,
                    $eventSourceId,
                    $requestedAmount,
                    $terminal,
                    $snapshot
                );
                $summary = $this->summary(
                    $uuidOperation, $idpag, $requestedAmount, $totalCents,
                    $paidBeforeCents, $pendingBeforeCents,
                    (array) ($invoicePayload['billing'] ?? [])
                );
                if ($ownsTransaction && !$sifDb->commit()) {
                    throw SifException::unavailable('Group SIF COMMIT was not confirmed; reconcile before retry');
                }
                if ($uc091Savepoint !== null
                    && $sifDb->exec('RELEASE SAVEPOINT ' . $uc091Savepoint) === false) {
                    throw SifException::unavailable('UC091 transaction savepoint could not be released');
                }

                return $result + $summary;
            }

            if ($this->intentRecords->hasValidatedNotificationForSource(
                $sifDb,
                'GRUP',
                $eventSourceId
            )) {
                throw SifException::conflict(
                    'Previous group payment callback is validated but legacy payment state has not advanced'
                );
            }

            $linkedIntent = trim((string) ($operation['UUID_INTENT'] ?? ''));
            if ($linkedInvoice === '' && $linkedIntent !== '') {
                throw SifException::conflict(
                    'Group obligation already has a first Redsys intent awaiting invoice reconciliation'
                );
            }

            $result = $this->intents->create($sifDb, [
                'ds_order' => $this->orders->generate(),
                'idpag' => $idpag,
                'source_type' => 'GRUP',
                'source_id' => $eventSourceId,
                'expected_amount' => $requestedAmount,
                'currency' => 'EUR',
                'terminal' => $terminal,
                'snapshot' => $snapshot,
                'created_by' => $createdBy,
                'expires_at' => RedsysLocalCheckoutRetry::deadline($input['expires_at']??null),
            ]);

            if ($linkedIntent === '') {
                $this->operations->linkIntent(
                    $sifDb,
                    $uuidOperation,
                    (string) $result['uuid_intent']
                );
            }

            $summary = $this->summary(
                $uuidOperation, $idpag, $requestedAmount, $totalCents,
                $paidBeforeCents, $pendingBeforeCents,
                (array) ($invoicePayload['billing'] ?? [])
            );
            if ($ownsTransaction && !$sifDb->commit()) {
                throw SifException::unavailable('Group SIF COMMIT was not confirmed; reconcile before retry');
            }
            if ($uc091Savepoint !== null
                && $sifDb->exec('RELEASE SAVEPOINT ' . $uc091Savepoint) === false) {
                throw SifException::unavailable('UC091 transaction savepoint could not be released');
            }

            return $result + $summary;
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $sifDb->inTransaction()) {
                if (!$sifDb->rollBack()) {
                    throw SifException::unavailable('Group SIF rollback was not confirmed; manual reconciliation required');
                }
            } elseif ($uc091Savepoint !== null && $sifDb->inTransaction()) {
                if ($sifDb->exec('ROLLBACK TO SAVEPOINT ' . $uc091Savepoint) === false
                    || $sifDb->exec('RELEASE SAVEPOINT ' . $uc091Savepoint) === false) {
                    throw SifException::unavailable('UC091 stage rollback failed; enclosing transaction must be rolled back');
                }
            }
            throw $exception;
        }
        } finally {
            // The WEB-side read transaction is independent: it never writes
            // or commits academic rows, and cannot make two DBs atomic.
            // SIF decides rollback/commit for its own staged operations.
            if ($ownsWebRead && $legacyDb->inTransaction() && !$legacyDb->rollBack()) {
                throw SifException::unavailable('GRUP frozen WEB quote read cleanup failed; reconcile response');
            }
        }
    }

    private function withCommercialReferences(
        array $snapshot,
        array $invoicePayload,
        int $idpag,
        string $amount,
        string $total,
        string $paidBefore,
        string $pendingBefore
    ): array {
        $uuidOperation = trim((string) ($invoicePayload['uuid_operation'] ?? ''));
        $snapshot['operation'] = ['uuid' => $uuidOperation];
        $snapshot['payment'] = [
            'idpag' => $idpag,
            'amount' => $amount,
            'total' => $total,
            'paid_before' => $paidBefore,
            'pending_before' => $pendingBefore,
        ];

        $linesByInscription = [];
        foreach ((array) ($invoicePayload['lines'] ?? []) as $line) {
            if (!is_array($line)) {
                continue;
            }
            $sourceId = (int) ($line['source_id'] ?? 0);
            $uuidLine = trim((string) ($line['uuid_operation_line'] ?? ''));
            if ($sourceId > 0 && $uuidLine !== '') {
                $linesByInscription[$sourceId] = $uuidLine;
            }
        }

        foreach ((array) ($snapshot['items'] ?? []) as $index => $item) {
            if (!is_array($item) || !is_array($item['inscription'] ?? null)) {
                throw SifException::validation('Invalid group item snapshot');
            }
            $idInsc = (int) ($item['inscription']['ID'] ?? 0);
            $uuidLine = trim((string) ($linesByInscription[$idInsc] ?? ''));
            if ($idInsc <= 0 || $uuidLine === '') {
                throw SifException::conflict(
                    'Group commercial line could not be mapped to snapshot inscription'
                );
            }
            $snapshot['items'][$index]['operation_line_uuid'] = $uuidLine;
        }

        return $snapshot;
    }

    private function reuseIntent(
        array $intent,
        int $idpag,
        string $eventSourceId,
        string $amount,
        string $terminal,
        array $snapshot
    ): array {
        $matches = (int) ($intent['IDPAG'] ?? 0) === $idpag
            && (string) ($intent['SOURCE_TYPE'] ?? '') === 'GRUP'
            && (string) ($intent['SOURCE_ID'] ?? '') === $eventSourceId
            && $this->moneyEquals($intent['EXPECTED_AMOUNT'] ?? null, $amount)
            && (string) ($intent['CURRENCY'] ?? '') === 'EUR'
            && (string) ($intent['TERMINAL'] ?? '') === $terminal
            && $this->canonicalSnapshot((string) ($intent['SNAPSHOT_JSON'] ?? ''))
                === $this->canonicalSnapshot($snapshot);

        if (!$matches) {
            throw SifException::conflict(
                'Existing group Redsys intent conflicts with current authoritative state'
            );
        }

        // The same literal DS_ORDER must survive the whole bank-signature flow.
        // An old malformed row must not be offered back as a usable checkout.
        $dsOrder = $intent['DS_ORDER'] ?? null;
        if (!is_string($dsOrder)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder) !== 1) {
            throw SifException::conflict('Existing group Redsys intent has an invalid DS_ORDER');
        }

        $status = strtoupper(trim((string) ($intent['STATUS'] ?? '')));
        if ($status !== 'PENDING') {
            throw SifException::conflict(
                'Existing group Redsys intent is not pending'
            );
        }

        // Only an explicit SQL NULL is the historical no-TTL contract.
        // Empty/malformed dates must never silently reopen a Redsys checkout.
        if (!array_key_exists('EXPIRES_AT', $intent)) {
            throw SifException::conflict('Existing Redsys intent has no expiry field');
        }
        $expiresAt = $intent['EXPIRES_AT'];
        if ($expiresAt !== null) {
            if (!is_string($expiresAt)) {
                throw SifException::conflict('Existing Redsys intent has an invalid expiry');
            }
            // Strict UTC bank-intent deadline; PHP must not normalize an invalid calendar date.
            $utc = new \DateTimeZone('UTC');
            $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $expiresAt, $utc);
            if (!$expiry instanceof \DateTimeImmutable
                || $expiry->format('Y-m-d H:i:s') !== $expiresAt
                || $expiry <= new \DateTimeImmutable('now', $utc)
            ) {
                throw SifException::conflict(
                    'Existing group Redsys intent expired and requires reconciliation'
                );
            }
        }

        // Reused intents expose the same contract as newly created ones,
        // so PAY can reject tampered or stale Redsys terms before redirect.
        return [
            'uuid_intent' => (string) $intent['UUID_INTENT'],
            'ds_order' => $dsOrder,
            'status' => (string) $intent['STATUS'],
            'idempotency_reused' => true,
            'idpag' => $idpag,
            'source_type' => 'GRUP',
            'source_id' => $eventSourceId,
            'expected_amount' => $amount,
            'currency' => 'EUR',
            'terminal' => $terminal,
        ];
    }

    /**
     * Fail closed when a signed callback was durably archived but the
     * notification/worker transaction has not yet finished. The pending
     * intent itself was read FOR UPDATE by the caller in the same transaction.
     *
     * Current/locking reads avoid a stale REPEATABLE READ snapshot. The
     * order-lock-vs-gap-lock behaviour still needs two-session MySQL tests.
     */
    private function assertNoBankEvidenceForReuse(\PDO $db, array $intent): void
    {
        $order = $intent['DS_ORDER'] ?? null;
        $uuid = $intent['UUID_INTENT'] ?? null;
        if (!$db->inTransaction()
            || !is_string($order)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_string($uuid) || $uuid === '') {
            throw SifException::conflict('Group bank identity must be locked before reuse');
        }

        // These rows can exist BEFORE the legacy notification row.
        // No missing-table fallback: incomplete journal/claim/queue schema
        // is NOT evidence that it is safe to hand the bank order out again.
        foreach ([
            'redsys_signed_callback_evidence',
            'redsys_notifications',
            'payment_transaction',
        ] as $table) {
            $sql = 'SELECT 1 FROM ' . $table
                . ' WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ? LIMIT 1 FOR UPDATE';
            $stmt = $db->prepare($sql);
            $stmt->execute([$order, $order]);
            if ($stmt->fetchColumn() !== false) {
                throw SifException::conflict(
                    'Group bank order has payment evidence and requires reconciliation'
                );
            }
        }

        $claim = $db->prepare(
            'SELECT 1 FROM payment_external_receipt_claim'
            . ' WHERE RECEIPT_KEY = ? LIMIT 1 FOR UPDATE'
        );
        $claim->execute(['DS_ORDER|' . $order]);
        if ($claim->fetchColumn() !== false) {
            throw SifException::conflict(
                'Group order has an external receipt claim and requires reconciliation'
            );
        }

        $queued = $db->prepare(
            'SELECT 1 FROM redsys_callback_queue WHERE UUID_INTENT = ? LIMIT 1 FOR UPDATE'
        );
        $queued->execute([$uuid]);
        if ($queued->fetchColumn() !== false) {
            throw SifException::conflict(
                'Group order has a queued receipt and requires reconciliation'
            );
        }
    }

    private function paidBeforeCents(array $snapshot): int
    {
        $sum = 0;
        foreach ((array) ($snapshot['items'] ?? []) as $item) {
            if (!is_array($item) || !is_array($item['inscription'] ?? null)) {
                throw SifException::validation('Invalid group item snapshot');
            }
            $sum += $this->moneyToCents(
                (string) ($item['inscription']['PAGAMENT'] ?? '0.00')
            );
        }

        return $sum;
    }

    private function summary(
        string $uuidOperation,
        int $idpag,
        string $amount,
        int $totalCents,
        int $paidBeforeCents,
        int $pendingBeforeCents,
        array $billing
    ): array {
        $name = trim((string) ($billing['name'] ?? ''));
        $nif = trim((string) ($billing['nif'] ?? ''));
        if ($name === '' || $nif === '') {
            throw SifException::conflict(
                'Group authoritative billing identity is incomplete'
            );
        }

        return [
            'uuid_operation' => $uuidOperation,
            'idpag' => $idpag,
            'amount' => $amount,
            'total_amount' => $this->amount($totalCents),
            'paid_before' => $this->amount($paidBeforeCents),
            'pending_before' => $this->amount($pendingBeforeCents),
            'billing' => [
                'name' => $name,
                'nif' => $nif,
                'email' => trim((string) ($billing['email'] ?? '')),
            ],
        ];
    }

    private function paidTotalForInvoice(\PDO $db, string $uuidFactura): string
    {
        // Reuse the SIF ledger authority also used by the invoice worker:
        // only CONFIRMED movements, exact integer cents, no silent clamp.
        // An over-refund or unrecognised confirmed movement is REVIEW/409.
        return (new ConfirmedInvoicePaymentBalanceReader())
            ->totalForInvoice($db, $uuidFactura);
    }

    private function positiveInt(mixed $value, string $label): int
    {
        // The signed PAY API sends an integer IDPAG. Preserve exact legacy
        // decimal strings only when they encode that same positive integer.
        // A boolean, float, whitespace, leading zero or overflow cannot
        // silently become a different group before any SIF/WEB lookup.
        if (is_int($value)) {
            if ($value > 0) return $value;
        } elseif (is_string($value)
            && preg_match('/^[1-9][0-9]*$/D', $value) === 1
            && (string) (int) $value === $value) {
            return (int) $value;
        }
        throw SifException::validation('Invalid ' . $label);
    }

    private function positiveMoney(mixed $value, string $label): string
    {
        // The PAY client sends a canonical DECIMAL string. Do not convert a
        // boolean, integer, float, leading zero or malformed subcent into a
        // different immutable bank amount before SIF intent creation.
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $value) !== 1) {
            throw SifException::validation('Invalid ' . $label);
        }
        $cents = $this->moneyToCents($value);
        if ($cents <= 0) {
            throw SifException::validation('Invalid ' . $label);
        }
        return $this->amount($cents);
    }

    private function moneyToCents(string $value): int
    {
        $raw = trim(str_replace(',', '.', $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation('Invalid money amount');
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

    private function moneyEquals(mixed $left, mixed $right): bool
    {
        // Reusing a DS_ORDER is only safe for a byte-exact canonical
        // DECIMAL snapshot; floats, exponents and subcents must not
        // become equal by rounding before the bank.
        if (!is_string($left) || !is_string($right)) {
            return false;
        }
        $canonical = '/^(?:0|[1-9][0-9]{0,9})\\.[0-9]{2}$/D';
        return preg_match($canonical, $left) === 1
            && preg_match($canonical, $right) === 1
            && hash_equals($left, $right);
    }

    private function canonicalSnapshot(string|array $snapshot): string
    {
        if (is_string($snapshot)) {
            $snapshot = json_decode($snapshot, true);
            if (!is_array($snapshot)) {
                return '';
            }
        }

        $json = json_encode(
            $this->canonicalize($snapshot),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        return $json === false ? '' : $json;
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
}



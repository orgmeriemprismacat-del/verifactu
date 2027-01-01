<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class RedsysPackPaymentIntentService
{
    private PackPaymentCommercialStager $commercialStager;
    private RedsysPaymentIntentRepository $intentRecords;
    private RedsysNotificationRepository $notifications;

    public function __construct(
        private RedsysPaymentIntentService $intents,
        ?PackPaymentCommercialStager $commercialStager = null,
        ?RedsysPaymentIntentRepository $intentRecords = null,
        ?RedsysNotificationRepository $notifications = null
    ) {
        $this->commercialStager = $commercialStager
            ?? new PackPaymentCommercialStager(new UuidGenerator());
        $this->intentRecords = $intentRecords ?? new RedsysPaymentIntentRepository();
        $this->notifications = $notifications ?? new RedsysNotificationRepository();
    }

    public function create(\PDO $db, array $input, ?\PDO $checkoutReader = null): array
    {
        // Preserve createInternal()'s accepted PACK spelling, but reject a
        // foreign/invalid source type before UC-130 consults owner authority.
        if (!is_string($input['source_type'] ?? null)
            || strtoupper(trim($input['source_type'])) !== 'PACK') {
            throw SifException::validation('PACK payment intent requires source_type PACK');
        }
        // Ordinary PACK cannot defer rejection of a selected recipient until
        // after UC-130 has acquired ownership/checkout locks.
        SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection($input);
        return Uc130LegacyCheckoutOwnershipGuard::withConfiguredLegacyIdpag($db,$input['idpag']??null,
            fn():array=>$this->createInternal($db,$input),8,
            is_array($input['snapshot']['items']??null)?$input['snapshot']['items']:[], $checkoutReader);
    }

    /** Separate UC-088 command; the legacy create() keeps rejecting selectors. */
    public function createRecipientScoped(\PDO $db, array $input, array $authoritativeSnapshot): array
    {
        if (($input['source_type'] ?? null) !== 'PACK') {
            throw SifException::validation('PACK recipient intent requires source_type PACK');
        }
        return Uc130LegacyCheckoutOwnershipGuard::withConfiguredLegacyIdpag(
            $db, $input['idpag'] ?? null,
            fn (): array => (new SharedRecipientPaymentIntentService($this->intents))
                ->create($db, $input, $authoritativeSnapshot),8,
            is_array($authoritativeSnapshot['items']??null)?$authoritativeSnapshot['items']:[]
        );
    }

    private function createInternal(\PDO $db,array $input): array
    {
        // Never collapse a nested fiscal selection into a legacy whole-PACK CHARGE.
        // The UC088_V1 command enters through createRecipientScoped() instead.
        SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection($input);
        $sourceType = strtoupper(trim((string) ($input['source_type'] ?? '')));
        if ($sourceType !== 'PACK') {
            throw SifException::validation('PACK payment intent requires source_type PACK');
        }

        $idpag = $this->positiveInt($input['idpag'] ?? null, 'PACK IDPAG');
        $expectedAmount = $this->positiveMoney(
            $input['expected_amount'] ?? null,
            'PACK expected amount'
        );
        $currency = strtoupper(trim((string) ($input['currency'] ?? 'EUR')));
        if ($currency !== 'EUR') {
            throw SifException::validation('PACK payment intent currency must be EUR');
        }
        $terminal = trim((string) ($input['terminal'] ?? ''));
        if (!preg_match('/^[0-9]{1,3}$/D', $terminal)) {
            throw SifException::validation('Invalid PACK Redsys terminal');
        }

        // The existing writer covers ONE verified fiscal recipient per
        // bank charge. Per-recipient payment scopes must be processed by
        // a separately reconciled writer, never silently discarded here.
        foreach (['recipient_payment_scope', 'confirmed_recipient_payment_scope',
                  'selected_inscription_ids', 'recipient_key'] as $field) {
            if (array_key_exists($field, $input)) {
                throw SifException::conflict(
                    'PACK per-recipient payment requires separate SIF intent staging'
                );
            }
        }
        $snapshot = $input['snapshot'] ?? null;
        if (!is_array($snapshot) || $snapshot === []) {
            throw SifException::validation('PACK payment intent snapshot is required');
        }
        // F-01 / DEC-UC088: PAY cannot inject per-inscription fiscal
        // recipients. One verified fiscal recipient is bound to each CHARGE.
        // Mixed recipients require distinct payments, not a shared intent.
        SharedSingleRecipientWorkerBoundary::assertSupported($snapshot, 'PACK');
        self::assertNoUntrustedFiscalRecipients($snapshot);
        $pack = $snapshot['pack'] ?? null;
        if (!is_array($pack)) {
            throw SifException::validation('PACK snapshot requires pack metadata');
        }
        $packId = $this->positiveInt(
            $pack['ID_PACK'] ?? $pack['id_pack'] ?? $pack['id'] ?? null,
            'pack.ID_PACK'
        );
        $sourceId = trim((string) ($input['source_id'] ?? ''));
        if ($sourceId !== (string) $packId) {
            throw SifException::conflict('PACK source ID does not match authoritative snapshot');
        }

        // Opt-in: no PACK Redsys intent may be prepared without human fiscal
        // confirmation bound to the exact signed PAY commercial snapshot.
        $fiscalConfirmEnabled = filter_var(
            getenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN
        );
        if (!$fiscalConfirmEnabled && array_key_exists('billing_confirmation', $input)
            && $input['billing_confirmation'] !== null) {
            throw SifException::conflict('PAY sent PACK fiscal confirmation but SIF cutover is disabled');
        }
        if (!$fiscalConfirmEnabled && (array_key_exists('confirmed_billing', $snapshot)
            || array_key_exists('declared_payer', $snapshot)
            || array_key_exists('confirmed_pack_scope', $snapshot)
            || array_key_exists('billing_confirmed_at', $snapshot))) {
            throw SifException::conflict('PACK fiscal fields cannot be supplied without SIF verification');
        }
        if ($fiscalConfirmEnabled) {
            if (isset($snapshot['confirmed_billing']) || isset($snapshot['confirmed_pack_scope'])) {
                throw SifException::conflict('PACK fiscal fields must be created by SIF, not supplied in snapshot');
            }
            $confirmation = PackBillingConfirmationPolicy::normalize(
                $input['billing_confirmation'] ?? null, $snapshot, $idpag, $packId, $expectedAmount
            );
            $snapshot['confirmed_billing'] = $confirmation['billing'];
            $snapshot['declared_payer'] = $confirmation['payer'];
            $snapshot['billing_confirmed_at'] = $confirmation['confirmed_at'];
            $snapshot['confirmed_pack_scope'] = $confirmation['pack_scope'];
        }

        $createdBy = trim((string) ($input['created_by'] ?? ''));
        if ((new SharedReceiptRuntimePolicy())->enabled()) {
            // Never open a new shared Redsys charge without immutable PAY
            // payer and fiscal confirmation. Historical intents remain
            // readable by the separately verified worker replay path.
            if (!$fiscalConfirmEnabled) {
                throw SifException::conflict('Atomic PACK checkout requires the SIF fiscal confirmation cutover');
            }
            (new SharedAtomicIntentConfirmationGate())->assertConfirmed(
                $snapshot, 'PACK', $idpag, $expectedAmount
            );
            (new SharedReceiptRuntimePolicy())->assertDevelopmentDatabase($db);
            return $this->createSharedFractionIntent(
                $db, $input, $snapshot, $idpag, $packId,
                $expectedAmount, $terminal, $createdBy
            );
        }
        $ownsTransaction = !$db->inTransaction();
        if ($ownsTransaction) {
            if (!$db->beginTransaction()) {
                throw SifException::unavailable('PACK SIF transaction could not start');
            }
        }

        try {
            SensitiveDiscountPaymentFence::beforeIntent($db,['source_type'=>'PACK','idpag'=>$idpag,'snapshot'=>$snapshot]);
            (new PaymentLinkSourceBlockGuard())->assertSharedLinkUsable($db,$idpag,$snapshot);
            $staged = $this->commercialStager->stage(
                $db,
                $snapshot,
                $idpag,
                $expectedAmount,
                $createdBy
            );

            (new LateDiscountPendingReviewFence())->assertReady(
                $db, (string) $staged['uuid_operation']
            );
            (new LateDiscountPendingReviewFence())->assertSnapshotItemsReady(
                $db, $snapshot['items'] ?? [], $idpag
            );
            $snapshot = $this->withCommercialReferences(
                $snapshot,
                (string) $staged['uuid_operation'],
                (array) $staged['line_uuids_by_ordinal']
            );

            $replaced=RedsysLocalCheckoutRetry::scope($db,'PACK',$idpag,null,(string)$staged['uuid_operation'],($input['fresh_checkout']??false)===true);
            foreach($replaced as $old){
                if(($staged['uuid_intent']??null)===$old['UUID_INTENT'])$staged['uuid_intent']=null;
                if(($input['ds_order']??null)===$old['DS_ORDER'])$input['ds_order']=(new RedsysDsOrderGenerator())->generate();
            }
            $this->intents->assertRetiredSharedOrdersStillUnpaid($db, 'PACK', $idpag);

            if ($staged['uuid_intent'] !== null) {
                $existing = $this->intentRecords->findByUuid(
                    $db,
                    (string) $staged['uuid_intent'],
                    true
                );
                $result = $this->existingIntentResult(
                    $db,
                    $existing,
                    $input,
                    $idpag,
                    $packId,
                    $expectedAmount,
                    $terminal,
                    $snapshot,
                    $staged
                );

                if ($ownsTransaction && !$db->commit()) {
                    throw SifException::unavailable('PACK SIF COMMIT was not confirmed; reconcile before retry');
                }

                return $result;
            }

            $intentInput = $input;
            $intentInput['idpag'] = $idpag;
            $intentInput['source_type'] = 'PACK';
            $intentInput['source_id'] = (string) $packId;
            $intentInput['expected_amount'] = $expectedAmount;
            $intentInput['currency'] = 'EUR';
            $intentInput['terminal'] = $terminal;
            $intentInput['snapshot'] = $snapshot;
            $intentInput['created_by'] = $createdBy;

            $intentInput['expires_at']=RedsysLocalCheckoutRetry::deadline($intentInput['expires_at']??null);
            $intent = $this->intents->create($db, $intentInput);
            $this->commercialStager->attachIntent(
                $db,
                (string) $staged['uuid_operation'],
                (string) $intent['uuid_intent']
            );

            if ($ownsTransaction && !$db->commit()) {
                throw SifException::unavailable('PACK SIF COMMIT was not confirmed; reconcile before retry');
            }

            return $intent + [
                'uuid_operation' => (string) $staged['uuid_operation'],
                'operation_line_uuids' => array_values(
                    (array) $staged['line_uuids_by_ordinal']
                ),
            ];
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $db->inTransaction() && !$db->rollBack()) {
                throw SifException::unavailable('PACK SIF rollback was not confirmed');
            }
            throw $exception;
        }
    }

    /**
     * Separate DEV/TEST path. One commercial PACK obligation can have several
     * Redsys receipts but each unpaid state gets at most one pending intent.
     * The full operation is staged independently of the current fraction.
     */
    private function createSharedFractionIntent(
        \PDO $db,
        array $input,
        array $snapshot,
        int $idpag,
        int $packId,
        string $requestedAmount,
        string $terminal,
        string $createdBy
    ): array {
        $contract = 0;
        $items = $snapshot['items'] ?? null;
        if (!is_array($items) || count($items) < 2) {
            throw SifException::validation('Fractional PACK requires immutable multi-course lines');
        }
        foreach ($items as $item) {
            $inscription = is_array($item) ? ($item['inscription'] ?? null) : null;
            if (!is_array($inscription) || !is_string($inscription['TOTAL'] ?? null)) {
                throw SifException::validation('Missing exact PACK commercial invoice line');
            }
            $contract += $this->strictCents($inscription['TOTAL']);
        }
        $contractTotal = $this->money($contract);
        if ($this->strictCents($requestedAmount) > $contract) {
            throw SifException::conflict('Requested PACK fraction exceeds commercial contract');
        }

        $owns = !$db->inTransaction();
        if ($owns) {
            if (!$db->beginTransaction()) {
                throw SifException::unavailable('PACK SIF transaction could not start');
            }
        }
        try {
            SensitiveDiscountPaymentFence::beforeIntent($db,['source_type'=>'PACK','idpag'=>$idpag,'snapshot'=>$snapshot]);
            (new PaymentLinkSourceBlockGuard())->assertSharedLinkUsable($db,$idpag,$snapshot);
            $staged = $this->commercialStager->stage(
                $db, $snapshot, $idpag, $contractTotal, $createdBy
            );
            $operation = strtolower((string) $staged['uuid_operation']);
            (new LateDiscountPendingReviewFence())->assertReady($db, $operation);
            (new LateDiscountPendingReviewFence())->assertSnapshotItemsReady(
                $db, $snapshot['items'] ?? [], $idpag
            );
            $snapshot = $this->withCommercialReferences(
                $snapshot, $operation, (array) $staged['line_uuids_by_ordinal']
            );
            $snapshot['payment'] = [
                'idpag' => $idpag, 'amount' => $requestedAmount,
            ];

            $replaced=RedsysLocalCheckoutRetry::scope($db,'PACK',$idpag,null,$operation,($input['fresh_checkout']??false)===true);
            foreach($replaced as $old){
                if(($staged['uuid_intent']??null)===$old['UUID_INTENT'])$staged['uuid_intent']=null;
                if(($input['ds_order']??null)===$old['DS_ORDER'])$input['ds_order']=(new RedsysDsOrderGenerator())->generate();
            }
            $locked = (new \Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository())
                ->lockForNewInvoice($db, $operation, $idpag);
            $fiscal = $locked['fiscal'];
            if ($this->strictCents($fiscal['contract_total']) !== $contract) {
                throw SifException::conflict('Frozen PACK contract differs from SIF commercial obligation');
            }
            // Checked against locked fiscal coverage; an unchanged legacy
            // WEB projection is not proof of a previous CHARGE or valid F1.
            PackSharedProjectedBalanceGuard::assertMatches(
                $snapshot, (string) $fiscal['contract_total'],
                (string) $fiscal['paid_before'], $requestedAmount
            );
            // Never charge Redsys if the current single-recipient SIF
            // issuer cannot honor the PAY-confirmed fiscal identity.
            if (isset($snapshot['confirmed_billing'])) {
                (new SharedCheckoutFiscalRecipientPreflightGuard())->assertLockedCompatible(
                    $db, $operation, $snapshot['confirmed_billing'],
                    $locked['recipient_key']
                );
            }
            (new ConfirmedReceiptInvoiceRoutingPolicy())->plan(
                $fiscal['contract_total'], $fiscal['paid_before'], $requestedAmount,
                $fiscal['issued_coverage'], $idpag,
                'PACK_INTENT_PREFLIGHT:' . $idpag, 'ON_RECEIPT'
            );
            (new \Prisma\Sif\Repository\SharedReceiptFundCoverageRepository())
                ->assertPriorCoverageForCheckout($db, $operation, $fiscal);

            // Same exact retirement ledger as CURS/GRUP; retain purchaser scope and locks.
            $this->intents->assertRetiredSharedOrdersStillUnpaid($db, 'PACK', $idpag);
            if ($this->intentRecords->hasUnsettledValidatedByIdpag($db, 'PACK', $idpag)) {
                throw SifException::conflict('Earlier PACK callback must settle before a second receipt');
            }
            $pending = $this->intentRecords->findUnnotifiedByIdpag(
                $db, 'PACK', $idpag, true, true, true
            );
            if (count($pending) > 1) {
                throw SifException::conflict('Multiple outstanding Redsys intents for one PACK');
            }
            if (count($pending) === 1) {
                $result = $this->existingIntentResult(
                    $db, $pending[0], $input, $idpag, $packId,
                    $requestedAmount, $terminal, $snapshot, $staged
                );
                if ($owns && !$db->commit()) {
                    throw SifException::unavailable('PACK SIF COMMIT was not confirmed; reconcile before retry');
                }
                return $result;
            }

            $command = $input;
            $command['idpag'] = $idpag;
            $command['source_type'] = 'PACK';
            $command['source_id'] = (string) $packId;
            $command['expected_amount'] = $requestedAmount;
            $command['currency'] = 'EUR';
            $command['terminal'] = $terminal;
            $command['snapshot'] = $snapshot;
            $command['created_by'] = $createdBy;
            $command['expires_at']=RedsysLocalCheckoutRetry::deadline($command['expires_at']??null);
            $intent = $this->intents->create($db, $command);
            if ($staged['uuid_intent'] === null) {
                $this->commercialStager->attachIntent(
                    $db, $operation, (string) $intent['uuid_intent']
                );
            }
            if ($owns && !$db->commit()) {
                throw SifException::unavailable('PACK SIF COMMIT was not confirmed; reconcile before retry');
            }
            return $intent + [
                'uuid_operation' => $operation,
                'operation_line_uuids' => array_values(
                    (array) $staged['line_uuids_by_ordinal']
                ),
            ];
        } catch (\Throwable $error) {
            if ($owns && $db->inTransaction() && !$db->rollBack()) {
                throw SifException::unavailable('PACK SIF rollback was not confirmed');
            }
            throw $error;
        }
    }

    private function strictCents(string $money): int
    {
        if (preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $money) !== 1) {
            throw SifException::validation('PACK commercial money must use exact EUR cents');
        }
        [$whole, $fraction] = array_pad(explode('.', $money, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function existingIntentResult(
        \PDO $db,
        ?array $intent,
        array $input,
        int $idpag,
        int $packId,
        string $expectedAmount,
        string $terminal,
        array $snapshot,
        array $staged
    ): array {
        if ($intent === null) {
            throw SifException::conflict(
                'PACK commercial operation references a missing Redsys intent'
            );
        }

        // A compatible retry keeps the FIRST consent timestamp. Material
        // changes to payer, fiscal recipient or covered inscriptions fail closed.
        if (isset($snapshot['confirmed_pack_scope'])) {
            $frozen = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
            if (!is_array($frozen)) {
                throw SifException::conflict('Existing PACK intent has no readable fiscal snapshot');
            }
            PackBillingConfirmationPolicy::assertSameFrozen($frozen, [
                'billing' => $snapshot['confirmed_billing'],
                'payer' => $snapshot['declared_payer'],
                'pack_scope' => $snapshot['confirmed_pack_scope'],
            ]);
            $snapshot['billing_confirmed_at'] = $frozen['billing_confirmed_at'];
        }

        $matches = (int) ($intent['IDPAG'] ?? 0) === $idpag
            && (string) ($intent['SOURCE_TYPE'] ?? '') === 'PACK'
            && (string) ($intent['SOURCE_ID'] ?? '') === (string) $packId
            && $this->moneyEquals($intent['EXPECTED_AMOUNT'] ?? null, $expectedAmount)
            && (string) ($intent['CURRENCY'] ?? '') === 'EUR'
            && (string) ($intent['TERMINAL'] ?? '') === $terminal
            && $this->canonicalSnapshot((string) ($intent['SNAPSHOT_JSON'] ?? ''))
                === $this->canonicalSnapshot($snapshot);

        if (!$matches) {
            throw SifException::conflict(
                'Existing Redsys intent conflicts with staged PACK purchase'
            );
        }

        // Never trim or silently normalize a bank identifier already frozen
        // in SIF: merchant signature and signed callback demand exact bytes.
        $dsOrder = $intent['DS_ORDER'] ?? null;
        if (!is_string($dsOrder)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder) !== 1) {
            throw SifException::conflict('Staged PACK intent has an invalid DS_ORDER');
        }

        $notification = $this->notifications->findByDsOrder($db, $dsOrder, true);
        if ($notification !== null) {
            throw SifException::conflict(
                'PACK purchase already has a Redsys callback and requires reconciliation'
            );
        }

        $status = strtoupper(trim((string) ($intent['STATUS'] ?? '')));
        if ($status !== 'PENDING') {
            throw SifException::conflict(
                'PACK purchase has a non-pending Redsys intent and requires reconciliation'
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
            // Reuse must respect the exact UTC deadline, never the server timezone.
            $utc = new \DateTimeZone('UTC');
            $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $expiresAt, $utc);
            if (!$expiry instanceof \DateTimeImmutable
                || $expiry->format('Y-m-d H:i:s') !== $expiresAt
                || $expiry <= new \DateTimeImmutable('now', $utc)) {
                throw SifException::conflict(
                    'PACK payment intent expired and requires reconciliation before retry'
                );
            }
        }

        // A signed Redsys payload can commit to the journal before the
        // legacy notification transaction starts. PENDING + no callback
        // notification therefore does not prove this bank order is reusable.
        $this->assertNoBankEvidenceForReuse($db, $intent);

        return [
            'uuid_intent' => (string) $intent['UUID_INTENT'],
            'ds_order' => $dsOrder,
            'status' => (string) $intent['STATUS'],
            'idempotency_reused' => true,
            'idpag' => $idpag,
            'source_type' => 'PACK',
            'source_id' => (string) $packId,
            'expected_amount' => $expectedAmount,
            'currency' => 'EUR',
            'terminal' => $terminal,
            'uuid_operation' => (string) $staged['uuid_operation'],
            'operation_line_uuids' => array_values(
                (array) $staged['line_uuids_by_ordinal']
            ),
        ];
    }

    /**
     * An archived signed bank callback can predate redsys_notifications.
     * The commercial operation and candidate intent are locked by the caller.
     * Reject every durable bank/claim/queue row before reusing that order.
     */
    private function assertNoBankEvidenceForReuse(\PDO $db, array $intent): void
    {
        $order = $intent['DS_ORDER'] ?? null;
        $uuid = $intent['UUID_INTENT'] ?? null;
        if (!$db->inTransaction()
            || !is_string($order)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_string($uuid) || trim($uuid) === '') {
            throw SifException::conflict('PACK bank identity must be locked before reuse');
        }

        // No "table missing => empty" fallback. A partial deployment must
        // never reoffer an order with potentially unsettled Redsys evidence.
        foreach ([
            'redsys_signed_callback_evidence',
            'payment_transaction',
        ] as $table) {
            $stmt = $db->prepare(
                'SELECT 1 FROM ' . $table
                . ' WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ? LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([$order, $order]);
            if ($stmt->fetchColumn() !== false) {
                throw SifException::conflict(
                    'PACK bank evidence exists and requires reconciliation'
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
                'PACK external bank receipt claim requires reconciliation'
            );
        }

        $queued = $db->prepare(
            'SELECT 1 FROM redsys_callback_queue'
            . ' WHERE UUID_INTENT = ? LIMIT 1 FOR UPDATE'
        );
        $queued->execute([$uuid]);
        if ($queued->fetchColumn() !== false) {
            throw SifException::conflict(
                'PACK receipt queue requires reconciliation before retry'
            );
        }
    }

    private function withCommercialReferences(
        array $snapshot,
        string $uuidOperation,
        array $lineUuidsByOrdinal
    ): array {
        $snapshot['operation'] = ['uuid' => $uuidOperation];
        $items = $snapshot['items'] ?? null;
        if (!is_array($items)) {
            throw SifException::validation('PACK snapshot items are required');
        }

        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                throw SifException::validation('Invalid PACK snapshot item');
            }
            $ordinal = $this->positiveInt($item['ordinal'] ?? null, 'PACK item ordinal');
            $uuidLine = trim((string) ($lineUuidsByOrdinal[$ordinal] ?? ''));
            if ($uuidLine === '') {
                throw SifException::conflict(
                    'PACK commercial operation line is missing for snapshot ordinal'
                );
            }
            $snapshot['items'][$index]['operation_line_uuid'] = $uuidLine;
        }

        return $snapshot;
    }

    private function canonicalSnapshot(string|array $snapshot): string
    {
        if (is_string($snapshot)) {
            $decoded = json_decode($snapshot, true);
            if (!is_array($decoded)) {
                throw SifException::conflict('Persisted PACK intent snapshot is invalid');
            }
            $snapshot = $decoded;
        }

        $json = json_encode(
            $this->canonicalize($snapshot),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        );
        if ($json === false) {
            throw SifException::validation('PACK intent snapshot is not serializable');
        }

        return $json;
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

    private static function assertNoUntrustedFiscalRecipients(array $snapshot): void
    {
        foreach ([
            'confirmed_pack_recipients', 'confirmed_recipients',
            'fiscal_recipients', 'billing_by_inscription',
            'recipient_by_inscription', 'billing_recipients',
            'recipient_partitions', 'recipient_map', 'recipients',
            'recipient_payment_scope', 'confirmed_recipient_payment_scope',
            'selected_inscription_ids', 'recipient_key',
        ] as $field) {
            if (array_key_exists($field, $snapshot)) {
                throw SifException::conflict(
                    'PACK multi-recipient snapshot is not authorized'
                );
            }
        }
        $forbidden = [
            'billing', 'billing_recipient', 'fiscal_recipient', 'recipient',
            'recipient_key', 'recipient_map', 'recipient_partitions',
            'billing_recipients', 'fiscal_recipients',
            'billing_by_inscription', 'recipient_by_inscription',
        ];
        foreach ((array) ($snapshot['items'] ?? []) as $item) {
            if (!is_array($item)) {
                continue; // The existing commercial validator rejects it.
            }
            // PackPaymentGate freezes member details under 'inscription'.
            // No per-member fiscal identity can originate at either level.
            foreach ([$item, $item['inscription'] ?? null] as $member) {
                if (!is_array($member)) {
                    continue;
                }
                foreach ($forbidden as $field) {
                    if (array_key_exists($field, $member)) {
                        throw SifException::conflict(
                            'PACK item fiscal recipient requires SIF confirmation'
                        );
                    }
                }
            }
        }
    }

    private function positiveInt(mixed $value, string $label): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw SifException::validation('Invalid ' . $label);
        }
        $raw = ltrim(trim((string) $value), '0');
        $limit = (string) PHP_INT_MAX;
        if ($raw === '' || !ctype_digit($raw)
            || strlen($raw) > strlen($limit)
            || (strlen($raw) === strlen($limit) && strcmp($raw, $limit) > 0)) {
            throw SifException::validation('Invalid ' . $label);
        }

        return (int) $raw;
    }

    private function positiveMoney(mixed $value, string $label): string
    {
        if (!is_string($value)) {
            throw SifException::validation('Invalid ' . $label);
        }
        $raw = trim(str_replace(',', '.', $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation('Invalid ' . $label);
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
        if ($cents <= 0) {
            throw SifException::validation('Invalid ' . $label);
        }

        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function moneyEquals(mixed $left, mixed $right): bool
    {
        $normalize = static function (mixed $value): ?string {
            if (!is_string($value) && !is_int($value)) return null;
            $raw = trim((string) $value);
            if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D', $raw)) {
                return null;
            }
            [$whole, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
            return $whole . '.' . str_pad($decimals, 2, '0', STR_PAD_RIGHT);
        };
        $a = $normalize($left);
        return $a !== null && $a === $normalize($right);
    }
}



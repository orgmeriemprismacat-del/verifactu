<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;

final class RedsysGroupInvoiceService implements RedsysIntentHandler
{
    private GroupInvoiceCommercialStager $commercialStager;
    private CommercialOperationRepository $commercialOperations;

    public function __construct(
        private RedsysNotificationRepository $notifications,
        private LegacyGroupSnapshotRepository $legacySnapshots,
        private LegacyGroupInvoicePayloadBuilder $legacyPayloads,
        private RedsysInvoicePayloadBuilder $redsysPayloads,
        private InvoiceService $invoices,
        ?GroupInvoiceCommercialStager $commercialStager = null,
        ?CommercialOperationRepository $commercialOperations = null,
        private ?GroupPaymentNotificationService $groupNotifications = null
    ) {
        $this->commercialStager = $commercialStager
            ?? new GroupInvoiceCommercialStager(new UuidGenerator());
        $this->commercialOperations = $commercialOperations
            ?? new CommercialOperationRepository();
    }

    public function sourceType(): string
    {
        return 'GRUP';
    }

    public function issueFromIntentSnapshot(\PDO $sifDb, string $dsOrder, array $snapshot): array
    {
        // The recipient-scoped UC-088 protocol is a separate SIF settlement
        // path. Never downgrade its frozen selection to a legacy GRUP charge.
        $intent = (new \Prisma\Sif\Repository\RedsysPaymentIntentRepository())->findByDsOrder($sifDb, $dsOrder);
        $frozen = is_array($intent) ? json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true) : null;
        if (RecipientScopedReceiptContract::isScoped($snapshot)
            || (is_array($frozen) && RecipientScopedReceiptContract::isScoped($frozen))) {
            return (new RecipientScopedReceiptWorkerBridge())->settle($sifDb, $this->invoices, $dsOrder, $snapshot);
        }
        $notification = $this->validatedNotification($sifDb, $dsOrder);
        // Old signed intents predating UC091 may not have price custody.
        // Preserve their existing fiscal behavior rather than stranding an
        // already validated bank receipt. Updated intent creation always
        // requires the accepted immutable quote for new group checkouts.
        $hasFrozenPrice = array_key_exists('group_discount_quote_sha256', $snapshot)
            || array_key_exists('uc091_accepted_quote_sha256', $snapshot);
        if ($hasFrozenPrice) {
            $this->assertFrozenGroupPriceEvidence($snapshot);
        }
        // Fail before staging any commercial data. The shared fiscal worker
        // will revalidate this same signed receipt under its own locks.
        $this->assertFrozenReceiptBeforeStaging($notification, $snapshot);
        $basePayload = $this->legacyPayloads->build($snapshot);
        $basePayload = $this->stageCommercialPayload($sifDb, $snapshot, $basePayload);

        return $this->issueOrRegisterPayment(
            $sifDb,
            $dsOrder,
            $notification,
            $basePayload,
            $hasFrozenPrice
        );
    }

    public function issueFromValidatedNotification(\PDO $sifDb, \PDO $legacyDb, string $dsOrder): array
    {
        $intent = (new \Prisma\Sif\Repository\RedsysPaymentIntentRepository())->findByDsOrder($sifDb, $dsOrder);
        $frozen = is_array($intent) ? json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true) : null;
        if ($intent !== null) {
            if (!is_array($frozen)) {
                throw SifException::conflict('GRUP signed intent has no readable frozen original snapshot');
            }
            // Always honor the signed SIF intent rather than rebuilding
            // gross/discount from mutable WEB rows after the bank callback.
            return $this->issueFromIntentSnapshot($sifDb, $dsOrder, $frozen);
        }
        $notification = $this->validatedNotification($sifDb, $dsOrder);
        $idpag = $this->idpag($notification);
        $amount = $this->amount($notification);

        $snapshot = $this->legacySnapshots->loadByIdpag($legacyDb, $idpag, $amount);
        $this->assertFrozenGroupPriceEvidence($snapshot);
        $this->assertFrozenReceiptBeforeStaging($notification, $snapshot);
        $basePayload = $this->legacyPayloads->build($snapshot);
        $basePayload = $this->stageCommercialPayload($sifDb, $snapshot, $basePayload);

        return $this->issueOrRegisterPayment(
            $sifDb,
            $dsOrder,
            $notification,
            $basePayload,
            true
        );
    }

    private function issueOrRegisterPayment(
        \PDO $sifDb,
        string $dsOrder,
        array $notification,
        array $basePayload,
        bool $hasFrozenPrice
    ): array {
        $uuidOperation = trim((string) ($basePayload['uuid_operation'] ?? ''));
        if ($uuidOperation === '') {
            throw SifException::conflict('Group invoice payload lacks commercial operation');
        }
        if ((new SharedReceiptRuntimePolicy())->enabled()) {
            // The original signed SIF intent is the only source of receipt scope.
            // Never enqueue using a mutable WEB snapshot reconstructed on retry.
            $intent = (new \Prisma\Sif\Repository\RedsysPaymentIntentRepository())
                ->findByDsOrder($sifDb, $dsOrder);
            $frozen = is_array($intent)
                ? json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true) : null;
            if (!is_array($frozen)) {
                throw SifException::conflict('Atomic GRUP notification lacks frozen original intent');
            }
            return (new SharedReceiptWorkerBridge())->settle(
                $sifDb, $this->invoices, $uuidOperation,
                $dsOrder, (array) ($basePayload['billing'] ?? []),
                $this->atomicGroupNotification($dsOrder, $frozen)
            );
        }

        $operation = $this->commercialOperations->findByUuid(
            $sifDb,
            $uuidOperation,
            false
        );
        if ($operation === null) {
            throw SifException::conflict('Group commercial operation not found');
        }

        $uuidFactura = trim((string) ($operation['UUID_FACTURA'] ?? ''));
        if ($uuidFactura !== '') {
            return $this->registerFollowUpPayment(
                $sifDb,
                $dsOrder,
                $notification,
                $basePayload,
                $uuidFactura
            );
        }

        // Do not emit the WHOLE group invoice for an uncovered fraction.
        // The shared settlement (#665) still needs its runtime invoice builder.
        (new GroupLegacyFullInvoiceGuard())->assertNewInvoiceWouldBeFullCoverage(
            (string) ($basePayload['totals']['total'] ?? ''),
            $this->amount($notification)
        );
        $payload = $this->redsysPayloads->buildFromValidatedNotification(
            $sifDb,
            $dsOrder,
            $basePayload
        );
        // Staging needs exactly one NET line per participant. Expand only
        // after staging, before the final invoice is validated/persisted.
        if ($hasFrozenPrice) {
            $payload = (new GroupInvoiceDiscountLineSplitter())->split($payload);
        }
        $result = $this->invoices->issueInvoice(
            $payload,
            function (\PDO $db, array $issued) use ($dsOrder, $uuidOperation, $basePayload): void {
                if (isset($issued['uuid_payment'], $issued['uuid_factura'])) {
                    (new GroupLegacyFullInvoiceGuard())->assertExistingInvoiceHasFullCoverage(
                        $db,
                        $uuidOperation,
                        (string) $issued['uuid_factura'],
                        (string) ($basePayload['totals']['total'] ?? '')
                    );
                    $this->allocateGroupReceipt(
                        $db,
                        (string) $issued['uuid_factura'],
                        (string) $issued['uuid_payment'],
                        $dsOrder
                    );
                }
            }
        );
        $result['legacy_sync'] = $this->legacySyncPayload(
            $payload['relations'] ?? [],
            $notification,
            (string) ($result['status']['payment'] ?? 'PENDING'),
            $this->paidTotalForInvoice(
                $sifDb,
                (string) $result['uuid_factura']
            )
        );

        return $result;
    }

    /**
     * Outbox and fiscal allocations share a COMMIT; SMTP is postcommit only.
     * An identical replay restores a missing notice without another CHARGE.
     */
    private function atomicGroupNotification(string $dsOrder, array $frozen): callable
    {
        if ($this->groupNotifications === null) {
            throw SifException::conflict('Atomic GRUP receipt requires notification outbox dependency');
        }
        return fn (\PDO $transaction, array $settled): array =>
            $this->groupNotifications->enqueueSharedReceipt(
                $transaction, $dsOrder, $frozen, $settled
            );
    }

    private function registerFollowUpPayment(
        \PDO $sifDb,
        string $dsOrder,
        array $notification,
        array $basePayload,
        string $uuidFactura
    ): array {
        $amount = $this->amount($notification);
        $movementDate = trim((string) ($notification['CREATED_AT'] ?? ''));
        if ($movementDate === '') {
            throw SifException::validation(
                'Validated Redsys group notification requires movement date'
            );
        }

        $paymentService = new PaymentService(
            new TransactionRunner($sifDb),
            new PaymentPayloadValidator(),
            new PaymentRepository(
                new UuidGenerator(),
                new PaymentStatusCalculator()
            )
        );
        // InvoiceService includes explicit null reference/notes for the initial
        // charge. Replaying that same order must reproduce its exact command.
        // Follow-up charges retain their existing payload shape/hashes.
        $initialKey = $sifDb->prepare('SELECT IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA = ?');
        $initialKey->execute([$uuidFactura]);
        $replaysInitialCharge = (string) $initialKey->fetchColumn()
            === 'REDSYS|GRUP|IDPAG:' . $this->idpag($notification) . '|ORDER:' . $dsOrder;
        $paymentPayload = [
            'idempotency_key' => 'PAYMENT|REDSYS|ORDER:' . $dsOrder,
            'movement_type' => 'CHARGE',
            'method' => 'REDSYS',
            'source_channel' => 'REDSYS',
            'amount' => $amount,
            'movement_date' => $movementDate,
            'provider_ref' => $dsOrder,
            'ds_order' => $dsOrder,
            'idpag' => $this->idpag($notification),
            ...($replaysInitialCharge ? ['reference' => null, 'notes' => null] : []),
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => $amount,
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ];

        // Validate the locked, SIF-owned full fiscal route BEFORE recording
        // the CHARGE. The same transaction then commits money and funds.
        // An already-committed receipt reuses PaymentService's payload/hash
        // comparisons; it must not be routed as if it were new money.
        $payment = (new TransactionRunner($sifDb))->run(
            function (\PDO $db) use (
                $paymentService, $paymentPayload, $uuidFactura,
                $dsOrder, $basePayload, $amount
            ): array {
                (new GroupSchoolPayerTakeoverGuard())
                    ->assertOriginalGroupReceiptReplayOnly(
                        $db, (int) ($paymentPayload['idpag'] ?? 0), $dsOrder
                    );
                $receipt = $db->prepare(
                    'SELECT UUID_PAYMENT FROM payment_transaction
                     WHERE DS_ORDER = ? ORDER BY UUID_PAYMENT FOR UPDATE'
                );
                $receipt->execute([$dsOrder]);
                $existing = $receipt->fetchAll(\PDO::FETCH_ASSOC);
                if (count($existing) > 1) {
                    throw SifException::conflict('Redsys order has multiple economic receipts');
                }
                if ($existing === []) {
                    $route = (new SharedSifReceiptRoutePreparationService())->prepare(
                        $db,
                        (string) ($basePayload['uuid_operation'] ?? ''),
                        $dsOrder,
                        'ON_RECEIPT'
                    );
                    (new GroupCoveredReceiptRouteGate())->assertCompatible(
                        $route, $uuidFactura, $amount
                    );
                }

                return $paymentService->registerPaymentInTransaction(
                    $db,
                    $paymentPayload,
                    function (\PDO $tx, array $command, array $recorded)
                        use ($uuidFactura, $dsOrder, $basePayload): void {
                        (new GroupLegacyFullInvoiceGuard())->assertExistingInvoiceHasFullCoverage(
                            $tx,
                            (string) ($basePayload['uuid_operation'] ?? ''),
                            $uuidFactura,
                            (string) ($basePayload['totals']['total'] ?? '')
                        );
                        $this->allocateGroupReceipt(
                            $tx,
                            $uuidFactura,
                            (string) ($recorded['uuid_payment'] ?? ''),
                            $dsOrder
                        );
                    }
                );
            }
        );

        $stmt = $sifDb->prepare(
            'SELECT NUM_VISIBLE, ESTAT_COBRAMENT, ESTAT_FACTURA, ESTAT_AEAT
             FROM factura
             WHERE UUID_FACTURA = ?'
        );
        $stmt->execute([$uuidFactura]);
        $invoice = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($invoice === false) {
            throw SifException::conflict(
                'Group commercial operation references a missing invoice'
            );
        }

        return [
            'ok' => true,
            'idempotency_reused' => (bool) ($payment['idempotency_reused'] ?? false),
            'uuid_factura' => $uuidFactura,
            'num_visible' => (string) $invoice['NUM_VISIBLE'],
            'uuid_payment' => (string) $payment['uuid_payment'],
            'status' => [
                'invoice' => (string) $invoice['ESTAT_FACTURA'],
                'payment' => (string) $invoice['ESTAT_COBRAMENT'],
                'aeat' => (string) $invoice['ESTAT_AEAT'],
            ],
            'legacy_sync' => $this->legacySyncPayload(
                $basePayload['relations'] ?? [],
                $notification,
                (string) $invoice['ESTAT_COBRAMENT'],
                $this->paidTotalForInvoice($sifDb, $uuidFactura)
            ),
        ];
    }

    private function allocateGroupReceipt(
        \PDO $db,
        string $uuidFactura,
        string $uuidPayment,
        string $dsOrder
    ): void {
        (new GroupConfirmedReceiptFundAttributionService())->allocate(
            $db,
            $uuidFactura,
            $uuidPayment,
            'REDSYS|' . $dsOrder
        );
    }

    private function legacySyncPayload(
        array $relations,
        array $notification,
        string $paymentStatus,
        string $paidTotal
    ): array {
        $movementDate = trim((string) ($notification['CREATED_AT'] ?? ''));
        if ($movementDate === '') {
            throw SifException::validation(
                'Validated Redsys group notification requires movement date'
            );
        }

        return [
            'mode' => 'GROUP_PAYMENT',
            'relations' => $relations,
            'estat_cobrament' => $paymentStatus,
            'movement_date' => $movementDate,
            'payment_amount' => $this->amount($notification),
            'paid_total' => $paidTotal,
            'idpag' => $this->idpag($notification),
        ];
    }

    private function paidTotalForInvoice(\PDO $db, string $uuidFactura): string
    {
        // Only confirmed receipts, cent-exact; do not silence excess refunds.
        return (new ConfirmedInvoicePaymentBalanceReader())->totalForInvoice(
            $db, $uuidFactura
        );
    }

    private function stageCommercialPayload(
        \PDO $sifDb,
        array $snapshot,
        array $payload
    ): array {
        $payment = $snapshot['payment'] ?? null;
        if (!is_array($payment)) {
            throw SifException::validation('Group commercial staging requires payment snapshot');
        }
        $idpag = $this->positiveGroupIdpag(
            $payment['idpag'] ?? $payment['IDPAG'] ?? null
        );

        $ownsTransaction = !$sifDb->inTransaction();
        if ($ownsTransaction) {
            $sifDb->beginTransaction();
        }

        try {
            $payload = $this->commercialStager->stageAndEnrich(
                $sifDb,
                $snapshot,
                $payload,
                $idpag,
                (new SharedReceiptRuntimePolicy())->enabled()
            );
            if ($ownsTransaction) {
                $sifDb->commit();
            }

            return $payload;
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $sifDb->inTransaction()) {
                $sifDb->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Read-only preflight. This does not approve payment or replace the
     * transaction's locked signed-intent and commercial coverage guards.
     * It prevents an obviously contradictory callback from staging even
     * a commercial operation before the final, authoritative transaction.
     */
    private function assertFrozenReceiptBeforeStaging(
        array $notification,
        array $snapshot
    ): void {
        $response = $notification['RESPONSE_CODE'] ?? null;
        $currency = $notification['CURRENCY_CODE'] ?? null;
        if (($notification['STATUS'] ?? null) !== 'VALIDATED'
            || (int) ($notification['SIGNATURE_VALID'] ?? 0) !== 1
            || !is_string($response)
            || preg_match('/^[0-9]{1,4}$/D', $response) !== 1
            || (int) $response >= 100
            || ($currency !== null && $currency !== '' && $currency !== '978')) {
            throw SifException::conflict('Group pre-staging receipt is not a signed approved EUR callback');
        }

        $payment = $snapshot['payment'] ?? null;
        if (!is_array($payment)) {
            throw SifException::conflict('Group pre-staging receipt has no frozen payment');
        }
        $notificationIdpag = $this->idpag($notification);
        $frozenIdpag = $this->positiveGroupIdpag($payment['idpag'] ?? null);
        if ($notificationIdpag !== $frozenIdpag) {
            throw SifException::conflict('Group callback IDPAG differs from frozen group scope');
        }

        $frozenAmount = $payment['amount'] ?? null;
        if (!is_string($frozenAmount)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $frozenAmount) !== 1
            || !hash_equals($this->amount($notification), $frozenAmount)) {
            throw SifException::conflict('Group callback amount differs from frozen fiscal receipt');
        }
    }

    /**
     * Do not create an F1 from A_PAGAR pretending it is the list price.
     * A quote is accepted in WEB and frozen in the signed SIF payment intent.
     * Legacy intents lacking that evidence need review, not a guessed price.
     */
    private function assertFrozenGroupPriceEvidence(array $snapshot): void
    {
        $pricing = $snapshot['pricing'] ?? null;
        $items = $snapshot['items'] ?? null;
        $quoteSha = $snapshot['group_discount_quote_sha256']
            ?? $snapshot['uc091_accepted_quote_sha256'] ?? null;
        if (!is_array($pricing) || !is_array($items) || $items === []
            || ($pricing['source'] ?? null) !== 'descomptes_grup'
            || !is_string($quoteSha)
            || preg_match('/^[0-9a-f]{64}$/D', $quoteSha) !== 1
            || !is_string($pricing['rule_hash'] ?? null)
            || preg_match('/^[0-9a-f]{64}$/D', $pricing['rule_hash']) !== 1
            || (int) ($pricing['participant_count'] ?? 0) !== count($items)) {
            throw SifException::conflict(
                'GRUP invoice lacks accepted frozen original price; manual reconciliation required'
            );
        }
        $rule = $pricing;
        $ruleHash = $rule['rule_hash'];
        unset($rule['rule_hash']);
        ksort($rule, SORT_STRING);
        if (!hash_equals($ruleHash, hash('sha256', json_encode(
            $rule, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        )))) {
            throw SifException::conflict('GRUP accepted frozen price rule has changed');
        }

        $unitGross = $this->exactGroupCents($pricing['unit_base_amount'] ?? null);
        $unitNet = $this->exactGroupCents($pricing['unit_group_amount'] ?? null);
        if ($unitGross < $unitNet || $unitNet <= 0) {
            throw SifException::conflict('GRUP accepted price and tier do not reconcile');
        }
        foreach ($items as $item) {
            $member = is_array($item) ? ($item['inscription'] ?? null) : null;
            if (!is_array($member)
                || $this->exactGroupCents($member['IMPORT_BASE'] ?? null) !== $unitGross
                || $this->exactGroupCents($member['DESC_IMPORT'] ?? null) !== $unitGross - $unitNet
                || $this->exactGroupCents($member['TOTAL'] ?? null) !== $unitNet
                || $this->exactGroupCents($member['A_PAGAR'] ?? null) !== $unitNet) {
                throw SifException::conflict('GRUP participant is missing an accepted frozen discount');
            }
        }
    }

    private function exactGroupCents(mixed $amount): int
    {
        if (!is_string($amount)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\\.[0-9]{2}$/D', $amount) !== 1) {
            throw SifException::conflict('GRUP original price must have exact frozen cents');
        }
        return DecimalAmount::cents($amount);
    }

    private function validatedNotification(\PDO $sifDb, string $dsOrder): array
    {
        $notification = $this->notifications->findByDsOrder($sifDb, $dsOrder);
        if ($notification === null) {
            throw SifException::validation('Redsys notification not found');
        }

        if ((string) $notification['STATUS'] !== 'VALIDATED') {
            throw SifException::conflict('Redsys notification is not validated');
        }

        return $notification;
    }

    private function idpag(array $notification): int
    {
        return $this->positiveGroupIdpag($notification['IDPAG'] ?? null);
    }

    private function positiveGroupIdpag(mixed $value): int
    {
        // A frozen group reference cannot be changed by integer coercion,
        // including a float, bool, exponent, leading-zero alias or overflow.
        // MySQL INT columns are returned as integers or exact decimal strings.
        if (is_int($value)) {
            if ($value > 0) return $value;
        } elseif (is_string($value)
            && preg_match('/^[1-9][0-9]*$/D', $value) === 1
            && (string) (int) $value === $value) {
            return (int) $value;
        }
        throw SifException::validation('Invalid Redsys group IDPAG');
    }

    private function amount(array $notification): string
    {
        // DEC-SIF-2026-10-12: never round or coerce a signed receipt amount.
        // The DECIMAL field read from redsys_notifications is a string.
        $value = $notification['IMPORT'] ?? null;
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\\.[0-9]{2}$/D', $value) !== 1) {
            throw SifException::validation('Invalid Redsys group amount');
        }

        try {
            $cents = DecimalAmount::cents($value);
        } catch (\InvalidArgumentException) {
            throw SifException::validation('Invalid Redsys group amount');
        }
        if ($cents <= 0) {
            throw SifException::validation('Invalid Redsys group amount');
        }

        return DecimalAmount::format($cents);
    }
}

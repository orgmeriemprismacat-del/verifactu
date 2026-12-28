<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;

/**
 * Materialises the redeemable GIFT right only after UC-017 has a confirmed
 * invoice + payment. The beneficiary is intentionally unknown at purchase
 * time: the right is created with a non-person placeholder and can be claimed
 * exactly once by UC-018 from a committed enrollment.
 */
final class GiftEntitlementIssuerService
{
    public const RULE_VERSION = 'GIFT_V1';

    public function __construct(
        private UuidGenerator $uuids,
        private CommercialEntitlementRepository $entitlements
    ) {
    }

    public function issue(
        \PDO $db,
        array $gift,
        array $invoiceResult,
        string $dsOrder,
        string $sourceChannel = 'REDSYS',
        string $actorId = 'redsys-gift-worker',
        bool $inInvoiceTransaction = false,
        bool $manualInstallmentCompletion = false,
        bool $invoiceLinkCompletion = false,
        bool $externalCompletion = false
    ): array {
        if($externalCompletion&&(!$inInvoiceTransaction||!$manualInstallmentCompletion||$invoiceLinkCompletion||$sourceChannel!=='RECONCILIATION'
            ||(!ManualExternalTpvInvoiceReceipt::activeGift($db,(string)($invoiceResult['uuid_factura']??''),$dsOrder)&&!ManualExternalTpvFirstIssue::activeGift($db,(string)($invoiceResult['uuid_factura']??''),$dsOrder))))
            throw SifException::conflict('Gift external completion requires its private bank owner');
        if ($invoiceLinkCompletion && (!$inInvoiceTransaction || !$manualInstallmentCompletion || $sourceChannel!=='REDSYS'
            || getenv('SIF_ENV')!=='development' || !ManualLinkedRuntime::fenceEnabled()
            || !is_string($invoiceResult['uuid_factura']??null)
            || !InvoicePaymentReservationGuard::isSettlingInvoice($invoiceResult['uuid_factura'],$dsOrder)))
            throw SifException::conflict('Gift invoice card completion requires its owning signed settlement');
        if (!$externalCompletion && !$invoiceLinkCompletion && $inInvoiceTransaction && ($sourceChannel !== 'INTRANET' || !ManualLinkedRuntime::active('SPECIALIST', true))) {
            throw new \LogicException('Gift invoice transaction requires the specialist runtime.');
        }
        if (!$externalCompletion && $manualInstallmentCompletion && !$invoiceLinkCompletion && (!$inInvoiceTransaction || $sourceChannel !== 'INTRANET'))
            throw SifException::conflict('Gift installment completion requires its owning specialist transaction');
        if ($db->inTransaction() !== $inInvoiceTransaction) {
            throw new \LogicException('Gift entitlement issuance owns its transaction.');
        }

        $giftId = $this->positiveInt($gift['ID'] ?? $gift['id'] ?? null, 'gift.ID');
        $code = $this->required($gift['CODI'] ?? $gift['code'] ?? null, 'gift.CODI', 200);
        $course = strtoupper($this->required(
            $gift['CCURS'] ?? $gift['course_code'] ?? 'GIFT',
            'gift.CCURS',
            80
        ));
        $amount = $this->money($gift['IMPORT'] ?? $gift['amount'] ?? null, 'gift.IMPORT');
        $uuidInvoice = $this->uuid($invoiceResult['uuid_factura'] ?? null, 'uuid_factura');
        $uuidPayment = $this->uuid($invoiceResult['uuid_payment'] ?? null, 'uuid_payment');
        $dsOrder = $this->required($dsOrder, 'ds_order', 100);
        $sourceChannel = strtoupper($this->required($sourceChannel, 'source_channel', 30));
        $actorId = $this->required($actorId, 'actor_id', 100);

        $codeHash = hash('sha256', $code);
        $operationKey = 'GIFT|PURCHASE|REGAL:' . $giftId;
        $entitlementKey = 'GIFT|ENTITLEMENT|REGAL:' . $giftId;
        $unclaimedHolder = CommercialEntitlementRepository::unclaimedGiftHolderKey($codeHash);
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->format('Y-m-d H:i:s');

        if (!$inInvoiceTransaction && !$db->beginTransaction()) {
            throw SifException::unavailable('Gift entitlement transaction unavailable');
        }

        try {
            $installment=null;
            if($manualInstallmentCompletion){
                $installment=GiftValidityPolicy::manualInstallmentEvidence($db,$uuidInvoice,$amount);
                if($installment['pending']!=='0.00'||!in_array($uuidPayment,$installment['receipt_ids'],true)||$installment['expires_at']===null)
                    throw SifException::conflict('Gift right requires fully confirmed original installments');
            }
            $operation = $this->one(
                $db,
                'SELECT * FROM commercial_operation WHERE IDEMPOTENCY_KEY = ? FOR UPDATE',
                [$operationKey]
            );

            if ($manualInstallmentCompletion && ($operation === null || ($operation['STATUS'] ?? null) !== 'INVOICED' || ($operation['UUID_FACTURA'] ?? null) !== $uuidInvoice || ($operation['UUID_PAYMENT'] ?? null) !== null)) {
                throw SifException::conflict('Original installment purchase owner required');
            }
            if($manualInstallmentCompletion)GiftFirstCardInstallment::assertOriginalHistory($db,$giftId,$uuidInvoice,$operation['UUID_INTENT'],true);
            $operationReused = $operation !== null;
            if ($operation === null) {
                $uuidOperation = $this->uuids->generate();
                $priceSnapshot = json_encode([
                    'source' => 'validated_gift_purchase',
                    'legacy_gift_id' => $giftId,
                    'legacy_course_code' => $course,
                    'face_value' => $amount,
                    'currency' => 'EUR',
                    'ds_order_hash' => hash('sha256', $dsOrder),
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
                $taxSnapshot = json_encode([
                    'source' => 'gift_purchase_invoice',
                    'regime' => 'EXEMPT',
                    'taxable_base' => $amount,
                    'tax' => '0.00',
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

                $this->execute(
                    $db,
                    'INSERT INTO commercial_operation
                     (UUID_OPERATION, IDEMPOTENCY_KEY, OPERATION_TYPE, SOURCE_CHANNEL,
                      SOURCE_TYPE, SOURCE_ID, PRODUCT_TYPE, PRODUCT_CODE,
                      CLASSIFICATION, CLASSIFICATION_REASON, STATUS, CURRENCY,
                      GROSS_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT, PRICE_SNAPSHOT_JSON,
                      TAX_SNAPSHOT_JSON, UUID_FACTURA, UUID_PAYMENT, CREATED_BY)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $uuidOperation,
                        $operationKey,
                        'GIFT_PURCHASE',
                        $sourceChannel,
                        'REGAL',
                        (string) $giftId,
                        'REGAL',
                        'GIFT',
                        'BILLABLE',
                        'GIFT_PURCHASE',
                        'PAID',
                        'EUR',
                        $amount,
                        '0.00',
                        $amount,
                        $priceSnapshot,
                        $taxSnapshot,
                        $uuidInvoice,
                        $uuidPayment,
                        $actorId,
                    ]
                );

                $operation = [
                    'UUID_OPERATION' => $uuidOperation,
                    'SOURCE_TYPE' => 'REGAL',
                    'SOURCE_ID' => (string) $giftId,
                    'STATUS' => 'PAID',
                    'CURRENCY' => 'EUR',
                    'NET_AMOUNT' => $amount,
                    'UUID_FACTURA' => $uuidInvoice,
                    'UUID_PAYMENT' => $uuidPayment,
                ];
            } else {
                $operation = $this->finalizeStagedOperation(
                    $db,
                    $operation,
                    $giftId,
                    $amount,
                    $uuidInvoice,
                    $uuidPayment
                );
                $this->assertExistingOperation(
                    $operation,
                    $giftId,
                    $amount,
                    $uuidInvoice,
                    $uuidPayment
                );
            }

            $entitlement = $this->entitlements->findByCodeHash($db, $codeHash, true);
            $entitlementReused = $entitlement !== null;

            if ($entitlement === null) {
                // An intent survives a cutover flag change. Its receipt
                // remains subject to the new policy during queue drainage.
                // Legacy operator recovery without an intent keeps the
                // original issuance contract; unknown validity is not proof.
                $legacyRecovery = false;
                $verifiedReceiptDate = null;
                if ($sourceChannel === 'REDSYS' && !$invoiceLinkCompletion) {
                    $intent = (new \Prisma\Sif\Repository\RedsysPaymentIntentRepository())
                        ->findByDsOrder($db, $dsOrder);
                    if ($intent === null) {
                        if (filter_var(getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
                            throw SifException::conflict('Gift receipt requires its authoritative Redsys intent');
                        }
                        $legacyRecovery = true;
                    } else {
                        if (($intent['SOURCE_TYPE'] ?? null) !== 'REGAL'
                            || (string) ($intent['SOURCE_ID'] ?? '') !== (string) $giftId
                        ) {
                            throw SifException::conflict('Gift receipt does not belong to this gift');
                        }
                        $notification = (new \Prisma\Sif\Repository\RedsysNotificationRepository())
                            ->findByDsOrder($db, $dsOrder);
                        if ($notification === null) {
                            throw SifException::conflict('Original gift bank receipt unavailable');
                        }
                        $verifiedReceiptDate = (new ConfirmedRedsysReceiptDate())->fromNotification($notification);
                        if ($verifiedReceiptDate === null) {
                            throw SifException::conflict('Original gift bank purchase date unavailable; reconciliation required');
                        }
                    }
                }
                // MIGRATION retains its explicit evidence-based backfill
                // contract. Never infer a legacy expiry from callback arrival.
                $expiresAt = $installment!==null?$installment['expires_at']:($legacyRecovery ? null : GiftValidityPolicy::fromCommittedCharge(
                    $db, $uuidPayment, $uuidInvoice, $amount, $verifiedReceiptDate
                ));
                $validityBasis = $installment!==null?'CONFIRMED_INSTALLMENT_COMPLETION':($legacyRecovery
                    ? 'LEGACY_PENDING_RECONCILIATION'
                    : 'CONFIRMED_CHARGE_MOVEMENT_DATE');
                $uuidEntitlement = $this->uuids->generate();
                $ruleSnapshot = json_encode([
                    'source' => 'uc017_gift_purchase',
                    'legacy_gift_id' => $giftId,
                    'legacy_course_code' => $course,
                    'claim_mode' => 'CODE_POSSESSION_PLUS_COMMITTED_ENROLLMENT',
                    'holder_state' => 'UNCLAIMED',
                    'validity_basis' => $validityBasis,
                    'expires_at_utc' => $expiresAt,
                ] + ($installment !== null ? ['installment_receipt_ids' => $installment['receipt_ids']] : []), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

                $this->execute(
                    $db,
                    'INSERT INTO commercial_entitlement
                     (UUID_ENTITLEMENT, ENTITLEMENT_TYPE, CODE_HASH, HOLDER_PARTY_KEY,
                      ORIGIN_UUID_OPERATION, RULE_VERSION, RULE_SNAPSHOT_JSON, FACE_VALUE,
                      CURRENCY, STATUS, ISSUED_AT, EXPIRES_AT, IDEMPOTENCY_KEY)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $uuidEntitlement,
                        'GIFT',
                        $codeHash,
                        $unclaimedHolder,
                        (string) $operation['UUID_OPERATION'],
                        self::RULE_VERSION,
                        $ruleSnapshot,
                        $amount,
                        'EUR',
                        'ACTIVE',
                        $now,
                        $expiresAt,
                        $entitlementKey,
                    ]
                );

                $this->entitlements->appendEvent($db, [
                    'uuid_entitlement' => $uuidEntitlement,
                    'action' => 'ISSUE',
                    'result' => 'SUCCESS',
                    'from_status' => null,
                    'to_status' => 'ACTIVE',
                    'uuid_operation' => (string) $operation['UUID_OPERATION'],
                    'actor_type' => 'SYSTEM',
                    'actor_id' => $actorId,
                    'correlation_id' => 'UC017-' . substr(hash('sha256', $dsOrder), 0, 32),
                    'causation_id' => $entitlementKey,
                    'reason_code' => 'UC017_GIFT_PURCHASE',
                    'changeset' => [
                        'holder_state' => 'UNCLAIMED',
                        'code_hash' => $codeHash,
                        'expires_at_utc' => $expiresAt,
                        'validity_basis' => $validityBasis,
                    ],
                    'occurred_at' => $now,
                ]);

                $entitlement = [
                    'UUID_ENTITLEMENT' => $uuidEntitlement,
                    'HOLDER_PARTY_KEY' => $unclaimedHolder,
                    'STATUS' => 'ACTIVE',
                    'EXPIRES_AT' => $expiresAt,
                ];
            } else {
                $this->assertExistingEntitlement(
                    $entitlement,
                    (string) $operation['UUID_OPERATION'],
                    $giftId,
                    $course,
                    $amount,
                    $entitlementKey
                );
            }

            if (!$inInvoiceTransaction && !$db->commit()) {
                throw SifException::unavailable('Gift entitlement commit uncertain');
            }

            return [
                'uuid_operation' => (string) $operation['UUID_OPERATION'],
                'uuid_entitlement' => (string) $entitlement['UUID_ENTITLEMENT'],
                'holder_state' => ((string) $entitlement['HOLDER_PARTY_KEY'] === $unclaimedHolder)
                    ? 'UNCLAIMED'
                    : 'CLAIMED',
                'status' => (string) $entitlement['STATUS'],
                'expires_at' => $entitlement['EXPIRES_AT'] ?? null,
                'idempotency_reused' => $operationReused || $entitlementReused,
            ];
        } catch (\Throwable $exception) {
            if (!$inInvoiceTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    private function finalizeStagedOperation(
        \PDO $db,
        array $operation,
        int $giftId,
        string $amount,
        string $uuidInvoice,
        string $uuidPayment
    ): array {
        $status = strtoupper(trim((string) ($operation['STATUS'] ?? '')));
        $currentInvoice = trim((string) ($operation['UUID_FACTURA'] ?? ''));
        $currentPayment = trim((string) ($operation['UUID_PAYMENT'] ?? ''));

        if (in_array($status, ['PAID', 'INVOICED', 'COMPLETED'], true)
            && $currentInvoice === $uuidInvoice
            && $currentPayment === $uuidPayment
        ) {
            return $operation;
        }

        if (!in_array($status, ['READY_FOR_PAYMENT', 'INTENT_CREATED', 'INVOICED'], true)
            || strtoupper((string) ($operation['SOURCE_TYPE'] ?? '')) !== 'REGAL'
            || (string) ($operation['SOURCE_ID'] ?? '') !== (string) $giftId
            || strtoupper((string) ($operation['CURRENCY'] ?? '')) !== 'EUR'
            || $this->money($operation['NET_AMOUNT'] ?? null, 'operation.NET_AMOUNT') !== $amount
            || $currentInvoice !== $uuidInvoice
            || ($currentPayment !== '' && $currentPayment !== $uuidPayment)
        ) {
            throw SifException::conflict(
                'Staged gift purchase does not match the confirmed invoice/payment.'
            );
        }

        $stmt = $db->prepare(
            "UPDATE commercial_operation
             SET UUID_PAYMENT = ?, STATUS = 'PAID', UPDATED_AT = CURRENT_TIMESTAMP
             WHERE UUID_OPERATION = ?
               AND UUID_FACTURA = ?
               AND (UUID_PAYMENT IS NULL OR UUID_PAYMENT = ?)"
        );
        $stmt->execute([
            $uuidPayment,
            (string) $operation['UUID_OPERATION'],
            $uuidInvoice,
            $uuidPayment,
        ]);

        $latest = $this->one(
            $db,
            'SELECT * FROM commercial_operation WHERE UUID_OPERATION = ? FOR UPDATE',
            [(string) $operation['UUID_OPERATION']]
        );
        if ($latest === null
            || trim((string) ($latest['UUID_PAYMENT'] ?? '')) !== $uuidPayment
            || strtoupper((string) ($latest['STATUS'] ?? '')) !== 'PAID'
        ) {
            throw SifException::conflict(
                'Gift purchase operation could not be finalised after payment.'
            );
        }

        return $latest;
    }

    private function assertExistingOperation(
        array $operation,
        int $giftId,
        string $amount,
        string $uuidInvoice,
        string $uuidPayment
    ): void {
        if (strtoupper((string) ($operation['SOURCE_TYPE'] ?? '')) !== 'REGAL'
            || (string) ($operation['SOURCE_ID'] ?? '') !== (string) $giftId
            || !in_array(
                strtoupper((string) ($operation['STATUS'] ?? '')),
                ['PAID', 'INVOICED', 'COMPLETED'],
                true
            )
            || strtoupper((string) ($operation['CURRENCY'] ?? '')) !== 'EUR'
            || $this->money($operation['NET_AMOUNT'] ?? null, 'operation.NET_AMOUNT') !== $amount
            || (string) ($operation['UUID_FACTURA'] ?? '') !== $uuidInvoice
            || (string) ($operation['UUID_PAYMENT'] ?? '') !== $uuidPayment
        ) {
            throw SifException::conflict(
                'Gift purchase operation exists with different confirmed data.'
            );
        }
    }

    private function assertExistingEntitlement(
        array $entitlement,
        string $originOperation,
        int $giftId,
        string $course,
        string $amount,
        string $idempotencyKey
    ): void {
        $holder = trim((string) ($entitlement['HOLDER_PARTY_KEY'] ?? ''));
        $ruleSnapshot = json_decode(
            (string) ($entitlement['RULE_SNAPSHOT_JSON'] ?? ''),
            true
        );
        $snapshotGiftId = is_array($ruleSnapshot)
            ? (int) ($ruleSnapshot['legacy_gift_id'] ?? 0)
            : 0;
        $snapshotCourse = is_array($ruleSnapshot)
            ? strtoupper(trim((string) ($ruleSnapshot['legacy_course_code'] ?? '')))
            : '';

        if (strtoupper((string) ($entitlement['ENTITLEMENT_TYPE'] ?? '')) !== 'GIFT'
            || (string) ($entitlement['ORIGIN_UUID_OPERATION'] ?? '') !== $originOperation
            || (string) ($entitlement['IDEMPOTENCY_KEY'] ?? '') !== $idempotencyKey
            || strtoupper((string) ($entitlement['RULE_VERSION'] ?? '')) !== self::RULE_VERSION
            || $snapshotGiftId !== $giftId
            || $snapshotCourse !== $course
            || $this->money($entitlement['FACE_VALUE'] ?? null, 'entitlement.FACE_VALUE') !== $amount
            || strtoupper((string) ($entitlement['CURRENCY'] ?? '')) !== 'EUR'
            || $holder === ''
        ) {
            throw SifException::conflict(
                'Gift code already maps to a different entitlement.'
            );
        }
    }

    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $statement = $db->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function execute(\PDO $db, string $sql, array $params): void
    {
        $statement = $db->prepare($sql);
        $statement->execute($params);
    }

    private function positiveInt(mixed $value, string $field): int
    {
        if (!is_numeric($value) || (int) $value <= 0) {
            throw SifException::validation('Invalid ' . $field);
        }

        return (int) $value;
    }

    private function required(mixed $value, string $field, int $max): string
    {
        $value = trim((string) $value);
        if ($value === '' || strlen($value) > $max) {
            throw SifException::validation('Invalid ' . $field);
        }

        return $value;
    }

    private function uuid(mixed $value, string $field): string
    {
        $value = $this->required($value, $field, 36);
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $value) !== 1) {
            throw SifException::validation('Invalid ' . $field);
        }

        return strtolower($value);
    }

    private function money(mixed $value, string $field): string
    {
        if (!is_numeric($value)) {
            throw SifException::validation('Invalid ' . $field);
        }

        $amount = number_format((float) $value, 2, '.', '');
        if ((float) $amount <= 0.0) {
            throw SifException::validation('Invalid ' . $field);
        }

        return $amount;
    }
}


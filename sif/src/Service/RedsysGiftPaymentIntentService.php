<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyGiftSnapshotRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class RedsysGiftPaymentIntentService
{
    private RedsysPaymentIntentRepository $intentRepository;
    private GiftPurchaseCommercialStager $commercialStager;

    public function __construct(
        private LegacyGiftSnapshotRepository $legacySnapshots,
        private RedsysPaymentIntentService $intents,
        private RedsysDsOrderGenerator $orders,
        ?RedsysPaymentIntentRepository $intentRepository = null,
        ?GiftPurchaseCommercialStager $commercialStager = null
    ) {
        $this->intentRepository = $intentRepository ?? new RedsysPaymentIntentRepository();
        $this->commercialStager = $commercialStager
            ?? new GiftPurchaseCommercialStager(new UuidGenerator());
    }

    /**
     * Read-only, fail-closed barrier for the exact gift purchase. A fiscal
     * relationship, settled/ambiguous commercial operation or bank receipt
     * under validation is a reason to reconcile, never to launch another charge.
     * A single ordinary pending order may still be resumed by create().
     * FACT_REL remains a separate conservative legacy fence.
     */
    public static function assertNoCoveredPurchase(\PDO $db, int $giftId): void
    {
        if ($giftId <= 0) {
            throw SifException::validation('Invalid gift purchase scope');
        }

        $checks = [
            "SELECT 1 FROM fact_rels
             WHERE SOURCE_TYPE = 'REGAL' AND SOURCE_ID = ? LIMIT 1",
            "SELECT 1 FROM commercial_operation
             WHERE SOURCE_TYPE = 'REGAL' AND SOURCE_ID = ?
               AND (OPERATION_TYPE <> 'GIFT_PURCHASE'
                    OR UUID_FACTURA IS NOT NULL OR UUID_PAYMENT IS NOT NULL
                    OR STATUS NOT IN ('READY_FOR_PAYMENT', 'INTENT_CREATED'))
             LIMIT 1",
            "SELECT 1 FROM redsys_payment_intent i
             JOIN redsys_notifications n ON n.DS_ORDER = i.DS_ORDER
             WHERE i.SOURCE_TYPE = 'REGAL' AND i.SOURCE_ID = ?
               AND (n.STATUS IS NULL OR n.STATUS <> 'ERROR') LIMIT 1",
        ];

        foreach ($checks as $sql) {
            try {
                $stmt = $db->prepare($sql);
                if ($stmt === false || $stmt->execute([(string) $giftId]) !== true) {
                    throw SifException::unavailable('Gift purchase state unavailable');
                }
                $value = $stmt->fetchColumn();
                if ($value !== false) {
                    throw SifException::conflict('Gift purchase already covered or requires reconciliation');
                }
                if (!in_array($stmt->errorCode(), ['00000', '02000'], true)) {
                    throw SifException::unavailable('Gift purchase state unavailable');
                }
            } catch (\PDOException $error) {
                throw SifException::unavailable('Gift purchase state unavailable');
            }
        }
    }

    public function create(\PDO $sifDb, \PDO $legacyDb, array $input, ?array $authenticatedCheckout = null): array
    {
        $giftId = $this->positiveInt($input['gift_id'] ?? null, 'gift_id');

        // Cutover OFF is not permission to create or re-offer a SIF bank order
        // without an explicitly confirmed recipient. Historical settlement uses
        // the invoice/recovery path, not intent creation.
        if (!is_array($input['billing_confirmation'] ?? null)) {
            throw SifException::validation('Gift billing confirmation is required');
        }

        $terminal = trim((string) ($input['terminal'] ?? ''));
        if (!preg_match('/^[0-9]{1,3}$/D', $terminal)) {
            throw SifException::validation('Invalid Redsys gift terminal');
        }

        $lockName = 'uc017_gift_intent_' . $giftId;
        $this->acquireLock($sifDb, $lockName);
        $orderLocks = [];
        $cutover = filter_var(getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN);
        $retirement = new SignedDeniedGiftIntentRetirement();

        try {
            if ($cutover) {
                if ($sifDb->inTransaction()) throw SifException::conflict('REGAL checkout must own its transaction');
                $orderLocks = SignedDeniedGiftIntentRetirement::acquireOrders($sifDb,$giftId);
            }
            // Recheck on the canonical SIF boundary under the per-gift intent lock.
            self::assertNoCoveredPurchase($sifDb, $giftId);
            $snapshot = $this->legacySnapshots->loadById($legacyDb, $giftId);
            $gift = $snapshot['gift'] ?? null;
            if (!is_array($gift)) {
                throw SifException::validation('Invalid legacy gift snapshot');
            }

            $snapshotGiftId = $this->positiveInt($gift['ID'] ?? null, 'gift.ID');
            if ($snapshotGiftId !== $giftId) {
                throw SifException::conflict('Gift ID does not match authoritative legacy snapshot');
            }
            $amount = $this->money($gift['IMPORT'] ?? null, 'gift.IMPORT');
            $snapshot=GiftFirstCardInstallment::freeze($snapshot,$input['charge_amount']??null,
                $authenticatedCheckout!==null&&GiftFirstCardInstallment::enabled());
            $chargeAmount=isset($snapshot['gift_first_charge'])?GiftFirstCardInstallment::amount($snapshot):$amount;
            if(isset($snapshot['gift_first_charge']))InvoicePaymentLinkRuntime::assertAdmission($sifDb,$legacyDb);
            $confirmation = null;
            if (array_key_exists('billing_confirmation', $input)) {
                $confirmation = GiftBillingConfirmationPolicy::normalize(
                    $input['billing_confirmation'], $snapshot
                );
                \Prisma\Sif\Database\CommercialOperationPartyDocumentCapacityGuard::assertRoleValue(
                    'PAYER', $confirmation['payer']['document']
                );
                $snapshot['confirmed_billing'] = $confirmation['billing'];
                $snapshot['declared_payer'] = $confirmation['payer'];
                $snapshot['billing_confirmed_at'] = $confirmation['confirmed_at'];
                $snapshot['confirmed_gift_scope'] = $confirmation['gift_scope'];
            }
            if (trim((string) ($gift['CODI'] ?? '')) === '') {
                throw SifException::conflict('Authoritative legacy gift code is missing');
            }

            $factRel = $gift['FACT_REL'] ?? null;
            // A non-empty legacy invoice reference means the gift cannot be
            // charged again, even if the value is malformed or non-numeric.
            // Keep this consistent with the PAY-side GiftBillingScopeReader.
            if ($factRel !== null
                && trim((string) $factRel) !== ''
                && trim((string) $factRel) !== '0') {
                throw SifException::conflict('Gift purchase is already invoiced or requires reconciliation');
            }

            $ownsTransaction = !$sifDb->inTransaction();
            if ($ownsTransaction && !$sifDb->beginTransaction()) {
                throw SifException::unavailable('REGAL checkout transaction not started');
            }

            try {
                $createdBy = trim((string) ($input['created_by'] ?? 'pay-prisma-cat'));
                $staged = $this->commercialStager->stage(
                    $sifDb,
                    $gift,
                    $createdBy,
                    $confirmation['payer'] ?? null
                );

                if ($this->intentRepository->hasValidatedNotificationForSource(
                    $sifDb,
                    'REGAL',
                    (string) $giftId
                )) {
                    throw SifException::conflict(
                        'Gift purchase already has a validated Redsys payment and must not be charged again'
                    );
                }

                $replaced=RedsysLocalCheckoutRetry::scope($sifDb,'REGAL',$giftId,null,(string)$staged['uuid_operation'],($input['fresh_checkout']??false)===true);
                $localCardProof=null;
                foreach($replaced as $old){
                    if(($staged['uuid_intent']??null)===$old['UUID_INTENT'])$staged['uuid_intent']=null;
                    if(($input['ds_order']??null)===$old['DS_ORDER'])unset($input['ds_order']);
                    $oldSnapshot=RedsysLocalCheckoutRetry::snapshot($old);
                    if(isset($oldSnapshot['web_gift_card']))$localCardProof=$oldSnapshot['web_gift_card'];
                }
                $pending = $this->intentRepository->findUnnotifiedBySource(
                    $sifDb,
                    'REGAL',
                    (string) $giftId, false, null, false, true
                );
                if (count($pending) > 1) {
                    throw SifException::conflict(
                        'Gift purchase has multiple pending Redsys intents and requires reconciliation'
                    );
                }

                // A first installment may follow earlier attempts ONLY through
                // the same native signed-denial retirement and assertPrior path
                // below. Expiry alone never authorizes another bank order.
                $requestedOrder = trim((string) ($input['ds_order'] ?? ''));
                $expiresAt = null;
                $retirementCheckoutEvidence = null;
                $retiredCardProof = $localCardProof;
                if ($cutover) {
                    $linked = $staged['uuid_intent'];
                    if ($pending === [] && $linked !== null) {
                        if ($confirmation === null) throw SifException::conflict('REGAL retry requires fiscal confirmation');
                        // A direct service call with fiscal data alone must not reopen a bank order.
                        // Validate the new authenticated PAY POST and its journal before retirement.
                        if ($authenticatedCheckout === null) {
                            throw SifException::forbidden('REGAL retry requires authenticated PAY checkout');
                        }
                        $retirementCheckoutEvidence = GiftCheckoutFiscalEvidence::capture(
                            $sifDb, $authenticatedCheckout, $snapshot
                        );
                        $used=$legacyDb->prepare('SELECT USAT FROM regal WHERE ID=? LIMIT 2');
                        if(!$used || !$used->execute([$giftId])) throw SifException::unavailable('REGAL usage state unavailable');
                        $usage=$used->fetchAll(\PDO::FETCH_ASSOC);
                        if(count($usage)!==1 || !in_array(trim((string)$usage[0]['USAT']),['','0'],true)) {
                            throw SifException::conflict('REGAL already used or ambiguous');
                        }
                        // Preserve the pinned commercial card even if the feature flag changes.
                        $priorStmt = $sifDb->prepare('SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE UUID_INTENT=? AND SOURCE_TYPE=? AND SOURCE_ID=?');
                        if (!$priorStmt || !$priorStmt->execute([$linked, 'REGAL', (string) $giftId])) {
                            throw SifException::conflict('REGAL prior intent unavailable');
                        }
                        $priorRows = $priorStmt->fetchAll(\PDO::FETCH_COLUMN);
                        $prior = count($priorRows) === 1 ? json_decode((string) $priorRows[0], true, 64, JSON_THROW_ON_ERROR) : null;
                        if (!is_array($prior)) throw SifException::conflict('REGAL prior intent snapshot unavailable');
                        if (array_key_exists('web_gift_card', $prior)) {
                            if (!is_array($prior['web_gift_card'])) throw SifException::conflict('REGAL WEB card proof invalid');
                            $retiredCardProof = $prior['web_gift_card'];
                        }
                        $retirement->retire($sifDb,$giftId,$staged,$gift,$confirmation);
                        $staged['uuid_intent'] = null;
                    }
                    $retirement->assertPrior($sifDb,$giftId,$staged['uuid_operation'],
                        $pending !== [] ? $staged['uuid_intent'] : null, true);
                }
                if ($pending !== []) {
                    $frozen = json_decode((string) ($pending[0]['SNAPSHOT_JSON'] ?? ''), true);
                    if (!is_array($frozen) || !is_array($frozen['gift'] ?? null) || GiftFirstCardInstallment::amount($frozen)!==$chargeAmount) {
                        throw SifException::conflict('Pending gift intent snapshot is unavailable');
                    }
                    // Old orders must retain their exact committed shape. They
                    // require explicit card-personalisation reconciliation,
                    // not a silent backfill from a mutable legacy row.
                    foreach (['ESTIL', 'DEDICATORIA'] as $cardField) {
                        if (!array_key_exists($cardField, $frozen['gift'])) {
                            unset($snapshot['gift'][$cardField]);
                        }
                    }
                    if (array_key_exists('web_gift_card', $frozen)) {
                        if (!is_array($frozen['web_gift_card'])) throw SifException::conflict('REGAL WEB card proof invalid');
                        $card = (new WebGiftCardHttpsClient())
                            ->metadata($giftId, WebGiftCardReservationCustody::fields($gift), $frozen['web_gift_card']);
                        if ($card === null) throw SifException::conflict('REGAL WEB card unavailable');
                        $snapshot['web_gift_card'] = $frozen['web_gift_card'];
                        unset($card);
                    }
                    if ($confirmation !== null) {
                        GiftBillingConfirmationPolicy::assertSameFrozen($frozen, $confirmation);
                        $snapshot['billing_confirmed_at'] = (string) ($frozen['billing_confirmed_at'] ?? '');
                        if ($snapshot['billing_confirmed_at'] === '') {
                            throw SifException::conflict('Gift retry lacks original billing timestamp');
                        }
                    }
                    // Never attach new request evidence to an old order. Preserve the original attestation verbatim.
                    if (array_key_exists('fiscal_checkout_evidence', $frozen)) {
                        if (!is_array($frozen['fiscal_checkout_evidence'])) throw SifException::conflict('REGAL checkout provenance invalid');
                        GiftCheckoutFiscalEvidence::assertSnapshot($snapshot, $frozen['fiscal_checkout_evidence']);
                        $snapshot['fiscal_checkout_evidence'] = $frozen['fiscal_checkout_evidence'];
                    }
                    if ($staged['uuid_intent'] === null) {
                        throw SifException::conflict(
                            'Pending gift intent predates commercial staging and requires reconciliation'
                        );
                    }
                    if ((string) $staged['uuid_intent']
                        !== (string) ($pending[0]['UUID_INTENT'] ?? '')
                    ) {
                        throw SifException::conflict(
                            'Gift commercial operation points to another Redsys intent'
                        );
                    }

                    $pendingStatus = strtoupper(trim((string) ($pending[0]['STATUS'] ?? '')));
                    if ($pendingStatus !== 'PENDING') {
                        throw SifException::conflict(
                            'Gift purchase has an unnotified non-pending Redsys intent and requires reconciliation'
                        );
                    }

                    $existingExpiry = trim((string) ($pending[0]['EXPIRES_AT'] ?? ''));
                    if ($existingExpiry !== '') {
                        $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $existingExpiry,new \DateTimeZone('UTC'));
                        if (!$expiry instanceof \DateTimeImmutable) {
                            throw SifException::conflict(
                                'Pending gift payment intent has an invalid expiry and requires reconciliation'
                            );
                        }
                        $now = new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
                        if ($expiry <= $now) {
                            throw SifException::conflict(
                                'Pending gift payment intent expired and requires reconciliation before a new charge'
                            );
                        }
                        $expiresAt = $existingExpiry;
                    }

                    $existingOrder = trim((string) ($pending[0]['DS_ORDER'] ?? ''));
                    if ($existingOrder === '') {
                        throw SifException::conflict('Pending gift payment intent has no DS_ORDER');
                    }
                    if ($requestedOrder !== '' && !hash_equals($existingOrder, $requestedOrder)) {
                        throw SifException::conflict(
                            'Gift purchase already has another pending Redsys intent'
                        );
                    }
                    $dsOrder = $existingOrder;
                } else {
                    if ($staged['uuid_intent'] !== null) {
                        throw SifException::conflict(
                            'Gift commercial operation has a stale Redsys intent and requires reconciliation'
                        );
                    }
                    $dsOrder = $requestedOrder !== '' ? $requestedOrder : $this->orders->generate();
                    if ($cutover && $this->intentRepository->findByDsOrder($sifDb,$dsOrder,true) !== null) {
                        throw SifException::conflict('New REGAL attempt cannot reuse a bank order');
                    }
                    if ($cutover && ($retiredCardProof !== null || WebGiftCardReservationCustody::enabled()
                        || WebGiftCardHttpsProtocol::enabled() || trim((string) getenv('SIF_GIFT_WEB_CARD_ROOT')) !== '')) {
                        $card = (new WebGiftCardHttpsClient())
                            ->metadata($giftId, WebGiftCardReservationCustody::fields($gift), $retiredCardProof);
                        if ($card === null) throw SifException::conflict('REGAL WEB card requires reconciliation before payment');
                        $snapshot['web_gift_card'] = $card['proof'];
                        unset($card);
                    }
                    $expiresAt = $this->newExpiry($input['expires_at'] ?? null);
                    if ($authenticatedCheckout !== null) {
                        $snapshot['fiscal_checkout_evidence'] = $retirementCheckoutEvidence
                            ?? GiftCheckoutFiscalEvidence::capture($sifDb, $authenticatedCheckout, $snapshot);
                    }
                }

                if (!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder)) {
                    throw SifException::validation(
                        'Redsys gift DS_ORDER must be 4-12 alphanumeric characters and start with four digits'
                    );
                }

                $snapshot['operation'] = [
                    'uuid' => (string) $staged['uuid_operation'],
                    'line_uuid' => (string) $staged['uuid_operation_line'],
                ];

                $result = $this->intents->create($sifDb, [
                    'ds_order' => $dsOrder,
                    'idpag' => null,
                    'source_type' => 'REGAL',
                    'source_id' => (string) $giftId,
                    'expected_amount' => $chargeAmount,
                    'currency' => 'EUR',
                    'terminal' => $terminal,
                    'snapshot' => $snapshot,
                    'created_by' => $createdBy,
                    'expires_at' => $expiresAt,
                ]);

                $this->commercialStager->attachIntent(
                    $sifDb,
                    (string) $staged['uuid_operation'],
                    (string) $result['uuid_intent']
                );

                if ($ownsTransaction) {
                    if (!$sifDb->commit()) throw SifException::unavailable('REGAL checkout commit not confirmed');
                }

                return $result + [
                    'uuid_operation' => (string) $staged['uuid_operation'],
                    'uuid_operation_line' => (string) $staged['uuid_operation_line'],
                    'gift_id' => $giftId,
                    'amount' => $chargeAmount,
                    'currency' => 'EUR',
                    'terminal' => $terminal,
                ];
            } catch (\Throwable $exception) {
                if ($ownsTransaction && $sifDb->inTransaction()) {
                    $sifDb->rollBack();
                }
                throw $exception;
            }
        } finally {
            try { SignedDeniedGiftIntentRetirement::releaseOrders($sifDb,$orderLocks); }
            finally { $this->releaseLock($sifDb, $lockName); }
        }
    }

    private function acquireLock(\PDO $db, string $lockName): void
    {
        $stmt = $db->prepare('SELECT GET_LOCK(?, 5)');
        $stmt->execute([$lockName]);
        if ((int) $stmt->fetchColumn() !== 1) {
            throw SifException::conflict('Could not serialize gift payment intent creation');
        }
    }

    private function releaseLock(\PDO $db, string $lockName): void
    {
        $stmt = $db->prepare('SELECT RELEASE_LOCK(?)');
        if (!$stmt || !$stmt->execute([$lockName]) || (string) $stmt->fetchColumn() !== '1') {
            // No successful checkout response after an uncertain lock release.
            // Any committed order must be recovered by authoritative replay.
            throw SifException::unavailable('REGAL checkout lock release uncertain');
        }
    }

    private function newExpiry(mixed $requested): string
    {
        // The TTL limit applies to BOTH generated and caller-provided expiry.
        // Otherwise a signed client could leave a gift blocked by a pending
        // payment intent for days or years instead of the configured window.
        $ttl = (int) (getenv('SIF_REDSYS_GIFT_INTENT_TTL_SECONDS') ?: 1800);
        if ($ttl < 300 || $ttl > 7200) {
            throw SifException::validation('Invalid Redsys gift intent TTL configuration');
        }

        $now = new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
        $latest = $now->modify('+' . $ttl . ' seconds');
        $raw = trim((string) $requested);
        if ($raw !== '') {
            $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw,new \DateTimeZone('UTC'));
            if (!$expiry instanceof \DateTimeImmutable || $expiry <= $now || $expiry > $latest) {
                throw SifException::validation(
                    'Invalid or unbounded Redsys gift intent expiry'
                );
            }

            return $expiry->format('Y-m-d H:i:s');
        }

        return $latest->format('Y-m-d H:i:s');
    }

    private function positiveInt(mixed $value, string $label): int
    {
        $raw = trim((string) $value);
        if ($raw === '' || !ctype_digit($raw) || (int) $raw < 1) {
            throw SifException::validation("Invalid {$label}");
        }

        return (int) $raw;
    }

    private function money(mixed $value, string $label): string
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation("Invalid {$label}");
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
        if ($cents <= 0) {
            throw SifException::validation("Invalid {$label}");
        }

        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

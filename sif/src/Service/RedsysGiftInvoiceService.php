<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;
use Prisma\Sif\Repository\LegacyGiftSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class RedsysGiftInvoiceService implements RedsysIntentHandler
{
    private GiftEntitlementIssuerService $giftEntitlements;

    public function __construct(
        private RedsysNotificationRepository $notifications,
        private LegacyGiftSnapshotRepository $legacySnapshots,
        private LegacyGiftInvoicePayloadBuilder $legacyPayloads,
        private RedsysInvoicePayloadBuilder $redsysPayloads,
        private InvoiceService $invoices,
        ?GiftEntitlementIssuerService $giftEntitlements = null,
        private ?GiftPaymentNotificationService $giftNotifications = null
    ) {
        $this->giftEntitlements = $giftEntitlements
            ?? new GiftEntitlementIssuerService(
                new UuidGenerator(),
                new CommercialEntitlementRepository(new UuidGenerator())
            );
    }

    public function sourceType(): string
    {
        return 'REGAL';
    }

    public function issueFromIntentSnapshot(\PDO $sifDb, string $dsOrder, array $snapshot): array
    {
        $giftId = (int) ($snapshot['gift']['ID'] ?? $snapshot['gift']['id'] ?? 0);
        if ($giftId <= 0) {
            throw SifException::validation('Invalid Redsys gift snapshot ID');
        }

        $notification = $this->validatedNotification($sifDb, $dsOrder);

        return $this->issueSnapshot($sifDb, $dsOrder, $snapshot, $this->amount($notification), true);
    }

    public function issueByGiftIdFromValidatedNotification(
        \PDO $sifDb,
        \PDO $legacyDb,
        string $dsOrder,
        int $giftId
    ): array {
        if ($giftId <= 0) {
            throw SifException::validation('Invalid legacy gift ID');
        }

        $notification = $this->validatedNotification($sifDb, $dsOrder);
        $amount = $this->amount($notification);
        // An existing intent owns the fiscal snapshot; only a no-intent recovery
        // needs current buyer classification to deny an unproved fiscal fallback.
        $forFiscalReview = (new RedsysPaymentIntentRepository())->findByDsOrder($sifDb, $dsOrder) === null;
        $snapshot = $this->legacySnapshots->loadById($legacyDb, $giftId, $forFiscalReview);

        return $this->issueSnapshot($sifDb, $dsOrder, $snapshot, $amount);
    }

    public function issueByGiftCodeFromValidatedNotification(
        \PDO $sifDb,
        \PDO $legacyDb,
        string $dsOrder,
        string $giftCode
    ): array {
        $giftCode = trim($giftCode);
        if ($giftCode === '') {
            throw SifException::validation('Missing legacy gift code');
        }

        $notification = $this->validatedNotification($sifDb, $dsOrder);
        $amount = $this->amount($notification);
        // An existing intent owns the fiscal snapshot; only a no-intent recovery
        // needs current buyer classification to deny an unproved fiscal fallback.
        $forFiscalReview = (new RedsysPaymentIntentRepository())->findByDsOrder($sifDb, $dsOrder) === null;
        $snapshot = $this->legacySnapshots->loadByCode($legacyDb, $giftCode, $forFiscalReview);

        return $this->issueSnapshot($sifDb, $dsOrder, $snapshot, $amount);
    }

    private function issueSnapshot(
        \PDO $sifDb,
        string $dsOrder,
        array $snapshot,
        string $amount,
        bool $requireIntent = false
    ): array {
        $giftId=(int)($snapshot['gift']['ID']??$snapshot['gift']['id']??0);
        $intent=(new RedsysPaymentIntentRepository())->findByDsOrder($sifDb,$dsOrder);
        // All intent-backed REGAL settlement shares the source/order fence
        // when cutover or previous attempts exist, regardless of retry flag.
        // Old manual recovery without an intent keeps its pre-cutover path.
        if ($intent!==null && (filter_var(getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED')?:'0',FILTER_VALIDATE_BOOLEAN)
            || isset(json_decode((string)($intent['SNAPSHOT_JSON']??''),true)['gift_first_charge'])
            || count(SignedDeniedGiftIntentRetirement::history($sifDb,$giftId,false))>1)) {
            if ($sifDb->inTransaction()) throw SifException::conflict('REGAL settlement requires committed source locks');
            $sourceLock='uc017_gift_intent_'.$giftId;
            $q=$sifDb->prepare('SELECT GET_LOCK(?,5)');
            if(!$q || !$q->execute([$sourceLock]) || (int)$q->fetchColumn()!==1) {
                throw SifException::unavailable('REGAL settlement source lock unavailable');
            }
            $locks=[];
            try {
                $locks=SignedDeniedGiftIntentRetirement::acquireOrders($sifDb,$giftId);
                if(!$sifDb->beginTransaction()) throw SifException::unavailable('REGAL settlement preflight unavailable');
                try {
                    $current=(new RedsysPaymentIntentRepository())->findByDsOrder($sifDb,$dsOrder,true);
                    if($current===null || ($current['STATUS']??null)!=='PENDING'
                        || ($current['UUID_INTENT']??null)!==($intent['UUID_INTENT']??null)) {
                        throw SifException::conflict('REGAL bank intent is not settleable');
                    }
                    $frozen=json_decode((string)$current['SNAPSHOT_JSON'],true);
                    $operation=$frozen['operation']['uuid']??null;
                    if(!is_string($operation)||$operation==='') throw SifException::conflict('REGAL settlement operation missing');
                    SignedDeniedGiftIntentRetirement::frozenGift($current,$giftId,$operation);
                    $q=$sifDb->prepare("SELECT UUID_INTENT, SOURCE_TYPE, SOURCE_ID, OPERATION_TYPE, STATUS
                        FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE");
                    if(!$q || !$q->execute([$operation])) throw SifException::unavailable('REGAL settlement owner unavailable');
                    $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
                    $owner=$rows[0]??[];
                    if(count($rows)!==1 || ($owner['UUID_INTENT']??null)!==$current['UUID_INTENT']
                        || ($owner['SOURCE_TYPE']??null)!=='REGAL' || (string)($owner['SOURCE_ID']??'')!==(string)$giftId
                        || ($owner['OPERATION_TYPE']??null)!=='GIFT_PURCHASE'
                        || !in_array($owner['STATUS']??null,['INTENT_CREATED','PAID','INVOICED','COMPLETED'],true)) {
                        throw SifException::conflict('REGAL settlement owner changed');
                    }
                    (new SignedDeniedGiftIntentRetirement())->assertPrior($sifDb,$giftId,$operation,$current['UUID_INTENT']);
                    (new \Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($sifDb,$dsOrder);
                    if(!$sifDb->commit()) throw SifException::unavailable('REGAL settlement preflight commit uncertain');
                } catch(\Throwable $e) {
                    if($sifDb->inTransaction())$sifDb->rollBack();
                    throw $e;
                }
                // Hold every original order's lock until invoice, CHARGE and
                // entitlement processing return. Late contradictory evidence
                // must go through the normal journal REVIEW boundary.
                return $this->issueSnapshotLocked($sifDb,$dsOrder,$snapshot,$amount,$requireIntent);
            } finally {
                try {SignedDeniedGiftIntentRetirement::releaseOrders($sifDb,$locks);}
                finally {
                    $q=$sifDb->prepare('SELECT RELEASE_LOCK(?)');
                    if(!$q || !$q->execute([$sourceLock]) || (int)$q->fetchColumn()!==1) throw SifException::unavailable('REGAL settlement lock release uncertain');
                }
            }
        }
        return $this->issueSnapshotLocked($sifDb,$dsOrder,$snapshot,$amount,$requireIntent);
    }

    private function issueSnapshotLocked(\PDO $sifDb,string $dsOrder,array $snapshot,string $amount,bool $requireIntent): array
    {
        // A validated bank receipt is not interchangeable between gifts (or
        // commercial channels), even when their amounts happen to coincide.
        $snapshot = $this->boundSnapshot($sifDb, $dsOrder, $snapshot, $requireIntent);
        $basePayload = $this->legacyPayloads->build($snapshot);
        $partial=isset($snapshot['gift_first_charge']);
        if($partial){
            if(getenv('SIF_ENV')!=='development'||!TransitionalCronEnvironment::runtimeTransitional())
                throw SifException::conflict('REGAL first installment requires transitional DEV settlement');
            TransitionalBusinessRuntime::assertDatabase($sifDb,'sif');
            $intent=(new RedsysPaymentIntentRepository())->findByDsOrder($sifDb,$dsOrder);
            $proof=GiftFirstCardInstallment::signed($sifDb,$intent,$snapshot);
            if($proof['amount']!==$amount||GiftFirstCardInstallment::amount($snapshot)!==$amount
                ||$basePayload['totals']['total']!==$snapshot['gift']['IMPORT'])
                throw SifException::conflict('REGAL first installment fiscal amount differs');
        }else $this->assertMatchingAmount($basePayload, $amount);

        $payload = $this->redsysPayloads->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);
        if($partial){
            $result=$this->invoices->issueInvoice($payload,static function(\PDO $tx,array $created)use($snapshot,$intent):void{
                $op=InvoicePaymentLinkService::one($tx,'SELECT UUID_FACTURA,UUID_PAYMENT,UUID_INTENT,STATUS FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE',[$snapshot['operation']['uuid']]);
                $row=InvoicePaymentLinkService::one($tx,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$created['uuid_payment']]);
                if(!$op||!$row||$op['UUID_FACTURA']!==$created['uuid_factura']||$op['UUID_INTENT']!==$intent['UUID_INTENT'])
                    throw SifException::conflict('REGAL initial installment owner changed');
                GiftFirstCardInstallment::assertReceipt($tx,$created['uuid_factura'],$row,$intent,false);
                $allocation=InvoicePaymentLinkService::rows($tx,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$row['UUID_PAYMENT']]);
                if(count($allocation)!==1||$allocation[0]['UUID_FACTURA']!==$created['uuid_factura']
                    ||$allocation[0]['IMPORT_ASSIGNAT']!==$row['IMPORT']||$allocation[0]['TIPUS_ASSIGNACIO']!=='INVOICE_PAYMENT')
                    throw SifException::conflict('REGAL initial installment allocation differs');
                if(($created['idempotency_reused']??false)===true&&in_array($op['STATUS'],['INVOICED','PAID','COMPLETED'],true))return;
                if($op['UUID_PAYMENT']!==null||!in_array($op['STATUS'],['INTENT_CREATED','INVOICED'],true))
                    throw SifException::conflict('REGAL initial installment already finalized');
                if($op['STATUS']!=='INVOICED')InvoicePaymentLinkService::execute($tx,"UPDATE commercial_operation SET STATUS='INVOICED',UPDATED_AT=CURRENT_TIMESTAMP WHERE UUID_OPERATION=? AND STATUS='INTENT_CREATED' AND UUID_PAYMENT IS NULL",[$snapshot['operation']['uuid']],1);
            });
            $result['legacy_sync']=['relations'=>$payload['relations']??[],'estat_cobrament'=>'PARTIAL'];
            return $result;
        }
        $result = $this->invoices->issueInvoice($payload);
        $giftEntitlement = $this->giftEntitlements->issue(
            $sifDb,
            (array) ($snapshot['gift'] ?? []),
            $result,
            $dsOrder
        );
        $result['gift_entitlement'] = $giftEntitlement;

        if ($this->giftNotifications !== null) {
            $result['notification_outbox'] = $this->giftNotifications->enqueue(
                $sifDb,
                $dsOrder,
                $snapshot,
                $result,
                $giftEntitlement
            );
        }

        $result['legacy_sync'] = [
            'relations' => $payload['relations'] ?? [],
            'estat_cobrament' => isset($payload['payment']) ? 'PAID' : 'PENDING',
        ];

        return $result;
    }

    private function boundSnapshot(
        \PDO $db,
        string $dsOrder,
        array $snapshot,
        bool $requireIntent
    ): array {
        $giftId = (int) ($snapshot['gift']['ID'] ?? $snapshot['gift']['id'] ?? 0);
        if ($giftId <= 0) {
            throw SifException::validation('Invalid Redsys gift snapshot ID');
        }
        $intent = (new RedsysPaymentIntentRepository())->findByDsOrder($db, $dsOrder);
        if ($intent === null) {
            if ($requireIntent || filter_var(
                getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0',
                FILTER_VALIDATE_BOOLEAN
            )) {
                throw SifException::conflict('Gift receipt requires its authoritative Redsys intent');
            }
            // Compatibility only for the historical operator recovery path.
            // Fail closed if an intent disappeared between reads or the caller
            // could not establish the buyer's classification from WEB.
            $gift = $snapshot['gift'];
            if (!array_key_exists('TIPUS_DOCUMENT_COMPRADOR', $gift)
                || !array_key_exists('PAIS_EMISSOR_DOCUMENT_COMPRADOR', $gift)) {
                throw SifException::conflict('Gift recovery lacks buyer classification evidence');
            }
            return $snapshot;
        }
        if ((string) ($intent['DS_ORDER'] ?? '') !== $dsOrder
            || (string) ($intent['SOURCE_TYPE'] ?? '') !== 'REGAL'
            || (string) ($intent['SOURCE_ID'] ?? '') !== (string) $giftId
            || ($intent['IDPAG'] ?? null) !== null
            || ($intent['STATUS'] ?? null) !== 'PENDING'
        ) {
            throw SifException::conflict('Redsys receipt does not belong to this gift');
        }
        $frozen = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($frozen)
            || (int) ($frozen['gift']['ID'] ?? $frozen['gift']['id'] ?? 0) !== $giftId
        ) {
            throw SifException::conflict('Authoritative gift intent snapshot is invalid');
        }
        if ($requireIntent && $snapshot !== $frozen) {
            throw SifException::conflict('Gift worker snapshot differs from its authoritative intent');
        }

        // Even manual recovery of an intent must use the frozen fiscal and
        // commercial data, not a legacy row that may have changed post-payment.
        return $frozen;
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

    private function amount(array $notification): string
    {
        return $this->exactPositiveMoney($notification['IMPORT'] ?? null, 'Redsys gift amount');
    }

    private function assertMatchingAmount(array $basePayload, string $notificationAmount): void
    {
        $invoiceAmount = $this->exactPositiveMoney(
            $basePayload['totals']['total'] ?? null,
            'Gift invoice total'
        );
        if ($invoiceAmount !== $notificationAmount) {
            throw SifException::conflict('Redsys gift amount does not match gift amount');
        }
    }

    /** Never round an untrusted Redsys or immutable fiscal amount. */
    private function exactPositiveMoney(mixed $value, string $label): string
    {
        try {
            if (is_float($value)) {
                throw new \InvalidArgumentException('Original decimal precision is unknown');
            }
            $cents = DecimalAmount::cents($value);
        } catch (\InvalidArgumentException) {
            throw SifException::validation('Invalid ' . $label);
        }

        if ($cents <= 0) {
            throw SifException::validation('Invalid ' . $label);
        }

        return DecimalAmount::format($cents);
    }
}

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
        $snapshot = $this->legacySnapshots->loadById($legacyDb, $giftId);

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
        $snapshot = $this->legacySnapshots->loadByCode($legacyDb, $giftCode);

        return $this->issueSnapshot($sifDb, $dsOrder, $snapshot, $amount);
    }

    private function issueSnapshot(
        \PDO $sifDb,
        string $dsOrder,
        array $snapshot,
        string $amount,
        bool $requireIntent = false
    ): array {
        // A validated bank receipt is not interchangeable between gifts (or
        // commercial channels), even when their amounts happen to coincide.
        $snapshot = $this->boundSnapshot($sifDb, $dsOrder, $snapshot, $requireIntent);
        $basePayload = $this->legacyPayloads->build($snapshot);
        $this->assertMatchingAmount($basePayload, $amount);

        $payload = $this->redsysPayloads->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);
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
            return $snapshot;
        }
        if ((string) ($intent['DS_ORDER'] ?? '') !== $dsOrder
            || (string) ($intent['SOURCE_TYPE'] ?? '') !== 'REGAL'
            || (string) ($intent['SOURCE_ID'] ?? '') !== (string) $giftId
            || ($intent['IDPAG'] ?? null) !== null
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

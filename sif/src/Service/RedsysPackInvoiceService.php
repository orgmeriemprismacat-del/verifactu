<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyPackSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;

final class RedsysPackInvoiceService implements RedsysIntentHandler
{
    public function __construct(
        private RedsysNotificationRepository $notifications,
        private LegacyPackSnapshotRepository $legacySnapshots,
        private LegacyPackInvoicePayloadBuilder $legacyPayloads,
        private RedsysInvoicePayloadBuilder $redsysPayloads,
        private InvoiceService $invoices,
        private ?PackPaymentNotificationService $packNotifications = null,
        private ?PackEnrollmentFundAllocationService $fundAllocations = null
    ) {
    }

    public function sourceType(): string
    {
        return 'PACK';
    }

    public function issueFromIntentSnapshot(\PDO $sifDb, string $dsOrder, array $snapshot): array
    {
        $basePayload = $this->legacyPayloads->build($snapshot);
        $payload = $this->redsysPayloads->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);
        $this->assertPaymentMatchesInvoice($payload);

        $result = $this->invoices->issueInvoice($payload);
        if ($this->fundAllocations !== null) {
            $result['fund_allocations'] = $this->fundAllocations->allocate(
                $sifDb,
                $dsOrder,
                $snapshot,
                $result
            );
        }
        if ($this->packNotifications !== null) {
            $result['notification_outbox'] = $this->packNotifications->enqueue(
                $sifDb,
                $dsOrder,
                $snapshot,
                $result
            );
        }
        $result['legacy_sync'] = [
            'mode' => 'PACK_FULL_PAYMENT',
            'relations' => $payload['relations'] ?? [],
            'estat_cobrament' => isset($payload['payment']) ? 'PAID' : 'PENDING',
            'movement_date' => (string) ($payload['payment']['movement_date'] ?? date('Y-m-d H:i:s')),
        ];

        return $result;
    }

    public function issueFromValidatedNotification(\PDO $sifDb, \PDO $legacyDb, string $dsOrder): array
    {
        $notification = $this->validatedNotification($sifDb, $dsOrder);
        $idpag = $this->idpag($notification);
        $amount = $this->amount($notification);

        $snapshot = $this->legacySnapshots->loadByIdpag($legacyDb, $idpag, $amount);
        $basePayload = $this->legacyPayloads->build($snapshot);
        $payload = $this->redsysPayloads->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);
        $this->assertPaymentMatchesInvoice($payload);
        $result = $this->invoices->issueInvoice($payload);
        $result['legacy_sync'] = [
            'relations' => $payload['relations'] ?? [],
            'estat_cobrament' => isset($payload['payment']) ? 'PAID' : 'PENDING',
        ];

        return $result;
    }

    private function assertPaymentMatchesInvoice(array $payload): void
    {
        (new RedsysFullInvoiceAmountGuard())->assertExactReceiptCoverage(
            $payload['totals']['total'] ?? null,
            $payload['payment']['amount'] ?? null,
            'PACK'
        );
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
        if (!array_key_exists('IDPAG', $notification) || $notification['IDPAG'] === null || $notification['IDPAG'] === '') {
            throw SifException::validation('Validated Redsys pack notification requires IDPAG');
        }

        $idpag = (int) $notification['IDPAG'];
        if ($idpag <= 0) {
            throw SifException::validation('Invalid Redsys pack IDPAG');
        }

        return $idpag;
    }

    private function amount(array $notification): string
    {
        return (new RedsysFullInvoiceAmountGuard())->canonicalNotificationAmount(
            $notification['IMPORT'] ?? null,
            'PACK'
        );
    }
}

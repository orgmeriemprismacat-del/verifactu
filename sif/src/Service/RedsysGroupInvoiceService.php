<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\GroupPricingSnapshotRepository;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;

final class RedsysGroupInvoiceService implements RedsysIntentHandler
{
    public function __construct(
        private RedsysNotificationRepository $notifications,
        private LegacyGroupSnapshotRepository $legacySnapshots,
        private LegacyGroupInvoicePayloadBuilder $legacyPayloads,
        private RedsysInvoicePayloadBuilder $redsysPayloads,
        private InvoiceService $invoices,
        private ?GroupEnrollmentFundAllocationService $fundAllocations = null,
        private ?GroupPricingSnapshotRepository $pricingSnapshots = null
    ) {
    }

    public function sourceType(): string
    {
        return 'GRUP';
    }

    public function issueFromIntentSnapshot(\PDO $sifDb, string $dsOrder, array $snapshot): array
    {
        $basePayload = $this->legacyPayloads->build($snapshot);
        $payload = $this->redsysPayloads->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);
        $this->assertPaymentMatchesInvoice($payload);

        $idpag = $this->snapshotIdpag($snapshot);
        $result = $this->invoices->issueInvoice(
            $payload,
            $this->pricingBeforeCommit($snapshot, $idpag)
        );
        if ($this->fundAllocations !== null) {
            $result['fund_allocations'] = $this->fundAllocations->allocate(
                $sifDb,
                $dsOrder,
                $snapshot,
                $result
            );
        }
        $result['legacy_sync'] = [
            'mode' => 'GROUP_FULL_PAYMENT',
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
        $result = $this->invoices->issueInvoice(
            $payload,
            $this->pricingBeforeCommit($snapshot, $idpag)
        );
        if ($this->fundAllocations !== null) {
            $result['fund_allocations'] = $this->fundAllocations->allocate(
                $sifDb,
                $dsOrder,
                $snapshot,
                $result
            );
        }
        $result['legacy_sync'] = [
            'mode' => 'GROUP_FULL_PAYMENT',
            'relations' => $payload['relations'] ?? [],
            'estat_cobrament' => isset($payload['payment']) ? 'PAID' : 'PENDING',
            'movement_date' => (string) ($payload['payment']['movement_date'] ?? date('Y-m-d H:i:s')),
        ];

        return $result;
    }

    private function snapshotIdpag(array $snapshot): int
    {
        $payment = $snapshot['payment'] ?? null;
        $idpag = is_array($payment) ? (int) ($payment['idpag'] ?? 0) : 0;
        if ($idpag <= 0) {
            throw SifException::validation('Group pricing snapshot requires IDPAG');
        }

        return $idpag;
    }

    private function pricingBeforeCommit(array $snapshot, int $idpag): ?callable
    {
        if ($this->pricingSnapshots === null) {
            return null;
        }

        $pricing = $snapshot['pricing'] ?? null;
        if (!is_array($pricing)) {
            throw SifException::validation('Group invoice requires frozen pricing snapshot');
        }

        return function (\PDO $db, array $result) use ($idpag, $pricing): void {
            $uuidFactura = trim((string) ($result['uuid_factura'] ?? ''));
            if ($uuidFactura === '') {
                throw SifException::conflict(
                    'Group pricing snapshot requires issued invoice identity'
                );
            }

            $this->pricingSnapshots->createOrReuse(
                $db,
                $uuidFactura,
                $idpag,
                $pricing
            );
        };
    }

    private function assertPaymentMatchesInvoice(array $payload): void
    {
        $invoiceTotal = $payload['totals']['total'] ?? null;
        $paymentAmount = $payload['payment']['amount'] ?? null;

        if (!is_numeric($invoiceTotal) || !is_numeric($paymentAmount)) {
            throw SifException::validation('Group invoice/payment reconciliation data is incomplete');
        }

        $invoiceTotal = number_format((float) $invoiceTotal, 2, '.', '');
        $paymentAmount = number_format((float) $paymentAmount, 2, '.', '');

        if ($invoiceTotal !== $paymentAmount) {
            throw SifException::conflict('Group invoice total does not match validated Redsys amount');
        }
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
            throw SifException::validation('Validated Redsys group notification requires IDPAG');
        }

        $idpag = (int) $notification['IDPAG'];
        if ($idpag <= 0) {
            throw SifException::validation('Invalid Redsys group IDPAG');
        }

        return $idpag;
    }

    private function amount(array $notification): string
    {
        if (!array_key_exists('IMPORT', $notification) || !is_numeric($notification['IMPORT'])) {
            throw SifException::validation('Invalid Redsys group amount');
        }

        return number_format((float) $notification['IMPORT'], 2, '.', '');
    }
}

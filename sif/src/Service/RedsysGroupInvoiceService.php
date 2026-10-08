<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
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
        private ?RedsysCoveredInvoicePaymentService $coveredPayments = null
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

        return $this->settleInvoice($sifDb, $dsOrder, $snapshot, $payload);
    }

    public function issueFromValidatedNotification(\PDO $sifDb, \PDO $legacyDb, string $dsOrder): array
    {
        $notification = $this->validatedNotification($sifDb, $dsOrder);
        $idpag = $this->idpag($notification);
        $amount = $this->amount($notification);

        $snapshot = $this->legacySnapshots->loadByIdpag($legacyDb, $idpag, $amount);
        $basePayload = $this->legacyPayloads->build($snapshot);
        $payload = $this->redsysPayloads->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);
        $result = $this->settleInvoice($sifDb, $dsOrder, $snapshot, $payload);
        $result['legacy_sync'] = [
            'relations' => $payload['relations'] ?? [],
            'estat_cobrament' => isset($payload['payment']) ? 'PAID' : 'PENDING',
        ];

        return $result;
    }

    private function settleInvoice(
        \PDO $sifDb,
        string $dsOrder,
        array $snapshot,
        array $payload
    ): array {
        if ($this->coveredPayments === null) {
            return $this->invoices->issueInvoiceRespectingBeforePaymentCoverage($payload);
        }

        $covered = $this->coveredPayments->registerIfCovered(
            $sifDb,
            $dsOrder,
            $snapshot,
            $payload
        );
        if ($covered !== null) {
            return $covered;
        }

        try {
            return $this->invoices->issueInvoiceRespectingBeforePaymentCoverage($payload);
        } catch (SifException $exception) {
            if ($exception->getCode() !== 409) {
                throw $exception;
            }

            $covered = $this->coveredPayments->registerIfCovered(
                $sifDb,
                $dsOrder,
                $snapshot,
                $payload
            );
            if ($covered !== null) {
                return $covered;
            }

            throw $exception;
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

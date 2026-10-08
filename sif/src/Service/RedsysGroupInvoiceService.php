<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;

final class RedsysGroupInvoiceService implements RedsysIntentHandler
{
    private GroupInvoiceCommercialStager $commercialStager;

    public function __construct(
        private RedsysNotificationRepository $notifications,
        private LegacyGroupSnapshotRepository $legacySnapshots,
        private LegacyGroupInvoicePayloadBuilder $legacyPayloads,
        private RedsysInvoicePayloadBuilder $redsysPayloads,
        private InvoiceService $invoices,
        ?GroupInvoiceCommercialStager $commercialStager = null
    ) {
        $this->commercialStager = $commercialStager
            ?? new GroupInvoiceCommercialStager(new UuidGenerator());
    }

    public function sourceType(): string
    {
        return 'GRUP';
    }

    public function issueFromIntentSnapshot(\PDO $sifDb, string $dsOrder, array $snapshot): array
    {
        $basePayload = $this->legacyPayloads->build($snapshot);
        $basePayload = $this->stageCommercialPayload($sifDb, $snapshot, $basePayload);
        $payload = $this->redsysPayloads->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);

        return $this->invoices->issueInvoice($payload);
    }

    public function issueFromValidatedNotification(\PDO $sifDb, \PDO $legacyDb, string $dsOrder): array
    {
        $notification = $this->validatedNotification($sifDb, $dsOrder);
        $idpag = $this->idpag($notification);
        $amount = $this->amount($notification);

        $snapshot = $this->legacySnapshots->loadByIdpag($legacyDb, $idpag, $amount);
        $basePayload = $this->legacyPayloads->build($snapshot);
        $basePayload = $this->stageCommercialPayload($sifDb, $snapshot, $basePayload);
        $payload = $this->redsysPayloads->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);
        $result = $this->invoices->issueInvoice($payload);
        $result['legacy_sync'] = [
            'relations' => $payload['relations'] ?? [],
            'estat_cobrament' => isset($payload['payment']) ? 'PAID' : 'PENDING',
        ];

        return $result;
    }

    private function stageCommercialPayload(
        \PDO $sifDb,
        array $snapshot,
        array $payload
    ): array {
        $idpag = (int) ($snapshot['payment']['idpag'] ?? $snapshot['payment']['IDPAG'] ?? 0);
        if ($idpag <= 0) {
            throw SifException::validation('Group commercial staging requires IDPAG');
        }

        $ownsTransaction = !$sifDb->inTransaction();
        if ($ownsTransaction) {
            $sifDb->beginTransaction();
        }

        try {
            $payload = $this->commercialStager->stageAndEnrich(
                $sifDb,
                $snapshot,
                $payload,
                $idpag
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

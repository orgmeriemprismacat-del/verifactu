<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class RedsysGroupInvoiceService implements RedsysIntentHandler
{
    public function __construct(
        private RedsysNotificationRepository $notifications,
        private LegacyGroupSnapshotRepository $legacySnapshots,
        private LegacyGroupInvoicePayloadBuilder $legacyPayloads,
        private RedsysInvoicePayloadBuilder $redsysPayloads,
        private InvoiceService $invoices,
        private ?RedsysPaymentIntentRepository $intents = null
    ) {
        $this->intents ??= new RedsysPaymentIntentRepository();
    }

    public function sourceType(): string
    {
        return 'GRUP';
    }

    public function issueFromIntentSnapshot(\PDO $sifDb, string $dsOrder, array $snapshot): array
    {
        $this->assertFullUnpaidGroup($snapshot);
        $basePayload = $this->legacyPayloads->build($snapshot);
        $payload = $this->redsysPayloads->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);
        $result = $this->invoices->issueInvoice($payload);
        $result['legacy_sync'] = [
            'mode' => 'GROUP_FULL_PAYMENT',
            'relations' => $payload['relations'] ?? [],
            'estat_cobrament' => isset($payload['payment']) ? 'PAID' : 'PENDING',
            'movement_date' => (string) ($payload['payment']['movement_date'] ?? ''),
        ];

        return $result;
    }

    public function issueFromValidatedNotification(\PDO $sifDb, \PDO $legacyDb, string $dsOrder): array
    {
        $notification = $this->validatedNotification($sifDb, $dsOrder);
        $idpag = $this->idpag($notification);
        $amount = $this->amount($notification);

        $snapshot = $this->legacySnapshots->loadByIdpag($legacyDb, $idpag, $amount);
        $snapshot = $this->withPersistedCommercialReferences(
            $sifDb,
            $dsOrder,
            $idpag,
            $snapshot
        );
        $this->assertFullUnpaidGroup($snapshot);
        $basePayload = $this->legacyPayloads->build($snapshot);
        $payload = $this->redsysPayloads->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);
        $result = $this->invoices->issueInvoice($payload);
        $result['legacy_sync'] = [
            'mode' => 'GROUP_FULL_PAYMENT',
            'relations' => $payload['relations'] ?? [],
            'estat_cobrament' => isset($payload['payment']) ? 'PAID' : 'PENDING',
            'movement_date' => (string) ($payload['payment']['movement_date'] ?? ''),
        ];

        return $result;
    }

    private function assertFullUnpaidGroup(array $snapshot): void
    {
        $items = $snapshot['items'] ?? null;
        if (!is_array($items) || $items === []) {
            throw SifException::validation('GRUP snapshot requires participant items');
        }

        $total = 0.0;
        foreach ($items as $item) {
            $inscription = is_array($item) ? ($item['inscription'] ?? null) : null;
            if (!is_array($inscription)) {
                throw SifException::validation('GRUP item requires inscription');
            }

            $paid = $inscription['PAGAMENT'] ?? $inscription['pagament'] ?? '0.00';
            $amount = $inscription['TOTAL']
                ?? $inscription['total']
                ?? $inscription['A_PAGAR']
                ?? $inscription['a_pagar']
                ?? null;
            if (!is_numeric($paid) || !is_numeric($amount)) {
                throw SifException::validation(
                    'GRUP payment reconciliation data is incomplete'
                );
            }
            if (number_format((float) $paid, 2, '.', '') !== '0.00') {
                throw SifException::conflict(
                    'Partially paid GRUP requires reconciliation before SIF invoicing'
                );
            }
            $total += (float) $amount;
        }

        $payment = $snapshot['payment'] ?? null;
        if (!is_array($payment) || !is_numeric($payment['amount'] ?? null)) {
            throw SifException::validation('GRUP snapshot requires payment amount');
        }

        if (number_format($total, 2, '.', '')
            !== number_format((float) $payment['amount'], 2, '.', '')
        ) {
            throw SifException::conflict(
                'GRUP payment amount must cover the complete unpaid group'
            );
        }
    }

    private function withPersistedCommercialReferences(
        \PDO $db,
        string $dsOrder,
        int $idpag,
        array $legacySnapshot
    ): array {
        $intent = $this->intents->findByDsOrder($db, $dsOrder);
        if ($intent === null) {
            return $legacySnapshot;
        }

        if (strtoupper(trim((string) ($intent['SOURCE_TYPE'] ?? ''))) !== 'GRUP'
            || (int) ($intent['IDPAG'] ?? 0) !== $idpag
            || (string) ($intent['SOURCE_ID'] ?? '') !== (string) $idpag
        ) {
            throw SifException::conflict(
                'Persisted Redsys intent does not match GRUP notification'
            );
        }

        $persisted = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($persisted)) {
            throw SifException::conflict('Persisted GRUP intent snapshot is invalid');
        }

        $operation = $persisted['operation'] ?? null;
        if (!is_array($operation)) {
            return $legacySnapshot;
        }
        $uuidOperation = trim((string) ($operation['uuid'] ?? ''));
        if ($uuidOperation === '') {
            throw SifException::conflict(
                'Persisted GRUP commercial operation reference is invalid'
            );
        }

        $persistedItems = $persisted['items'] ?? null;
        if (!is_array($persistedItems) || $persistedItems === []) {
            throw SifException::conflict(
                'Persisted GRUP commercial line references are missing'
            );
        }

        $lineByInscription = [];
        foreach ($persistedItems as $item) {
            if (!is_array($item)
                || !isset($item['inscription'])
                || !is_array($item['inscription'])
            ) {
                throw SifException::conflict('Persisted GRUP item is invalid');
            }

            $rawId = trim((string) ($item['inscription']['ID'] ?? ''));
            $uuidLine = trim((string) ($item['operation_line_uuid'] ?? ''));
            if ($rawId === '' || !ctype_digit($rawId) || (int) $rawId <= 0
                || $uuidLine === ''
            ) {
                throw SifException::conflict(
                    'Persisted GRUP item lacks commercial line identity'
                );
            }
            if (isset($lineByInscription[(int) $rawId])) {
                throw SifException::conflict(
                    'Persisted GRUP snapshot duplicates an inscription'
                );
            }
            $lineByInscription[(int) $rawId] = $uuidLine;
        }

        $legacyItems = $legacySnapshot['items'] ?? null;
        if (!is_array($legacyItems) || count($legacyItems) !== count($lineByInscription)) {
            throw SifException::conflict(
                'Current GRUP participants differ from the staged commercial snapshot'
            );
        }

        foreach ($legacyItems as $index => $item) {
            if (!is_array($item)
                || !isset($item['inscription'])
                || !is_array($item['inscription'])
            ) {
                throw SifException::conflict('Current GRUP item is invalid');
            }
            $rawId = trim((string) ($item['inscription']['ID'] ?? ''));
            if ($rawId === '' || !ctype_digit($rawId)) {
                throw SifException::conflict(
                    'Current GRUP item lacks inscription identity'
                );
            }
            $inscriptionId = (int) $rawId;
            if (!isset($lineByInscription[$inscriptionId])) {
                throw SifException::conflict(
                    'Current GRUP participant was not staged commercially'
                );
            }
            $legacySnapshot['items'][$index]['operation_line_uuid'] =
                $lineByInscription[$inscriptionId];
        }

        $legacySnapshot['operation'] = ['uuid' => $uuidOperation];

        return $legacySnapshot;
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

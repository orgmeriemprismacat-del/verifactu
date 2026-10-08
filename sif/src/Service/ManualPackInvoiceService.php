<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyPackSnapshotRepository;

final class ManualPackInvoiceService
{
    public function __construct(
        private LegacyPackSnapshotRepository $legacySnapshots,
        private ManualPackInvoicePayloadBuilder $manualPayloads,
        private InvoiceService $invoices,
        private ?\PDO $sifDb = null,
        private ?PackPaymentCommercialStager $commercialStager = null
    ) {
        $this->commercialStager ??= new PackPaymentCommercialStager(
            new \Prisma\Sif\Domain\UuidGenerator()
        );
    }

    public function issueFromLegacyPackPayment(\PDO $legacyDb, int $idpag, array $input): array
    {
        $idpag = $this->idpag($idpag);
        $amount = $this->amount($input);

        $snapshot = $this->legacySnapshots->loadByIdpag($legacyDb, $idpag, $amount);
        $payload = $this->manualPayloads->buildFromSnapshot(
            $snapshot,
            array_replace($input, ['idpag' => $idpag])
        );
        if ($this->sifDb === null) {
            throw new \RuntimeException(
                'Manual PACK invoice requires SIF DB for commercial coverage.'
            );
        }

        $snapshot['billing'] = (array) ($payload['billing'] ?? []);
        $createdBy = trim((string) ($payload['created_by'] ?? 'passar-pagaments-pack'));
        $staged = $this->commercialStager->stage(
            $this->sifDb,
            $snapshot,
            $idpag,
            (string) ($payload['totals']['total'] ?? $amount),
            $createdBy,
            'INTRANET',
            true
        );

        if (trim((string) ($staged['uuid_intent'] ?? '')) !== '') {
            throw SifException::conflict(
                'PACK purchase already has a Redsys intent; reconcile it before manual invoicing'
            );
        }
        $payload['uuid_operation'] = (string) $staged['uuid_operation'];
        $lineUuids = (array) ($staged['line_uuids_by_ordinal'] ?? []);
        foreach ($payload['lines'] as $index => $line) {
            $uuidLine = trim((string) ($lineUuids[$index] ?? ''));
            if ($uuidLine === '') {
                throw SifException::conflict(
                    'Manual PACK commercial line mapping is incomplete'
                );
            }
            $payload['lines'][$index]['uuid_operation_line'] = $uuidLine;
        }

        $result = $this->invoices->issueInvoice($payload);
        $result['legacy_sync'] = [
            'relations' => $payload['relations'] ?? [],
            'estat_cobrament' => isset($payload['payment']) ? 'PAID' : 'PENDING',
        ];

        return $result;
    }

    private function idpag(int $idpag): int
    {
        if ($idpag <= 0) {
            throw SifException::validation('Invalid manual pack IDPAG');
        }

        return $idpag;
    }

    private function amount(array $input): string
    {
        foreach (['amount', 'import', 'pagament'] as $key) {
            if (array_key_exists($key, $input) && $input[$key] !== '') {
                if (!is_numeric($input[$key])) {
                    throw SifException::validation('Invalid payment amount');
                }

                $amount = (float) $input[$key];
                if ($amount <= 0.0) {
                    throw SifException::validation('Invalid payment amount');
                }

                return number_format($amount, 2, '.', '');
            }
        }

        throw SifException::validation('Missing payment amount');
    }
}

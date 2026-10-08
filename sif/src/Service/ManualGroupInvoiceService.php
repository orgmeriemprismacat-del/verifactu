<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\GroupPricingSnapshotRepository;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;

final class ManualGroupInvoiceService
{
    public function __construct(
        private LegacyGroupSnapshotRepository $legacySnapshots,
        private ManualGroupInvoicePayloadBuilder $manualPayloads,
        private InvoiceService $invoices,
        private ?GroupEnrollmentFundAllocationService $fundAllocations = null,
        private ?GroupPricingSnapshotRepository $pricingSnapshots = null
    ) {
    }

    public function issueFromLegacyGroupPayment(
        \PDO $legacyDb,
        int $idpag,
        array $input,
        ?\PDO $sifDb = null
    ): array {
        $idpag = $this->idpag($idpag);
        $amount = $this->amount($input);

        $snapshot = $this->legacySnapshots->loadByIdpag($legacyDb, $idpag, $amount);
        $payload = $this->manualPayloads->buildFromSnapshot(
            $snapshot,
            array_replace($input, ['idpag' => $idpag])
        );
        $result = $this->invoices->issueInvoice(
            $payload,
            $this->pricingBeforeCommit($snapshot, $idpag)
        );

        if ($this->fundAllocations !== null) {
            if (!$sifDb instanceof \PDO) {
                throw SifException::conflict(
                    'Manual group fund allocation requires the SIF database connection'
                );
            }

            $allocationKey = 'MANUAL|' . substr(
                hash('sha256', (string) ($payload['idempotency_key'] ?? '')),
                0,
                32
            );
            $result['fund_allocations'] = $this->fundAllocations->allocate(
                $sifDb,
                $allocationKey,
                $snapshot,
                $result
            );
        }

        $result['legacy_sync'] = [
            'mode' => 'GROUP_FULL_PAYMENT',
            'relations' => $payload['relations'] ?? [],
            'estat_cobrament' => isset($payload['payment']) ? 'PAID' : 'PENDING',
            'movement_date' => (string) ($payload['payment']['movement_date'] ?? ''),
        ];

        return $result;
    }

    private function pricingBeforeCommit(array $snapshot, int $idpag): ?callable
    {
        if ($this->pricingSnapshots === null) {
            return null;
        }

        $pricing = $snapshot['pricing'] ?? null;
        if (!is_array($pricing)) {
            throw SifException::validation('Manual group invoice requires frozen pricing snapshot');
        }

        return function (\PDO $db, array $result) use ($idpag, $pricing): void {
            $uuidFactura = trim((string) ($result['uuid_factura'] ?? ''));
            if ($uuidFactura === '') {
                throw SifException::conflict(
                    'Manual group pricing snapshot requires issued invoice identity'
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

    private function idpag(int $idpag): int
    {
        if ($idpag <= 0) {
            throw SifException::validation('Invalid manual group IDPAG');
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

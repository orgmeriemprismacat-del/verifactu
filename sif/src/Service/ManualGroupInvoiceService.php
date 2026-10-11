<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;

final class ManualGroupInvoiceService
{
    public function __construct(
        private LegacyGroupSnapshotRepository $legacySnapshots,
        private ManualGroupInvoicePayloadBuilder $manualPayloads,
        private InvoiceService $invoices
    ) {
    }

    public function issueFromLegacyGroupPayment(\PDO $legacyDb, int $idpag, array $input): array
    {
        $idpag = $this->idpag($idpag);
        $amount = $this->amount($input);

        $snapshot = $this->legacySnapshots->loadByIdpag($legacyDb, $idpag, $amount);
        $payload = $this->manualPayloads->buildFromSnapshot($snapshot, array_replace($input, ['idpag' => $idpag]));
        $fundResult = null;
        $result = $this->invoices->issueInvoice(
            $payload,
            function (\PDO $db, array $issued) use ($idpag, &$fundResult): void {
                if (empty($issued['uuid_payment']) || empty($issued['uuid_factura'])) {
                    throw SifException::conflict('Manual group receipt lacks confirmed invoice and payment');
                }
                $fundResult = (new GroupConfirmedReceiptFundAttributionService())->allocate(
                    $db,
                    (string) $issued['uuid_factura'],
                    (string) $issued['uuid_payment'],
                    'MANUAL|GRUP|IDPAG:' . $idpag
                );
            }
        );
        if ($fundResult !== null) {
            $result['fund_allocations'] = $fundResult;
        }
        $result['legacy_sync'] = [
            'relations' => $payload['relations'] ?? [],
            'estat_cobrament' => isset($payload['payment']) ? 'PAID' : 'PENDING',
        ];

        return $result;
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
            if (!array_key_exists($key, $input) || $input[$key] === '') {
                continue;
            }

            $raw = trim((string) $input[$key]);
            if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
                throw SifException::validation('Invalid payment amount');
            }
            [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
            $cents = (int) $whole * 100
                + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
            if ($cents <= 0) {
                throw SifException::validation('Invalid payment amount');
            }

            return intdiv($cents, 100) . '.'
                . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
        }
        throw SifException::validation('Missing payment amount');
    }
}

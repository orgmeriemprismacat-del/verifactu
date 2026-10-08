<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;

final class ManualCourseInvoiceService
{
    public function __construct(
        private LegacyCourseSnapshotRepository $legacySnapshots,
        private ManualCourseInvoicePayloadBuilder $manualPayloads,
        private InvoiceService $invoices,
        private ?\PDO $sifDb = null,
        private ?CoursePaymentCommercialStager $commercialStager = null
    ) {
        $this->commercialStager ??= new CoursePaymentCommercialStager(
            new \Prisma\Sif\Domain\UuidGenerator()
        );
    }

    public function issueFromLegacyCoursePayment(
        \PDO $legacyDb,
        int $idpag,
        array $input,
        ?array $discountSnapshot = null
    ): array
    {
        $idpag = $this->idpag($idpag);
        $amount = $this->amount($input);

        $snapshot = $this->legacySnapshots->loadByIdpag($legacyDb, $idpag, $amount);
        if ($discountSnapshot !== null) {
            $snapshot['discount'] = $discountSnapshot;
        }

        $payload = $this->manualPayloads->buildFromSnapshot(
            $snapshot,
            array_replace($input, ['idpag' => $idpag])
        );
        if ($this->sifDb === null) {
            throw new \RuntimeException(
                'Manual course invoice requires SIF DB for commercial coverage.'
            );
        }

        $inscription = $snapshot['inscription'] ?? [];
        if (!is_array($inscription)) {
            throw SifException::validation('Missing manual course inscription snapshot');
        }
        $paidBefore = $this->money($inscription['PAGAMENT'] ?? '0.00', 'Invalid paid-before amount');
        $contractTotal = $this->money(
            $inscription['A_PAGAR'] ?? $payload['totals']['total'] ?? null,
            'Invalid course contract total'
        );
        $fractional = (int) ($inscription['FRACCIONAT'] ?? $inscription['FRACCIO'] ?? 0) === 1;
        $createdBy = trim((string) ($payload['created_by'] ?? 'passar-pagaments'));

        $staged = $this->commercialStager->stage(
            $this->sifDb,
            [
                'inscription' => $inscription,
                'course' => (array) ($snapshot['course'] ?? []),
            ],
            $idpag,
            (string) ($payload['totals']['total'] ?? $amount),
            $paidBefore,
            $contractTotal,
            $fractional,
            $createdBy,
            'INTRANET',
            true
        );
        if (trim((string) ($staged['uuid_intent'] ?? '')) !== '') {
            throw SifException::conflict(
                'Course payment already has a Redsys intent; reconcile it before manual invoicing'
            );
        }
        $payload['uuid_operation'] = (string) $staged['uuid_operation'];
        $payload['lines'][0]['uuid_operation_line'] =
            (string) $staged['uuid_operation_line'];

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
            throw SifException::validation('Invalid manual course IDPAG');
        }

        return $idpag;
    }

    private function money(mixed $value, string $message): string
    {
        if (!is_numeric($value)) {
            throw SifException::validation($message);
        }

        $amount = (float) $value;
        if ($amount < 0.0) {
            throw SifException::validation($message);
        }

        return number_format($amount, 2, '.', '');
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

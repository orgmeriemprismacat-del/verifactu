<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;

final class ManualGroupInvoiceService
{
    public function __construct(
        private LegacyGroupSnapshotRepository $legacySnapshots,
        private ManualGroupInvoicePayloadBuilder $manualPayloads,
        private InvoiceService $invoices,
        private ?\PDO $sifDb = null,
        private ?GroupInvoiceCommercialStager $commercialStager = null
    ) {
        $this->commercialStager ??= new GroupInvoiceCommercialStager(
            new \Prisma\Sif\Domain\UuidGenerator()
        );
    }

    public function issueFromLegacyGroupPayment(\PDO $legacyDb, int $idpag, array $input): array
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
                'Manual group invoice requires SIF DB for commercial coverage.'
            );
        }

        $payload = $this->commercialStager->stageAndEnrich(
            $this->sifDb,
            $snapshot,
            $payload,
            $idpag
        );

        $operation = (new \Prisma\Sif\Repository\CommercialOperationRepository())
            ->findByUuid(
                $this->sifDb,
                (string) ($payload['uuid_operation'] ?? ''),
                false
            );
        $linkedInvoice = trim((string) ($operation['UUID_FACTURA'] ?? ''));

        if ($linkedInvoice !== '') {
            $result = $this->registerPaymentAgainstExistingInvoice(
                $payload,
                $linkedInvoice
            );
        } else {
            $result = $this->invoices->issueInvoice($payload);
        }
        $result['legacy_sync'] = [
            'relations' => $payload['relations'] ?? [],
            'estat_cobrament' => isset($payload['payment']) ? 'PAID' : 'PENDING',
        ];

        return $result;
    }

    private function registerPaymentAgainstExistingInvoice(
        array $payload,
        string $uuidFactura
    ): array {
        $payment = $payload['payment'] ?? null;
        if (!is_array($payment)) {
            throw SifException::validation(
                'Manual group existing invoice requires payment payload'
            );
        }

        $service = new PaymentService(
            new \Prisma\Sif\Database\TransactionRunner($this->sifDb),
            new PaymentPayloadValidator(),
            new \Prisma\Sif\Repository\PaymentRepository(
                new \Prisma\Sif\Domain\UuidGenerator(),
                new \Prisma\Sif\Domain\PaymentStatusCalculator()
            )
        );
        $paymentResult = $service->registerPayment([
            'idempotency_key' => (string) (
                $payment['idempotency_key']
                    ?? ('PAYMENT|' . (string) $payload['idempotency_key'])
            ),
            'movement_type' => (string) ($payment['movement_type'] ?? 'CHARGE'),
            'method' => (string) ($payment['method'] ?? 'TRANSFERENCIA'),
            'source_channel' => 'INTRANET',
            'amount' => (string) ($payment['amount'] ?? $payload['totals']['total']),
            'movement_date' => (string) ($payment['movement_date'] ?? ''),
            'provider_ref' => $payment['provider_ref'] ?? null,
            'ds_order' => $payment['ds_order'] ?? null,
            'idpag' => $payment['idpag'] ?? null,
            'reference' => $payment['reference'] ?? null,
            'bank' => $payment['bank'] ?? null,
            'notes' => $payment['notes'] ?? null,
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => (string) ($payment['amount'] ?? $payload['totals']['total']),
                'allocation_type' => (string) (
                    $payment['allocation_type'] ?? 'INVOICE_PAYMENT'
                ),
            ]],
        ]);

        $stmt = $this->sifDb->prepare(
            'SELECT NUM_VISIBLE, ESTAT_FACTURA, ESTAT_COBRAMENT, ESTAT_AEAT
             FROM factura WHERE UUID_FACTURA = ?'
        );
        $stmt->execute([$uuidFactura]);
        $invoice = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($invoice === false) {
            throw SifException::conflict(
                'Group commercial operation references a missing invoice'
            );
        }

        return [
            'ok' => true,
            'idempotency_reused' => (bool) (
                $paymentResult['idempotency_reused'] ?? false
            ),
            'uuid_factura' => $uuidFactura,
            'num_visible' => (string) $invoice['NUM_VISIBLE'],
            'uuid_payment' => (string) $paymentResult['uuid_payment'],
            'status' => [
                'invoice' => (string) $invoice['ESTAT_FACTURA'],
                'payment' => (string) $invoice['ESTAT_COBRAMENT'],
                'aeat' => (string) $invoice['ESTAT_AEAT'],
            ],
            'payment_only' => true,
        ];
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

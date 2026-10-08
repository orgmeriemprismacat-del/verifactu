<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
use Prisma\Sif\Service\InvoiceBeforePaymentService;
use Prisma\Sif\Service\RedsysCoveredInvoicePaymentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysMultiOriginCoveredInvoicePaymentTest
{
    public function testReusesMultiOriginUc004InvoiceAndIsIdempotent(): void
    {
        $db = TestDatabase::fresh();
        $invoice = $this->issueMultiOriginUc004($db, [1001 => '40.00', 1002 => '60.00']);
        $resolver = $this->resolver($db);
        $payload = $this->redsysPayload(
            'UC003MULTI001',
            700,
            [1001 => '40.00', 1002 => '60.00']
        );
        $snapshot = $this->snapshot(700, '100.00');

        $first = $resolver->registerIfCovered(
            $db,
            'UC003MULTI001',
            $snapshot,
            $payload
        );
        $second = $resolver->registerIfCovered(
            $db,
            'UC003MULTI001',
            $snapshot,
            $payload
        );

        Assert::same(true, $first['invoice_reused']);
        Assert::same(true, $first['existing_invoice_payment']);
        Assert::same(2, $first['covered_origin_count']);
        Assert::same($invoice['uuid_factura'], $first['uuid_factura']);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query(
            'SELECT COUNT(*) FROM invoice_before_payment_coverage'
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_allocation'
        )->fetchColumn());
        Assert::same('PAID', (string) $db->query(
            'SELECT ESTAT_COBRAMENT FROM factura'
        )->fetchColumn());
    }

    public function testRejectsNewOrderAfterCoveredInvoiceIsFullyPaid(): void
    {
        $db = TestDatabase::fresh();
        $this->issueMultiOriginUc004(
            $db,
            [1001 => '40.00', 1002 => '60.00']
        );
        $resolver = $this->resolver($db);

        $resolver->registerIfCovered(
            $db,
            'UC003MULTIPAID1',
            $this->snapshot(706, '100.00'),
            $this->redsysPayload(
                'UC003MULTIPAID1',
                706,
                [1001 => '40.00', 1002 => '60.00']
            )
        );

        Assert::throws(SifException::class, function () use ($db, $resolver): void {
            $resolver->registerIfCovered(
                $db,
                'UC003MULTIPAID2',
                $this->snapshot(707, '100.00'),
                $this->redsysPayload(
                    'UC003MULTIPAID2',
                    707,
                    [1001 => '40.00', 1002 => '60.00']
                )
            );
        }, 409);

        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_allocation'
        )->fetchColumn());
    }

    public function testRejectsPartialCoverageOfFrozenOriginSet(): void
    {
        $db = TestDatabase::fresh();
        $this->issueMultiOriginUc004($db, [1001 => '40.00']);
        $resolver = $this->resolver($db);

        Assert::throws(SifException::class, function () use ($db, $resolver): void {
            $resolver->registerIfCovered(
                $db,
                'UC003MULTI002',
                $this->snapshot(701, '100.00'),
                $this->redsysPayload(
                    'UC003MULTI002',
                    701,
                    [1001 => '40.00', 1002 => '60.00']
                )
            );
        }, 409);

        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
    }

    public function testRejectsOriginsSplitAcrossDifferentUc004Invoices(): void
    {
        $db = TestDatabase::fresh();
        $this->issueMultiOriginUc004($db, [1001 => '40.00'], 'SPLIT-A');
        $this->issueMultiOriginUc004($db, [1002 => '60.00'], 'SPLIT-B');
        $resolver = $this->resolver($db);

        Assert::throws(SifException::class, function () use ($db, $resolver): void {
            $resolver->registerIfCovered(
                $db,
                'UC003MULTI003',
                $this->snapshot(702, '100.00'),
                $this->redsysPayload(
                    'UC003MULTI003',
                    702,
                    [1001 => '40.00', 1002 => '60.00']
                )
            );
        }, 409);

        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
    }

    public function testRejectsDifferentFiscalReceiver(): void
    {
        $db = TestDatabase::fresh();
        $this->issueMultiOriginUc004($db, [1001 => '40.00', 1002 => '60.00']);
        $resolver = $this->resolver($db);
        $payload = $this->redsysPayload(
            'UC003MULTI004',
            703,
            [1001 => '40.00', 1002 => '60.00']
        );
        $payload['billing']['nif'] = '99999999R';

        Assert::throws(SifException::class, function () use (
            $db,
            $resolver,
            $payload
        ): void {
            $resolver->registerIfCovered(
                $db,
                'UC003MULTI004',
                $this->snapshot(703, '100.00'),
                $payload
            );
        }, 409);

        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
    }

    public function testRejectsCoveredInvoiceWithExtraNonInscriptionLine(): void
    {
        $db = TestDatabase::fresh();
        $payload = $this->baseInvoicePayload([
            1001 => '40.00',
            1002 => '60.00',
        ]);
        $payload['idempotency_key'] =
            'INTRANET|FACTURA_ABANS_COBRAR|REF:EXTRA-LINE';
        $payload['source_channel'] = 'INTRANET';
        $payload['created_by'] = 'uc003-extra-line-test';
        $payload['lines'][] = [
            'concept' => 'Metadata comercial no reutilitzable',
            'detail' => 'Extra zero line',
            'quantity' => '1.00',
            'unit_price' => '0.00',
            'base' => '0.00',
            'import_base' => '0.00',
            'discount_amount' => '0.00',
            'taxable_base' => '0.00',
            'iva_regim' => 'EXEMPT',
            'exemption_reason' => 'E1',
            'iva_pct' => '0.00',
            'iva_import' => '0.00',
            'total' => '0.00',
            'source_type' => 'PACK',
            'source_id' => 77,
        ];

        (new InvoiceBeforePaymentService(
            new InvoiceBeforePaymentPayloadBuilder(),
            IssueInvoiceTest::serviceFor($db)
        ))->issueBeforePayment($payload);

        $resolver = $this->resolver($db);

        Assert::throws(SifException::class, function () use ($db, $resolver): void {
            $resolver->registerIfCovered(
                $db,
                'UC003MULTI006',
                $this->snapshot(705, '100.00'),
                $this->redsysPayload(
                    'UC003MULTI006',
                    705,
                    [1001 => '40.00', 1002 => '60.00']
                )
            );
        }, 409);

        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
    }

    public function testRejectsDifferentPerInscriptionLineAmounts(): void
    {
        $db = TestDatabase::fresh();
        $this->issueMultiOriginUc004($db, [1001 => '40.00', 1002 => '60.00']);
        $resolver = $this->resolver($db);

        Assert::throws(SifException::class, function () use ($db, $resolver): void {
            $resolver->registerIfCovered(
                $db,
                'UC003MULTI005',
                $this->snapshot(704, '100.00'),
                $this->redsysPayload(
                    'UC003MULTI005',
                    704,
                    [1001 => '50.00', 1002 => '50.00']
                )
            );
        }, 409);

        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
    }

    private function resolver(\PDO $db): RedsysCoveredInvoicePaymentService
    {
        return new RedsysCoveredInvoicePaymentService(
            new InvoiceBeforePaymentCoverageRepository(),
            RegisterPaymentTest::paymentServiceFor($db)
        );
    }

    private function issueMultiOriginUc004(
        \PDO $db,
        array $lines,
        string $reference = 'MULTI'
    ): array {
        $payload = $this->baseInvoicePayload($lines);
        $payload['idempotency_key'] =
            'INTRANET|FACTURA_ABANS_COBRAR|REF:' . $reference;
        $payload['source_channel'] = 'INTRANET';
        $payload['created_by'] = 'uc003-multi-origin-test';

        return (new InvoiceBeforePaymentService(
            new InvoiceBeforePaymentPayloadBuilder(),
            IssueInvoiceTest::serviceFor($db)
        ))->issueBeforePayment($payload);
    }

    private function redsysPayload(
        string $order,
        int $idpag,
        array $lines
    ): array {
        $payload = $this->baseInvoicePayload($lines);
        $payload['idempotency_key'] =
            'REDSYS|PACK|IDPAG:' . $idpag . '|ORDER:' . $order;
        $payload['source_channel'] = 'REDSYS';
        $payload['payment'] = [
            'idempotency_key' => 'PAYMENT|REDSYS|ORDER:' . $order,
            'movement_type' => 'CHARGE',
            'method' => 'REDSYS',
            'source_channel' => 'REDSYS',
            'amount' => $this->sum($lines),
            'movement_date' => '2030-06-19 10:00:00',
            'provider_ref' => $order,
            'ds_order' => $order,
            'idpag' => $idpag,
        ];

        foreach ($payload['relations'] as $index => $relation) {
            $payload['relations'][$index]['idpag'] = $idpag;
            $payload['relations'][$index]['ds_order'] = $order;
        }

        return $payload;
    }

    private function baseInvoicePayload(array $lines): array
    {
        $payload = Fixtures::invoicePayload();
        $payload['totals'] = [
            'import_base' => $this->sum($lines),
            'discount' => '0.00',
            'taxable_base' => $this->sum($lines),
            'iva_regim' => 'EXEMPT',
            'exemption_reason' => 'E1',
            'iva_pct' => '0.00',
            'iva_import' => '0.00',
            'total' => $this->sum($lines),
        ];
        $payload['lines'] = [];
        $payload['relations'] = [];

        foreach ($lines as $sourceId => $total) {
            $payload['lines'][] = [
                'concept' => 'Component ' . $sourceId,
                'detail' => 'UC-003 multi-origin',
                'quantity' => '1.00',
                'unit_price' => $total,
                'base' => $total,
                'import_base' => $total,
                'discount_amount' => '0.00',
                'taxable_base' => $total,
                'iva_regim' => 'EXEMPT',
                'exemption_reason' => 'E1',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => $total,
                'source_type' => 'INSCRIPCIO',
                'source_id' => (int) $sourceId,
            ];
            $payload['relations'][] = [
                'source_type' => 'INSCRIPCIO',
                'source_id' => (int) $sourceId,
                'relation_type' => 'ORIGIN',
                'factura_relacionada' => (int) $sourceId,
                'visible_alumne' => 1,
            ];
        }

        return $payload;
    }

    private function snapshot(int $idpag, string $amount): array
    {
        return [
            'payment' => [
                'idpag' => $idpag,
                'amount' => $amount,
            ],
        ];
    }

    private function sum(array $lines): string
    {
        $cents = 0;
        foreach ($lines as $amount) {
            [$euros, $decimals] = array_pad(
                explode('.', number_format((float) $amount, 2, '.', ''), 2),
                2,
                '00'
            );
            $cents += (int) $euros * 100 + (int) $decimals;
        }

        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

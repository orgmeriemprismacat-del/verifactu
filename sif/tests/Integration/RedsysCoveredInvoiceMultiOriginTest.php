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

final class RedsysCoveredInvoiceMultiOriginTest
{
    public function testMultiOriginUc004InvoiceIsReusedIdempotently(): void
    {
        $db = TestDatabase::fresh();
        $invoice = $this->issueBeforePayment(
            $db,
            [501 => '60.00', 502 => '40.00'],
            'UC004-MULTI-001'
        );
        $resolver = $this->resolver($db);
        $payload = $this->redsysPayload(
            'UC003MULTI001',
            700,
            '100.00',
            [501 => '60.00', 502 => '40.00']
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
        Assert::same($first['uuid_factura'], $second['uuid_factura']);
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM factura'
        )->fetchColumn());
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

    public function testPartialCoverageOfFrozenOriginSetFailsClosed(): void
    {
        $db = TestDatabase::fresh();
        $this->issueBeforePayment(
            $db,
            [511 => '60.00', 512 => '40.00'],
            'UC004-MULTI-002'
        );

        $db->exec(
            "DELETE FROM invoice_before_payment_coverage
             WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = 512"
        );

        $resolver = $this->resolver($db);
        $payload = $this->redsysPayload(
            'UC003MULTI002',
            701,
            '100.00',
            [511 => '60.00', 512 => '40.00']
        );

        Assert::throws(
            SifException::class,
            function () use ($db, $resolver, $payload): void {
                $resolver->registerIfCovered(
                    $db,
                    'UC003MULTI002',
                    $this->snapshot(701, '100.00'),
                    $payload
                );
            },
            409
        );

        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
    }

    public function testOriginsSplitAcrossDifferentUc004InvoicesFailClosed(): void
    {
        $db = TestDatabase::fresh();
        $this->issueBeforePayment(
            $db,
            [521 => '60.00'],
            'UC004-MULTI-003-A'
        );
        $this->issueBeforePayment(
            $db,
            [522 => '40.00'],
            'UC004-MULTI-003-B'
        );

        $resolver = $this->resolver($db);
        $payload = $this->redsysPayload(
            'UC003MULTI003',
            702,
            '100.00',
            [521 => '60.00', 522 => '40.00']
        );

        Assert::throws(
            SifException::class,
            function () use ($db, $resolver, $payload): void {
                $resolver->registerIfCovered(
                    $db,
                    'UC003MULTI003',
                    $this->snapshot(702, '100.00'),
                    $payload
                );
            },
            409
        );

        Assert::same(2, (int) $db->query(
            'SELECT COUNT(*) FROM factura'
        )->fetchColumn());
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

    private function issueBeforePayment(
        \PDO $db,
        array $lineTotals,
        string $reference
    ): array {
        $input = Fixtures::invoicePayload();
        $input['idempotency_key'] =
            'INTRANET|FACTURA_ABANS_COBRAR|REF:' . $reference;
        $input['source_channel'] = 'INTRANET';
        $input['totals'] = $this->totals(
            $this->sum($lineTotals)
        );
        $input['lines'] = [];
        $input['relations'] = [];

        foreach ($lineTotals as $sourceId => $total) {
            $input['lines'][] = $this->line((int) $sourceId, $total);
            $input['relations'][] = [
                'source_type' => 'INSCRIPCIO',
                'source_id' => (int) $sourceId,
                'relation_type' => 'ORIGIN',
                'visible_alumne' => 1,
            ];
        }

        return (new InvoiceBeforePaymentService(
            new InvoiceBeforePaymentPayloadBuilder(),
            IssueInvoiceTest::serviceFor($db)
        ))->issueBeforePayment($input);
    }

    private function redsysPayload(
        string $order,
        int $idpag,
        string $amount,
        array $lineTotals
    ): array {
        $relations = [];
        $lines = [];
        foreach ($lineTotals as $sourceId => $total) {
            $relations[] = [
                'source_type' => 'INSCRIPCIO',
                'source_id' => (int) $sourceId,
                'relation_type' => 'ORIGIN',
                'idpag' => $idpag,
                'ds_order' => $order,
                'visible_alumne' => 1,
            ];
            $lines[] = $this->line((int) $sourceId, $total);
        }

        return [
            'totals' => $this->totals($this->sum($lineTotals)),
            'lines' => $lines,
            'relations' => $relations,
            'payment' => [
                'idempotency_key' => 'PAYMENT|REDSYS|ORDER:' . $order,
                'movement_type' => 'CHARGE',
                'method' => 'REDSYS',
                'source_channel' => 'REDSYS',
                'amount' => $amount,
                'movement_date' => '2030-10-08 12:00:00',
                'provider_ref' => $order,
                'ds_order' => $order,
                'idpag' => $idpag,
            ],
        ];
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

    private function totals(string $total): array
    {
        return [
            'import_base' => $total,
            'discount' => '0.00',
            'taxable_base' => $total,
            'iva_regim' => 'EXEMPT',
            'exemption_reason' => 'E1',
            'iva_pct' => '0.00',
            'iva_import' => '0.00',
            'total' => $total,
        ];
    }

    private function line(int $sourceId, string $total): array
    {
        return [
            'concept' => 'Component ' . $sourceId,
            'detail' => 'Cobertura multiorigen UC-004',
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
            'source_id' => $sourceId,
        ];
    }

    private function sum(array $amounts): string
    {
        $cents = 0;
        foreach ($amounts as $amount) {
            [$euros, $decimals] = array_pad(
                explode('.', (string) $amount, 2),
                2,
                ''
            );
            $cents += (int) $euros * 100
                + (int) str_pad($decimals, 2, '0');
        }

        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

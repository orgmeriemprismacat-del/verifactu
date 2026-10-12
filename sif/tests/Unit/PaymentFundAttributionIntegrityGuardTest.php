<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PaymentFundAttributionIntegrityGuard;

final class PaymentFundAttributionIntegrityGuardTest
{
    public function testTwoStudentsShareOnePaymentExactly(): void
    {
        $proof = (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge(
            new FundAttributionTestPdo($this->fixture()), 'payment-1'
        );
        self::expect($proof['amount'] === '80.00' && $proof['lot_count'] === 2);
    }

    public function testOneCentShortFailsClosed(): void
    {
        $fixture = $this->fixture();
        $fixture['lots'][1]['IMPORT'] = '29.99';
        $this->mustConflict($fixture);
    }

    public function testDuplicatePhysicalShareFailsClosed(): void
    {
        $fixture = $this->fixture();
        $fixture['lots'][1]['ID_FACTURA_LINIA'] = 10;
        $fixture['lots'][1]['ID_INSC_DESTI'] = 11;
        $this->mustConflict($fixture);
    }

    public function testLotAssignedToWrongEnrollmentFailsClosed(): void
    {
        $fixture = $this->fixture();
        $fixture['lots'][0]['ID_INSC_DESTI'] = 99;
        $this->mustConflict($fixture);
    }

    public function testInvoiceAllocationMismatchFailsClosed(): void
    {
        $fixture = $this->fixture();
        $fixture['allocations'][0]['IMPORT_ASSIGNAT'] = '79.99';
        $this->mustConflict($fixture);
    }

    public function testMultipleInvoicePaymentConservesEachInvoice(): void
    {
        $fixture = $this->fixture();
        $fixture['allocations'] = [
            ['UUID_FACTURA' => 'invoice-b', 'IMPORT_ASSIGNAT' => '30.00'],
            ['UUID_FACTURA' => 'invoice-a', 'IMPORT_ASSIGNAT' => '50.00'],
        ];
        $fixture['lots'][0]['UUID_FACTURA'] = 'invoice-a';
        $fixture['lots'][1]['UUID_FACTURA'] = 'invoice-b';
        $fixture['lines'][0]['UUID_FACTURA'] = 'invoice-a';
        $fixture['lines'][1]['UUID_FACTURA'] = 'invoice-b';
        $proof = (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge(
            new FundAttributionTestPdo($fixture), 'payment-1'
        );
        self::expect($proof['invoice_count'] === 2 && $proof['lot_count'] === 2);
    }

    private function mustConflict(array $fixture): void
    {
        try {
            (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge(
                new FundAttributionTestPdo($fixture), 'payment-1'
            );
        } catch (SifException $error) {
            self::expect($error->getCode() === 409);
            return;
        }
        throw new \RuntimeException('Expected fail-closed 409');
    }

    private static function expect(bool $condition): void
    {
        if (!$condition) {
            throw new \RuntimeException('Fund attribution guard assertion failed');
        }
    }

    private function fixture(): array
    {
        return [
            'payment' => [[
                'IMPORT' => '80.00', 'TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED',
            ]],
            'allocations' => [[
                'UUID_FACTURA' => 'invoice', 'IMPORT_ASSIGNAT' => '80.00',
            ]],
            'lots' => [
                ['UUID_FACTURA' => 'invoice', 'ID_FACTURA_LINIA' => 10, 'ID_INSC_DESTI' => 11, 'IMPORT' => '50.00'],
                ['UUID_FACTURA' => 'invoice', 'ID_FACTURA_LINIA' => 12, 'ID_INSC_DESTI' => 13, 'IMPORT' => '30.00'],
            ],
            'lines' => [
                ['ID' => 10, 'UUID_FACTURA' => 'invoice', 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 11],
                ['ID' => 12, 'UUID_FACTURA' => 'invoice', 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 13],
            ],
        ];
    }
}

final class FundAttributionTestPdo extends PDO
{
    public function __construct(public array $data)
    {
    }

    public function inTransaction(): bool
    {
        return true;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new FundAttributionTestStatement($this, $query);
    }
}

final class FundAttributionTestStatement extends PDOStatement
{
    private array $rows = [];

    public function __construct(private FundAttributionTestPdo $db, private string $query)
    {
    }

    public function execute(?array $params = null): bool
    {
        $params ??= [];
        if (str_contains($this->query, 'FROM payment_transaction')) {
            $this->rows = $this->db->data['payment'];
        } elseif (str_contains($this->query, 'FROM payment_allocation')) {
            $this->rows = $this->db->data['allocations'];
        } elseif (str_contains($this->query, 'FROM enrollment_fund_movement')) {
            $this->rows = $this->db->data['lots'];
        } elseif (str_contains($this->query, 'FROM factura_linia')) {
            $this->rows = array_values(array_filter(
                $this->db->data['lines'],
                static fn (array $row): bool => (int) $row['ID'] === (int) ($params[0] ?? 0)
            ));
        } elseif (str_contains($this->query, 'FROM fact_rels')) {
            $this->rows = $this->db->data['links'] ?? [];
        } else {
            throw new \RuntimeException('Unexpected SQL in fund attribution fake: ' . $this->query);
        }
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[0] ?? false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->rows[0]['ID'] ?? false;
    }
}

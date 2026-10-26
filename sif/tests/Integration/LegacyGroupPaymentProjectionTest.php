<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Service\LegacySyncService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class LegacyGroupPaymentProjectionTest
{
    public function testCumulativeProjectionIsIdempotentAndActivatesMorososOnlyWhenFullyPaid(): void
    {
        [$sifDb, $uuidInvoice] = $this->confirmedGroupInvoice();
        $db = new GroupProjectionFakePdo([
            751 => [
                'ID' => 751,
                'IDPAG' => 950,
                'A_PAGAR' => '120.00',
                'PAGAMENT' => '0.00',
                'INSC CURS' => 'M',
                'DATA PAG' => null,
            ],
            752 => [
                'ID' => 752,
                'IDPAG' => 950,
                'A_PAGAR' => '80.00',
                'PAGAMENT' => '0.00',
                'INSC CURS' => '1',
                'DATA PAG' => null,
            ],
        ]);
        $service = new LegacySyncService(new LegacySyncRepository());
        $relations = [
            ['source_type' => 'GRUP', 'source_id' => 950],
            ['source_type' => 'INSCRIPCIO', 'source_id' => 751],
            ['source_type' => 'INSCRIPCIO', 'source_id' => 752],
        ];

        $service->syncGroupPaymentProjection(
            $sifDb,
            $db,
            $relations,
            '200.00', // Stale transport total must not replace the fresh 80.00 SIF balance.
            '2026-10-08 10:00:00',
            950,
            $uuidInvoice
        );

        Assert::same('80.00', $db->rows[751]['PAGAMENT']);
        Assert::same('0.00', $db->rows[752]['PAGAMENT']);
        Assert::same('M', $db->rows[751]['INSC CURS']);
        Assert::same(null, $db->rows[751]['DATA PAG']);

        $writesAfterFirst = $db->paymentWrites;
        $service->syncGroupPaymentProjection(
            $sifDb,
            $db,
            $relations,
            '80.00',
            '2026-10-08 10:00:00',
            950,
            $uuidInvoice
        );

        Assert::same($writesAfterFirst, $db->paymentWrites);
        Assert::same('80.00', $db->rows[751]['PAGAMENT']);
        Assert::same('0.00', $db->rows[752]['PAGAMENT']);

        $this->confirmReceipt($sifDb, $uuidInvoice, '120.00', 'final');
        $service->syncGroupPaymentProjection(
            $sifDb,
            $db,
            $relations,
            '80.00', // Fresh SIF balance is now 200.00 despite the older transport snapshot.
            '2026-10-09 11:00:00',
            950,
            $uuidInvoice
        );

        Assert::same('120.00', $db->rows[751]['PAGAMENT']);
        Assert::same('80.00', $db->rows[752]['PAGAMENT']);
        Assert::same('2026-10-09 11:00:00', $db->rows[751]['DATA PAG']);
        Assert::same('2026-10-09 11:00:00', $db->rows[752]['DATA PAG']);
        Assert::same('1', $db->rows[751]['INSC CURS']);
        Assert::same(1, $db->morosoActivations);
    }

    public function testProjectionFailsClosedWhenLegacyIsAheadOfSif(): void
    {
        [$sifDb, $uuidInvoice] = $this->confirmedGroupInvoice();
        $db = new GroupProjectionFakePdo([
            751 => [
                'ID' => 751,
                'IDPAG' => 950,
                'A_PAGAR' => '120.00',
                'PAGAMENT' => '90.00',
                'INSC CURS' => '1',
                'DATA PAG' => null,
            ],
            752 => [
                'ID' => 752,
                'IDPAG' => 950,
                'A_PAGAR' => '80.00',
                'PAGAMENT' => '0.00',
                'INSC CURS' => '1',
                'DATA PAG' => null,
            ],
        ]);

        Assert::throws(SifException::class, function () use ($sifDb, $uuidInvoice, $db): void {
            (new LegacySyncService(new LegacySyncRepository()))
                ->syncGroupPaymentProjection(
                    $sifDb,
                    $db,
                    [
                        ['source_type' => 'INSCRIPCIO', 'source_id' => 751],
                        ['source_type' => 'INSCRIPCIO', 'source_id' => 752],
                    ],
                    '80.00',
                    '2026-10-08 10:00:00',
                    950,
                    $uuidInvoice
                );
        }, 409);

        Assert::same(true, $db->rolledBack);
        Assert::same('90.00', $db->rows[751]['PAGAMENT']);
        Assert::same(0, $db->paymentWrites);
    }

    private function confirmedGroupInvoice(): array
    {
        $db = TestDatabase::fresh();
        $line = Fixtures::invoicePayload()['lines'][0];
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'GROUP-PROJECTION-ORIGINAL', 'emesa_abans_cobrament' => 1,
            'totals' => ['import_base' => '200.00', 'taxable_base' => '200.00', 'total' => '200.00'],
            'lines' => [array_replace($line, ['source_id' => 751]),
                array_replace($line, ['source_id' => 752, 'unit_price' => '80.00',
                    'base' => '80.00', 'import_base' => '80.00', 'taxable_base' => '80.00', 'total' => '80.00'])],
            'relations' => [
                ['source_type' => 'GRUP', 'source_id' => 950, 'idpag' => 950, 'ds_order' => null],
                ['source_type' => 'INSCRIPCIO', 'source_id' => 751, 'idpag' => 950],
                ['source_type' => 'INSCRIPCIO', 'source_id' => 752, 'idpag' => 950],
            ],
        ]));
        $this->confirmReceipt($db, $invoice['uuid_factura'], '80.00', 'initial');
        return [$db, $invoice['uuid_factura']];
    }

    private function confirmReceipt(\PDO $db, string $uuidInvoice, string $amount, string $key): void
    {
        RegisterPaymentTest::paymentServiceFor($db)->registerPayment([
            'idempotency_key' => 'GROUP-PROJECTION-' . $key,
            'movement_type' => 'CHARGE', 'method' => 'MANUAL', 'source_channel' => 'INTRANET',
            'amount' => $amount, 'movement_date' => '2026-10-08 10:00:00',
            'provider_ref' => 'GROUP-PROJECTION-' . $key, 'idpag' => 950,
            'allocations' => [['uuid_factura' => $uuidInvoice, 'amount' => $amount, 'allocation_type' => 'INVOICE_PAYMENT']],
        ]);
    }
}

final class GroupProjectionFakePdo extends \PDO
{
    public array $rows;
    public int $paymentWrites = 0;
    public int $morosoActivations = 0;
    public bool $rolledBack = false;
    private bool $transaction = false;
    private array $backup = [];

    public function __construct(array $rows)
    {
        $this->rows = $rows;
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new GroupProjectionFakeStatement($this, $query);
    }

    public function beginTransaction(): bool
    {
        $this->transaction = true;
        $this->backup = $this->rows;
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->transaction;
    }

    public function commit(): bool
    {
        $this->transaction = false;
        $this->backup = [];
        return true;
    }

    public function rollBack(): bool
    {
        $this->rows = $this->backup;
        $this->transaction = false;
        $this->backup = [];
        $this->rolledBack = true;
        return true;
    }

    public function executeSql(string $sql, array $params): mixed
    {
        if (str_contains($sql, 'SELECT ID, IDPAG, A_PAGAR, PAGAMENT')) {
            $id = (int) ($params[0] ?? 0);
            return $this->rows[$id] ?? false;
        }

        if (str_contains($sql, 'SET PAGAMENT = ?')) {
            [$targetPaid, , $movementDate, $id] = $params;
            $id = (int) $id;
            if (!isset($this->rows[$id])) {
                return false;
            }
            $this->rows[$id]['PAGAMENT'] = (string) $targetPaid;
            if ((float) $targetPaid >= (float) $this->rows[$id]['A_PAGAR']
                && ($this->rows[$id]['DATA PAG'] === null
                    || $this->rows[$id]['DATA PAG'] === '')
            ) {
                $this->rows[$id]['DATA PAG'] = (string) $movementDate;
            }
            $this->paymentWrites++;
            return true;
        }

        if (str_contains($sql, "SET `INSC CURS` = '1'")) {
            $idpag = (int) ($params[0] ?? 0);
            foreach ($this->rows as $id => $row) {
                if ((int) $row['IDPAG'] === $idpag && $row['INSC CURS'] === 'M') {
                    $this->rows[$id]['INSC CURS'] = '1';
                }
            }
            $this->morosoActivations++;
            return true;
        }

        throw new \RuntimeException('Unexpected group projection SQL: ' . $sql);
    }
}

final class GroupProjectionFakeStatement extends \PDOStatement
{
    private mixed $result = false;

    public function __construct(
        private GroupProjectionFakePdo $db,
        private string $sql
    ) {
    }

    public function execute(?array $params = null): bool
    {
        $this->result = $this->db->executeSql($this->sql, $params ?? []);
        return true;
    }

    public function fetch(
        int $mode = \PDO::FETCH_DEFAULT,
        int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        $result = $this->result;
        $this->result = false;
        return $result;
    }
}

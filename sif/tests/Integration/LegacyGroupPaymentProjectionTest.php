<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Service\LegacySyncService;
use Prisma\Sif\Tests\Support\Assert;

final class LegacyGroupPaymentProjectionTest
{
    public function testCumulativeProjectionIsIdempotentAndActivatesMorososOnlyWhenFullyPaid(): void
    {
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
            $db,
            $relations,
            '80.00',
            '2026-10-08 10:00:00',
            950
        );

        Assert::same('80.00', $db->rows[751]['PAGAMENT']);
        Assert::same('0.00', $db->rows[752]['PAGAMENT']);
        Assert::same('M', $db->rows[751]['INSC CURS']);
        Assert::same(null, $db->rows[751]['DATA PAG']);

        $writesAfterFirst = $db->paymentWrites;
        $service->syncGroupPaymentProjection(
            $db,
            $relations,
            '80.00',
            '2026-10-08 10:00:00',
            950
        );

        Assert::same($writesAfterFirst, $db->paymentWrites);
        Assert::same('80.00', $db->rows[751]['PAGAMENT']);
        Assert::same('0.00', $db->rows[752]['PAGAMENT']);

        $service->syncGroupPaymentProjection(
            $db,
            $relations,
            '200.00',
            '2026-10-09 11:00:00',
            950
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

        Assert::throws(SifException::class, function () use ($db): void {
            (new LegacySyncService(new LegacySyncRepository()))
                ->syncGroupPaymentProjection(
                    $db,
                    [
                        ['source_type' => 'INSCRIPCIO', 'source_id' => 751],
                        ['source_type' => 'INSCRIPCIO', 'source_id' => 752],
                    ],
                    '80.00',
                    '2026-10-08 10:00:00',
                    950
                );
        }, 409);

        Assert::same(true, $db->rolledBack);
        Assert::same('90.00', $db->rows[751]['PAGAMENT']);
        Assert::same(0, $db->paymentWrites);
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

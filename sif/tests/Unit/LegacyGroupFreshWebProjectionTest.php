<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Service\LegacySyncService;
use Prisma\Sif\Tests\Support\Assert;

final class LegacyGroupFreshWebProjectionTest
{
    public function testFreshInvoiceBalanceIsReadAfterBothWebLocks(): void
    {
        $events = [];
        $sif = new GroupProjectionSifFake($events, '70.00');
        $web = new GroupProjectionWebFake($events);
        (new LegacySyncService(new LegacySyncRepository()))->syncGroupPaymentProjection(
            $sif, $web,
            [['source_type' => 'INSCRIPCIO', 'source_id' => 20],
             ['source_type' => 'INSCRIPCIO', 'source_id' => 10]],
            '20.00', '2026-10-12 21:00:00', 700, 'F1-123'
        );
        Assert::same('60.00', $web->paid[10]);
        Assert::same('10.00', $web->paid[20]);
        Assert::same([
            'web:begin', 'web:lock:10', 'web:lock:20',
            'sif:invoice', 'sif:scope', 'sif:balance',
            'web:update:10', 'web:update:20', 'web:commit'
        ], $events);
    }

    public function testOldCallbackCannotRaisePaidAfterRefund(): void
    {
        $events = [];
        $sif = new GroupProjectionSifFake($events, '70.00');
        $web = new GroupProjectionWebFake($events);
        $web->paid[10] = '60.00';
        $web->paid[20] = '30.00';
        Assert::throws(SifException::class, static function () use ($sif, $web): void {
            (new LegacySyncService(new LegacySyncRepository()))->syncGroupPaymentProjection(
                $sif, $web,
                [['source_type' => 'INSCRIPCIO', 'source_id' => 10],
                 ['source_type' => 'INSCRIPCIO', 'source_id' => 20]],
                '100.00', '2026-10-12 21:00:00', 700, 'F1-123'
            );
        });
        Assert::same('60.00', $web->paid[10]);
        Assert::same('30.00', $web->paid[20]);
        Assert::same('web:rollback', $events[count($events) - 1]);
    }

    public function testUnallocatedConfirmedGroupAdjustmentIsRejected(): void
    {
        $events = [];
        $sif = new GroupProjectionSifFake($events, '70.00');
        $sif->unscoped = 1;
        $web = new GroupProjectionWebFake($events);
        Assert::throws(SifException::class, static function () use ($sif, $web): void {
            (new LegacySyncService(new LegacySyncRepository()))->syncGroupPaymentProjection(
                $sif, $web,
                [['source_type' => 'INSCRIPCIO', 'source_id' => 10],
                 ['source_type' => 'INSCRIPCIO', 'source_id' => 20]],
                '100.00', '2026-10-12 21:00:00', 700, 'F1-123'
            );
        });
        Assert::same('web:rollback', $events[count($events) - 1]);
    }
}

final class GroupProjectionSifFake extends \PDO
{
    public int $unscoped = 0;
    public function __construct(private array &$events, public string $net) {}
    public function inTransaction(): bool { return false; }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if (str_contains($query, 'FROM factura WHERE')) {
            return new GroupProjectionSifStatement($this->events, 'invoice',
                [['TOTAL' => '100.00', 'ESTAT_FACTURA' => 'ISSUED']]);
        }
        if (str_contains($query, 'FROM payment_transaction pt')) {
            return new GroupProjectionSifStatement($this->events, 'scope', [], $this->unscoped);
        }
        if (str_contains($query, 'FROM payment_allocation pa')) {
            return new GroupProjectionSifStatement($this->events, 'balance',
                [['ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'CHARGE',
                    'IMPORT_ASSIGNAT' => $this->net]]);
        }
        throw new \RuntimeException('Unexpected GROUP SIF query: ' . $query);
    }
}

final class GroupProjectionSifStatement extends \PDOStatement
{
    public function __construct(private array &$events, private string $kind,
        private array $rows = [], private mixed $scalar = false) {}
    public function execute(?array $params = null): bool
    {
        $this->events[] = 'sif:' . $this->kind;
        return true;
    }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    { return array_shift($this->rows) ?: false; }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    { return $this->rows; }
    public function fetchColumn(int $column = 0): mixed { return $this->scalar; }
}

final class GroupProjectionWebFake extends \PDO
{
    public array $paid = [10 => '0.00', 20 => '0.00'];
    public array $due = [10 => '60.00', 20 => '40.00'];
    private array $original = [];
    private bool $transaction = false;
    public function __construct(public array &$events) {}
    public function inTransaction(): bool { return $this->transaction; }
    public function beginTransaction(): bool
    {
        $this->events[] = 'web:begin';
        $this->original = $this->paid;
        $this->transaction = true;
        return true;
    }
    public function commit(): bool
    {
        $this->events[] = 'web:commit';
        $this->transaction = false;
        return true;
    }
    public function rollBack(): bool
    {
        $this->events[] = 'web:rollback';
        $this->paid = $this->original;
        $this->transaction = false;
        return true;
    }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new GroupProjectionWebStatement($this, $query);
    }
    public function recordLock(int $id): array
    {
        if (!$this->transaction) {
            throw new \RuntimeException('GROUP WEB lock without transaction');
        }
        $this->events[] = 'web:lock:' . $id;
        return [
            'ID' => $id, 'IDPAG' => 700,
            'A_PAGAR' => $this->due[$id], 'PAGAMENT' => $this->paid[$id]
        ];
    }
}

final class GroupProjectionWebStatement extends \PDOStatement
{
    private array $row = [];
    public function __construct(private GroupProjectionWebFake $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if (str_starts_with(ltrim($this->sql), 'SELECT')) {
            if (!str_contains($this->sql, 'FOR UPDATE')) {
                throw new \RuntimeException('GROUP WEB SELECT missing row lock');
            }
            $this->row = $this->db->recordLock((int) ($params[0] ?? 0));
        } elseif (str_contains($this->sql, 'SET PAGAMENT = ?')) {
            $id = (int) ($params[3] ?? 0);
            $this->db->events[] = 'web:update:' . $id;
            $this->db->paid[$id] = (string) $params[0];
        } else {
            throw new \RuntimeException('Unexpected GROUP WEB update');
        }
        return true;
    }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    { return $this->row; }
    public function rowCount(): int { return 1; }
}

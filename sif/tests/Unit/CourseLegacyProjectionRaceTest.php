<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseLegacyPaymentSyncService;
use Prisma\Sif\Tests\Support\Assert;

final class CourseLegacyProjectionRaceTest
{
    public function testReadsFreshSifBalanceOnlyAfterLockingWebEnrollment(): void
    {
        $events = [];
        $sif = new CourseRaceSifPdo('50.00', $events);
        $web = new CourseRaceWebPdo('120.00', '20.00', $events);
        $web->afterLock = static function () use ($sif): void {
            // A second worker has committed a further CHARGE before this one
            // takes the WEB row lock. The old pre-lock read would use 50.00.
            $sif->sum = '100.00';
        };

        $actual = (new CourseLegacyPaymentSyncService())->sync($sif, $web, 700, 710, 'uuid-factura', 'A2026/20');

        Assert::same('100.00', $actual['projected_payment']);
        Assert::same('100.00', $web->paid);
        Assert::same(['web:begin', 'web:lock', 'sif:read', 'web:update', 'web:commit'], $events);
        Assert::same(false, $web->inTransaction());
    }

    public function testFreshConfirmedRefundCanLowerPaidProjection(): void
    {
        $events = [];
        $sif = new CourseRaceSifPdo('70.00', $events);
        $web = new CourseRaceWebPdo('120.00', '100.00', $events);

        $actual = (new CourseLegacyPaymentSyncService())->sync($sif, $web, 700, 710, 'uuid-factura', 'A2026/20');
        Assert::same('70.00', $actual['projected_payment']);
        Assert::same('70.00', $web->paid);
    }

    public function testSifFailureRollsBackWebTransactionWithoutWrite(): void
    {
        $events = [];
        $sif = new CourseRaceSifPdo('50.00', $events);
        $sif->failRead = true;
        $web = new CourseRaceWebPdo('120.00', '20.00', $events);

        Assert::throws(\RuntimeException::class, static function () use ($sif, $web): void {
            (new CourseLegacyPaymentSyncService())->sync($sif, $web, 700, 710, 'uuid-factura', 'A2026/20');
        });
        Assert::same('20.00', $web->paid);
        Assert::same(['web:begin', 'web:lock', 'sif:read', 'web:rollback'], $events);
    }

    public function testRejectsAmbientWebTransactionBeforeReadingSif(): void
    {
        $events = [];
        $sif = new CourseRaceSifPdo('50.00', $events);
        $web = new CourseRaceWebPdo('120.00', '20.00', $events);
        $web->beginTransaction();
        $events = [];

        Assert::throws(SifException::class, static function () use ($sif, $web): void {
            (new CourseLegacyPaymentSyncService())->sync($sif, $web, 700, 710, 'uuid-factura', 'A2026/20');
        });
        Assert::same([], $events);
        Assert::same(true, $web->inTransaction());
        $web->rollBack();
    }

    public function testFailedWebCommitTriggersRollback(): void
    {
        $events = [];
        $sif = new CourseRaceSifPdo('100.00', $events);
        $web = new CourseRaceWebPdo('120.00', '20.00', $events);
        $web->failCommit = true;

        Assert::throws(SifException::class, static function () use ($sif, $web): void {
            (new CourseLegacyPaymentSyncService())->sync($sif, $web, 700, 710, 'uuid-factura', 'A2026/20');
        });
        Assert::same('20.00', $web->paid);
        Assert::same(false, $web->inTransaction());
        Assert::same(['web:begin', 'web:lock', 'sif:read', 'web:update', 'web:commit', 'web:rollback'], $events);
    }

    public function testRejectsSifRepeatableReadTransactionBeforeWebLock(): void
    {
        $events = [];
        $sif = new CourseRaceSifPdo('50.00', $events);
        $sif->activeTransaction = true;
        $web = new CourseRaceWebPdo('120.00', '20.00', $events);

        Assert::throws(SifException::class, static function () use ($sif, $web): void {
            (new CourseLegacyPaymentSyncService())->sync($sif, $web, 700, 710, 'uuid-factura', 'A2026/20');
        });
        Assert::same([], $events);
        Assert::same('20.00', $web->paid);
    }

    public function testFailedBeginDoesNotReadOrWrite(): void
    {
        $events = [];
        $sif = new CourseRaceSifPdo('100.00', $events);
        $web = new CourseRaceWebPdo('120.00', '20.00', $events);
        $web->failBegin = true;
        Assert::throws(SifException::class, static function () use ($sif, $web): void {
            (new CourseLegacyPaymentSyncService())->sync($sif, $web, 700, 710, 'uuid-factura', 'A2026/20');
        });
        Assert::same(['web:begin'], $events);
        Assert::same('20.00', $web->paid);
    }

    public function testFalseUpdateRollsBackWithoutCommit(): void
    {
        $events = [];
        $sif = new CourseRaceSifPdo('100.00', $events);
        $web = new CourseRaceWebPdo('120.00', '20.00', $events);
        $web->failUpdate = true;
        Assert::throws(SifException::class, static function () use ($sif, $web): void {
            (new CourseLegacyPaymentSyncService())->sync($sif, $web, 700, 710, 'uuid-factura', 'A2026/20');
        });
        Assert::same('20.00', $web->paid);
        Assert::same(['web:begin', 'web:lock', 'sif:read', 'web:rollback'], $events);
    }

}

final class CourseRaceSifPdo extends \PDO
{
    public bool $activeTransaction = false;
    public bool $failRead = false;
    public function __construct(public string $sum, public array &$events) {}
    public function inTransaction(): bool { return $this->activeTransaction; }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new CourseRaceSifStatement($this, str_contains($query, 'GET_LOCK') || str_contains($query, 'RELEASE_LOCK'));
    }
}

final class CourseRaceSifStatement extends \PDOStatement
{
    public function __construct(private CourseRaceSifPdo $db, private bool $advisoryLock = false) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchColumn(int $column = 0): mixed
    {
        if ($this->advisoryLock) { return '1'; }
        $this->db->events[] = 'sif:read';
        if ($this->db->failRead) {
            throw new \RuntimeException('Simulated SIF read failure');
        }
        return $this->db->sum;
    }
}

final class CourseRaceWebPdo extends \PDO
{
    public $afterLock = null;
    public bool $failCommit = false;
    public bool $failBegin = false;
    public bool $failUpdate = false;
    private bool $activeTransaction = false;
    private string $paidBeforeTransaction = '';
    public function __construct(public string $due, public string $paid, public array &$events) {}
    public function inTransaction(): bool { return $this->activeTransaction; }
    public function beginTransaction(): bool
    {
        if ($this->failBegin) { $this->events[] = 'web:begin'; return false; }
        $this->paidBeforeTransaction = $this->paid;
        $this->activeTransaction = true;
        $this->events[] = 'web:begin';
        return true;
    }
    public function commit(): bool
    {
        $this->events[] = 'web:commit';
        if ($this->failCommit) {
            return false;
        }
        $this->activeTransaction = false;
        return true;
    }
    public function rollBack(): bool
    {
        $this->paid = $this->paidBeforeTransaction;
        $this->activeTransaction = false;
        $this->events[] = 'web:rollback';
        return true;
    }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return str_starts_with(ltrim($query), 'SELECT ')
            ? new CourseRaceWebSelect($this, $query)
            : new CourseRaceWebUpdate($this);
    }
    public function rowLocked(): void
    {
        if (!$this->activeTransaction) {
            throw new \RuntimeException('WEB SELECT FOR UPDATE without transaction');
        }
        $this->events[] = 'web:lock';
        if ($this->afterLock !== null) {
            ($this->afterLock)();
        }
    }
    public function updated(string $payment): void
    {
        if (!$this->activeTransaction) {
            throw new \RuntimeException('WEB UPDATE outside transaction');
        }
        $this->events[] = 'web:update';
        $this->paid = $payment;
    }
}

final class CourseRaceWebSelect extends \PDOStatement
{
    public function __construct(private CourseRaceWebPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if (!str_contains($this->sql, 'FOR UPDATE')) {
            throw new \RuntimeException('Missing WEB row lock');
        }
        $this->db->rowLocked();
        return true;
    }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return ['A_PAGAR' => $this->db->due, 'PAGAMENT' => $this->db->paid, 'FRACCIO' => '', 'INSC CURS' => 'M'];
    }
}

final class CourseRaceWebUpdate extends \PDOStatement
{
    public function __construct(private CourseRaceWebPdo $db) {}
    public function execute(?array $params = null): bool
    {
        if ($this->db->failUpdate) { return false; }
        $this->db->updated((string) ($params[0] ?? ''));
        return true;
    }
    public function rowCount(): int { return 1; }
}

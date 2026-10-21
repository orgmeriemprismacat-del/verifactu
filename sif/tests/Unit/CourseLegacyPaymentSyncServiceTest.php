<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\CourseLegacyPaymentSyncService;
use Prisma\Sif\Tests\Support\Assert;

final class CourseLegacyPaymentSyncServiceTest
{
    public function testProjectsConfirmedSifPaymentsIdempotently(): void
    {
        $sif = new CourseLegacySyncSifPdo('75.00');
        $legacy = new CourseLegacySyncLegacyPdo('120.00', '20.00');

        $result = (new CourseLegacyPaymentSyncService())->sync(
            $sif, $legacy, 700, 710, 'uuid-factura-1', 'A2026/10'
        );

        Assert::same('75.00', $result['confirmed_amount']);
        Assert::same('75.00', $result['projected_payment']);
        Assert::same('PARTIALLY_PAID', $result['status']);
        Assert::same('75.00', $legacy->updatedPayment);
    }

    public function testExistingSifSnapshotIsRejectedBeforeWebWrites(): void
    {
        $trace = new CourseLegacySyncTrace();
        $sif = new CourseLegacySyncSifPdo('100.00', $trace, true, true);
        $legacy = new CourseLegacySyncLegacyPdo('120.00', '50.00', $trace);

        Assert::throws(\RuntimeException::class, static function () use ($sif, $legacy): void {
            (new CourseLegacyPaymentSyncService())->sync(
                $sif, $legacy, 700, 710, 'uuid-factura-7', 'A2026/16'
            );
        });

        Assert::same([], $trace->calls);
        Assert::same(null, $legacy->updatedPayment);
    }

    public function testCapsProjectionAtContractTotal(): void
    {
        $sif = new CourseLegacySyncSifPdo('150.00');
        $legacy = new CourseLegacySyncLegacyPdo('120.00', '20.00');
        $result = (new CourseLegacyPaymentSyncService())->sync(
            $sif, $legacy, 700, 710, 'uuid-factura-2', 'A2026/11'
        );

        Assert::same('120.00', $result['projected_payment']);
        Assert::same('PAID', $result['status']);
        Assert::same('120.00', $legacy->updatedPayment);
    }

    public function testBalanceReadAndWebUpdateAreSerializedByEnrollmentMutex(): void
    {
        $trace = new CourseLegacySyncTrace();
        $sif = new CourseLegacySyncSifPdo('100.00', $trace);
        $legacy = new CourseLegacySyncLegacyPdo('120.00', '50.00', $trace);

        (new CourseLegacyPaymentSyncService())->sync(
            $sif, $legacy, 700, 710, 'uuid-factura-3', 'A2026/12'
        );

        Assert::same(
            ['lock_acquire', 'web_begin', 'legacy_read', 'sif_balance_read', 'legacy_update', 'web_commit', 'lock_release'],
            $trace->calls
        );
        Assert::same($sif->expectedMutex, $sif->acquiredMutex);
        Assert::same($sif->acquiredMutex, $sif->releasedMutex);
        Assert::same('100.00', $legacy->updatedPayment);
    }

    public function testLockTimeoutCannotPublishStaleBalance(): void
    {
        $trace = new CourseLegacySyncTrace();
        $sif = new CourseLegacySyncSifPdo('100.00', $trace, false);
        $legacy = new CourseLegacySyncLegacyPdo('120.00', '50.00', $trace);

        Assert::throws(\RuntimeException::class, static function () use ($sif, $legacy): void {
            (new CourseLegacyPaymentSyncService())->sync(
                $sif, $legacy, 700, 710, 'uuid-factura-4', 'A2026/13'
            );
        });

        Assert::same(['lock_acquire'], $trace->calls);
        Assert::same(null, $legacy->updatedPayment);
    }

    public function testWebFailureStillReleasesMutex(): void
    {
        $trace = new CourseLegacySyncTrace();
        $sif = new CourseLegacySyncSifPdo('100.00', $trace);
        $legacy = new CourseLegacySyncLegacyPdo('120.00', '50.00', $trace, true);

        Assert::throws(\RuntimeException::class, static function () use ($sif, $legacy): void {
            (new CourseLegacyPaymentSyncService())->sync(
                $sif, $legacy, 700, 710, 'uuid-factura-5', 'A2026/14'
            );
        });

        Assert::same(
            ['lock_acquire', 'web_begin', 'legacy_read', 'sif_balance_read', 'legacy_update', 'web_rollback', 'lock_release'],
            $trace->calls
        );
    }

    public function testLegitimateNegativeCorrectionMayReduceProjectedPayment(): void
    {
        // A refund in SIF can lower the current aggregate. It must NOT
        // be hidden by MAX/GREATEST on the WEB projection.
        $sif = new CourseLegacySyncSifPdo('40.00');
        $legacy = new CourseLegacySyncLegacyPdo('120.00', '75.00');
        $result = (new CourseLegacyPaymentSyncService())->sync(
            $sif, $legacy, 700, 710, 'uuid-factura-6', 'A2026/15'
        );

        Assert::same('40.00', $result['projected_payment']);
        Assert::same('40.00', $legacy->updatedPayment);
    }
}

final class CourseLegacySyncTrace
{
    public array $calls = [];
}

final class CourseLegacySyncSifPdo extends \PDO
{
    public ?string $acquiredMutex = null;
    public ?string $releasedMutex = null;
    public string $expectedMutex;

    public function __construct(
        private string $sum,
        private ?CourseLegacySyncTrace $trace = null,
        private bool $lockAvailable = true,
        private bool $activeSifTransaction = false
    ) {
        $this->expectedMutex = 'SIF.CURS.' . substr(hash('sha256', '710'), 0, 40);
    }

    public function inTransaction(): bool { return $this->activeSifTransaction; }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if (str_contains($query, 'SELECT DISTINCT pa.UUID_FACTURA')) {
            return new CourseLegacySyncSifStatement('0', null, 'manual_detection', $this);
        }
        if (str_contains($query, 'GET_LOCK')) {
            return new CourseLegacySyncSifStatement(
                $this->lockAvailable ? '1' : '0', $this->trace, 'lock_acquire', $this
            );
        }
        if (str_contains($query, 'RELEASE_LOCK')) {
            return new CourseLegacySyncSifStatement('1', $this->trace, 'lock_release', $this);
        }
        return new CourseLegacySyncSifStatement($this->sum, $this->trace, 'sif_balance_read', $this);
    }
}

final class CourseLegacySyncSifStatement extends \PDOStatement
{
    public function __construct(
        private string $sum,
        private ?CourseLegacySyncTrace $trace,
        private string $step,
        private CourseLegacySyncSifPdo $db
    ) {}

    public function execute(?array $params = null): bool
    {
        if ($this->trace !== null) {
            $this->trace->calls[] = $this->step;
        }
        if ($this->step === 'lock_acquire') {
            $this->db->acquiredMutex = (string) ($params[0] ?? '');
        } elseif ($this->step === 'lock_release') {
            $this->db->releasedMutex = (string) ($params[0] ?? '');
        }
        return true;
    }

    public function fetchColumn(int $column = 0): mixed { return $this->sum; }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
}

final class CourseLegacySyncLegacyPdo extends \PDO
{
    public ?string $updatedPayment = null;
    private int $prepareCount = 0;
    private bool $active = false;

    public function __construct(
        private string $total,
        private string $paid,
        private ?CourseLegacySyncTrace $trace = null,
        private bool $failUpdate = false
    ) {}

    public function inTransaction(): bool { return $this->active; }

    public function beginTransaction(): bool
    {
        if ($this->trace !== null) { $this->trace->calls[] = 'web_begin'; }
        $this->active = true;
        return true;
    }

    public function commit(): bool
    {
        if ($this->trace !== null) { $this->trace->calls[] = 'web_commit'; }
        $this->active = false;
        return true;
    }

    public function rollBack(): bool
    {
        if ($this->trace !== null) { $this->trace->calls[] = 'web_rollback'; }
        $this->active = false;
        return true;
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->prepareCount++;
        if ($this->prepareCount === 1) {
            return new CourseLegacySyncLegacySelectStatement(
                $this->total, $this->paid, $this->trace
            );
        }
        return new CourseLegacySyncLegacyUpdateStatement($this, $this->trace, $this->failUpdate);
    }
}

final class CourseLegacySyncLegacySelectStatement extends \PDOStatement
{
    public function __construct(
        private string $total,
        private string $paid,
        private ?CourseLegacySyncTrace $trace
    ) {}
    public function execute(?array $params = null): bool
    {
        if ($this->trace !== null) { $this->trace->calls[] = 'legacy_read'; }
        return true;
    }
    public function fetch(
        int $mode = \PDO::FETCH_DEFAULT,
        int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return ['A_PAGAR' => $this->total, 'PAGAMENT' => $this->paid,
                'FRACCIO' => '', 'INSC CURS' => '0'];
    }
}

final class CourseLegacySyncLegacyUpdateStatement extends \PDOStatement
{
    private int $rows = 0;
    public function __construct(
        private CourseLegacySyncLegacyPdo $db,
        private ?CourseLegacySyncTrace $trace,
        private bool $failUpdate
    ) {}

    public function execute(?array $params = null): bool
    {
        if ($this->trace !== null) { $this->trace->calls[] = 'legacy_update'; }
        if ($this->failUpdate) { throw new \RuntimeException('Simulated WEB failure'); }
        $this->db->updatedPayment = (string) ($params[0] ?? '');
        $this->rows = 1;
        return true;
    }
    public function rowCount(): int { return $this->rows; }
}

<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Service\LegacySyncService;
use Prisma\Sif\Service\RedsysJobProcessor;
use Prisma\Sif\Service\RedsysLegacySyncingProcessor;
use Prisma\Sif\Tests\Support\Assert;

final class RedsysLegacySyncingProcessorTest
{
    /** Legacy direct payment writes are superseded by verified SIF fund allocation. */
    public function testPackMissingPaymentUuidFailsBeforeLegacyProjection(): void
    {
        $legacyDb = new RedsysLegacySyncSpyPdo();
        $inner = new RedsysLegacySyncResultProcessor([
            'ok' => true,
            'uuid_factura' => '11111111-1111-4111-8111-111111111111',
            'num_visible' => 'A2026/15',
            // No uuid_payment: this result can never be PROCESSED by the callback worker.
            'legacy_sync' => [
                'mode' => 'PACK_FULL_PAYMENT',
                'estat_cobrament' => 'PAID',
                'movement_date' => '2026-09-30 01:45:00',
                'relations' => [
                    ['source_type' => 'PACK', 'source_id' => 77],
                    ['source_type' => 'INSCRIPCIO', 'source_id' => 501],
                    ['source_type' => 'INSCRIPCIO', 'source_id' => 502],
                ],
            ],
        ]);
        $processor = new RedsysLegacySyncingProcessor(
            $inner, $legacyDb,
            new LegacySyncService(new LegacySyncRepository())
        );
        try {
            $processor->process(new RedsysLegacySyncDummyPdo(), ['ID' => 1]);
            Assert::fail('An incomplete SIF payment result must not update PACK WEB rows.');
        } catch (SifException $exception) {
            Assert::same(409, $exception->getCode());
        }
        Assert::same([], $legacyDb->executions);
    }

    public function testProcessorContainsCumulativeGroupPaymentProjectionHook(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/src/Service/RedsysLegacySyncingProcessor.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read Redsys legacy syncing processor');
        }

        Assert::stringContainsString("GROUP_PAYMENT", $source);
        Assert::stringContainsString("paid_total", $source);
        Assert::stringContainsString("syncGroupPaymentProjection", $source);
    }

    public function testProcessorWithoutLegacySyncDoesNotTouchLegacyDatabase(): void
    {
        $legacyDb = new RedsysLegacySyncSpyPdo();
        $processor = new RedsysLegacySyncingProcessor(
            new RedsysLegacySyncResultProcessor(['ok' => true, 'status' => 'NO_SYNC']),
            $legacyDb,
            new LegacySyncService(new LegacySyncRepository())
        );

        $result = $processor->process(new RedsysLegacySyncDummyPdo(), ['ID' => 2]);

        Assert::same('NO_SYNC', $result['status']);
        Assert::same([], $legacyDb->executions);
    }
}

final class RedsysLegacySyncResultProcessor implements RedsysJobProcessor
{
    public function __construct(private array $result)
    {
    }

    public function process(\PDO $sifDb, array $job): array
    {
        return $this->result;
    }
}

final class RedsysLegacySyncDummyPdo extends \PDO
{
    public function __construct()
    {
    }

    public function inTransaction(): bool
    {
        return false;
    }
}

final class RedsysLegacySyncSpyPdo extends \PDO
{
    public array $executions = [];

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new RedsysLegacySyncSpyStatement($this, $query);
    }

    public function record(string $sql, array $params): void
    {
        $this->executions[] = ['sql' => $sql, 'params' => $params];
    }
}

final class RedsysLegacySyncSpyStatement extends \PDOStatement
{
    public function __construct(
        private RedsysLegacySyncSpyPdo $db,
        private string $sql
    ) {
    }

    public function execute(?array $params = null): bool
    {
        $this->db->record($this->sql, $params ?? []);
        return true;
    }
}

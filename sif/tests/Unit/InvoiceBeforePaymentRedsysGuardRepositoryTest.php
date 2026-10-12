<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentRedsysGuardRepository;
use Prisma\Sif\Tests\Support\Assert;

final class InvoiceBeforePaymentRedsysGuardRepositoryTest
{
    private function origins(): array
    {
        return [
            ['source_type' => 'INSCRIPCIO', 'source_id' => 42, 'relation_type' => 'ORIGIN'],
            ['source_type' => 'INSCRIPCIO', 'source_id' => '8', 'relation_type' => 'ORIGIN'],
            ['source_type' => 'GRUP', 'source_id' => 77, 'relation_type' => 'RELATED'],
        ];
    }

    public function testCurrentReadIncludesBothRedsysSourcesAndUtc(): void
    {
        $db = new Uc021GuardFakePdo();
        $rows = (new InvoiceBeforePaymentRedsysGuardRepository())
            ->findBlockingCourseIntents($db, $this->origins(), true);
        Assert::same([], $rows);
        Assert::same(['8', '42'], $db->params[0]);
        Assert::stringContainsString("i.SOURCE_TYPE IN ('CURS', 'USOC_ALUMNE')", $db->queries[0]);
        Assert::stringContainsString('UTC_TIMESTAMP()', $db->queries[0]);
        Assert::stringContainsString('FOR UPDATE', $db->queries[0]);
    }

    public function testLateSignedReviewStaysBlocking(): void
    {
        $db = new Uc021GuardFakePdo();
        $db->rows = [['DS_ORDER' => '1234', 'NOTIFICATION_STATUS' => 'REVIEW']];
        Assert::throws(SifException::class, static function () use ($db): void {
            (new InvoiceBeforePaymentRedsysGuardRepository())->assertNoBlockingCourseIntents(
                $db, [['source_type'=>'INSCRIPCIO','source_id'=>8]], true
            );
        }, 409);
    }

    public function testRejectedBankResponseDoesNotReserveCoverage(): void
    {
        $db = new Uc021GuardFakePdo();
        $db->rows = [['DS_ORDER' => '1234', 'NOTIFICATION_STATUS' => 'ERROR']];
        (new InvoiceBeforePaymentRedsysGuardRepository())->assertNoBlockingCourseIntents(
            $db, [['source_type'=>'INSCRIPCIO','source_id'=>8]], true
        );
        Assert::same(1, count($db->queries));
    }

    public function testSifInvoiceFromAnyOriginBlocksRepeat(): void
    {
        $db = new Uc021GuardFakePdo();
        $db->rows = [['SOURCE_ID'=>8,'UUID_FACTURA'=>'old','NUM_VISIBLE'=>'F/2026/1']];
        Assert::throws(SifException::class, static function () use ($db): void {
            (new InvoiceBeforePaymentRedsysGuardRepository())->assertNoExistingSifInvoices(
                $db, [['source_type'=>'INSCRIPCIO','source_id'=>8]], true
            );
        }, 409);
        Assert::stringContainsString('FOR UPDATE', $db->queries[0]);
    }

    public function testInvalidOrMissingOriginFailsClosed(): void
    {
        $db = new Uc021GuardFakePdo();
        $guard = new InvoiceBeforePaymentRedsysGuardRepository();
        Assert::throws(SifException::class, static fn() => $guard->findBlockingCourseIntents($db, []), 422);
        Assert::throws(SifException::class, static fn() => $guard->findBlockingCourseIntents(
            $db, [['source_type'=>'INSCRIPCIO','source_id'=>'not-an-id']]
        ), 422);
        Assert::same([], $db->queries);
    }
}

/** Only a SQL-boundary fake, not evidence of transactional InnoDB concurrency. */
final class Uc021GuardFakePdo extends \PDO
{
    public array $queries = [];
    public array $params = [];
    public array $rows = [];
    public function __construct() {}
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->queries[] = $query;
        return new Uc021GuardFakeStatement($this);
    }
}

final class Uc021GuardFakeStatement extends \PDOStatement
{
    public function __construct(private Uc021GuardFakePdo $db) {}
    public function execute(?array $params = null): bool
    {
        $this->db->params[] = $params;
        return true;
    }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->db->rows;
    }
}

<?php

declare(strict_types=1);

/**
 * Exercise the real shared integration-test factories without invoking any
 * test method, TestDatabase::fresh(), MySQL connection or fiscal writer.
 * The PDO tripwire stops at the first invoice lookup after authorization.
 */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalRecordRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Service\FiscalRecordLegacyTestAuthorization;
use Prisma\Sif\Service\FiscalRecordPayloadBuilder;
use Prisma\Sif\Service\FiscalRecordService;
use Prisma\Sif\Tests\Integration\AeatWorkflowTest;
use Prisma\Sif\Tests\Integration\FiscalLifecycleCoverageTest;

if (PHP_SAPI !== 'cli' || count($argv) !== 1) {
    fwrite(STDERR, "Usage: php sif/tests/run-uc075-shared-callers-no-db.php\n");
    exit(2);
}

final class Uc075SharedCallerInvoiceTripwire extends RuntimeException {}

final class Uc075SharedCallerDatabaseStatement extends PDOStatement
{
    public function __construct(private string $database) {}

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->database;
    }
}

final class Uc075SharedCallerPdo extends PDO
{
    public array $queries = [];
    public bool $transaction = false;

    public function __construct(private string $database = 'sif_test_uc075') {}

    public function beginTransaction(): bool
    {
        $this->transaction = true;
        return true;
    }

    public function inTransaction(): bool { return $this->transaction; }
    public function rollBack(): bool { $this->transaction = false; return true; }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $this->queries[] = $query;
        if ($query !== 'SELECT DATABASE()') {
            throw new RuntimeException('Unexpected query in no-DB factory test');
        }
        return new Uc075SharedCallerDatabaseStatement($this->database);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with(ltrim($query), 'SELECT ')) {
            throw new RuntimeException('A shared test factory reached a non-SELECT statement');
        }
        throw new Uc075SharedCallerInvoiceTripwire('Invoice SELECT reached; no statement executed');
    }
}

$pass = $fail = 0;
$check = static function (string $name, callable $test) use (&$pass, &$fail): void {
    try {
        $test();
        echo "[PASS] {$name}\n";
        ++$pass;
    } catch (Throwable $error) {
        echo "[FAIL] {$name}: {$error->getMessage()}\n";
        ++$fail;
    }
};
$assert = static function (bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
};
$denied = static function (callable $run) use ($assert): void {
    try { $run(); }
    catch (SifException $error) {
        $assert($error->getCode() === 403, 'Expected denial 403');
        return;
    }
    throw new RuntimeException('Expected explicit test-only denial');
};
$savedEnvironment = getenv('SIF_ENV');
$savedDsn = getenv('SIF_DB_DSN');
try {
    foreach ([AeatWorkflowTest::class => 'service', FiscalLifecycleCoverageTest::class => 'fiscalRecordService'] as $class => $method) {
        $factory = static function (PDO $db) use ($class, $method): FiscalRecordService {
            return (new ReflectionMethod($class, $method))->invoke(new $class(), $db);
        };
        putenv('SIF_ENV=test');
        putenv('SIF_DB_DSN=mysql:host=127.0.0.1;dbname=sif_test_uc075;charset=utf8mb4');
        $check($class . ' grants an explicit isolated-test capability', static function () use ($factory, $assert): void {
            $service = $factory(new Uc075SharedCallerPdo());
            $capability = (new ReflectionProperty(FiscalRecordService::class, 'legacyTestAuthorization'))->getValue($service);
            $assert($capability instanceof FiscalRecordLegacyTestAuthorization, 'Factory omitted the explicit test capability');
        });
        $check($class . ' reaches invoice lookup only after actual database check', static function () use ($factory, $assert): void {
            $db = new Uc075SharedCallerPdo();
            try { $factory($db)->createCancellationByUuid('synthetic-uuid', ['reason' => 'SYNTHETIC_TEST']); }
            catch (Uc075SharedCallerInvoiceTripwire) {
                $assert($db->queries === ['SELECT DATABASE()'], 'Actual database was not checked first');
                $assert($db->transaction === false, 'Tripwire did not roll back the simulated transaction');
                return;
            }
            throw new RuntimeException('No invoice lookup tripwire reached');
        });
        $check($class . ' still denies an actual production database', static function () use ($factory, $assert, $denied): void {
            $db = new Uc075SharedCallerPdo('factures');
            $denied(static fn () => $factory($db)->createCancellationByUuid('synthetic-uuid', ['reason' => 'SYNTHETIC_TEST']));
            $assert($db->queries === ['SELECT DATABASE()'], 'Denial bypassed the actual database check');
            $assert($db->transaction === false, 'Denied transaction was not rolled back');
        });
        putenv('SIF_DB_DSN=mysql:host=remote.invalid;dbname=sif_test_uc075');
        $check($class . ' rejects a remote declared test DSN', static function () use ($factory, $denied): void {
            $denied(static fn () => $factory(new Uc075SharedCallerPdo()));
        });
        // LOCAL keeps the normal config parser available without deployed
        // credentials, but must still fail the capability's actual TEST check.
        putenv('SIF_ENV=local');
        putenv('SIF_DB_DSN=mysql:host=127.0.0.1;dbname=sif_test_uc075');
        $check($class . ' rejects a non-test LOCAL runtime', static function () use ($factory, $denied): void {
            $denied(static fn () => $factory(new Uc075SharedCallerPdo()));
        });
    }
    putenv('SIF_ENV=test');
    $check('default service construction remains denied before any transaction', static function () use ($denied, $assert): void {
        $db = new Uc075SharedCallerPdo();
        $service = new FiscalRecordService(new TransactionRunner($db), new ManualPaymentInvoiceRepository(),
            new FiscalRecordRepository(new HashCalculator()), new FiscalRecordPayloadBuilder());
        $denied(static fn () => $service->createCancellationByUuid('synthetic-uuid', ['reason' => 'SYNTHETIC_TEST']));
        $assert($db->queries === [] && $db->transaction === false, 'Default denied service touched PDO');
    });
} finally {
    $savedEnvironment === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $savedEnvironment);
    $savedDsn === false ? putenv('SIF_DB_DSN') : putenv('SIF_DB_DSN=' . $savedDsn);
}
echo "UC-075 shared legacy test callers: {$pass} PASS / {$fail} FAIL; no DB/HTTP\n";
exit($pass === 11 && $fail === 0 ? 0 : 1);

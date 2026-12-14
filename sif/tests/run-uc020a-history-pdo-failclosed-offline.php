<?php

declare(strict_types=1);

// UC-020: no DB, network, payment or fiscal side effects. Simulate PDO's
// ERRMODE_SILENT false returns, as well as genuine empty SQL results.
require_once __DIR__ . '/../src/Exception/SifException.php';
require_once __DIR__ . '/../src/Repository/LegacyPrismaStudentHistoryRepository.php';
require_once __DIR__ . '/../src/Service/LegacyPrismaStudentPriceSnapshotResolver.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyPrismaStudentHistoryRepository;
use Prisma\Sif\Service\LegacyPrismaStudentPriceSnapshotResolver;

final class Uc020Stmt extends PDOStatement
{
    public array $parameters = [];

    public function __construct(
        private bool $ok,
        private array|false $rows,
        private bool $executeThrows = false,
        private bool $fetchThrows = false,
        private string $sqlState = '00000'
    ) {}

    public function execute(?array $params = null): bool
    {
        $this->parameters = $params ?? [];
        if ($this->executeThrows) {
            throw new PDOException('SYNTHETIC_PDO_EXECUTE_ERROR');
        }
        return $this->ok;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array|false
    {
        if ($this->fetchThrows) {
            throw new PDOException('SYNTHETIC_PDO_FETCH_ERROR');
        }
        return $this->rows;
    }

    public function errorCode(): ?string
    {
        return $this->sqlState;
    }
}

final class Uc020Db extends PDO
{
    public array $statements = [];
    public array $queries = [];
    private array $steps;

    public function __construct(array $steps)
    {
        $this->steps = $steps;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        if ($this->steps === []) {
            throw new LogicException('Test called an unexpected SQL query');
        }
        $step = array_shift($this->steps);
        if (($step['prepare_throws'] ?? false) === true) {
            throw new PDOException('SYNTHETIC_PDO_PREPARE_ERROR');
        }
        if (($step['prepare'] ?? true) === false) {
            return false;
        }
        $stmt = new Uc020Stmt(
            ($step['execute'] ?? true) === true,
            $step['rows'] ?? [],
            ($step['execute_throws'] ?? false) === true,
            ($step['fetch_throws'] ?? false) === true,
            $step['sql_state'] ?? '00000'
        );
        $this->statements[] = $stmt;
        return $stmt;
    }
}

function uc020Context(bool $deniedUsoc = false): array
{
    $inscription = [
        'ID' => 200, 'IDPAG' => 900, 'ANY' => 2026, 'MES' => '10',
        'CURS' => 'ABC', 'DATA_INSC' => '2026-09-30 10:00:00',
        'A_PAGAR' => '90.00',
    ];
    if ($deniedUsoc) {
        $inscription['TIPUS_DESC'] = 1;
        $inscription['VALID_DESC'] = 2;
    }
    return [
        'inscription' => $inscription,
        'course' => ['ID_PREU' => 5, 'HORES' => 30, 'NOM_CURS' => 'Curs de prova'],
    ];
}

function uc020ExpectException(callable $fn, string $class, int $code): void
{
    try {
        $fn();
    } catch (Throwable $error) {
        if ($error instanceof $class && $error->getCode() === $code) {
            return;
        }
        throw new RuntimeException(sprintf('Expected %s(%d), obtained %s(%d)',
            $class, $code, get_class($error), (int) $error->getCode()));
    }
    throw new RuntimeException(sprintf('Expected %s(%d), no exception raised', $class, $code));
}

$ok = 0;
$fail = 0;
$cases = [
    'history-empty-is-real-ineligible' => static function (): void {
        $db = new Uc020Db([['rows' => []]]);
        $result = (new LegacyPrismaStudentHistoryRepository())->findByDocument($db, '12345678Z');
        if ($result !== [] || count($db->queries) !== 1) throw new RuntimeException('Empty result modified');
    },
    'history-filtered-query-and-row' => static function (): void {
        $row = ['ID' => 11, 'PAGAMENT' => '90.00'];
        $db = new Uc020Db([['rows' => [$row]]]);
        $result = (new LegacyPrismaStudentHistoryRepository())->findByDocument($db, ' 12345678Z ', 200, '2026-09-30 10:00:00');
        if ($result !== [$row] || $db->statements[0]->parameters !== ['12345678Z', null, null, null, null, 200, '2026-09-30 10:00:00']
            || !str_contains($db->queries[0], 'DATA_INSC <= ?') || !str_contains($db->queries[0], 'ID <> ?')
            || !str_contains($db->queries[0], 'g.USAT = i.ID')
            || !str_contains($db->queries[0], 'g.FACT_REL <=> i.FACTURA_RELACIONADA')
            || !str_contains($db->queries[0], 'COUNT(*) = 1')) {
            throw new RuntimeException('Historic filters or results changed');
        }
    },
    'history-uncertain-sqlstate-is-503' => static function (): void {
        foreach ([[], [['ID' => 11, 'PAGAMENT' => '90.00']]] as $rows) {
            uc020ExpectException(static fn() => (new LegacyPrismaStudentHistoryRepository())->findByDocument(new Uc020Db([['rows' => $rows, 'sql_state' => 'HY000']]), 'X'), SifException::class, 503);
        }
    },
    'history-invalid-document' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentHistoryRepository())->findByDocument(new Uc020Db([]), '  '), InvalidArgumentException::class, 0);
    },
    'history-invalid-excluded-enrollment' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentHistoryRepository())->findByDocument(new Uc020Db([]), 'X', 0), InvalidArgumentException::class, 0);
    },
    'history-prepare-false-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentHistoryRepository())->findByDocument(new Uc020Db([['prepare' => false]]), 'X'), SifException::class, 503);
    },
    'history-execute-false-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentHistoryRepository())->findByDocument(new Uc020Db([['execute' => false]]), 'X'), SifException::class, 503);
    },
    'tariff-base-prepare-false-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['prepare' => false]]), uc020Context()), SifException::class, 503);
    },
    'tariff-base-execute-false-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['execute' => false]]), uc020Context()), SifException::class, 503);
    },
    'tariff-discount-prepare-false-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['rows' => [['IMPORT' => '120.00']]], ['prepare' => false]]), uc020Context()), SifException::class, 503);
    },
    'tariff-discount-execute-false-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['rows' => [['IMPORT' => '120.00']]], ['execute' => false]]), uc020Context()), SifException::class, 503);
    },
    'history-fetch-false-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentHistoryRepository())->findByDocument(new Uc020Db([['rows' => false]]), 'X'), SifException::class, 503);
    },
    'tariff-base-fetch-false-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['rows' => false]]), uc020Context()), SifException::class, 503);
    },
    'tariff-discount-fetch-false-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['rows' => [['IMPORT' => '120.00']]], ['rows' => false]]), uc020Context()), SifException::class, 503);
    },
    'tariff-valid-historic-price-unchanged' => static function (): void {
        $db = new Uc020Db([['rows' => [['IMPORT' => '120.00']]], ['rows' => [['PREU' => '90.00']]]]);
        $offer = (new LegacyPrismaStudentPriceSnapshotResolver())->resolve($db, uc020Context());
        if ($offer['gross_amount'] !== '120.00' || $offer['net_amount'] !== '90.00'
            || $offer['price_rule_version'] !== 'LEGACY_AP_TARIFF_AT_ENROLLMENT_V1') {
            throw new RuntimeException('Existing price resolution changed');
        }
    },
    'tariff-genuine-missing-base-remains-409' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['rows' => []]]), uc020Context()), SifException::class, 409);
    },
    'tariff-genuine-missing-discount-remains-409' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['rows' => [['IMPORT' => '120.00']]], ['rows' => []]]), uc020Context()), SifException::class, 409);
    },
    'denied-usoc-source-prepare-false-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['prepare' => false]]), uc020Context(true)), SifException::class, 503);
    },
    'denied-usoc-source-execute-false-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['execute' => false]]), uc020Context(true)), SifException::class, 503);
    },
    'denied-usoc-source-fetch-false-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['rows' => false]]), uc020Context(true)), SifException::class, 503);
    },
    'denied-usoc-source-genuinely-missing-is-409' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['rows' => []]]), uc020Context(true)), SifException::class, 409);
    },
    'history-prepare-exception-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentHistoryRepository())->findByDocument(new Uc020Db([['prepare_throws' => true]]), 'X'), SifException::class, 503);
    },
    'history-execute-exception-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentHistoryRepository())->findByDocument(new Uc020Db([['execute_throws' => true]]), 'X'), SifException::class, 503);
    },
    'history-fetch-exception-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentHistoryRepository())->findByDocument(new Uc020Db([['fetch_throws' => true]]), 'X'), SifException::class, 503);
    },
    'tariff-base-prepare-exception-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['prepare_throws' => true]]), uc020Context()), SifException::class, 503);
    },
    'tariff-base-execute-exception-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['execute_throws' => true]]), uc020Context()), SifException::class, 503);
    },
    'tariff-base-fetch-exception-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['fetch_throws' => true]]), uc020Context()), SifException::class, 503);
    },
    'tariff-discount-prepare-exception-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['rows' => [['IMPORT' => '120.00']]], ['prepare_throws' => true]]), uc020Context()), SifException::class, 503);
    },
    'tariff-discount-execute-exception-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['rows' => [['IMPORT' => '120.00']]], ['execute_throws' => true]]), uc020Context()), SifException::class, 503);
    },
    'tariff-discount-fetch-exception-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['rows' => [['IMPORT' => '120.00']]], ['fetch_throws' => true]]), uc020Context()), SifException::class, 503);
    },
    'denied-usoc-source-prepare-exception-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['prepare_throws' => true]]), uc020Context(true)), SifException::class, 503);
    },
    'denied-usoc-source-execute-exception-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['execute_throws' => true]]), uc020Context(true)), SifException::class, 503);
    },
    'denied-usoc-source-fetch-exception-is-503' => static function (): void {
        uc020ExpectException(static fn() => (new LegacyPrismaStudentPriceSnapshotResolver())->resolve(new Uc020Db([['fetch_throws' => true]]), uc020Context(true)), SifException::class, 503);
    },
];

foreach ($cases as $name => $run) {
    try {
        $run();
        $ok++;
        echo "PASS: {$name}\n";
    } catch (Throwable $error) {
        $fail++;
        echo "FAIL: {$name} — ", $error->getMessage(), "\n";
    }
}

echo "UC-020 SIF PDO silent failure: {$ok} PASS / {$fail} FAIL\n";
exit($fail > 0 ? 1 : 0);

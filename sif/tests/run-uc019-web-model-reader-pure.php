<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';
putenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED=0');

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;

final class Uc019ModelReadPdo extends PDO
{
    public int $modelReads = 0;
    public function __construct(
        public array $modelRows,
        public bool $columnAbsent = false,
        public int $discountType = 4
    ) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'USOC_PAYMENT_MODEL')) {
            ++$this->modelReads;
            if ($this->columnAbsent) {
                throw new PDOException('Unknown column USOC_PAYMENT_MODEL', '42S22');
            }
            return new Uc019ModelReadStmt($this->modelRows);
        }
        if (str_contains($query, 'FROM inscripcions')) {
            return new Uc019ModelReadStmt([[
                'ID' => 101, 'IDPAG' => 201, 'ANY' => 2026, 'MES' => '10',
                'CURS' => 'EX', 'TIPUS_DESC' => $this->discountType,
                'VALID_DESC' => 1, 'A_PAGAR' => '10.00',
            ]]);
        }
        if (str_contains($query, 'FROM curs')) {
            return new Uc019ModelReadStmt([[
                'NOM_CURS' => 'Curs prova', 'ID_PREU' => 10,
                'DATAI' => '2026-11-01', 'DATAF' => '2026-12-01', 'HORES' => 20,
            ]]);
        }
        throw new RuntimeException('Unexpected read-only statement: ' . $query);
    }
}
final class Uc019ModelReadStmt extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[0] ?? false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}

$passed = 0;
$eq = static function (mixed $expected, mixed $actual, string $label) use (&$passed): void {
    if ($expected !== $actual) {
        throw new RuntimeException($label . ': ' . var_export($actual, true));
    }
    ++$passed;
};
$fail409 = static function (Uc019ModelReadPdo $db, string $label) use (&$passed): void {
    try {
        (new LegacyCourseSnapshotRepository())->loadCourseContextByIdpag($db, 201);
    } catch (SifException $exception) {
        if ($exception->getCode() !== 409) {
            throw new RuntimeException($label . ': wrong HTTP code');
        }
        ++$passed;
        return;
    }
    throw new RuntimeException($label . ': expected fail-closed');
};

$financing = new Uc019ModelReadPdo([[
    'USOC_PAYMENT_MODEL' => 'ENTITY_FINANCING', 'ENTITAT' => 'USOC',
]]);
$ctx = (new LegacyCourseSnapshotRepository())->loadCourseContextByIdpag($financing, 201);
$eq('ENTITY_FINANCING', $ctx['inscription']['USOC_PAYMENT_MODEL'], 'funded');
$eq(1, $financing->modelReads, 'single classification read');
$affiliate = new Uc019ModelReadPdo([[
    'USOC_PAYMENT_MODEL' => 'AFFILIATE_DISCOUNT', 'ENTITAT' => '',
]]);
$ctx = (new LegacyCourseSnapshotRepository())->loadCourseContextByIdpag($affiliate, 201);
$eq('AFFILIATE_DISCOUNT', $ctx['inscription']['USOC_PAYMENT_MODEL'], 'affiliate');

foreach ([
    [],
    [['USOC_PAYMENT_MODEL' => null, 'ENTITAT' => 'USOC']],
    [['USOC_PAYMENT_MODEL' => 'USOC', 'ENTITAT' => 'USOC']],
    [['USOC_PAYMENT_MODEL' => 'ENTITY_FINANCING', 'ENTITAT' => '']],
    [
        ['USOC_PAYMENT_MODEL' => 'ENTITY_FINANCING', 'ENTITAT' => 'USOC'],
        ['USOC_PAYMENT_MODEL' => 'ENTITY_FINANCING', 'ENTITAT' => 'USOC'],
    ],
] as $rows) {
    $fail409(new Uc019ModelReadPdo($rows), 'unverified WEB USOC');
}
$fail409(new Uc019ModelReadPdo([], true), 'migration not applied');

$normal = new Uc019ModelReadPdo([], true, 0);
$ctx = (new LegacyCourseSnapshotRepository())->loadCourseContextByIdpag($normal, 201);
$eq(0, $normal->modelReads, 'normal course does not depend on USOC schema');
$eq(0, (int) $ctx['inscription']['TIPUS_DESC'], 'normal course preserved');
echo "UC019 WEB classification reader: {$passed} PASS / 0 FAIL\n";

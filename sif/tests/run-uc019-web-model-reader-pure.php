<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';
putenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED=0');

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;

final class Uc019ModelReadPdo extends PDO
{
    public int $modelReads = 0;
    public int $quoteReads = 0;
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
                throw new PDOException('Unknown column USOC_PAYMENT_MODEL');
            }
            return new Uc019ModelReadStmt($this->modelRows);
        }
        if (str_contains($query, 'usoc_enrollment_contract_quote')) {
            ++$this->quoteReads;
            return new Uc019ModelReadStmt([[
                'ID_INSC' => 101, 'IDPAG' => 201, 'ID_PREU' => 10,
                'COURSE_YEAR' => 2026, 'COURSE_MONTH' => '10', 'COURSE_CODE' => 'EX',
                'CONTRACT_REF' => 'TEST-COURSE-USOC', 'APPROVAL_REF' => 'TEST-APPROVAL',
                'APPROVED_BY' => 'WEB-SECRETARIA',
                'APPROVED_AT' => (new DateTimeImmutable('-1 day', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
                'VALID_UNTIL' => (new DateTimeImmutable('+1 year', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
                'BASE_AMOUNT' => '100.00', 'DISCOUNT_AMOUNT' => '20.00',
                'CONTRACT_AMOUNT' => '80.00', 'STUDENT_AMOUNT' => '10.00',
                'ENTITY_AMOUNT' => '70.00', 'REVOKED_QUOTE_ID' => null,
            ]]);
        }
        if (str_contains($query, 'FROM usoc_affiliate_enrollment_price_snapshot')) {
            return new Uc019ModelReadStmt([[
                'ID_INSC' => '101', 'IDPAG' => '201', 'ID_PREU' => '10',
                'COURSE_YEAR' => '2026', 'COURSE_MONTH' => '10',
                'COURSE_CODE' => 'EX', 'COURSE_HOURS' => '20',
                'DISCOUNT_REF_ID' => '77', 'BASE_AMOUNT' => '100.00',
                'DISCOUNT_AMOUNT' => '20.00', 'NET_AMOUNT' => '80.00',
            ]]);
        }
        if (str_contains($query, 'FROM inscripcions')) {
            return new Uc019ModelReadStmt([[
                'ID' => 101, 'IDPAG' => 201, 'ANY' => 2026, 'MES' => '10',
                'CURS' => 'EX', 'TIPUS_DESC' => $this->discountType,
                'VALID_DESC' => 1,
                'A_PAGAR' => (($this->modelRows[0]['USOC_PAYMENT_MODEL'] ?? null)
                    === 'AFFILIATE_DISCOUNT' ? '80.00' : '10.00'),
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
$eq(1, $financing->quoteReads, 'single approved contract quote read');
$eq('70.00', $ctx['usoc_approved_terms']['entity_amount'], 'funded entity share');
$affiliate = new Uc019ModelReadPdo([[
    'USOC_PAYMENT_MODEL' => 'AFFILIATE_DISCOUNT', 'ENTITAT' => '',
]]);
$ctx = (new LegacyCourseSnapshotRepository())->loadCourseContextByIdpag($affiliate, 201);
$eq('AFFILIATE_DISCOUNT', $ctx['inscription']['USOC_PAYMENT_MODEL'], 'affiliate');
$eq('100.00', $ctx['inscription']['IMPORT_BASE'], 'affiliate original course price');
$eq('20.00', $ctx['inscription']['DESC_IMPORT'], 'affiliate true discount');
$eq('80.00', $ctx['inscription']['A_PAGAR'], 'affiliate pays complete reduced price');
$eq(0, $affiliate->quoteReads, 'affiliate never creates entity quote');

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

<?php

declare(strict_types=1);

// UC-019b: actual legacy USOC snapshot repository and actual WEB quote reader,
// with a deterministic PDO double. Never opens MySQL, issues invoices or charges.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyUsocSnapshotRepository;

final class Uc019ExactLegacyPdo extends PDO
{
    public int $reads = 0;
    public array $queries = [];
    public array $params = [];
    public function __construct(public array $enrollment, private array $approvedQuote) {}

    public function prepare(string $sql, array $options = []): PDOStatement|false
    {
        if (!str_starts_with(ltrim($sql), 'SELECT ')
            || preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE|DROP|ALTER)\b/i', $sql) === 1) {
            throw new RuntimeException('USOC identity test detected non-read-only SQL');
        }
        ++$this->reads;
        $this->queries[] = $sql;
        $rows = match (true) {
            str_contains($sql, 'usoc_enrollment_contract_quote') => [$this->approvedQuote],
            str_contains($sql, 'USOC_PAYMENT_MODEL') => [[
                'USOC_PAYMENT_MODEL' => 'ENTITY_FINANCING', 'ENTITAT' => 'USOC',
            ]],
            str_contains($sql, 'FROM inscripcions') => [$this->enrollment],
            str_contains($sql, 'FROM curs') => [[
                'NOM_CURS' => 'Curs sintetic USOC', 'DATAI' => '2026-11-01',
                'DATAF' => '2026-12-01', 'HORES' => '20', 'ID_PREU' => 42,
            ]],
            default => throw new RuntimeException('Unrecognized USOC snapshot query'),
        };
        return new Uc019ExactLegacyStmt($this, $rows);
    }
    public function record(?array $args): void { $this->params[] = $args ?? []; }
}
final class Uc019ExactLegacyStmt extends PDOStatement
{
    public function __construct(private Uc019ExactLegacyPdo $db, private array $rows) {}
    public function execute(?array $params = null): bool
    {
        $this->db->record($params);
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[0] ?? false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
}

$approved = [
    'ID_INSC' => 101, 'IDPAG' => 201, 'ID_PREU' => 42, 'COURSE_YEAR' => 2026,
    'COURSE_MONTH' => '10', 'COURSE_CODE' => 'EX',
    'CONTRACT_REF' => 'CONVENI-TEST', 'APPROVAL_REF' => 'PREU-TEST',
    'APPROVED_BY' => 'OPERADOR-SINTETIC',
    'APPROVED_AT' => (new DateTimeImmutable('-1 day', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
    'VALID_UNTIL' => (new DateTimeImmutable('+1 year', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
    'BASE_AMOUNT' => '100.00', 'DISCOUNT_AMOUNT' => '20.00',
    'CONTRACT_AMOUNT' => '80.00', 'STUDENT_AMOUNT' => '10.00',
    'ENTITY_AMOUNT' => '70.00', 'REVOKED_QUOTE_ID' => null,
];
$base = [
    'ID' => '101', 'IDPAG' => '201', 'ANY' => '2026', 'MES' => '10',
    'CURS' => 'EX', 'NOM' => 'SINTETIC', 'COGNOMS' => 'PROVA',
    'DNI' => '12345678Z', 'A_PAGAR' => '10.00', 'TIPUS_DESC' => '4',
    'VALID_DESC' => '1',
];
$reader = new LegacyUsocSnapshotRepository();
$pass = 0;
$equal = static function (mixed $want, mixed $got, string $name) use (&$pass): void {
    if ($want !== $got) throw new RuntimeException($name . ' unexpected ' . var_export($got, true));
    ++$pass;
};
$reject = static function (array $enrollment, int $http, int $reads, string $label) use (
    $reader, $approved, &$pass
): void {
    $db = new Uc019ExactLegacyPdo($enrollment, $approved);
    try {
        $reader->loadByIdpag($db, 201, '10.00', '70.00', 101);
    } catch (SifException $e) {
        if ($e->getCode() !== $http || $db->reads !== $reads) {
            throw new RuntimeException($label . ' expected code/read count ' . $http . '/' . $reads
                . ' got ' . $e->getCode() . '/' . $db->reads);
        }
        ++$pass;
        return;
    }
    throw new RuntimeException($label . ' was accepted');
};

$db = new Uc019ExactLegacyPdo($base, $approved);
$snapshot = $reader->loadByIdpag($db, 201, '10.00', '70.00', 101);
$equal(101, $snapshot['inscription']['ID'], 'exact inscription ID');
$equal(201, $snapshot['inscription']['IDPAG'], 'exact IDPAG');
$equal(4, $snapshot['inscription']['TIPUS_DESC'], 'USOC type');
$equal(1, $snapshot['inscription']['VALID_DESC'], 'validated state');
$equal('70.00', $snapshot['usoc']['entity_amount'], 'approved entity quote');
$equal('10.00', $snapshot['payment']['amount'], 'exact student leg');
$equal(4, $db->reads, 'four read-only queries');
$equal([[201,101],[101,201],[2026,'10','EX'],[101,201,42]], $db->params, 'query input identity');

$withZeros = $base;
foreach (['ID'=>'000101', 'IDPAG'=>'00201', 'TIPUS_DESC'=>'0004', 'VALID_DESC'=>'01'] as $k => $v) {
    $withZeros[$k] = $v;
}
$ok = $reader->loadByIdpag(new Uc019ExactLegacyPdo($withZeros, $approved), 201, '10.00', '70.00', 101);
$equal(101, $ok['inscription']['ID'], 'leading-zero integer identity normalised');
$equal(4, $ok['inscription']['TIPUS_DESC'], 'leading-zero discount marker normalised');

foreach ([
    ['TIPUS_DESC' => '4.0'],
    ['TIPUS_DESC' => '4e0'],
    ['TIPUS_DESC' => 4.0],
    ['TIPUS_DESC' => true],
    ['TIPUS_DESC' => '-4'],
    ['TIPUS_DESC' => ' 4'],
    ['VALID_DESC' => '1.0'],
    ['VALID_DESC' => '1e0'],
    ['VALID_DESC' => 1.0],
    ['VALID_DESC' => '1garbage'],
    ['VALID_DESC' => '9223372036854775808'],
] as $change) {
    $reject(array_replace($base, $change), 422, 1, 'malformed legacy numeric marker');
}
foreach ([
    ['ID' => '101.0'],
    ['ID' => '101e0'],
    ['ID' => 101.0],
    ['ID' => '9223372036854775808'],
    ['IDPAG' => '201.0'],
    ['IDPAG' => '201e0'],
    ['IDPAG' => 201.0],
    ['IDPAG' => '9223372036854775808'],
] as $change) {
    $reject(array_replace($base, $change), 422, 1, 'malformed legacy row identity');
}
$reject(array_replace($base, ['ID'=>'102']), 409, 1, 'row belongs to another inscription');
$reject(array_replace($base, ['IDPAG'=>'202']), 409, 1, 'row belongs to another payment');
$reject(array_replace($base, ['TIPUS_DESC'=>'3']), 409, 1, 'non-USOC classification');
$reject(array_replace($base, ['VALID_DESC'=>'0']), 409, 1, 'not yet validated');
echo "UC019 entity legacy identity: {$pass} PASS / 0 FAIL\n";

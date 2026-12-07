<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyUsocSnapshotRepository;
use Prisma\Sif\Service\UsocIntentSnapshotValidator;

final class Uc019EntityQuotePdo extends PDO
{
    public array $queries = [];
    public function __construct(
        public string $model = 'ENTITY_FINANCING',
        public ?array $quote = null,
        public int $validDesc = 1,
        public bool $missingQuoteTable = false
    ) {}
    public function prepare(string $sql, array $options = []): PDOStatement|false
    {
        if (!str_starts_with($sql, 'SELECT ') || str_contains($sql, 'UPDATE ')
            || str_contains($sql, 'INSERT ') || str_contains($sql, 'DELETE ')) {
            throw new RuntimeException('Entity quote reader attempted a write');
        }
        $this->queries[] = $sql;
        if (str_contains($sql, 'USOC_PAYMENT_MODEL')) {
            return new Uc019EntityQuoteStmt([[
                'USOC_PAYMENT_MODEL' => $this->model,
                'ENTITAT' => $this->model === 'ENTITY_FINANCING' ? 'USOC' : '',
            ]]);
        }
        if (str_contains($sql, 'usoc_enrollment_contract_quote')) {
            if ($this->missingQuoteTable) {
                throw new PDOException('Missing WEB contract table');
            }
            return new Uc019EntityQuoteStmt($this->quote === null ? [] : [$this->quote]);
        }
        if (str_contains($sql, 'FROM inscripcions')) {
            return new Uc019EntityQuoteStmt([[
                'ID' => 101, 'IDPAG' => 201,
                'ANY' => 2026, 'MES' => '10', 'CURS' => 'EX',
                'NOM' => 'Alumne', 'COGNOMS' => 'Prova', 'DNI' => '12345678Z',
                'TIPUS_DESC' => 4, 'VALID_DESC' => $this->validDesc,
                'A_PAGAR' => '10.00',
            ]]);
        }
        if (str_contains($sql, 'FROM curs')) {
            return new Uc019EntityQuoteStmt([[
                'ID_PREU' => 10, 'NOM_CURS' => 'Curs de prova USOC',
                'DATAI' => '2026-11-01', 'DATAF' => '2026-12-01', 'HORES' => 20,
            ]]);
        }
        throw new RuntimeException('Unexpected SQL in entity quote proof');
    }
}
final class Uc019EntityQuoteStmt extends PDOStatement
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

$quote = [
    'ID_INSC' => 101, 'IDPAG' => 201, 'ID_PREU' => 10, 'COURSE_YEAR' => 2026,
    'COURSE_MONTH' => '10', 'COURSE_CODE' => 'EX',
    'CONTRACT_REF' => 'TEST-USOC-2026', 'APPROVAL_REF' => 'APPROVED-TEST',
    'APPROVED_BY' => 'WEB-SECRETARIA',
    'APPROVED_AT' => (new DateTimeImmutable('-1 day', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
    'VALID_UNTIL' => (new DateTimeImmutable('+1 year', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
    'BASE_AMOUNT' => '100.00', 'DISCOUNT_AMOUNT' => '20.00',
    'CONTRACT_AMOUNT' => '80.00', 'STUDENT_AMOUNT' => '10.00',
    'ENTITY_AMOUNT' => '70.00', 'REVOKED_QUOTE_ID' => null,
];
$pass = 0;
$equal = static function (mixed $expected, mixed $actual, string $name) use (&$pass): void {
    if ($expected !== $actual) {
        throw new RuntimeException($name . ': expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
    ++$pass;
};
$reject = static function (callable $action, int $status) use (&$pass): void {
    try {
        $action();
    } catch (SifException $exception) {
        if ($exception->getCode() !== $status) {
            throw new RuntimeException('Expected ' . $status . ', got ' . $exception->getCode());
        }
        ++$pass;
        return;
    }
    throw new RuntimeException('Invalid USOC entity invoice input was accepted');
};
$reader = new LegacyUsocSnapshotRepository();
$db = new Uc019EntityQuotePdo(quote: $quote);
$snapshot = $reader->loadByIdpag($db, 201, '10.00', '70.00', 101);
$equal('ENTITY_FINANCING', $snapshot['inscription']['USOC_PAYMENT_MODEL'], 'entity only');
foreach ([
    'base_amount' => '100.00', 'discount_amount' => '20.00',
    'contract_amount' => '80.00', 'student_amount' => '10.00',
    'entity_amount' => '70.00', 'contract_ref' => 'TEST-USOC-2026',
    'approval_ref' => 'APPROVED-TEST',
] as $field => $expected) {
    $equal($expected, $snapshot['usoc'][$field], $field);
}
(new UsocIntentSnapshotValidator())->validateFrozenForEmission($snapshot);
++$pass;
$equal(true, count($db->queries) === 4, 'four bounded WEB read queries');

$reject(static fn () => $reader->loadByIdpag(
    new Uc019EntityQuotePdo(quote: $quote), 201, '10.00', '90.00', 101
), 409);
$reject(static fn () => $reader->loadByIdpag(
    new Uc019EntityQuotePdo(model: 'AFFILIATE_DISCOUNT', quote: $quote),
    201, '10.00', '70.00', 101
), 409);
$reject(static fn () => $reader->loadByIdpag(
    new Uc019EntityQuotePdo(quote: $quote, validDesc: 0),
    201, '10.00', '70.00', 101
), 409);
$reject(static fn () => $reader->loadByIdpag(
    new Uc019EntityQuotePdo(quote: null),
    201, '10.00', '70.00', 101
), 409);
$reject(static fn () => $reader->loadByIdpag(
    new Uc019EntityQuotePdo(quote: $quote, missingQuoteTable: true),
    201, '10.00', '70.00', 101
), 409);
$reject(static fn () => $reader->loadByIdpag(
    new Uc019EntityQuotePdo(quote: $quote), 201, '10.001', '70.00', 101
), 422);
echo "UC019 entity approved quote: {$pass} PASS / 0 FAIL\n";

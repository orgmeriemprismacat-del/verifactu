<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocApprovedContractQuoteReader;

final class Uc019QuoteFakePdo extends PDO
{
    public array $sql = [];
    public array $arguments = [];
    public function __construct(public array $rows, public bool $missingTable = false) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql[] = $query;
        if ($this->missingTable) {
            throw new PDOException('Table usoc_enrollment_contract_quote is missing');
        }
        if (!str_starts_with($query, 'SELECT ') || str_contains($query, 'INSERT ')
            || str_contains($query, 'UPDATE ') || str_contains($query, 'DELETE ')) {
            throw new RuntimeException('Quote reader executed a non-SELECT');
        }
        return new Uc019QuoteFakeStmt($this);
    }
}
final class Uc019QuoteFakeStmt extends PDOStatement
{
    public function __construct(private Uc019QuoteFakePdo $db) {}
    public function execute(?array $params = null): bool
    {
        $this->db->arguments[] = $params;
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->db->rows;
    }
}

$pass = 0;
$equal = static function (mixed $expected, mixed $actual, string $name) use (&$pass): void {
    if ($expected !== $actual) {
        throw new RuntimeException($name . ': unexpected value ' . var_export($actual, true));
    }
    ++$pass;
};
$reject = static function (callable $action, string $name) use (&$pass): void {
    try {
        $action();
    } catch (SifException $exception) {
        if ($exception->getCode() !== 409) {
            throw new RuntimeException($name . ': expected 409, got ' . $exception->getCode());
        }
        ++$pass;
        return;
    }
    throw new RuntimeException($name . ': failed to reject');
};

$insc = [
    'ID' => 101, 'IDPAG' => 201, 'ANY' => 2026,
    'MES' => '10', 'CURS' => 'CURS-1',
    'TIPUS_DESC' => 4, 'VALID_DESC' => 1,
    'USOC_PAYMENT_MODEL' => 'ENTITY_FINANCING',
];
$course = ['ID_PREU' => 42];
$row = [
    'ID_INSC' => 101, 'IDPAG' => 201, 'ID_PREU' => 42, 'COURSE_YEAR' => 2026,
    'COURSE_MONTH' => '10', 'COURSE_CODE' => 'CURS-1',
    'CONTRACT_REF' => 'CONVENI-USOC-2026', 'APPROVAL_REF' => 'ACTA-USOC-2026',
    'APPROVED_BY' => 'SECRETARIA-TEST',
    'APPROVED_AT' => (new DateTimeImmutable('-1 day', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
    'VALID_UNTIL' => (new DateTimeImmutable('+1 year', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
    'BASE_AMOUNT' => '100.00', 'DISCOUNT_AMOUNT' => '20.00',
    'CONTRACT_AMOUNT' => '80.00',
    'STUDENT_AMOUNT' => '10.00', 'ENTITY_AMOUNT' => '70.00',
    'REVOKED_QUOTE_ID' => null,
];
$reader = new UsocApprovedContractQuoteReader();
$db = new Uc019QuoteFakePdo([$row]);
$terms = $reader->load($db, $insc, $course);
foreach ([
    'source' => 'WEB_USOC_CONTRACT',
    'contract_ref' => 'CONVENI-USOC-2026',
    'approval_ref' => 'ACTA-USOC-2026',
    'price_id' => 42,
    'base_amount' => '100.00',
    'discount_amount' => '20.00',
    'contract_amount' => '80.00',
    'student_amount' => '10.00',
    'entity_amount' => '70.00',
] as $field => $expected) {
    $equal($expected, $terms[$field], $field);
}
$equal([[101, 201, 42]], $db->arguments, 'exact query arguments');
$equal(true, str_contains($db->sql[0], 'usoc_enrollment_quote_revocation'), 'revocation join');
$equal(1, count($db->sql), 'one SELECT-only read');

foreach ([
    ['ID_INSC' => 999],
    ['IDPAG' => 999],
    ['ID_PREU' => 999],
    ['COURSE_YEAR' => 2025],
    ['COURSE_MONTH' => '09'],
    ['COURSE_CODE' => 'OTHER'],
    ['CONTRACT_REF' => ''],
    ['APPROVAL_REF' => ''],
    ['REVOKED_QUOTE_ID' => 1],
    ['APPROVED_AT' => (new DateTimeImmutable('+1 day', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u')],
    ['VALID_UNTIL' => (new DateTimeImmutable('-1 day', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u')],
    ['DISCOUNT_AMOUNT' => '21.00'],
    ['CONTRACT_AMOUNT' => '81.00'],
    ['STUDENT_AMOUNT' => '11.00'],
    ['ENTITY_AMOUNT' => '90.00'],
] as $change) {
    $bad = array_replace($row, $change);
    $reject(static fn () => $reader->load(new Uc019QuoteFakePdo([$bad]), $insc, $course), 'modified quote');
}
$reject(static fn () => $reader->load(new Uc019QuoteFakePdo([]), $insc, $course), 'missing row');
$reject(static fn () => $reader->load(new Uc019QuoteFakePdo([$row, $row]), $insc, $course), 'ambiguous rows');
$reject(static fn () => $reader->load(new Uc019QuoteFakePdo([], true), $insc, $course), 'missing migration');
$affiliate = $insc;
$affiliate['USOC_PAYMENT_MODEL'] = 'AFFILIATE_DISCOUNT';
$reject(static fn () => $reader->load(new Uc019QuoteFakePdo([$row]), $affiliate, $course), 'affiliate cannot finance');

echo "UC019 WEB approved quote: {$pass} PASS / 0 FAIL\n";

<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocCommercialStager;

final class Uc019StageNoSqlPdo extends PDO
{
    public int $sqlAttempts = 0;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->sqlAttempts;
        throw new RuntimeException('REACHED_SQL_AFTER_QUOTE_VALIDATION');
    }
}
$pass = 0;
$rejectBeforeSql = static function (callable $action, Uc019StageNoSqlPdo $db, string $label) use (&$pass): void {
    try {
        $action();
    } catch (SifException $exception) {
        if ($exception->getCode() !== 409 || $db->sqlAttempts !== 0) {
            throw new RuntimeException($label . ': guard ran after SQL or returned wrong code');
        }
        ++$pass;
        return;
    }
    throw new RuntimeException($label . ': invalid contract reached staging SQL');
};

$quote = [
    'base_amount' => '100.00', 'discount_amount' => '20.00',
    'contract_amount' => '80.00', 'student_amount' => '10.00',
    'entity_amount' => '70.00', 'price_id' => 10,
    'contract_ref' => 'USOC-TEST-2026', 'approval_ref' => 'APPROVAL-TEST-2026',
];
$snapshot = [
    'inscription' => [
        'ID' => 101, 'IDPAG' => 201, 'TIPUS_DESC' => 4, 'VALID_DESC' => 1,
        'ANY' => 2026, 'MES' => '10', 'CURS' => 'EX',
        'NOM' => 'Persona', 'COGNOMS' => 'Exemple', 'DNI' => '12345678Z',
    ],
    'course' => ['ID_PREU' => 10, 'NOM_CURS' => 'Curs personalitzat'],
    'payment' => ['idpag' => 201, 'amount' => '10.00'],
    'usoc' => $quote,
];
$student = [
    'billing' => ['name' => 'Persona Exemple', 'nif' => '12345678Z'],
    'totals' => ['import_base' => '10.00', 'discount' => '0.00', 'total' => '10.00'],
    'lines' => [['source_type' => 'INSCRIPCIO', 'source_id' => 101, 'total' => '10.00']],
];
$entity = [
    'billing' => ['name' => 'USOC', 'nif' => 'G00000000'],
    'totals' => ['import_base' => '70.00', 'discount' => '0.00', 'total' => '70.00'],
    'lines' => [['source_type' => 'INSCRIPCIO', 'source_id' => 101, 'total' => '70.00']],
];
$entityInput = [
    'idpag' => 201,
    'student_invoice_uuid' => '11111111-2222-4333-8444-555555555555',
];
$stager = new UsocCommercialStager(new UuidGenerator());
foreach ([
    ['discount_amount' => '0.00'], ['discount_amount' => '19.00'],
    ['contract_amount' => '90.00'], ['entity_amount' => '90.00'],
    ['student_amount' => '11.00'], ['price_id' => 11],
    ['contract_ref' => ''], ['approval_ref' => ''],
] as $badQuote) {
    $altered = $snapshot;
    $altered['usoc'] = array_replace($quote, $badQuote);
    $db = new Uc019StageNoSqlPdo();
    $rejectBeforeSql(static fn () => $stager->stageStudent($db, $altered, $student), $db, 'student quote mismatch');
    $db = new Uc019StageNoSqlPdo();
    $rejectBeforeSql(static fn () => $stager->stageEntity($db, $altered, $entity, $entityInput), $db, 'entity quote mismatch');
}
$badStudent = $student;
$badStudent['totals']['total'] = '11.00';
$db = new Uc019StageNoSqlPdo();
$rejectBeforeSql(static fn () => $stager->stageStudent($db, $snapshot, $badStudent), $db, 'overbilled student');
$badEntity = $entity;
$badEntity['totals']['total'] = '90.00';
$db = new Uc019StageNoSqlPdo();
$rejectBeforeSql(static fn () => $stager->stageEntity($db, $snapshot, $badEntity, $entityInput), $db, 'overbilled entity');

foreach ([
    static fn ($db) => $stager->stageStudent($db, $snapshot, $student),
    static fn ($db) => $stager->stageEntity($db, $snapshot, $entity, $entityInput),
] as $valid) {
    $db = new Uc019StageNoSqlPdo();
    try {
        $valid($db);
        throw new RuntimeException('Valid quote must reach mocked SQL boundary');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'REACHED_SQL_AFTER_QUOTE_VALIDATION'
            || $db->sqlAttempts !== 1) {
            throw $exception;
        }
        ++$pass;
    }
}
echo "UC019 staging quote guards: {$pass} PASS / 0 FAIL\n";

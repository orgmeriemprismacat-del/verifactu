<?php

declare(strict_types=1);

// UC-020 AP: verify the executable tariff-ID boundary without MySQL, TPV or AEAT.
require_once __DIR__ . '/../src/Exception/SifException.php';
require_once __DIR__ . '/../src/Service/LegacyPrismaStudentPriceSnapshotResolver.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\LegacyPrismaStudentPriceSnapshotResolver;

final class Uc020TariffIdDb extends PDO
{
    public int $prepares = 0;
    public array $statements = [];

    public function __construct(private array $responses = []) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->prepares;
        if ($this->responses === []) {
            throw new LogicException('An invalid tariff identifier reached SQL');
        }
        return $this->statements[] = new Uc020TariffIdStmt(array_shift($this->responses));
    }
}

final class Uc020TariffIdStmt extends PDOStatement
{
    public array $bindings = [];
    public function __construct(private array $rows) {}
    public function execute(?array $params = null): bool
    {
        $this->bindings = $params ?? [];
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array|false
    {
        return $this->rows;
    }
}

function uc020TariffContext(mixed $idPreu, bool $deniedUsoc = false): array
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
        'course' => ['ID_PREU' => $idPreu, 'HORES' => 30, 'NOM_CURS' => 'Curs de prova'],
    ];
}

function uc020Fails422(callable $callback): bool
{
    try {
        $callback();
        return false;
    } catch (Throwable $error) {
        return $error instanceof SifException && $error->getCode() === 422;
    }
}

$passed = 0;
$failed = 0;
function uc020TariffCheck(string $description, bool $okay): void
{
    global $passed, $failed;
    echo ($okay ? 'PASS ' : 'FAIL ') . $description . "\n";
    $okay ? ++$passed : ++$failed;
}

$resolver = new LegacyPrismaStudentPriceSnapshotResolver();
$method = new ReflectionMethod($resolver, 'positiveInt');
foreach ([
    'integer-id' => [5, 5],
    'decimal-id' => ['5', 5],
    'zero-prefix-id' => ['0005', 5],
    'maximum-int-id' => [(string) PHP_INT_MAX, PHP_INT_MAX],
    'maximum-with-leading-zeros' => ['000' . PHP_INT_MAX, PHP_INT_MAX],
] as $name => [$candidate, $expected]) {
    uc020TariffCheck($name, $method->invoke($resolver, $candidate, 'course.ID_PREU') === $expected);
}

foreach ([
    'zero-integer' => 0,
    'zero-text' => '0',
    'only-leading-zeros' => '0000',
    'negative-integer' => -1,
    'negative-text' => '-1',
    'positive-plus-prefix' => '+5',
    'decimal-number' => '5.0',
    'scientific-number' => '5e0',
    'empty' => '',
    'whitespace-only' => ' ',
    'one-above-PHP_INT_MAX' => '9223372036854775808',
    'one-above-with-leading-zeros' => '0009223372036854775808',
    'unsigned-64bit-max' => '18446744073709551615',
    'arbitrarily-large-decimal' => str_repeat('9', 60),
] as $name => $candidate) {
    uc020TariffCheck($name, uc020Fails422(static fn() => $method->invoke(
        $resolver, $candidate, 'course.ID_PREU'
    )));
}

foreach ([false, true] as $deniedUsoc) {
    $database = new Uc020TariffIdDb();
    uc020TariffCheck(($deniedUsoc ? 'denied-USOC' : 'standard-AP') . '-overflow-blocked-before-SQL',
        uc020Fails422(static fn() => $resolver->resolve(
            $database, uc020TariffContext('0009223372036854775808', $deniedUsoc)
        )) && $database->prepares === 0);
}

$database = new Uc020TariffIdDb([
    [['IMPORT' => '120.00']],
    [['PREU' => '90.00']],
]);
$resolved = $resolver->resolve($database, uc020TariffContext('0005'));
uc020TariffCheck('legacy-valid-zero-padded-tariff-still-works',
    $database->prepares === 2
    && $database->statements[0]->bindings[0] === 5
    && $database->statements[1]->bindings[0] === 5
    && ($resolved['gross_amount'] ?? '') === '120.00'
    && ($resolved['discount_amount'] ?? '') === '30.00'
    && ($resolved['net_amount'] ?? '') === '90.00'
    && ($resolved['price_source']['id_preu'] ?? 0) === 5);

printf("UC-020 historical tariff ID boundary: %d PASS / %d FAIL\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);

<?php

declare(strict_types=1);

// UC-020/AP + USOC: execute the actual owner denial offer without a database.
require_once __DIR__ . '/../src/Exception/SifException.php';
require_once __DIR__ . '/../src/Domain/DecimalAmount.php';
require_once __DIR__ . '/../src/Service/UsocSecretaryDenialOffer.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocSecretaryDenialOffer;

final class Uc020DenialStmt extends PDOStatement
{
    public array $params = [];
    public function __construct(private array $step) {}
    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? [];
        if (($this->step['execute_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_USOC_EXECUTE');
        }
        return !($this->step['execute_false'] ?? false);
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (($this->step['fetch_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_USOC_FETCH');
        }
        return $this->step['row'] ?? false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array|false
    {
        if (($this->step['fetch_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_USOC_FETCH_ALL');
        }
        if (($this->step['fetch_false'] ?? false) === true) {
            return false;
        }
        return $this->step['rows'] ?? [];
    }
    public function errorCode(): ?string
    {
        return array_key_exists('sqlstate', $this->step) ? $this->step['sqlstate'] : '00000';
    }
}

final class Uc020DenialDb extends PDO
{
    public int $prepares = 0;
    public array $statements = [];
    public array $queries = [];
    public function __construct(private array $steps) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        $this->prepares++;
        if ($this->steps === []) {
            throw new LogicException('Unexpected SQL in synthetic test');
        }
        $step = array_shift($this->steps);
        if (($step['prepare_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_USOC_PREPARE');
        }
        if (($step['prepare_false'] ?? false) === true) {
            return false;
        }
        return $this->statements[] = new Uc020DenialStmt($step);
    }
}

function uc020DenialRow(bool $accepted = false): array
{
    return [
        'ID' => 200, 'IDPAG' => 900, 'ANY' => 2026, 'MES' => '10', 'CURS' => 'ABC',
        'DNI' => 'DOCUMENT_SYNTHETIC', 'VALID_DESC' => $accepted ? 2 : 0,
        'TIPUS_DESC' => $accepted ? 1 : 4,
        'PAGAMENT' => '0.00', 'FACTURA_RELACIONADA' => null,
        'GENERAT' => 0, 'A_PAGAR' => $accepted ? '90.00' : '120.00',
        'USOC_PAYMENT_MODEL' => $accepted ? null : 'AFFILIATE_DISCOUNT',
        'ENTITAT' => null,
    ];
}

function uc020DenialOffer(): array
{
    return [
        'target_type' => 1, 'base_amount' => '120.00',
        'net_amount' => '90.00', 'discount_amount' => '30.00',
        'id_preu' => 5,
    ];
}

function uc020DenialSaved(): array
{
    return [
        'ID_INSC' => 200, 'IDPAG' => 900, 'COURSE_YEAR' => 2026,
        'COURSE_MONTH' => '10', 'COURSE_CODE' => 'ABC', 'TARGET_TYPE' => 1,
        'ORIGINAL_MODEL' => 'AFFILIATE_DISCOUNT', 'ID_PREU' => 5,
        'BASE_AMOUNT' => '120.00', 'NET_AMOUNT' => '90.00',
        'DISCOUNT_AMOUNT' => '30.00',
        'REQUEST_ID' => '123e4567-e89b-42d3-a456-426614174000',
    ];
}

function uc020DenialSteps(bool $eligible): array
{
    $steps = [
        ['rows' => [['ID_PREU' => 5, 'HORES' => 30]]],
        ['rows' => [['IMPORT' => '120.00']]],
        ['row' => $eligible ? ['ID' => 27] : false],
    ];
    if ($eligible) {
        $steps[] = ['rows' => [['PREU' => '90.00']]];
    }
    return $steps;
}

function uc020Denial503(callable $callback): bool
{
    try {
        $callback();
        return false;
    } catch (Throwable $e) {
        return $e instanceof SifException && $e->getCode() === 503
            && !str_contains($e->getMessage(), 'PRIVATE_USOC');
    }
}
function uc020DenialCode(callable $callback, int $code): bool
{
    try {
        $callback();
        return false;
    } catch (Throwable $e) {
        return $e instanceof SifException && $e->getCode() === $code;
    }
}

$passed = 0; $failed = 0;
function uc020DenialCheck(string $label, bool $okay): void
{
    global $passed, $failed;
    echo ($okay ? 'PASS ' : 'FAIL ') . $label . "\n";
    $okay ? ++$passed : ++$failed;
}

$service = new UsocSecretaryDenialOffer();
$empty = array_fill(0, 4, ['row' => false]);
$db = new Uc020DenialDb($empty);
$service->assertNoSifEffects($db, 200, 900);
uc020DenialCheck('no-effects-four-queries', $db->prepares === 4);
foreach (['prepare_false', 'prepare_throw', 'execute_false', 'execute_throw', 'fetch_throw'] as $mode) {
    for ($i = 0; $i < 4; $i++) {
        $steps = $empty;
        $steps[$i] = [$mode => true];
        $db = new Uc020DenialDb($steps);
        uc020DenialCheck('SIF-effects-' . $i . '-' . $mode . '-503',
            uc020Denial503(static fn() => $service->assertNoSifEffects($db, 200, 900))
            && $db->prepares === $i + 1);
    }
}
for ($i = 0; $i < 4; $i++) {
    $steps = $empty;
    $steps[$i] = ['row' => ['UUID_PAYMENT' => 'synthetic-effect']];
    $db = new Uc020DenialDb($steps);
    uc020DenialCheck('real-SIF-effect-' . $i . '-409',
        uc020DenialCode(static fn() => $service->assertNoSifEffects($db, 200, 900), 409)
        && $db->prepares === $i + 1);
}
foreach ([0, -1] as $bad) {
    $db = new Uc020DenialDb([]);
    uc020DenialCheck('invalid-financial-scope-' . $bad . '-422',
        uc020DenialCode(static fn() => $service->assertNoSifEffects($db, $bad, 900), 422)
        && $db->prepares === 0);
}

foreach ([false, true] as $eligible) {
    $db = new Uc020DenialDb(uc020DenialSteps($eligible));
    $offer = $service->prepare($db, uc020DenialRow());
    uc020DenialCheck($eligible ? 'correct-AP-offer' : 'correct-ordinary-offer',
        ($offer['target_type'] ?? -1) === ($eligible ? 1 : 0)
        && ($offer['net_amount'] ?? '') === ($eligible ? '90.00' : '120.00')
        && $db->prepares === ($eligible ? 4 : 3));
}
foreach (['prepare_false', 'prepare_throw', 'execute_false', 'execute_throw', 'fetch_false', 'fetch_throw'] as $mode) {
    foreach ([0, 1, 3] as $stage) {
        $steps = uc020DenialSteps(true);
        $steps[$stage] = [$mode => true];
        $db = new Uc020DenialDb($steps);
        uc020DenialCheck('offer-prepare-stage-' . $stage . '-' . $mode . '-503',
            uc020Denial503(static fn() => $service->prepare($db, uc020DenialRow()))
            && $db->prepares === $stage + 1);
    }
}
foreach (['00000', '02000'] as $sqlstate) {
    $steps = $empty;
    $steps[0] = ['row' => false, 'sqlstate' => $sqlstate];
    $db = new Uc020DenialDb($steps);
    $good = true;
    try {
        $service->assertNoSifEffects($db, 200, 900);
    } catch (Throwable $error) {
        $good = false;
    }
    uc020DenialCheck('one-row-empty-is-legitimate-' . $sqlstate,
        $good && $db->prepares === 4);
}
$db = new Uc020DenialDb([['row' => false, 'sqlstate' => 'HY000']]);
uc020DenialCheck('one-row-error-state-503',
    uc020Denial503(static fn() => $service->assertNoSifEffects($db, 200, 900)));
$db = new Uc020DenialDb([['row' => false, 'sqlstate' => null]]);
uc020DenialCheck('one-row-unknown-state-503',
    uc020Denial503(static fn() => $service->assertNoSifEffects($db, 200, 900)));

$request = '123e4567-e89b-42d3-a456-426614174000';
foreach (['prepare_false', 'execute_false'] as $mode) {
    $db = new Uc020DenialDb([[$mode => true]]);
    uc020DenialCheck('offer-write-' . $mode . '-503',
        uc020Denial503(static fn() => $service->store($db, uc020DenialRow(), uc020DenialOffer(), $request)));
}
foreach (['prepare_throw', 'execute_throw'] as $mode) {
    $db = new Uc020DenialDb([[$mode => true]]);
    try {
        $service->store($db, uc020DenialRow(), uc020DenialOffer(), $request);
        $preserved = false;
    } catch (PDOException $error) {
        // Owning secretary transaction must receive PDOException and rollback.
        $preserved = true;
    }
    uc020DenialCheck('offer-write-exception-preserved-' . $mode, $preserved);
}
$db = new Uc020DenialDb([[]]);
$service->store($db, uc020DenialRow(), uc020DenialOffer(), $request);
uc020DenialCheck('offer-write-13-bindings', $db->prepares === 1
    && count($db->statements[0]->params) === 13);

foreach (['prepare_false', 'prepare_throw', 'execute_false', 'execute_throw', 'fetch_false', 'fetch_throw'] as $mode) {
    $db = new Uc020DenialDb([[$mode => true]]);
    uc020DenialCheck('offer-validate-' . $mode . '-503',
        uc020Denial503(static fn() => $service->validate($db, uc020DenialRow(true))));
}
$db = new Uc020DenialDb([['rows' => []]]);
uc020DenialCheck('offer-validate-legitimate-missing-is-409',
    uc020DenialCode(static fn() => $service->validate($db, uc020DenialRow(true)), 409));
$db = new Uc020DenialDb([['rows' => [uc020DenialSaved()]]]);
$validated = $service->validate($db, uc020DenialRow(true), $request);
uc020DenialCheck('validated-denied-AP-snapshot',
    $validated['net_amount'] === '90.00' && $validated['id_preu'] === 5);

printf("UC-020 USOC denial PDO: %d PASS / %d FAIL\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);

<?php

declare(strict_types=1);

/**
 * UC-020: distinguish a successful SELECT with no row from ambiguous PDO
 * fetch() failure. Pure offline probe: no MySQL, credentials or side effects.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DiscountValidationRepository;

final class Uc020SqlstateStmt extends PDOStatement
{
    public array $bound = [];

    public function __construct(
        private ?string $sqlState,
        private array|false $record = false,
        private bool $stateThrows = false
    ) {
    }

    public function execute(?array $params = null): bool
    {
        $this->bound = $params ?? [];
        return true;
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->record;
    }

    public function errorCode(): ?string
    {
        if ($this->stateThrows) {
            throw new PDOException('PRIVATE DRIVER MESSAGE');
        }
        return $this->sqlState;
    }
}

final class Uc020SqlstateDb extends PDO
{
    public array $sql = [];
    public Uc020SqlstateStmt $statement;

    public function __construct(?string $sqlState, array|false $record = false, bool $stateThrows = false)
    {
        $this->statement = new Uc020SqlstateStmt($sqlState, $record, $stateThrows);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql[] = $query;
        return $this->statement;
    }
}

function uc020StateCheck(bool $condition, string $name): void
{
    global $passed, $failed;
    echo ($condition ? 'PASS ' : 'FAIL ') . $name . "\n";
    $condition ? ++$passed : ++$failed;
}

function uc020StateThrows503(callable $callback): bool
{
    try {
        $callback();
    } catch (Throwable $error) {
        return $error instanceof SifException && $error->getCode() === 503
            && !str_contains($error->getMessage(), 'PRIVATE');
    }
    return false;
}

$passed = 0;
$failed = 0;
$repository = new DiscountValidationRepository();
foreach (['findByIdempotencyKey' => 'UC020|IDEM', 'findByUuid' => 'uuid-validation'] as $method => $key) {
    foreach (['00000', '02000'] as $state) {
        $db = new Uc020SqlstateDb($state);
        try {
            $legitimate = $repository->{$method}($db, $key) === null;
        } catch (Throwable $unexpected) {
            $legitimate = false;
        }
        uc020StateCheck($legitimate, "$method: legitimate no-row $state");
        uc020StateCheck($db->statement->bound === [$key], "$method: bound primary key $state");
    }
    foreach ([null, '', 'HY000', '23000'] as $state) {
        $db = new Uc020SqlstateDb($state);
        uc020StateCheck(uc020StateThrows503(fn() => $repository->{$method}($db, $key)),
            "$method: ambiguous SQLSTATE " . var_export($state, true) . ' -> 503');
    }
    $db = new Uc020SqlstateDb('00000', false, true);
    uc020StateCheck(uc020StateThrows503(fn() => $repository->{$method}($db, $key)),
        "$method: errorCode exception -> 503");
    $row = ['UUID_VALIDATION' => 'uuid-validation', 'STATUS' => 'VALIDATED'];
    $db = new Uc020SqlstateDb('00000', $row);
    uc020StateCheck($repository->{$method}($db, $key, true) === $row
        && str_ends_with($db->sql[0], ' FOR UPDATE'), "$method: valid locked result");
}

echo "UC-020 discount SQLSTATE boundary: $passed PASS / $failed FAIL\n";
exit($failed === 0 ? 0 : 1);

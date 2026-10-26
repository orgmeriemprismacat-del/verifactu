<?php

declare(strict_types=1);

// Offline UC-020 persistence dependency test. Real repository code, fake PDO.
// Reproduces silent and exceptional PDO results without creating a database.
require __DIR__ . '/../src/Exception/SifException.php';
require __DIR__ . '/../src/Repository/DiscountValidationRepository.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DiscountValidationRepository;

final class DiscountStmtDouble extends PDOStatement
{
    public array $params = [];

    public function __construct(private array $step)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? [];
        if (($this->step['execute_throw'] ?? false) === true) {
            throw new PDOException('private execute details');
        }
        return ($this->step['execute_false'] ?? false) !== true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0): mixed
    {
        if (($this->step['fetch_throw'] ?? false) === true) {
            throw new PDOException('private fetch details');
        }
        return $this->step['row'] ?? false;
    }

    public function errorCode(): ?string
    {
        return $this->step['sqlstate'] ?? '00000';
    }
}

final class DiscountPdoDouble extends PDO
{
    public array $statements = [];
    public array $queries = [];
    private int $position = 0;

    public function __construct(private array $steps)
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        if (!isset($this->steps[$this->position])) {
            throw new LogicException('Test exceeded expected number of database reads/writes');
        }
        $step = $this->steps[$this->position++];
        if (($step['prepare_throw'] ?? false) === true) {
            throw new PDOException('private prepare details');
        }
        if (($step['prepare_false'] ?? false) === true) {
            return false;
        }
        return $this->statements[] = new DiscountStmtDouble($step);
    }
}

function discountFixture(): array
{
    return [
        'uuid_validation' => 'validation-uuid', 'uuid_operation' => 'commercial-uuid',
        'discount_type' => 'ALUMNE_PRISMA', 'subject_party_key' => 'student:key',
        'status' => 'VALIDATED', 'rule_version' => 'ALUMNE_PRISMA_WEB_LEGACY_V2',
        'rule_snapshot_json' => '{}', 'evidence_storage_ref' => null,
        'evidence_hash' => null, 'requested_at' => '2026-10-18 20:00:00',
        'validated_at' => '2026-10-18 20:00:00',
        'validated_by' => 'PrismaStudentDiscountPolicy',
        'rejection_reason' => null, 'result_discount_amount' => '30.00',
        'future_entitlement_ref' => null, 'idempotency_key' => 'UC020|TEST',
    ];
}

function expect503(callable $action): bool
{
    try {
        $action();
        return false;
    } catch (Throwable $e) {
        return $e instanceof SifException && $e->getCode() === 503
            && !str_contains($e->getMessage(), 'private');
    }
}

$passed = 0;
$failed = 0;
function verify(string $name, bool $actual): void
{
    global $passed, $failed;
    echo ($actual ? 'PASS ' : 'FAIL ') . $name . "\n";
    $actual ? ++$passed : ++$failed;
}

$repository = new DiscountValidationRepository();
$row = ['UUID_VALIDATION' => 'validation-uuid', 'STATUS' => 'VALIDATED'];
foreach (['findByIdempotencyKey', 'findByUuid'] as $method) {
    $args = $method === 'findByUuid' ? ['validation-uuid'] : ['UC020|TEST'];
    foreach (['prepare_false', 'execute_false', 'prepare_throw', 'execute_throw', 'fetch_throw'] as $mode) {
        $db = new DiscountPdoDouble([[$mode => true]]);
        verify($method . '-' . $mode . '-503', expect503(
            fn() => $repository->{$method}($db, ...$args)
        ));
    }
    verify($method . '-sqlstate-error-503', expect503(
        fn() => $repository->{$method}(new DiscountPdoDouble([['row' => false, 'sqlstate' => 'HY000']]), ...$args)
    ));
    $db = new DiscountPdoDouble([['row' => $row]]);
    verify($method . '-success', $repository->{$method}($db, ...$args) === $row
        && $db->statements[0]->params === $args);
    $db = new DiscountPdoDouble([['row' => false]]);
    verify($method . '-empty', $repository->{$method}($db, ...$args) === null);
    $db = new DiscountPdoDouble([['row' => $row]]);
    $repository->{$method}($db, ...array_merge($args, [true]));
    verify($method . '-for-update', str_ends_with($db->queries[0], ' FOR UPDATE'));
}
foreach (['prepare_false', 'execute_false', 'prepare_throw', 'execute_throw'] as $mode) {
    verify('insert-' . $mode . '-503', expect503(
        fn() => $repository->insert(new DiscountPdoDouble([[$mode => true]]), discountFixture())
    ));
}
$db = new DiscountPdoDouble([[]]);
$insert = $repository->insert($db, discountFixture());
verify('insert-success-receipt', $insert['uuid_validation'] === 'validation-uuid'
    && $insert['uuid_operation'] === 'commercial-uuid' && $insert['status'] === 'VALIDATED');
verify('insert-bindings', count($db->statements[0]->params) === 16
    && $db->statements[0]->params[0] === 'validation-uuid'
    && $db->statements[0]->params[15] === 'UC020|TEST');

echo "UC-020 discount validation persistence: {$passed} PASS / {$failed} FAIL\n";
exit($failed > 0 ? 1 : 0);

<?php

declare(strict_types=1);

// UC-020/UC-016: exercise the real Redsys intent repository without MySQL.
// The PDO doubles force silent failures, unexpected SQLSTATE and duplicate keys.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class Uc020RedsysStmt extends PDOStatement
{
    public array $params = [];

    public function __construct(private array $options)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? [];
        if (($this->options['execute_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_EXECUTE');
        }
        if (($this->options['duplicate_throw'] ?? false) === true) {
            $exception = new PDOException('PRIVATE_DUPLICATE');
            $exception->errorInfo = ['23000', 1062, 'PRIVATE_DUPLICATE'];
            throw $exception;
        }
        if (($this->options['missing_retirement'] ?? false) === true) {
            $exception = new PDOException('PRIVATE_MISSING_RETIREMENT');
            $exception->errorInfo = ['42S02', 1146, 'PRIVATE_MISSING_RETIREMENT'];
            throw $exception;
        }
        return ($this->options['execute_false'] ?? false) !== true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (($this->options['fetch_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_FETCH');
        }
        return $this->options['row'] ?? false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array|false
    {
        if (($this->options['fetch_all_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_FETCH_ALL');
        }
        return $this->options['rows'] ?? [];
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if (($this->options['fetch_column_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_FETCH_COLUMN');
        }
        return $this->options['column'] ?? false;
    }

    public function rowCount(): int
    {
        if (($this->options['row_count_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_ROW_COUNT');
        }
        return $this->options['affected'] ?? 1;
    }

    public function errorCode(): ?string
    {
        if (($this->options['error_code_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_ERROR_CODE');
        }
        return array_key_exists('sqlstate', $this->options) ? $this->options['sqlstate'] : '00000';
    }
}

final class Uc020RedsysDb extends PDO
{
    public array $queries = [];
    public array $stmts = [];
    private int $i = 0;

    public function __construct(private array $steps)
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        if (!array_key_exists($this->i, $this->steps)) {
            throw new LogicException('Unexpected additional Redsys SQL');
        }
        $step = $this->steps[$this->i++];
        if (($step['prepare_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_PREPARE');
        }
        if (($step['prepare_false'] ?? false) === true) {
            return false;
        }
        return $this->stmts[] = new Uc020RedsysStmt($step);
    }
}

function uc020RedsysCatch(callable $call, int $status): bool
{
    try {
        $call();
        return false;
    } catch (Throwable $e) {
        return $e instanceof SifException && $e->getCode() === $status
            && !str_contains($e->getMessage(), 'PRIVATE');
    }
}

$pass = $fail = 0;
function uc020RedsysCheck(string $title, bool $yes): void
{
    global $pass, $fail;
    echo ($yes ? 'PASS ' : 'FAIL ') . $title . PHP_EOL;
    $yes ? ++$pass : ++$fail;
}

$repo = new RedsysPaymentIntentRepository();
foreach (['findByDsOrder' => '20261020XA', 'findByUuid' => 'a-valid-uuid'] as $method => $key) {
    foreach (['prepare_false', 'prepare_throw', 'execute_false', 'execute_throw',
        'fetch_throw', 'error_code_throw'] as $fault) {
        $db = new Uc020RedsysDb([[$fault => true]]);
        uc020RedsysCheck($method . '/' . $fault . '-503', uc020RedsysCatch(
            fn() => $repo->{$method}($db, $key), 503));
    }
    foreach (['00000', '02000'] as $state) {
        $db = new Uc020RedsysDb([['row' => false, 'sqlstate' => $state]]);
        uc020RedsysCheck($method . '/no-row-' . $state,
            $repo->{$method}($db, $key) === null);
    }
    foreach ([null, '', 'HY000', '23000'] as $state) {
        $db = new Uc020RedsysDb([['row' => false, 'sqlstate' => $state]]);
        uc020RedsysCheck($method . '/bad-sqlstate-' . var_export($state, true),
            uc020RedsysCatch(fn() => $repo->{$method}($db, $key), 503));
    }
    $saved = ['UUID_INTENT' => 'saved-intent', 'DS_ORDER' => '20261020XA'];
    $db = new Uc020RedsysDb([['row' => $saved]]);
    uc020RedsysCheck($method . '/locked-row-params',
        $repo->{$method}($db, $key, true) === $saved
        && str_ends_with($db->queries[0], ' FOR UPDATE')
        && $db->stmts[0]->params === [$key]);
}

foreach (['findUnnotifiedBySource','findUnnotifiedByIdpag'] as $method) {
    $args = $method === 'findUnnotifiedBySource'
        ? ['CURS', '41', false, 700, true] : ['CURS', 700, false, true];
    foreach (['prepare_false', 'prepare_throw', 'execute_false', 'execute_throw',
        'fetch_all_throw'] as $fault) {
        $db = new Uc020RedsysDb([[$fault => true]]);
        uc020RedsysCheck($method . '/' . $fault . '-503', uc020RedsysCatch(
            fn() => $repo->{$method}($db, ...$args), 503));
    }
    $db = new Uc020RedsysDb([['rows' => false]]);
    uc020RedsysCheck($method . '/fetch-all-false-503', uc020RedsysCatch(
        fn() => $repo->{$method}($db, ...$args), 503));
    $db = new Uc020RedsysDb([['rows' => []]]);
    uc020RedsysCheck($method . '/valid-empty-with-lock',
        $repo->{$method}($db, ...$args) === []
        && str_ends_with($db->queries[0], ' FOR UPDATE')
        && str_contains($db->queries[0], 'LIMIT 2'));
    $rows = [['UUID_INTENT' => 'intent-1', 'IDPAG' => 700]];
    $db = new Uc020RedsysDb([['rows' => $rows]]);
    uc020RedsysCheck($method . '/valid-results', $repo->{$method}($db, ...$args) === $rows);
}

$rows = [['UUID_INTENT' => 'unnotified-intent']];
$db = new Uc020RedsysDb([['missing_retirement' => true], ['rows' => $rows]]);
uc020RedsysCheck('retirement-missing-table-retains-original-block',
    $repo->findUnnotifiedBySource($db, 'CURS', '41', true, 700, true) === $rows
    && count($db->queries) === 2
    && str_contains($db->queries[0], 'redsys_verified_intent_retirement')
    && !str_contains($db->queries[1], 'redsys_verified_intent_retirement'));
$db = new Uc020RedsysDb([['missing_retirement' => true]]);
uc020RedsysCheck('retirement-off-does-not-swallow-missing-table',
    uc020RedsysCatch(fn() => $repo->findUnnotifiedBySource($db, 'CURS', '41', false), 503));

foreach (['prepare_false', 'execute_false', 'prepare_throw', 'execute_throw',
    'fetch_column_throw', 'error_code_throw'] as $fault) {
    $db = new Uc020RedsysDb([[$fault => true]]);
    uc020RedsysCheck('hasValidated/' . $fault . '-503', uc020RedsysCatch(
        fn() => $repo->hasValidatedNotificationForSource($db, 'CURS', '41'), 503));
}
foreach (['00000', '02000'] as $state) {
    $db = new Uc020RedsysDb([['column' => false, 'sqlstate' => $state]]);
    uc020RedsysCheck('hasValidated/valid-empty-' . $state,
        $repo->hasValidatedNotificationForSource($db, 'CURS', '41') === false);
}
foreach ([null, 'HY000'] as $state) {
    $db = new Uc020RedsysDb([['column' => false, 'sqlstate' => $state]]);
    uc020RedsysCheck('hasValidated/unknown-' . var_export($state,true),
        uc020RedsysCatch(fn() => $repo->hasValidatedNotificationForSource($db, 'CURS', '41'), 503));
}
$db = new Uc020RedsysDb([['column' => 1]]);
uc020RedsysCheck('hasValidated/positive',
    $repo->hasValidatedNotificationForSource($db, 'CURS', '41') === true);

foreach (['prepare_false', 'execute_false', 'prepare_throw', 'execute_throw',
    'row_count_throw'] as $fault) {
    $db = new Uc020RedsysDb([[$fault => true]]);
    uc020RedsysCheck('markReview/' . $fault . '-503', uc020RedsysCatch(
        fn() => $repo->markReviewByDsOrder($db, '20261020XA'), 503));
}
$db = new Uc020RedsysDb([['affected' => -1]]);
uc020RedsysCheck('markReview/negative-affected-503',
    uc020RedsysCatch(fn() => $repo->markReviewByDsOrder($db, '20261020XA'), 503));
foreach ([0,1] as $affected) {
    $db = new Uc020RedsysDb([['affected' => $affected]]);
    $repo->markReviewByDsOrder($db, '20261020XA');
    uc020RedsysCheck('markReview/legitimate-' . $affected, $db->stmts[0]->params === ['20261020XA']);
}
$db = new Uc020RedsysDb([['affected' => 2]]);
try {
    $repo->markReviewByDsOrder($db, '20261020XA');
    uc020RedsysCheck('markReview/multiple-rows-blocked', false);
} catch (RuntimeException $e) {
    uc020RedsysCheck('markReview/multiple-rows-blocked',
        $e->getCode() === 0 && str_contains($e->getMessage(), 'Multiple Redsys intents'));
}

$intent = [
    'uuid_intent' => 'uuid-1', 'ds_order' => '20261020XA', 'idpag' => 700,
    'source_type' => 'CURS', 'source_id' => '41', 'expected_amount' => '90.00',
    'currency' => 'EUR', 'terminal' => '001', 'snapshot_json' => '{}',
    'status' => 'PENDING', 'created_by' => 'uc020', 'expires_at' => null,
];
foreach (['prepare_false','execute_false'] as $fault) {
    $db = new Uc020RedsysDb([[$fault => true]]);
    uc020RedsysCheck('insert/' . $fault . '-503',
        uc020RedsysCatch(fn() => $repo->insert($db, $intent), 503));
}
foreach (['prepare_throw', 'execute_throw', 'duplicate_throw'] as $fault) {
    $db = new Uc020RedsysDb([[$fault => true]]);
    try {
        $repo->insert($db, $intent);
        uc020RedsysCheck('insert/' . $fault . '-propagates-PDO', false);
    } catch (PDOException $e) {
        uc020RedsysCheck('insert/' . $fault . '-propagates-PDO',
            $fault !== 'duplicate_throw' || ($e->errorInfo[0] ?? null) === '23000');
    }
}
$db = new Uc020RedsysDb([[]]);
$result = $repo->insert($db, $intent);
uc020RedsysCheck('insert/success-12-bindings',
    $result['uuid_intent'] === 'uuid-1'
    && $result['idempotency_reused'] === false
    && $db->stmts[0]->params === array_values($intent));

echo "UC-020 Redsys intent repository PDO: {$pass} PASS / {$fail} FAIL" . PHP_EOL;
exit($fail === 0 && $pass >= 65 ? 0 : 1);

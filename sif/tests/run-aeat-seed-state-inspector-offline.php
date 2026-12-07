<?php

declare(strict_types=1);

use Prisma\Sif\Database\FiscalSeedStateInspector;

require_once dirname(__DIR__) . '/src/Database/FiscalSeedStateInspector.php';

/** Native fake-PDO tests. Never opens a database or invokes the seed runner. */
final class SeedStateStatement extends PDOStatement
{
    public function __construct(private array $result) {}
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->result;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0): mixed
    {
        return $this->result;
    }
    public function fetchColumn(int $column = 0): mixed { return $this->result[$column] ?? false; }
}

final class SeedStateDatabase extends PDO
{
    public array $queries = [];
    public bool $fail = false;
    public mixed $isolation = 'REPEATABLE-READ';
    public array $engines = ['fiscal_chain_state' => 'InnoDB', 'factura_registres' => 'InnoDB'];
    public array $row = [
        'state_rows' => '1', 'root_rows' => '1', 'record_rows' => '2', 'distinct_orders' => '2',
        'first_order' => '1', 'last_order' => '2', 'state_is_initial' => '0', 'state_matches_tail' => '1',
    ];
    public function __construct() {}
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $this->queries[] = $query;
        if (!preg_match('/^\s*SELECT\b/i', $query)
            || preg_match('/FOR\s+UPDATE|GET_LOCK|INTO\s+OUTFILE/i', $query)) {
            throw new RuntimeException('Unexpected locking/mutating query');
        }
        if ($this->fail) throw new RuntimeException('secret-path-personal-data');
        if (str_contains($query, '@@SESSION.transaction_isolation')) return new SeedStateStatement([$this->isolation]);
        return new SeedStateStatement(str_contains($query, 'information_schema.TABLES')
            ? $this->engines : $this->row);
    }
    public function exec(string $statement): int|false { throw new RuntimeException('SQL write forbidden'); }
    public function beginTransaction(): bool { throw new RuntimeException('Transaction forbidden'); }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        throw new RuntimeException('Prepared write/lock forbidden');
    }
}

$tables = ['fiscal_chain_state', 'factura_registres'];
$columns = [
    'fiscal_chain_state' => ['ID', 'LAST_FISCAL_ORDER', 'LAST_HASH'],
    'factura_registres' => ['FISCAL_ORDER', 'HASH_FACT'],
];
$inspector = new FiscalSeedStateInspector();
$failed = 0;
$passed = 0;
$run = static function (string $name, callable $case) use (&$failed, &$passed): void {
    try {
        $case();
        ++$passed;
        echo "PASS {$name}\n";
    } catch (Throwable $e) {
        ++$failed;
        fwrite(STDERR, "FAIL {$name}: {$e->getMessage()}\n");
    }
};
$expect = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
};
$inspect = static fn (SeedStateDatabase $db): array => $inspector->inspect($db, $tables, $columns);

$run('existing fiscal state matches observed tail without claiming full integrity', static function () use ($inspect, $expect): void {
    $db = new SeedStateDatabase();
    $r = $inspect($db);
    $expect($r['status'] === 'EXISTING_STATE_MATCHES_TAIL', 'Existing state rejected');
    $expect($r['repair_authorized'] === false && $r['full_chain_integrity_verified'] === false, 'Unauthorized claim');
    $expect(count($db->queries) === 3, 'Expected engine/isolation metadata and one atomic data observation');
});
$run('empty chain requires initial 0/null state', static function () use ($inspect, $expect): void {
    $db = new SeedStateDatabase();
    $db->row = array_replace($db->row, ['record_rows' => 0, 'distinct_orders' => 0,
        'first_order' => null, 'last_order' => null, 'state_is_initial' => 1, 'state_matches_tail' => 0]);
    $expect($inspect($db)['status'] === 'INITIAL_STATE_PRESENT', 'Initial state rejected');
});
$run('missing state with existing records cannot authorize recreating 0/null', static function () use ($inspect, $expect): void {
    $db = new SeedStateDatabase();
    $db->row = array_replace($db->row, ['state_rows' => 0, 'root_rows' => 0, 'state_matches_tail' => 0]);
    $r = $inspect($db);
    $expect($r['status'] === 'STATE_REVIEW_REQUIRED' && !$r['repair_authorized'], 'Missing state passed');
});
foreach ([
    'tail disagreement' => ['state_matches_tail' => '0'],
    'extra state row' => ['state_rows' => '2'],
    'wrong singleton ID' => ['root_rows' => '0'],
    'fiscal order gap' => ['last_order' => '3'],
    'duplicate order' => ['distinct_orders' => '1'],
    'first fiscal order is not one' => ['first_order' => '2'],
] as $name => $delta) {
    $run($name, static function () use ($inspect, $expect, $delta): void {
        $db = new SeedStateDatabase();
        $db->row = array_replace($db->row, $delta);
        $expect($inspect($db)['status'] === 'STATE_REVIEW_REQUIRED', 'Invalid state accepted');
    });
}
foreach ([
    'malformed integer' => ['record_rows' => 'two'],
    'negative count' => ['state_rows' => -1],
    'integer overflow' => ['record_rows' => '99999999999999999999999999999'],
    'invalid boolean' => ['state_matches_tail' => '2'],
    'missing nonempty range' => ['last_order' => null],
] as $name => $delta) {
    $run($name, static function () use ($inspect, $expect, $delta): void {
        $db = new SeedStateDatabase();
        $db->row = array_replace($db->row, $delta);
        $r = $inspect($db);
        $expect($r['status'] === 'READ_UNAVAILABLE' && $r['checks'] === [], 'Malformed result trusted');
    });
}
$run('missing column prevents data access', static function () use ($inspector, $tables, $columns, $expect): void {
    $db = new SeedStateDatabase();
    $columns['factura_registres'] = ['FISCAL_ORDER'];
    $r = $inspector->inspect($db, $tables, $columns);
    $expect($r['status'] === 'PREREQUISITES_MISSING' && $db->queries === [], 'Queried invalid schema');
});
$run('nontransactional table cannot give a consistent observation', static function () use ($inspect, $expect): void {
    $db = new SeedStateDatabase();
    $db->engines['factura_registres'] = 'MyISAM';
    $expect($inspect($db)['status'] === 'ENGINE_REVIEW_REQUIRED' && count($db->queries) === 1, 'Wrong engine trusted');
});
$run('database error is redacted', static function () use ($inspect, $expect): void {
    $db = new SeedStateDatabase();
    $db->fail = true;
    $r = $inspect($db);
    $expect($r['status'] === 'READ_UNAVAILABLE' && !str_contains(json_encode($r), 'secret-path'), 'Error leaked');
});
$run('missing nullable result alias is not accepted as SQL null', static function () use ($inspect, $expect): void {
    $db = new SeedStateDatabase();
    $db->row = array_replace($db->row, ['record_rows' => 0, 'distinct_orders' => 0,
        'first_order' => null, 'last_order' => null, 'state_is_initial' => 1, 'state_matches_tail' => 0]);
    unset($db->row['first_order']);
    $expect($inspect($db)['status'] === 'READ_UNAVAILABLE', 'Missing alias passed');
});
$run('read uncommitted cannot claim a consistent observation', static function () use ($inspect, $expect): void {
    $db = new SeedStateDatabase();
    $db->isolation = 'READ-UNCOMMITTED';
    $expect($inspect($db)['status'] === 'ISOLATION_REVIEW_REQUIRED' && count($db->queries) === 2,
        'Unsafe isolation trusted');
});
$run('malformed engine values do not emit warnings', static function () use ($inspect, $expect): void {
    $db = new SeedStateDatabase();
    $db->engines['factura_registres'] = ['InnoDB'];
    set_error_handler(static function (): never { throw new RuntimeException('Unexpected warning'); });
    try {
        $expect($inspect($db)['status'] === 'ENGINE_REVIEW_REQUIRED', 'Malformed engine trusted');
    } finally { restore_error_handler(); }
});
$run('unrequested database values never enter report', static function () use ($inspect, $expect): void {
    $db = new SeedStateDatabase();
    $db->row['HASH_FACT'] = 'secret-hash';
    $db->row['PAYLOAD_JSON'] = 'personal-contact';
    $json = json_encode($inspect($db));
    $expect(!str_contains($json, 'secret-hash') && !str_contains($json, 'personal-contact'), 'Database data leaked');
});

echo "Fiscal seed state: {$passed} PASS, {$failed} FAIL (fake PDO; no MySQL or seed execution).\n";
exit($failed === 0 ? 0 : 1);

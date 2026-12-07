<?php

declare(strict_types=1);
require_once dirname(__DIR__) . '/SifAeatMenuDiscovery.php';

// No mysqli, credentials, network, schema creation or real menu data.
final class Uc009MenuConnectionDouble
{
    public array $queries = [];
    public int $disconnects = 0;
    public int $closes = 0;
    public int $connects = 0;
    public function __construct(public array $results, public string $fault = '', public int $faultQuery = 1) {}
    public function fails(string $stage): bool
    {
        return $this->fault === $stage && count($this->queries) === $this->faultQuery;
    }
    public function connectarBD(): void
    {
        ++$this->connects;
        if ($this->fault === 'connect') throw new RuntimeException('SYNTHETIC_PRIVATE_DSN_PASSWORD');
    }
    public function prepare(string $sql): object|false
    {
        $this->queries[] = ['sql' => $sql];
        if ($this->fails('driver_warning')) trigger_error('SYNTHETIC_PRIVATE_DSN_PASSWORD', E_USER_WARNING);
        if ($this->fails('prepare_throw')) throw new RuntimeException('SYNTHETIC_PRIVATE_DSN_PASSWORD');
        if ($this->fails('prepare_false')) return false;
        return new Uc009MenuStatementDouble($this, $this->results[count($this->queries) - 1] ?? []);
    }
    public function closeStmt(): void
    {
        ++$this->closes;
        if ($this->fails('close')) throw new RuntimeException('SYNTHETIC_PRIVATE_DSN_PASSWORD');
    }
    public function desconectarBD(): void
    {
        ++$this->disconnects;
        if ($this->fault === 'disconnect') throw new RuntimeException('SYNTHETIC_PRIVATE_DSN_PASSWORD');
    }
}
final class Uc009MenuStatementDouble
{
    private array $bindings = [];
    private int $position = 0;
    public int $num_rows = 0;
    public function __construct(private Uc009MenuConnectionDouble $connection, private array $rows) {}
    public function bind_param(string $types, mixed &...$values): bool
    {
        $index = count($this->connection->queries) - 1;
        $this->connection->queries[$index]['types'] = $types;
        $this->connection->queries[$index]['parameters'] = $values;
        return !$this->connection->fails('bind_param');
    }
    public function execute(): bool { return !$this->connection->fails('execute'); }
    public function store_result(): bool
    {
        $this->num_rows = count($this->rows);
        if ($this->connection->fails('count_over')) ++$this->num_rows;
        if ($this->connection->fails('count_under')) --$this->num_rows;
        return !$this->connection->fails('store_result');
    }
    public function bind_result(mixed &...$values): bool
    {
        $this->bindings = &$values;
        return !$this->connection->fails('bind_result');
    }
    public function fetch(): ?bool
    {
        if ($this->connection->fails('fetch_throw')) throw new RuntimeException('SYNTHETIC_PRIVATE_DSN_PASSWORD');
        if ($this->connection->fails('fetch_false')) return false;
        if ($this->connection->fails('fetch_null')) return null;
        if (!isset($this->rows[$this->position])) return null;
        foreach ($this->rows[$this->position++] as $index => $value) {
            $this->bindings[$index] = $value;
        }
        return true;
    }
}

$checks = 0;
$scenarios = 0;
function check(bool $condition, string $message): void
{
    global $checks;
    ++$checks;
    if (!$condition) throw new RuntimeException($message);
}
$row = [7, 'receipt_long', 'Registres AEAT', 2, '/sif-registres-aeat.php', 3, 'FINANCE,READ', 9];
foreach ([0, 1, 2] as $count) {
    ++$scenarios;
    $connection = new Uc009MenuConnectionDouble([array_fill(0, $count, $row), [$row]]);
    $result = SifAeatMenuDiscovery::inspect($connection);
    check($result['discovery_complete'] === true, 'Successful discovery must be explicit');
    check($result['menu_entry_unique'] === ($count === 1), 'Menu uniqueness');
    check($result['ready_to_activate'] === false, 'Discovery must never activate the panel');
    check($result['ok'] === ($count <= 1), 'Keep historical discovery meaning, not runtime readiness');
    check($result['existing_target_count'] === $count, 'Exact target count');
    check($result['candidate_count'] === 1, 'Candidate count');
    check($result['status'] === [0 => 'CONFIRM_PARENT_ROLES_ORDER_BEFORE_INSERT',
        1 => 'ALREADY_PRESENT', 2 => 'DUPLICATE_TARGET_URL'][$count], 'Explicit menu status');
    check(SifAeatMenuDiscovery::exitCode($result) === ($count === 1 ? 0 : 2), 'Missing/duplicate exit 2');
    check(count($connection->queries) === 2 && $connection->closes === 2, 'Two completed read statements');
    check($connection->disconnects === 1 && $connection->connects === 1, 'Owned connection lifecycle');
    check($connection->queries[0]['parameters'] === ['/sif-registres-aeat.php'], 'Exact target is bound');
    check($connection->queries[1]['parameters'] === ['%Factur%', '%AEAT%', '%sif%', '%aeat%'], 'Historical candidates');
    check($connection->queries[0]['types'] === 's' && $connection->queries[1]['types'] === 'ssss', 'Bound types');
    foreach ($connection->queries as $query) {
        check(str_starts_with($query['sql'], 'SELECT ') && !preg_match(
            '/;|\b(?:INSERT|UPDATE|DELETE|ALTER|CREATE|DROP|INTO|FOR\s+UPDATE|GET_LOCK)\b/i', $query['sql']),
            'Only SELECT statements');
    }
    check($result['candidates'][0]['roles'] === 'FINANCE,READ', 'Do not reinterpret or approve roles');
    if ($count === 1) check($result['existing_target'][0]['id'] === 7, 'Stable scalar projection');
}

$faults = [['connect', 1], ['disconnect', 2]];
foreach ([1, 2] as $queryNumber) {
    foreach (['prepare_throw', 'prepare_false', 'bind_param', 'execute', 'bind_result',
        'fetch_throw', 'fetch_false', 'close', 'driver_warning', 'store_result', 'fetch_null', 'count_over', 'count_under'] as $stage) {
        $faults[] = [$stage, $queryNumber];
    }
}
foreach ($faults as [$fault, $queryNumber]) {
    ++$scenarios;
    $connection = new Uc009MenuConnectionDouble([[$row], [$row]], $fault, $queryNumber);
    $result = SifAeatMenuDiscovery::inspect($connection);
    check($result === SifAeatMenuDiscovery::failure(), 'Failure envelope: ' . $fault . '/' . $queryNumber);
    check(SifAeatMenuDiscovery::exitCode($result) === 1, 'Infrastructure failure exit 1');
    check($connection->disconnects === 1, 'Always attempt connection cleanup');
    check(!str_contains(json_encode($result, JSON_THROW_ON_ERROR), 'SYNTHETIC_PRIVATE'), 'No private error leakage');
}

foreach (['wrong_url', 'invalid_utf8', 'invalid_id'] as $invalid) {
    ++$scenarios;
    $bad = $row;
    if ($invalid === 'wrong_url') $bad[4] = '/other.php';
    if ($invalid === 'invalid_utf8') $bad[2] = "\xB1";
    if ($invalid === 'invalid_id') $bad[0] = 0;
    $result = SifAeatMenuDiscovery::inspect(new Uc009MenuConnectionDouble([[$bad], []]));
    check($result === SifAeatMenuDiscovery::failure(), 'Malformed result fails closed: ' . $invalid);
}
++$scenarios;
$result = SifAeatMenuDiscovery::inspect(new stdClass());
check($result === SifAeatMenuDiscovery::failure(), 'Incomplete connection API is not success');
check(SifAeatMenuDiscovery::exitCode([]) === 1, 'Incomplete result fails closed');
check(SifAeatMenuDiscovery::exitCode(['discovery_complete' => true, 'ok' => true]) === 2, 'Unique target must be explicit');

++$scenarios;
$previousHandlerCalls = 0;
set_error_handler(static function () use (&$previousHandlerCalls): bool {
    ++$previousHandlerCalls;
    return true;
});
try {
    SifAeatMenuDiscovery::inspect(new Uc009MenuConnectionDouble([[], []], 'driver_warning'));
    trigger_error('SYNTHETIC_POST_DISCOVERY_NOTICE', E_USER_NOTICE);
    check($previousHandlerCalls === 1, 'Restore the caller error handler after failure');
} finally {
    restore_error_handler();
}

// Negative CLI cases use the real canonical reader, only invalid synthetic
// configurations rejected before mysqli/network. No live credentials are used.
$readerCases = [
    ['production', 'mysql:host=127.0.0.1;dbname=intranet_prisma'],
    ['preproduction', 'mysql:host=127.0.0.1;dbname=intra_pre'],
    ['development', 'mysql:host=127.0.0.1;dbname=intranet_prisma'],
    ['test', 'mysql:host=synthetic.invalid;dbname=sif_test_uc001_identity_intra'],
    ['development', ''],
];
foreach ($readerCases as [$environment, $dsn]) {
    ++$scenarios;
    $env = getenv();
    foreach (array_keys($env) as $key) {
        if (str_starts_with($key, 'SIF_')) unset($env[$key]);
    }
    $env['SIF_ENV'] = $environment;
    $env['SIF_LEGACY_INTRANET_DB_DSN'] = $dsn;
    $env['SIF_LEGACY_INTRANET_DB_USER'] = 'SYNTHETIC_USER';
    $env['SIF_LEGACY_INTRANET_DB_PASSWORD'] = 'SYNTHETIC_PRIVATE_PASSWORD';
    $process = proc_open([PHP_BINARY, dirname(__DIR__) . '/preflight-sif-registres-aeat-menu.php'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if (!is_resource($process)) throw new RuntimeException('CLI regression process unavailable');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    $decoded = json_decode((string) $output, true, 512, JSON_THROW_ON_ERROR);
    check($code === 1, 'Rejected configuration exits 1');
    check($decoded === SifAeatMenuDiscovery::failure(), 'Real reader returns the redacted envelope');
    check($errors === '', 'No warning/trace leakage on stderr');
    check(!str_contains((string) $output, 'SYNTHETIC'), 'No credential/DSN leakage on stdout');
}

echo "UC009 menu discovery: {$scenarios} scenarios, {$checks} checks PASS / 0 FAIL; doubles + 5 rejected-config CLI cases, no MySQL or HTTP\n";

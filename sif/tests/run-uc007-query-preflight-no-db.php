<?php

declare(strict_types=1);

// Unit/CLI regressions only: no database driver, credentials, document reads or network.
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';

use Prisma\Sif\Service\InvoiceQueryReadinessInspector;
use Prisma\Sif\Tests\Support\Assert;

final class Uc007ReadinessPdo extends PDO
{
    public array $queries = [];
    public array $schema;
    public bool $transaction = false;
    public int $autocommit = 1;
    public int $mode = PDO::ERRMODE_EXCEPTION;
    public string $driver = 'mysql';
    public bool $uniqueRequestId = true;
    public string $failure = '';

    public function __construct()
    {
        // Independent fixture of fields consumed by the current query/read contract.
        $fields = [
            'factura' => 'UUID_FACTURA NUM_VISIBLE TIPUS_SERIE ANY_FACT NUM_SEQ TIPUS_FACTURA DATA_EMISSIO DATA_OPERACIO EMESA_ABANS_COBRAMENT E_FACT ESTAT_FACTURA ESTAT_COBRAMENT ESTAT_AEAT BILLING_NOM_RAO BILLING_NIF_CIF BILLING_ADRECA BILLING_CP BILLING_POBLACIO BILLING_PROVINCIA BILLING_PAIS BILLING_EMAIL IMPORT_BASE DESC_IMPORT BASE_IMPOSABLE IVA_REGIM IVA_PCT IVA_IMPORT TOTAL SOURCE_CHANNEL CREATED_BY CREATED_AT',
            'factura_linia' => 'ID UUID_FACTURA ORDRE CONCEPTE DETALL QUANTITAT TOTAL',
            'fact_rels' => 'ID UUID_FACTURA FACTURA_RELACIONADA SOURCE_TYPE SOURCE_ID RELATION_TYPE ID_FACTURA_LINIA IDPAG DS_ORDER VISIBLE_ALUMNE CREATED_AT',
            'factura_rectificacio' => 'ID UUID_FACTURA_RECTIFICATIVA UUID_FACTURA_RECTIFICADA MOTIU MODE_RECTIFICACIO DETAILS CREATED_AT',
            'payment_transaction' => 'UUID_PAYMENT TIPUS_MOVIMENT METODE SOURCE_CHANNEL IMPORT DATA_MOVIMENT PROVIDER_REF DS_ORDER IDPAG REFERENCIA_BANCARIA BANK_NAME ESTAT',
            'payment_allocation' => 'ID UUID_PAYMENT UUID_FACTURA IMPORT_ASSIGNAT TIPUS_ASSIGNACIO CREATED_AT',
            'factura_registres' => 'ID UUID_FACTURA FISCAL_ORDER TIPUS_REGISTRE ESTAT_AEAT DATE_CREATED DATE_SENT',
            'sif_audit_event' => 'ID UUID_EVENT RESULT REASON_CODE CHANGESET_JSON OCCURRED_AT RECORDED_AT ACTION RESOURCE_TYPE RESOURCE_ID',
            'factura_documents' => 'ID UUID_FACTURA TIPUS ESTAT CREATED_AT',
            'document_job' => 'ID UUID_JOB UUID_FACTURA DOCUMENT_TYPE GENERATOR_VERSION STATUS ATTEMPTS MAX_ATTEMPTS NEXT_ATTEMPT_AT FACTURA_DOCUMENT_ID OUTPUT_HASH CREATED_AT FINISHED_AT',
            'internal_api_request' => 'REQUEST_ID KEY_ID ACTOR_ID ACTOR_ROLES HTTP_METHOD REQUEST_PATH BODY_HASH REQUESTED_AT',
        ];
        $this->schema = array_map(static fn (string $list): array => explode(' ', $list), $fields);
    }

    public function getAttribute(int $attribute): mixed
    {
        return match ($attribute) {
            PDO::ATTR_DRIVER_NAME => $this->driver,
            PDO::ATTR_ERRMODE => $this->mode,
            PDO::ATTR_AUTOCOMMIT => $this->autocommit,
            default => throw new RuntimeException('Unexpected PDO attribute'),
        };
    }

    public function inTransaction(): bool { return $this->transaction; }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        Assert::matchesRegularExpression('/^SELECT (TABLE_NAME, COLUMN_NAME|INDEX_NAME) FROM information_schema\./D', $query);
        $this->queries[] = $query;
        if ($this->failure === 'prepare_false') return false;
        if ($this->failure === 'prepare_throw') throw new RuntimeException('RAW-DSN-PASSWORD-/private/config.php');
        return new Uc007ReadinessStatement($this, str_contains($query, 'STATISTICS'));
    }
}

final class Uc007ReadinessStatement extends PDOStatement
{
    public function __construct(private Uc007ReadinessPdo $db, private bool $index) {}
    public function execute(?array $params = null): bool
    {
        if ($this->index) Assert::same(['internal_api_request', 'REQUEST_ID'], $params);
        else Assert::same(11, count($params ?? []));
        return $this->db->failure !== 'execute_false';
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($this->db->failure === 'fetch_throw') throw new RuntimeException('RAW-DSN-PASSWORD-/private/config.php');
        if ($this->db->failure === 'bad_row') return [['private_column' => '/private/config.php']];
        $rows = [];
        foreach ($this->db->schema as $table => $columns) {
            foreach ($columns as $column) $rows[] = ['TABLE_NAME' => $table, 'COLUMN_NAME' => $column];
        }
        return $rows;
    }
    public function fetchColumn(int $column = 0): mixed { return $this->db->uniqueRequestId ? 'PRIMARY' : false; }
}

$config = [
    'env' => 'test',
    'invoice_query' => ['full_read_roles' => ['ACCOUNTING'], 'minimal_read_roles' => ['SUPPORT'], 'max_results' => 50],
    'internal_api' => ['key_id' => 'synthetic-key', 'secret' => str_repeat('synthetic-secret-', 3),
        'max_clock_skew_seconds' => 300, 'signed_path' => '/api/factures/query.php'],
    'documents' => ['root' => '/synthetic-private-custody-not-opened'],
];
$inspector = new InvoiceQueryReadinessInspector();
$results = [];
$test = static function (string $name, callable $body) use (&$results): void {
    try { $body(); $results[] = ['name' => $name, 'status' => 'PASS']; }
    catch (Throwable $error) { $results[] = ['name' => $name, 'status' => 'FAIL', 'detail' => $error->getMessage()]; }
};
$runtimeMissing = [];
if (!extension_loaded('pdo_mysql')) $runtimeMissing[] = 'php_pdo_mysql';
if (!function_exists('mb_strlen')) $runtimeMissing[] = 'php_mbstring';
if (!function_exists('hash_hmac') || !in_array('sha256', hash_hmac_algos(), true)) $runtimeMissing[] = 'php_hmac_sha256';

$test('Complete synthetic schema uses only two metadata SELECTs and never grants deployment', static function () use ($config, $inspector, $runtimeMissing): void {
    $db = new Uc007ReadinessPdo();
    $report = $inspector->inspect($config, true, $db);
    Assert::same($runtimeMissing, $report['failed']);
    Assert::same($runtimeMissing === [], $report['ready']);
    Assert::same(true, $report['read_only']);
    Assert::same(false, $report['safe_to_deploy']);
    Assert::same(2, count($db->queries));
    Assert::same([], $report['missing_columns']);
    Assert::same(true, in_array('UC080_CUSTODY_AND_ACCESS', $report['not_checked'], true));
});

$test('Minimal-only policy is supported without inspecting document custody', static function () use ($config, $inspector, $runtimeMissing): void {
    $config['invoice_query']['full_read_roles'] = [];
    $config['documents'] = [];
    $report = $inspector->inspect($config, true, new Uc007ReadinessPdo());
    Assert::same($runtimeMissing, $report['failed']);
    Assert::same(['full' => 0, 'minimal' => 1], $report['configured_role_counts']);
    Assert::same(false, array_key_exists('document_root_exists', $report['checks']));
});

// The signed route and key are configurable on both peers. This inventory
// checks safe shape/schema length, not equality with the remote deployment.
foreach ([
    ['signed_path', '/sif/api/factures/query.php'],
    ['signed_path', '/' . str_repeat('x', 254)],
    ['key_id', 'intranet:dev'],
    ['key_id', str_repeat('é', 80)],
    ['env', ' TEST '],
    ['env', 'PREPRODUCTION'],
] as [$field, $value]) {
    $test('Configured contract without a false failure ' . $field . ' ' . count($results), static function () use ($config, $inspector, $runtimeMissing, $field, $value): void {
        if ($field === 'env') $config['env'] = $value;
        else $config['internal_api'][$field] = $value;
        $report = $inspector->inspect($config, true, new Uc007ReadinessPdo());
        Assert::same($runtimeMissing, $report['failed']);
    });
}

foreach (['document_job', 'sif_audit_event', 'internal_api_request'] as $table) {
    $test('Missing required query table ' . $table, static function () use ($config, $inspector, $table): void {
        $db = new Uc007ReadinessPdo(); unset($db->schema[$table]);
        $report = $inspector->inspect($config, true, $db);
        Assert::same(false, $report['ready']);
        Assert::same(false, $report['checks'][$table . '_columns']);
        Assert::same(true, count($report['missing_columns'][$table]) > 0);
    });
}
$test('Missing selected field is diagnosed by name without reading data', static function () use ($config, $inspector): void {
    $db = new Uc007ReadinessPdo();
    $db->schema['factura'] = array_values(array_diff($db->schema['factura'], ['ESTAT_AEAT']));
    $report = $inspector->inspect($config, true, $db);
    Assert::same(['ESTAT_AEAT'], $report['missing_columns']['factura']);
    Assert::same(false, $report['ready']);
});
$test('Missing exact nonce unique index prevents ready', static function () use ($config, $inspector): void {
    $db = new Uc007ReadinessPdo(); $db->uniqueRequestId = false;
    $report = $inspector->inspect($config, true, $db);
    Assert::same(false, $report['checks']['internal_api_request_request_id_unique']);
    Assert::same(false, $report['ready']);
    Assert::stringContainsString('COUNT(*) = 1', $db->queries[1]);
    Assert::stringContainsString('SUB_PART IS NULL', $db->queries[1]);
});
foreach (['transaction' => true, 'autocommit' => 0, 'mode' => PDO::ERRMODE_SILENT, 'driver' => 'sqlite'] as $property => $value) {
    $test('Unsupported PDO state ' . $property . ' does not query', static function () use ($config, $inspector, $property, $value): void {
        $db = new Uc007ReadinessPdo(); $db->{$property} = $value;
        Assert::same(false, $inspector->inspect($config, true, $db)['ready']);
        Assert::same([], $db->queries);
    });
}
foreach (['prepare_false', 'prepare_throw', 'execute_false', 'fetch_throw', 'bad_row'] as $failure) {
    $test('SQL failure ' . $failure . ' is redacted and never ready', static function () use ($config, $inspector, $failure): void {
        $db = new Uc007ReadinessPdo(); $db->failure = $failure;
        $report = $inspector->inspect($config, true, $db);
        Assert::same(false, $report['ready']);
        Assert::same(false, $report['checks']['sif_schema_readable']);
        $encoded = json_encode($report, JSON_THROW_ON_ERROR);
        foreach (['RAW-DSN', '/private', 'PASSWORD', $config['internal_api']['secret'], 'ACCOUNTING'] as $private) {
            Assert::same(false, str_contains($encoded, $private));
        }
    });
}
foreach ([
    ['env', 'private-secret-environment', 'environment_supported'],
    ['max_results', 0, 'invoice_query_max_results_valid'],
    ['max_results', '50', 'invoice_query_max_results_valid'],
    ['max_results', 101, 'invoice_query_max_results_valid'],
    ['full_read_roles', ['<FILL_ROLE>'], 'invoice_read_roles_valid'],
    ['full_read_roles', [str_repeat('é', 41)], 'invoice_read_roles_valid'],
    ['full_read_roles', [['ACCOUNTING']], 'invoice_read_roles_valid'],
    ['minimal_read_roles', ['accounting'], 'invoice_read_role_sets_disjoint'],
    ['key_id', "key\r\nheader", 'internal_api_key_id_valid'],
    ['key_id', '', 'internal_api_key_id_valid'],
    ['key_id', str_repeat('é', 81), 'internal_api_key_id_valid'],
    ['secret', str_repeat(' ', 40), 'internal_api_secret_configured'],
    ['secret', '<' . str_repeat('FILL_SECRET', 4) . '>', 'internal_api_secret_configured'],
    ['max_clock_skew_seconds', 901, 'internal_api_clock_skew_valid'],
    ['signed_path', 'https://example.invalid/api/factures/query.php', 'invoice_query_signed_path_valid'],
    ['signed_path', '//example.invalid/api/factures/query.php', 'invoice_query_signed_path_valid'],
    ['signed_path', '/api/factures/query.php?secret=value', 'invoice_query_signed_path_valid'],
    ['signed_path', '/api/factures/query.php#fragment', 'invoice_query_signed_path_valid'],
    ['signed_path', "/api/\r\nquery.php", 'invoice_query_signed_path_valid'],
    ['signed_path', '/' . str_repeat('x', 255), 'invoice_query_signed_path_valid'],
] as [$field, $value, $check]) {
    $test('Invalid configuration ' . $check . ' ' . $field . ' ' . count($results), static function () use ($config, $inspector, $field, $value, $check): void {
        if ($field === 'env') $config[$field] = $value;
        elseif (in_array($field, ['max_results', 'full_read_roles', 'minimal_read_roles'], true)) $config['invoice_query'][$field] = $value;
        else $config['internal_api'][$field] = $value;
        $report = $inspector->inspect($config, true, new Uc007ReadinessPdo());
        Assert::same(false, $report['ready']);
        Assert::same(false, $report['checks'][$check]);
        Assert::same(false, str_contains(json_encode($report, JSON_THROW_ON_ERROR), 'private-secret-environment'));
    });
}
$test('No roles, undeclared environment and missing connection stay incomplete', static function () use ($config, $inspector): void {
    $config['invoice_query']['full_read_roles'] = $config['invoice_query']['minimal_read_roles'] = [];
    $report = $inspector->inspect($config, false);
    foreach (['environment_declared', 'invoice_any_read_role_configured', 'sif_database_connectivity'] as $check) {
        Assert::same(false, $report['checks'][$check]);
    }
    Assert::same(false, $report['ready']);
});

// Isolated CLI fixture guarantees that even a normal invocation cannot contact MySQL.
$temporary = sys_get_temp_dir() . '/uc007-query-preflight-' . bin2hex(random_bytes(8));
mkdir($temporary . '/scripts', 0700, true); mkdir($temporary . '/config'); mkdir($temporary . '/src');
copy(dirname(__DIR__) . '/scripts/preflight-invoice-query.php', $temporary . '/scripts/preflight-invoice-query.php');
file_put_contents($temporary . '/src/autoload.php', "<?php\n");
file_put_contents($temporary . '/config/sif.php', "<?php echo 'SYNTHETIC-PRIVATE-OUTPUT'; trigger_error('SYNTHETIC-PRIVATE-WARNING', E_USER_WARNING);\n");
try {
    foreach ([['--help'], ['--help', '--help'], ['--unknown'], ['--apply'], []] as $arguments) {
        $test('CLI arguments ' . json_encode($arguments), static function () use ($temporary, $arguments): void {
            $process = proc_open([PHP_BINARY, $temporary . '/scripts/preflight-invoice-query.php', ...$arguments],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (!is_resource($process)) throw new RuntimeException('Could not start isolated CLI fixture');
            fclose($pipes[0]); $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($process);
            Assert::same('', $stderr);
            Assert::same(false, str_contains($stdout, 'SYNTHETIC-PRIVATE'));
            if ($arguments === ['--help']) {
                Assert::same(0, $exit); Assert::stringContainsString('Usage:', $stdout);
            } else {
                Assert::same($arguments === [] ? 1 : 2, $exit);
                $report = json_decode($stdout, true, 32, JSON_THROW_ON_ERROR);
                Assert::same(false, $report['ready']); Assert::same(false, $report['safe_to_deploy']);
                Assert::same($arguments === [] ? 'QUERY_PREFLIGHT_UNAVAILABLE' : 'INVALID_ARGUMENTS', $report['error_code']);
            }
        });
    }
} finally {
    unlink($temporary . '/scripts/preflight-invoice-query.php'); unlink($temporary . '/config/sif.php');
    unlink($temporary . '/src/autoload.php'); rmdir($temporary . '/scripts'); rmdir($temporary . '/config');
    rmdir($temporary . '/src'); rmdir($temporary);
}

$failed = count(array_filter($results, static fn (array $result): bool => $result['status'] === 'FAIL'));
echo json_encode(['scope' => 'UC007_PREFLIGHT_SYNTHETIC_NO_DB', 'php' => PHP_VERSION,
    'passed' => count($results) - $failed, 'failed' => $failed, 'tests' => $results,
    'limitations' => ['PDO_DOUBLES_ONLY', 'NO_MYSQL', 'NO_HTTP', 'NO_UC080_QA', 'NO_HOSTING']],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === 0 ? 0 : 1);

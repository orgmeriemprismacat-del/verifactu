<?php

declare(strict_types=1);

// UC-007 proxy regressions: exact endpoint bytes, isolated CLI input and stubs.
// No session bootstrap, HTTP client, database, document access or HMAC is run.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    return;
}

$source = dirname(__DIR__) . '/app/ajax/alumnes/sifFactures.php';
$arguments = array_slice($argv, 1);
if (count($arguments) === 1 && str_starts_with($arguments[0], '--endpoint-file=')) {
    $source = substr($arguments[0], strlen('--endpoint-file='));
} elseif ($arguments !== []) {
    fwrite(STDERR, "Usage: php intranet/tests/run-uc007-query-proxy-no-db.php [--endpoint-file=PATH]\n");
    exit(2);
}
$sourceBytes = file_get_contents($source);
if (!is_string($sourceBytes) || $sourceBytes === '') {
    throw new RuntimeException('Proxy source is unavailable');
}
$sourceBlob = sha1('blob ' . strlen($sourceBytes) . "\0" . $sourceBytes);
$phpCommand = [PHP_BINARY];
$ini = php_ini_loaded_file();
if (is_string($ini) && $ini !== '') array_push($phpCommand, '-c', $ini);

$uuidA = '12345678-1234-4234-8234-123456789abc';
$uuidB = 'abcdefab-1234-4234-8234-123456789abc';
$minimal = [
    'ok' => true,
    'invoice' => [
        'uuid_factura' => $uuidA, 'num_visible' => 'F-2026-1', 'tipus_factura' => 'F1',
        'data_emissio' => '2026-10-28 12:00:00', 'emesa_abans_cobrament' => 1,
        'estat_factura' => 'ISSUED', 'estat_cobrament' => 'PENDING',
        'estat_aeat' => 'PENDING', 'pdf_status' => 'NOT_ENQUEUED',
    ],
    'lines' => [], 'relations' => [], 'resolved_relations' => [], 'rectifications' => [],
    'payments' => [], 'fiscal_record' => null, 'documents' => [], 'document_jobs' => [],
    '_http_status' => 200,
];
$full = $minimal;
$full['invoice'] += ['billing' => ['name' => 'Synthetic recipient'], 'totals' => ['total' => '12.00'],
    'tipus_serie' => 'F', 'any_fact' => 2026, 'num_seq' => 1, 'is_before_payment' => true];
$full['lines'] = [['ORDRE' => 1, 'CONCEPTE' => 'Synthetic line', 'TOTAL' => '12.00']];
$full['fiscal_record'] = ['ESTAT_AEAT' => 'PENDING'];
$full['fiscal_correction_decision'] = null;
$second = $minimal['invoice']; $second['uuid_factura'] = $uuidB; $second['num_visible'] = 'F-2026-2';

function uc007FixtureSearch(array $results = [], bool $hasMore = false): array
{
    return ['ok' => true, 'results' => $results, 'count' => count($results),
        'has_more' => $hasMore, '_http_status' => 200];
}
function uc007FixturePublic(array $response): array
{
    unset($response['_http_status']);
    return $response;
}
function uc007FixtureReply(string $method, array $response): array
{
    return ['method' => $method, 'response' => $response];
}
function uc007FixtureCall(string $method, mixed $argument, ?int $limit = null): array
{
    $call = ['method' => $method, 'actor' => 'synthetic-reader', 'roles' => ['FACTURACIO'],
        'argument' => $argument];
    if ($limit !== null) $call['limit'] = $limit;
    return $call;
}
function uc007FixtureCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$cases = [];
$add = static function (string $name, array $payload, array $replies, int $status,
    array $expectedCalls, ?array $body = null, array $options = []) use (&$cases): void {
    $cases[] = $options + ['name' => $name, 'method' => 'POST', 'enabled' => true,
        'raw' => json_encode($payload, JSON_THROW_ON_ERROR), 'replies' => $replies,
        'expected_status' => $status, 'expected_calls' => $expectedCalls, 'expected_body' => $body];
};
$viewCall = [uc007FixtureCall('view', $uuidA)];
$viewPayload = ['action' => 'view', 'uuid_factura' => $uuidA];
$emptySearch = uc007FixtureSearch();
$noSif = ['ok' => true, 'resolution' => 'NO_SIF', 'results' => []];
$disabled = ['ok' => true, 'resolution' => 'FEATURE_DISABLED', 'results' => [],
    'count' => 0, 'has_more' => false];
$generic = ['ok' => false, 'error' => 'SIF invoice query failed'];
$unavailable = ['ok' => false, 'error' => 'SIF internal service unavailable'];
$searchCall = static fn (int $id): array => uc007FixtureCall('search',
    ['source_ids' => [$id], 'source_type' => 'INSCRIPCIO', 'enrollment_offset' => 0], 20);

foreach (['GET', 'PUT', 'HEAD'] as $method) {
    $add($method . ' is rejected before authentication/client', $viewPayload, [], 405, [],
        ['ok' => false, 'error' => 'Method not allowed'], ['method' => $method, 'expected_auth' => 0]);
}
foreach (['GET', 'POST'] as $method) {
    $add('FEATURE_DISABLED keeps the local ' . $method . ' envelope', $viewPayload, [], 200, [],
        $disabled, ['method' => $method, 'enabled' => false, 'expected_auth' => 0]);
}
$add('Invalid JSON is 400', [], [], 400, [], ['ok' => false, 'error' => 'Invalid JSON'], ['raw' => '{']);
$add('Oversized input is 413', [], [], 413, [], null, ['raw' => str_repeat('x', 131073)]);
$add('Unknown action is 422', ['action' => 'unknown'], [], 422, []);

foreach ([1, '42', '00042', PHP_INT_MAX, '000' . PHP_INT_MAX] as $index => $id) {
    $add('Exact positive enrollment ID ' . $index, ['action' => 'view_by_enrollment', 'id_insc' => $id],
        [uc007FixtureReply('search', $emptySearch)], 200, [$searchCall((int) $id)], $noSif);
}
$maximum = (string) PHP_INT_MAX;
$aboveMaximum = substr($maximum, 0, -1) . ((int) substr($maximum, -1) + 1);
foreach (['maximum plus one' => $aboveMaximum, 'long decimal' => str_repeat('9', 100),
    'zero-prefixed overflow' => '000' . $aboveMaximum, 'zero' => 0, 'zero text' => '000',
    'negative' => -1, 'signed text' => '+1', 'fraction' => 1.5, 'decimal text' => '1.0',
    'exponent' => '1e3', 'boolean' => true, 'array' => [], 'null' => null,
    'whitespace' => ' 1'] as $name => $id) {
    // The queued response proves that any accidental outbound search would be observable.
    $add('Reject enrollment ' . $name . ' before query', ['action' => 'view_by_enrollment', 'id_insc' => $id],
        [uc007FixtureReply('search', $emptySearch)], 422, []);
}

foreach (['FULL' => $full, 'MINIMAL' => $minimal] as $projection => $view) {
    $add($projection . ' detail passes unchanged', $viewPayload,
        [uc007FixtureReply('view', $view)], 200, $viewCall, uc007FixturePublic($view));
}
$add('Uppercase/trimmed requested UUID matches normalized detail',
    ['action' => 'view', 'uuid_factura' => ' ' . strtoupper($uuidA) . ' '],
    [uc007FixtureReply('view', $minimal)], 200,
    [uc007FixtureCall('view', ' ' . strtoupper($uuidA) . ' ')], uc007FixturePublic($minimal));
$add('Browser actor/scope cannot replace authenticated identity', $viewPayload +
    ['actor_id' => 'forged', 'roles' => ['ADMIN'], 'invoice_scope' => ['all' => true]],
    [uc007FixtureReply('view', $minimal)], 200, $viewCall, uc007FixturePublic($minimal));

$invalidViews = ['missing invoice' => ['ok' => true, '_http_status' => 200]];
$view = $minimal; $view['invoice']['uuid_factura'] = $uuidB; $invalidViews['different invoice UUID'] = $view;
$view = $minimal; $view['invoice']['uuid_factura'] = []; $invalidViews['nontext invoice UUID'] = $view;
$view = $minimal; $view['ok'] = false; $invalidViews['HTTP200 with ok false'] = $view;
$view = $minimal; unset($view['_http_status']); $invalidViews['missing status'] = $view;
foreach (['200', 201, 302, 0] as $status) {
    $view = $minimal; $view['_http_status'] = $status;
    $invalidViews['invalid status ' . get_debug_type($status) . ' ' . $status] = $view;
}
$view = $minimal; unset($view['invoice']['num_visible']); $invalidViews['missing common field'] = $view;
$view = $minimal; $view['invoice']['estat_factura'] = ['ISSUED']; $invalidViews['nontext common field'] = $view;
$view = $minimal; $view['invoice']['emesa_abans_cobrament'] = '1'; $invalidViews['noninteger before-payment flag'] = $view;
$view = $minimal; unset($view['lines']); $invalidViews['missing collection'] = $view;
$view = $minimal; $view['lines'] = ['not-a-list' => []]; $invalidViews['nonlist collection'] = $view;
$view = $minimal; $view['lines'] = ['invalid row']; $invalidViews['nonobject row'] = $view;
$view = $minimal; unset($view['fiscal_record']); $invalidViews['missing fiscal record container'] = $view;
$view = $minimal; $view['fiscal_record'] = 'invalid'; $invalidViews['invalid fiscal record container'] = $view;
$invalidViews['upstream FEATURE_DISABLED is not a detail'] = $disabled + ['_http_status' => 200];
foreach ($invalidViews as $name => $view) {
    $add('Reject malformed detail: ' . $name, $viewPayload,
        [uc007FixtureReply('view', $view)], 502, $viewCall,
        // Status 0 was already mapped to a generic 502 before this change.
        // Its wording is not a separate baseline defect.
        ($view['_http_status'] ?? null) === 0 ? null : $generic);
}
foreach ([403, 404, 409, 422, 401, 500, 503] as $status) {
    $error = ['ok' => false, 'error' => 'Synthetic domain error', '_http_status' => $status];
    $mapped = $status === 401 || $status >= 500;
    $add('Detail upstream status ' . $status . ' keeps error mapping', $viewPayload,
        [uc007FixtureReply('view', $error)], $mapped ? 502 : $status, $viewCall,
        $mapped ? $unavailable : uc007FixturePublic($error));
}

$byEnrollment = ['action' => 'view_by_enrollment', 'id_insc' => '42'];
$one = uc007FixtureSearch([$minimal['invoice']]);
$calls = [$searchCall(42), ...$viewCall];
$add('One match resolves a validated detail', $byEnrollment,
    [uc007FixtureReply('search', $one), uc007FixtureReply('view', $minimal)], 200, $calls,
    uc007FixturePublic($minimal) + ['resolution' => 'VIEW']);
$add('One match rejects a different detail UUID', $byEnrollment,
    [uc007FixtureReply('search', $one), uc007FixtureReply('view', $invalidViews['different invoice UUID'])],
    502, $calls, $generic);
$notFound = ['ok' => false, 'error' => 'Invoice not found', '_http_status' => 404];
$add('One match followed by 404 is not labelled VIEW', $byEnrollment,
    [uc007FixtureReply('search', $one), uc007FixtureReply('view', $notFound)], 404, $calls,
    uc007FixturePublic($notFound));
$many = uc007FixtureSearch([$minimal['invoice'], $second]);
$add('Multiple matches are returned without choosing a detail', $byEnrollment,
    [uc007FixtureReply('search', $many)], 200, [$searchCall(42)],
    ['ok' => true, 'resolution' => 'MULTIPLE', 'results' => $many['results'], 'count' => 2]);
$pageCall=uc007FixtureCall('search',['source_type'=>'INSCRIPCIO','source_ids'=>[42],'enrollment_offset'=>1],20);
$add('Multiple pages are accumulated before selecting a detail', $byEnrollment,
    [uc007FixtureReply('search',uc007FixtureSearch([$minimal['invoice']],true)),
     uc007FixtureReply('search',uc007FixtureSearch([$second]))],200,[$searchCall(42),$pageCall],
    ['ok'=>true,'resolution'=>'MULTIPLE','results'=>[$minimal['invoice'],$second],'count'=>2]);
$add('Repeated page is rejected rather than silently truncating', $byEnrollment,
    [uc007FixtureReply('search',uc007FixtureSearch([$minimal['invoice']],true)),
     uc007FixtureReply('search',uc007FixtureSearch([$minimal['invoice']],true))],502,[$searchCall(42),$pageCall],$generic);
$brokenSearch = $one; $brokenSearch['count'] = 0;
$add('Malformed search is never NO_SIF', $byEnrollment,
    [uc007FixtureReply('search', $brokenSearch)], 502, [$searchCall(42)], $generic);
foreach ([403, 404, 422, 401, 503] as $status) {
    $error = ['ok' => false, 'error' => 'Synthetic search error', '_http_status' => $status];
    $mapped = $status === 401 || $status >= 500;
    $add('Enrollment upstream status ' . $status . ' never becomes NO_SIF', $byEnrollment,
        [uc007FixtureReply('search', $error)], $mapped ? 502 : $status, [$searchCall(42)],
        $mapped ? $unavailable : uc007FixturePublic($error));
}
$searchPayload = ['action' => 'search', 'criteria' => ['num_visible' => 'F-2026-1'], 'limit' => 5];
$add('Direct search retains its established envelope', $searchPayload,
    [uc007FixtureReply('search', $one)], 200,
    [uc007FixtureCall('search', $searchPayload['criteria'], 5)], uc007FixturePublic($one));

$temporary = sys_get_temp_dir() . '/uc007-query-proxy-' . bin2hex(random_bytes(8));
mkdir($temporary . '/intranet/app/ajax/alumnes', 0700, true);
file_put_contents($temporary . '/intranet/app/ajax/alumnes/sifFactures.php', $sourceBytes);
file_put_contents($temporary . '/intranet/app/SifInvoiceReadContext.php', <<<'PHP'
<?php
final class SifInvoiceReadContext {
    public static function authenticate(): array {
        ++$GLOBALS['uc007_auth_calls'];
        return ['synthetic-reader', ['FACTURACIO']];
    }
}
PHP);
file_put_contents($temporary . '/intranet/app/Uc001ReadChannelGate.php', <<<'PHP'
<?php
final class Uc001ReadChannelGate {
    public static function assertReady(string $flag): void { ++$GLOBALS['uc007_gate_calls']; }
    public static function assertSifTarget(string $url, string $path): void { ++$GLOBALS['uc007_gate_calls']; }
}
PHP);
file_put_contents($temporary . '/intranet/app/LegacyInvoiceMutationAuthorization.php', <<<'PHP'
<?php
final class LegacyInvoiceMutationAuthorization {
    public static function assertSameOrigin(): void { ++$GLOBALS['uc007_origin_calls']; }
}
PHP);
file_put_contents($temporary . '/intranet/app/SifAuthenticatedActor.php', '<?php // Not used by the stubbed context.');
file_put_contents($temporary . '/intranet/app/SifInternalApiClient.php', <<<'PHP'
<?php
final class SifInternalApiClient {
    public function viewInvoice(string $actor, array $roles, string $uuid): array {
        return $this->reply(['method' => 'view', 'actor' => $actor, 'roles' => $roles, 'argument' => $uuid]);
    }
    public function searchInvoices(string $actor, array $roles, array $criteria, int $limit): array {
        return $this->reply(['method' => 'search', 'actor' => $actor, 'roles' => $roles,
            'argument' => $criteria, 'limit' => $limit]);
    }
    private function reply(array $call): array {
        $GLOBALS['uc007_client_calls'][] = $call;
        $reply = array_shift($GLOBALS['uc007_replies']);
        if (!is_array($reply) || $reply['method'] !== $call['method']) {
            throw new RuntimeException('Unexpected synthetic client call', 503);
        }
        return $reply['response'];
    }
}
PHP);
file_put_contents($temporary . '/entry.php', <<<'PHP'
<?php
$case = json_decode($argv[1], true, 64, JSON_THROW_ON_ERROR);
$GLOBALS['uc007_replies'] = $case['replies'];
$GLOBALS['uc007_client_calls'] = [];
$GLOBALS['uc007_auth_calls'] = 0;
$GLOBALS['uc007_gate_calls'] = 0;
$GLOBALS['uc007_origin_calls'] = 0;
$GLOBALS['uc007_input'] = $case['raw'];
// php://input is empty in CLI. Replace only that stream in this child process,
// preserving the endpoint's real input parsing/body limit and unchanged bytes.
final class Uc007FixtureInput {
    public $context;
    private int $offset = 0;
    public function stream_open($path, $mode, $options, &$openedPath): bool { return $path === 'php://input'; }
    public function stream_read($count): string {
        $value = substr($GLOBALS['uc007_input'], $this->offset, $count);
        $this->offset += strlen($value);
        return $value;
    }
    public function stream_eof(): bool { return $this->offset >= strlen($GLOBALS['uc007_input']); }
    public function stream_stat(): array { return []; }
}
stream_wrapper_unregister('php');
stream_wrapper_register('php', Uc007FixtureInput::class);
putenv('SIF_UC007_QUERY_ENABLED=' . ($case['enabled'] ? '1' : '0'));
putenv('SIF_INTERNAL_API_URL=https://synthetic.invalid/api/factures/query.php');
putenv('SIF_INTERNAL_API_SIGNED_PATH=/api/factures/query.php');
$_SERVER['REQUEST_METHOD'] = $case['method'];
ob_start();
require __DIR__ . '/intranet/app/ajax/alumnes/sifFactures.php';
$body = ob_get_clean();
echo json_encode(['status' => http_response_code(), 'body' => $body,
    'calls' => $GLOBALS['uc007_client_calls'], 'auth_calls' => $GLOBALS['uc007_auth_calls'],
    'gate_calls' => $GLOBALS['uc007_gate_calls'], 'origin_calls' => $GLOBALS['uc007_origin_calls']],
    JSON_THROW_ON_ERROR);
PHP);

$results = [];
try {
    foreach ($cases as $case) {
        try {
            // Large bodies go through a fixture argument file, avoiding shell/argv limits.
            file_put_contents($temporary . '/case.json', json_encode($case, JSON_THROW_ON_ERROR));
            $launcher = '$_case = file_get_contents($argv[1]); $argv[1] = $_case; require $argv[2];';
            $process = proc_open([...$phpCommand, '-r', $launcher, $temporary . '/case.json', $temporary . '/entry.php'],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            uc007FixtureCheck(is_resource($process), 'Could not start endpoint fixture');
            fclose($pipes[0]); $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]);
            uc007FixtureCheck(proc_close($process) === 0, 'Fixture process failed');
            uc007FixtureCheck($stderr === '', 'Fixture emitted a PHP diagnostic');
            $observed = json_decode($stdout, true, 64, JSON_THROW_ON_ERROR);
            uc007FixtureCheck($observed['status'] === $case['expected_status'],
                'Expected status ' . $case['expected_status'] . ', received ' . var_export($observed['status'], true));
            uc007FixtureCheck($observed['calls'] === $case['expected_calls'], 'Outbound client calls do not match');
            $auth = $case['expected_auth'] ?? 1;
            uc007FixtureCheck($observed['auth_calls'] === $auth && $observed['gate_calls'] === $auth * 2
                && $observed['origin_calls'] === $auth, 'Early-return/authentication ordering changed');
            $body = json_decode($observed['body'], true, 64, JSON_THROW_ON_ERROR);
            uc007FixtureCheck(is_array($body), 'Response is not a JSON object');
            if ($case['expected_body'] !== null) {
                uc007FixtureCheck($body === $case['expected_body'], 'Response envelope differs from the contract');
            } else {
                uc007FixtureCheck(($body['ok'] ?? null) === false && is_string($body['error'] ?? null),
                    'Expected an explicit JSON error');
                uc007FixtureCheck(!isset($body['resolution']), 'An error cannot be an invoice resolution');
            }
            $results[] = ['name' => $case['name'], 'status' => 'PASS'];
        } catch (Throwable $error) {
            $results[] = ['name' => $case['name'], 'status' => 'FAIL', 'detail' => $error->getMessage()];
        }
    }
} finally {
    foreach (['case.json', 'entry.php', 'intranet/app/SifInvoiceReadContext.php', 'intranet/app/Uc001ReadChannelGate.php',
        'intranet/app/LegacyInvoiceMutationAuthorization.php', 'intranet/app/SifAuthenticatedActor.php',
        'intranet/app/SifInternalApiClient.php', 'intranet/app/ajax/alumnes/sifFactures.php'] as $file) {
        if (is_file($temporary . '/' . $file)) unlink($temporary . '/' . $file);
    }
    foreach (['intranet/app/ajax/alumnes', 'intranet/app/ajax', 'intranet/app', 'intranet'] as $directory) rmdir($temporary . '/' . $directory);
    rmdir($temporary);
}
$failed = count(array_filter($results, static fn (array $result): bool => $result['status'] === 'FAIL'));
echo json_encode(['scope' => 'UC007_QUERY_PROXY_SYNTHETIC_NO_DB', 'php' => PHP_VERSION,
    'endpoint_blob' => $sourceBlob, 'passed' => count($results) - $failed, 'failed' => $failed,
    'tests' => $results, 'limitations' => ['EXACT_ENDPOINT_IN_CLI_FIXTURE', 'SYNTHETIC_AUTH_ORIGIN_GATES_CLIENT',
        'NO_DATABASE', 'NO_HTTP', 'NO_HMAC_OR_NONCE_EXECUTION', 'NO_DOCUMENT_ACCESS',
        'NO_DEFERRED_SUITES', 'NO_HOSTING']],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === 0 ? 0 : 1);

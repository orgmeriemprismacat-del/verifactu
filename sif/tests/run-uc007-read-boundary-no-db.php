<?php

declare(strict_types=1);

// Only local temporary bytes and fake statements. No configuration, connection,
// invoice generation, migration, HTTP, SMTP or AEAT is loaded by this runner.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$repoRoot = dirname(__DIR__, 2);
require $repoRoot . '/sif/src/Exception/SifException.php';
require $repoRoot . '/sif/src/Service/PrivateDocumentStore.php';

$previousFlag = getenv('SIF_UC007_QUERY_ENABLED');
putenv('SIF_UC007_QUERY_ENABLED=0');
ob_start();
try {
    require $repoRoot . '/intranet/app/ajax/alumnes/sifFactures.php';
} finally {
    ob_end_clean();
    putenv($previousFlag === false ? 'SIF_UC007_QUERY_ENABLED' : 'SIF_UC007_QUERY_ENABLED=' . $previousFlag);
}

use Prisma\Sif\Service\PrivateDocumentStore;

$results = [];
function uc007Case(string $name, callable $test): void
{
    global $results;
    try {
        $test();
        $results[] = ['case' => $name, 'status' => 'PASS'];
    } catch (Throwable $error) {
        $results[] = ['case' => $name, 'status' => 'FAIL', 'error' => $error->getMessage()];
    }
}
function uc007Same(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) throw new RuntimeException('Unexpected result: ' . json_encode($actual));
}
function uc007Throws(int $code, callable $call): void
{
    try { $call(); } catch (Throwable $error) {
        if (($error instanceof RuntimeException || $error instanceof InvalidArgumentException)
            && $error->getCode() === $code) return;
        throw new RuntimeException('Expected RuntimeException ' . $code . ', got ' . get_class($error) . ' ' . $error->getCode());
    }
    throw new RuntimeException('Expected RuntimeException ' . $code . ', no exception thrown');
}
function uc007Response(array $rows = [], bool $more = false): array
{
    return ['ok' => true, 'results' => $rows, 'count' => count($rows), 'has_more' => $more, '_http_status' => 200];
}

$temporary = sys_get_temp_dir() . '/uc007-read-' . bin2hex(random_bytes(12));
if (!mkdir($temporary, 0700)) throw new RuntimeException('Cannot create isolated test directory');
mkdir($temporary . '/private', 0700);
mkdir($temporary . '/private-other', 0700);
$private = $temporary . '/private';
$bytes = "synthetic-document\x00\xff";
file_put_contents($private . '/valid.bin', $bytes);
file_put_contents($private . '/empty.bin', '');
file_put_contents($private . '/limit.bin', str_repeat('x', 1024));
file_put_contents($private . '/large.bin', str_repeat('x', 1025));
file_put_contents($temporary . '/private-other/outside.bin', $bytes);
$hash = hash('sha256', $bytes);
$store = new PrivateDocumentStore($private, 1024);
try {
    uc007Case('store.relative_binary_bytes', fn () => uc007Same($bytes, $store->readVerified('valid.bin', $hash)));
    uc007Case('store.absolute_inside', fn () => uc007Same($bytes, $store->readVerified($private . '/valid.bin', $hash)));
    uc007Case('store.normalized_hash', fn () => uc007Same($bytes, $store->readVerified('valid.bin', ' ' . strtoupper($hash) . ' ')));
    uc007Case('store.exact_limit', fn () => uc007Same(1024, strlen($store->readVerified('limit.bin', hash('sha256', str_repeat('x', 1024))))));
    uc007Case('store.reject_empty_even_with_matching_hash', fn () => uc007Throws(503, fn () => $store->readVerified('empty.bin', hash('sha256', ''))));
    uc007Case('store.reject_oversize', fn () => uc007Throws(503, fn () => $store->readVerified('large.bin', hash('sha256', str_repeat('x', 1025)))));
    uc007Case('store.reject_missing', fn () => uc007Throws(503, fn () => $store->readVerified('missing.bin', $hash)));
    uc007Case('store.reject_missing_path', fn () => uc007Throws(503, fn () => $store->readVerified('', $hash)));
    uc007Case('store.reject_malformed_hash', fn () => uc007Throws(503, fn () => $store->readVerified('valid.bin', 'invalid')));
    uc007Case('store.reject_hash_mismatch', fn () => uc007Throws(409, fn () => $store->readVerified('valid.bin', str_repeat('0', 64))));
    uc007Case('store.reject_directory', fn () => uc007Throws(503, fn () => $store->readVerified('.', $hash)));
    uc007Case('store.reject_relative_escape', fn () => uc007Throws(403, fn () => $store->readVerified('../private-other/outside.bin', $hash)));
    uc007Case('store.reject_sibling_prefix', fn () => uc007Throws(403, fn () => $store->readVerified($temporary . '/private-other/outside.bin', $hash)));
    uc007Case('store.reject_symlink_escape', function () use ($private, $temporary, $store, $hash): void {
        if (!symlink($temporary . '/private-other/outside.bin', $private . '/link.bin')) throw new RuntimeException('Symlink fixture unavailable');
        uc007Throws(403, fn () => $store->readVerified('link.bin', $hash));
    });

    $empty = uc007Response();
    $row = ['uuid_factura' => '00000000-0000-4000-8000-000000000001', 'any_fact' => 2026, 'tipus_serie' => 'F', 'num_seq' => 1];
    $row2 = array_replace($row, ['uuid_factura' => '00000000-0000-4000-8000-000000000002', 'num_seq' => 2]);
    uc007Case('search.valid_empty', fn () => uc007Same($empty, mergeInvoiceSearchResponses([$empty], 50)));
    uc007Case('search.merge_order_and_dedup', fn () => uc007Same(uc007Response([$row2, $row]), mergeInvoiceSearchResponses([uc007Response([$row]), uc007Response([$row2, $row])], 50)));
    uc007Case('search.limit_sets_has_more', fn () => uc007Same(uc007Response([$row2], true), mergeInvoiceSearchResponses([uc007Response([$row, $row2])], 1)));
    uc007Case('search.upstream_has_more_preserved', fn () => uc007Same(uc007Response([$row], true), mergeInvoiceSearchResponses([uc007Response([$row], true)], 50)));
    foreach ([401, 403, 422, 503] as $status) {
        $error = ['ok' => false, 'error' => 'synthetic', '_http_status' => $status];
        uc007Case('search.upstream_error_' . $status, fn () => uc007Same($error, mergeInvoiceSearchResponses([uc007Response([$row]), $error], 50)));
    }
    $invalid = [
        'ok_false' => array_replace($empty, ['ok' => false]),
        'missing_ok' => array_diff_key($empty, ['ok' => true]),
        'missing_results' => array_diff_key($empty, ['results' => true]),
        'nonlist_results' => array_replace($empty, ['results' => ['named' => $row], 'count' => 1]),
        'null_results' => array_replace($empty, ['results' => null]),
        'missing_count' => array_diff_key($empty, ['count' => true]),
        'count_mismatch' => array_replace($empty, ['count' => 1]),
        'count_string' => array_replace($empty, ['count' => '0']),
        'missing_has_more' => array_diff_key($empty, ['has_more' => true]),
        'has_more_string' => array_replace($empty, ['has_more' => 'false']),
        'row_not_array' => uc007Response(['invalid']),
        'missing_uuid' => uc007Response([[]]),
        'empty_uuid' => uc007Response([['uuid_factura' => ' ']]),
        'uuid_array' => uc007Response([['uuid_factura' => []]]),
        'duplicate_uuid_in_one_response' => uc007Response([$row, $row]),
        'missing_status' => array_diff_key($empty, ['_http_status' => true]),
        'status_zero' => array_replace($empty, ['_http_status' => 0]),
        'status_string' => array_replace($empty, ['_http_status' => '200']),
        'redirect' => array_replace($empty, ['_http_status' => 302]),
        'no_content' => array_replace($empty, ['_http_status' => 204]),
        'invalid_status' => array_replace($empty, ['_http_status' => 600]),
    ];
    foreach ($invalid as $name => $response) {
        uc007Case('search.reject_' . $name, fn () => uc007Throws(502, fn () => mergeInvoiceSearchResponses([$response], 50)));
    }
    uc007Case('search.guard_wired_before_enrollment_resolution', function () use ($repoRoot): void {
        $code = file_get_contents($repoRoot . '/intranet/app/ajax/alumnes/sifFactures.php');
        $guard = strpos($code, 'assertUc007InvoiceSearchResponse($matches);');
        $resolution = strpos($code, "'resolution' => 'NO_SIF'");
        if ($guard === false || $resolution === false || $guard >= $resolution) throw new RuntimeException('Enrollment search guard missing');
        if (!str_contains($code, 'assertUc007InvoiceSearchResponse($response);')) throw new RuntimeException('Direct search guard missing');
    });

    foreach (['execute', 'store', 'bind', 'fetch', 'partial_fetch'] as $failure) {
        uc007Case('identity.reject_' . $failure . '_failure_and_close', function () use ($failure): void {
            ConnexioWeb::$failure = $failure;
            ConnexioWeb::$rows = [42];
            ConnexioWeb::$closed = 0;
            uc007Throws(503, fn () => enrollmentIdsByIdentity('SYNTHETIC', ''));
            uc007Same(1, ConnexioWeb::$closed);
        });
    }
    uc007Case('identity.complete_rows_dedup_and_close', function (): void {
        ConnexioWeb::$failure = '';
        ConnexioWeb::$rows = [42, 41, 42];
        ConnexioWeb::$closed = 0;
        uc007Same([42, 41], enrollmentIdsByIdentity('SYNTHETIC', 'synthetic@example.invalid'));
        uc007Same(true, str_contains(ConnexioWeb::$sql, 'DNI = ? AND CORREU = ?'));
        uc007Same(1, ConnexioWeb::$closed);
    });
    uc007Case('identity.empty_complete_result', function (): void {
        ConnexioWeb::$failure = '';
        ConnexioWeb::$rows = [];
        uc007Same([], enrollmentIdsByIdentity('', 'synthetic@example.invalid'));
    });
    uc007Case('identity.too_many_matches_close', function (): void {
        ConnexioWeb::$failure = '';
        ConnexioWeb::$rows = range(1, 201);
        ConnexioWeb::$closed = 0;
        uc007Throws(422, fn () => enrollmentIdsByIdentity('SYNTHETIC', ''));
        uc007Same(1, ConnexioWeb::$closed);
    });
} finally {
    foreach (glob($private . '/*') ?: [] as $file) unlink($file);
    unlink($temporary . '/private-other/outside.bin');
    rmdir($private);
    rmdir($temporary . '/private-other');
    rmdir($temporary);
}

$failed = count(array_filter($results, static fn (array $result): bool => $result['status'] === 'FAIL'));
echo json_encode([
    'suite' => 'UC007_READ_BOUNDARY_NO_DB',
    'php_version' => PHP_VERSION,
    'total' => count($results),
    'passed' => count($results) - $failed,
    'failed' => $failed,
    'environment_tests' => 'NO EXECUTAT: MySQL, authenticated HTTP/browser, PDF renderer/crash, SMTP, AEAT, deployment',
    'results' => $results,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
exit($failed > 0 ? 1 : 0);

// Standalone test doubles; the disabled endpoint returns before loading ConnexioWeb.
class ConnexioWeb
{
    public static string $failure = '';
    public static array $rows = [];
    public static int $closed = 0;
    public static string $sql = '';
    public mixed $connexio = null;
    public function connectarBD(): void {}
    public function prepare(string $sql): Uc007FakeStatement { self::$sql = $sql; return new Uc007FakeStatement(); }
    public function closeStmt(): void { ++self::$closed; }
}
class Uc007FakeStatement
{
    private mixed $result = null;
    private int $position = 0;
    public function bind_param(string $types, mixed &...$values): bool { return true; }
    public function execute(): bool { return ConnexioWeb::$failure !== 'execute'; }
    public function store_result(): bool { return ConnexioWeb::$failure !== 'store'; }
    public function bind_result(mixed &$id): bool { $this->result = &$id; return ConnexioWeb::$failure !== 'bind'; }
    public function fetch(): ?bool
    {
        if (ConnexioWeb::$failure === 'fetch') return false;
        if (array_key_exists($this->position, ConnexioWeb::$rows)) {
            $this->result = ConnexioWeb::$rows[$this->position++];
            return true;
        }
        return ConnexioWeb::$failure === 'partial_fetch' ? false : null;
    }
}

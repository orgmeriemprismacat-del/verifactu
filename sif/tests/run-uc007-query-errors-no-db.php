<?php

declare(strict_types=1);

// Exercises the real endpoint catch/early-method return in isolated CLI copies.
// Configuration and ConnectionFactory are synthetic; no HMAC, PDO connection or network.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    return;
}
require __DIR__ . '/Support/Assert.php';

use Prisma\Sif\Tests\Support\Assert;

$arguments = array_slice($argv, 1);
$source = dirname(__DIR__) . '/public/api/factures/query.php';
if (count($arguments) === 1 && str_starts_with($arguments[0], '--endpoint-file=')) {
    $source = substr($arguments[0], strlen('--endpoint-file='));
} elseif ($arguments !== []) {
    fwrite(STDERR, "Usage: php sif/tests/run-uc007-query-errors-no-db.php [--endpoint-file=PATH]\n");
    exit(2);
}
$sourceBytes = file_get_contents($source);
if (!is_string($sourceBytes) || $sourceBytes === '') {
    throw new RuntimeException('Endpoint source is unavailable');
}
$sourceBlob = sha1('blob ' . strlen($sourceBytes) . "\0" . $sourceBytes);
$phpCommand = [PHP_BINARY];
$loadedIni = php_ini_loaded_file();
if (is_string($loadedIni) && $loadedIni !== '') {
    // Preserve the parent's extension setup when PHP is launched by a wrapper.
    array_push($phpCommand, '-c', $loadedIni);
}

$privateMessage = 'SYNTHETIC_PRIVATE_PASSWORD SQLSTATE[42S02] SELECT * FROM factura /private/runtime.ini';
$genericMessage = 'SIF invoice query failed';
$cases = [];
foreach (['GET', 'PUT', 'HEAD'] as $method) {
    $cases[] = ['name' => $method . ' rejected before config/database', 'method' => $method,
        'phase' => 'config', 'exception' => RuntimeException::class, 'code' => 0,
        'message' => $privateMessage, 'expected_status' => 405, 'expected_error' => 'Method not allowed'];
}
foreach ([
    ['Configuration RuntimeException', 'config', RuntimeException::class, 0, 500],
    ['Configuration Error', 'config', Error::class, 0, 500],
    ['Configuration unavailable', 'config', 'Prisma\\Sif\\Exception\\SifException', 503, 503],
    ['Database PDOException', 'factory', PDOException::class, 0, 500],
    ['Database unavailable', 'factory', RuntimeException::class, 503, 503],
    ['Unexpected Error', 'factory', Error::class, 0, 500],
    ['Unexpected exception with 4xx code', 'factory', RuntimeException::class, 403, 403],
    ['Unexpected exception with non-error code', 'factory', RuntimeException::class, 200, 500],
] as [$name, $phase, $exception, $code, $status]) {
    $cases[] = ['name' => $name, 'method' => 'POST', 'phase' => $phase,
        'exception' => $exception, 'code' => $code, 'message' => $privateMessage,
        'expected_status' => $status, 'expected_error' => $genericMessage];
}
foreach ([401 => 'Invalid internal API signature', 403 => 'Invoice access denied',
    404 => 'Invoice not found', 409 => 'Internal API request replay detected',
    422 => 'Invalid invoice search criteria', 503 => $privateMessage] as $status => $message) {
    $cases[] = ['name' => 'Domain SifException ' . $status, 'method' => 'POST', 'phase' => 'factory',
        'exception' => 'Prisma\\Sif\\Exception\\SifException', 'code' => $status, 'message' => $message,
        'expected_status' => $status, 'expected_error' => $status >= 500 ? $genericMessage : $message];
}

$temporary = sys_get_temp_dir() . '/uc007-query-errors-' . bin2hex(random_bytes(8));
mkdir($temporary . '/public/api/factures', 0700, true);
mkdir($temporary . '/src'); mkdir($temporary . '/config');
$endpoint = $temporary . '/public/api/factures/query.php';
file_put_contents($endpoint, $sourceBytes);
Assert::same($sourceBytes, file_get_contents($endpoint));
$autoload = '<?php require ' . var_export(dirname(__DIR__) . '/src/Http/JsonResponse.php', true)
    . '; require ' . var_export(dirname(__DIR__) . '/src/Exception/SifException.php', true)
    . '; require __DIR__ . "/factory.php";';
file_put_contents($temporary . '/src/autoload.php', $autoload);
file_put_contents($temporary . '/src/factory.php', <<<'PHP'
<?php
namespace Prisma\Sif\Database;
final class ConnectionFactory
{
    public static function make(array $config): \PDO
    {
        ++$GLOBALS['uc007_factory_calls'];
        $case = $GLOBALS['uc007_case'];
        $exception = $case['exception'];
        $error = new $exception($case['message'], $case['code']);
        $GLOBALS['uc007_created_exception'] = get_class($error);
        throw $error;
    }
}
PHP);
file_put_contents($temporary . '/config/sif.php', <<<'PHP'
<?php
++ $GLOBALS['uc007_config_calls'];
$case = $GLOBALS['uc007_case'];
if ($case['phase'] === 'config') {
    $exception = $case['exception'];
    $error = new $exception($case['message'], $case['code']);
    $GLOBALS['uc007_created_exception'] = get_class($error);
    throw $error;
}
return [];
PHP);
file_put_contents($temporary . '/entry.php', <<<'PHP'
<?php
$GLOBALS['uc007_case'] = json_decode($argv[1], true, 32, JSON_THROW_ON_ERROR);
$GLOBALS['uc007_config_calls'] = 0;
$GLOBALS['uc007_factory_calls'] = 0;
$GLOBALS['uc007_created_exception'] = null;
$_SERVER['REQUEST_METHOD'] = $GLOBALS['uc007_case']['method'];
ob_start();
require __DIR__ . '/public/api/factures/query.php';
$body = ob_get_clean();
echo json_encode(['status' => http_response_code(), 'body' => $body,
    'config_calls' => $GLOBALS['uc007_config_calls'], 'factory_calls' => $GLOBALS['uc007_factory_calls'],
    'created_exception' => $GLOBALS['uc007_created_exception']],
    JSON_THROW_ON_ERROR);
PHP);

$results = [];
try {
    foreach ($cases as $case) {
        try {
            $process = proc_open([...$phpCommand, $temporary . '/entry.php', json_encode($case, JSON_THROW_ON_ERROR)],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (!is_resource($process)) throw new RuntimeException('Could not start isolated endpoint fixture');
            fclose($pipes[0]); $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]);
            Assert::same(0, proc_close($process));
            Assert::same('', $stderr);
            $observed = json_decode($stdout, true, 32, JSON_THROW_ON_ERROR);
            Assert::same($case['expected_status'], $observed['status']);
            Assert::same($case['method'] === 'POST' ? 1 : 0, $observed['config_calls']);
            Assert::same($case['method'] === 'POST' && $case['phase'] === 'factory' ? 1 : 0, $observed['factory_calls']);
            Assert::same($case['method'] === 'POST' ? $case['exception'] : null, $observed['created_exception']);
            Assert::same(['ok' => false, 'error' => $case['expected_error']],
                json_decode($observed['body'], true, 32, JSON_THROW_ON_ERROR));
            Assert::same(false, str_contains($observed['body'], 'SYNTHETIC_PRIVATE_PASSWORD'));
            $results[] = ['name' => $case['name'], 'status' => 'PASS'];
        } catch (Throwable $error) {
            // The only payload values in failures are synthetic markers above.
            $results[] = ['name' => $case['name'], 'status' => 'FAIL', 'detail' => $error->getMessage()];
        }
    }
} finally {
    foreach (['entry.php', 'config/sif.php', 'src/autoload.php', 'src/factory.php', 'public/api/factures/query.php'] as $file) {
        unlink($temporary . '/' . $file);
    }
    foreach (['public/api/factures', 'public/api', 'public', 'config', 'src'] as $directory) rmdir($temporary . '/' . $directory);
    rmdir($temporary);
}
$failed = count(array_filter($results, static fn (array $result): bool => $result['status'] === 'FAIL'));
echo json_encode(['scope' => 'UC007_QUERY_ERROR_BOUNDARY_SYNTHETIC_NO_DB', 'php' => PHP_VERSION,
    'endpoint_blob' => $sourceBlob, 'passed' => count($results) - $failed, 'failed' => $failed,
    'tests' => $results, 'limitations' => ['CLI_FIXTURE_ONLY', 'NO_HTTP', 'NO_DATABASE', 'NO_HMAC_OR_NONCE_EXECUTION',
        'NO_UC080_QA', 'NO_HOSTING']],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === 0 ? 0 : 1);

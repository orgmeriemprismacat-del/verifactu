<?php
declare(strict_types=1);

/**
 * Full generic intent endpoint + actual JsonResponse, simulated HMAC/DB/services.
 * Proves exception serialization and fail-closed entrypoint ordering; it cannot
 * prove HTTP/TLS, authentic HMAC, bank settlement or real MySQL durability.
 */
$root = dirname(__DIR__);
$files = [
    'public/api/redsys/intents/create.php' => file_get_contents($root . '/public/api/redsys/intents/create.php'),
    'src/response.php' => file_get_contents($root . '/src/Http/JsonResponse.php'),
    'src/exception.php' => file_get_contents($root . '/src/Exception/SifException.php'),
    'src/guard.php' => file_get_contents($root . '/src/Service/RedsysGenericIntentSourceGuard.php'),
    'src/autoload.php' => <<<'SRC'
<?php
if (getenv('UC051_STAGE') === 'bootstrap') throw new RuntimeException('PRIVATE_PASSWORD_MUST_NOT_LEAK');
require_once __DIR__ . '/exception.php';
require_once __DIR__ . '/guard.php';
if (!in_array(getenv('UC051_STAGE'), ['response', 'no-response-auth'], true)) require_once __DIR__ . '/response.php';
require_once __DIR__ . '/mocks.php';
SRC,
    'config/sif.php' => <<<'SRC'
<?php
if (getenv('UC051_STAGE') === 'config') throw new RuntimeException('PRIVATE_PASSWORD_MUST_NOT_LEAK');
return ['internal_api' => [], 'redsys' => ['intent_create_roles' => ['FINANCE']]];
SRC,
    'src/mocks.php' => <<<'SRC'
<?php
namespace Prisma\Sif\Database {
    final class ConnectionFactory {
        public static function make($config) {
            $GLOBALS['events'][] = 'connection';
            if (getenv('UC051_STAGE') === 'connection') throw new \PDOException('PRIVATE_PASSWORD_MUST_NOT_LEAK');
            return new \stdClass();
        }
    }
}
namespace Prisma\Sif\Domain { final class UuidGenerator {} }
namespace Prisma\Sif\Repository {
    final class InternalApiRequestRepository {}
    final class RedsysPaymentIntentRepository {}
}
namespace Prisma\Sif\Service {
    final class InternalApiAuthenticator {
        public function __construct(...$args) {}
        public function authenticate(...$args) {
            $GLOBALS['events'][] = 'auth';
            return match (getenv('UC051_STAGE')) {
                'auth' => throw new \RuntimeException('PRIVATE_PASSWORD_MUST_NOT_LEAK'),
                'auth401', 'no-response-auth' => throw \Prisma\Sif\Exception\SifException::unauthorized('Authentication rejected'),
                'auth403' => throw \Prisma\Sif\Exception\SifException::forbidden('Authentication rejected'),
                'internal503' => throw \Prisma\Sif\Exception\SifException::unavailable('PRIVATE_PASSWORD_MUST_NOT_LEAK'),
                'role' => ['actor_id' => 'trusted-actor', 'roles' => ['VIEWER']],
                default => ['actor_id' => 'trusted-actor', 'roles' => ['FINANCE']],
            };
        }
    }
    final class RedsysPaymentIntentService {
        public function __construct(...$args) { $GLOBALS['events'][] = 'construct'; }
        public function create($db, $payload) {
            $GLOBALS['events'][] = 'generic-create';
            if (getenv('UC051_STAGE') === 'service') throw new \RuntimeException('PRIVATE_PASSWORD_MUST_NOT_LEAK');
            return ['created_by' => $payload['created_by']];
        }
    }
    final class RedsysPackPaymentIntentService {
        public function __construct(...$args) {}
        public function create($db, $payload) {
            $GLOBALS['events'][] = 'pack-create';
            if (getenv('UC051_STAGE') === 'pack') throw new \RuntimeException('PRIVATE_PASSWORD_MUST_NOT_LEAK');
            return ['created_by' => $payload['created_by']];
        }
    }
}
SRC,
    'harness.php' => <<<'SRC'
<?php
error_reporting(E_ALL);
final class FixtureInput {
    public $context;
    private int $offset = 0;
    public function stream_open($path, $mode, $options, &$opened): bool { return $path === 'php://input'; }
    public function stream_read($count): string {
        $body = (string) getenv('UC051_BODY');
        $piece = substr($body, $this->offset, $count);
        $this->offset += strlen($piece);
        return $piece;
    }
    public function stream_eof(): bool { return $this->offset >= strlen((string) getenv('UC051_BODY')); }
    public function stream_stat(): array { return []; }
}
stream_wrapper_unregister('php');
stream_wrapper_register('php', FixtureInput::class);
$GLOBALS['events'] = [];
ob_start();
register_shutdown_function(static function (): void {
    $body = ob_get_clean();
    echo json_encode(['status' => http_response_code(), 'body' => $body, 'events' => $GLOBALS['events']], JSON_THROW_ON_ERROR);
});
http_response_code(200);
$_SERVER['REQUEST_METHOD'] = getenv('UC051_STAGE') === 'method' ? 'GET' : 'POST';
if (getenv('UC051_STAGE') === 'missing-bootstrap') unlink(__DIR__ . '/src/autoload.php');
if (getenv('UC051_STAGE') === 'missing-config') unlink(__DIR__ . '/config/sif.php');
require __DIR__ . '/public/api/redsys/intents/create.php';
SRC,
];
foreach ($files as $source) if (!is_string($source)) throw new RuntimeException('Missing test source');
$tmp = sys_get_temp_dir() . '/uc051-generic-boundary-' . bin2hex(random_bytes(12));
// Stage, HTTP, raw JSON input, expected error, exactly ordered simulated side-effects.
$cases = [
    ['missing-bootstrap', 500, '{}', 'REDSYS_INTENT_CREATE_FAILED', []],
    ['missing-config', 500, '{}', 'REDSYS_INTENT_CREATE_FAILED', []],
    ['bootstrap', 500, '{}', 'REDSYS_INTENT_CREATE_FAILED', []],
    ['config', 500, '{}', 'REDSYS_INTENT_CREATE_FAILED', []],
    ['connection', 500, '{}', 'REDSYS_INTENT_CREATE_FAILED', ['connection']],
    ['auth', 500, '{}', 'REDSYS_INTENT_CREATE_FAILED', ['connection','auth']],
    ['internal503', 503, '{}', 'REDSYS_INTENT_CREATE_FAILED', ['connection','auth']],
    ['auth401', 401, '{}', 'Authentication rejected', ['connection','auth']],
    ['no-response-auth', 401, '{}', 'Authentication rejected', ['connection','auth']],
    ['auth403', 403, '{}', 'Authentication rejected', ['connection','auth']],
    ['role', 403, '{}', 'Redsys payment intent role is not authorized', ['connection','auth']],
    ['bad-json', 422, '{', 'Invalid JSON', ['connection','auth']],
    ['bad-source', 422, '{"source_type":["PACK"]}', 'Invalid Redsys source type', ['connection','auth']],
    ['dedicated', 422, '{"source_type":"CURS"}', 'Redsys source must use its dedicated payment intent endpoint', ['connection','auth']],
    ['service', 500, '{"source_type":"WITHDRAWN_COURSE_DEBT"}', 'REDSYS_INTENT_CREATE_FAILED', ['connection','auth','construct','generic-create']],
    ['pack', 500, '{"source_type":"PACK"}', 'REDSYS_INTENT_CREATE_FAILED', ['connection','auth','construct','pack-create']],
    ['response', 500, '{"source_type":"PACK"}', 'REDSYS_INTENT_CREATE_FAILED', ['connection','auth','construct','pack-create']],
    ['method', 405, '{}', 'Method not allowed', []],
    ['valid-pack', 200, '{"source_type":"PACK","created_by":"untrusted"}', null, ['connection','auth','construct','pack-create']],
    ['valid-debt', 200, '{"source_type":"WITHDRAWN_COURSE_DEBT"}', null, ['connection','auth','construct','generic-create']],
];
$passed = 0;
$failed = 0;
try {
    foreach ($files as $path => $source) {
        $target = $tmp . '/' . $path;
        if (!is_dir(dirname($target))) mkdir(dirname($target), 0700, true);
        if (file_put_contents($target, $source) !== strlen($source)) throw new RuntimeException('Cannot stage fixture');
    }
    foreach ($cases as [$stage, $status, $input, $error, $events]) {
        // Missing source fixtures are restored for every child, so stage order
        // doesn't alter results.
        foreach (['src/autoload.php', 'config/sif.php'] as $path) {
            $source = $files[$path];
            if (file_put_contents($tmp . '/' . $path, $source) !== strlen($source)) throw new RuntimeException('Fixture restore failed');
        }
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=1', $tmp . '/harness.php'],
            [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes, $tmp,
            ['UC051_STAGE' => $stage, 'UC051_BODY' => $input]);
        if (!is_resource($process)) throw new RuntimeException('Cannot run fixture');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($process);
        $result = json_decode($stdout, true);
        $body = is_array($result) ? json_decode((string) ($result['body'] ?? ''), true) : null;
        $valid = $exit === 0 && $stderr === '' && is_array($result) && is_array($body)
            && ($result['status'] ?? null) === $status && ($result['events'] ?? null) === $events
            && !str_contains($stdout, 'PRIVATE_PASSWORD_MUST_NOT_LEAK')
            && ($error === null
                ? ($body['ok'] ?? null) === true && ($body['intent']['created_by'] ?? null) === 'trusted-actor'
                : $body === ['ok' => false, 'error' => $error]);
        $valid ? $passed++ : $failed++;
        echo ($valid ? 'PASS ' : 'FAIL '), $stage, PHP_EOL;
    }
} finally {
    if (is_dir($tmp)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        rmdir($tmp);
    }
}
echo "UC-051 generic error boundary: {$passed} passed, {$failed} failed (real JsonResponse; mocked HMAC, DB and services)\n";
exit($failed === 0 && $passed === count($cases) ? 0 : 1);

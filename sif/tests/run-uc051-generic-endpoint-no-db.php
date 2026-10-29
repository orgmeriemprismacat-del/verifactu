<?php
declare(strict_types=1);

/** Execute the complete endpoint with fake transport/auth/storage; no HTTP/HMAC/MySQL. */
$root = dirname(__DIR__);
$endpoint = file_get_contents($root . '/public/api/redsys/intents/create.php');
$guard = file_get_contents($root . '/src/Service/RedsysGenericIntentSourceGuard.php');
$exception = file_get_contents($root . '/src/Exception/SifException.php');
if (!is_string($endpoint) || !is_string($guard) || !is_string($exception)) {
    throw new RuntimeException('Missing sources');
}
$tmp = sys_get_temp_dir() . '/uc051-entry-' . bin2hex(random_bytes(12));
$files = [
    'public/api/redsys/intents/create.php' => $endpoint,
    'src/guard.php' => $guard,
    'src/exception.php' => $exception,
    'config/sif.php' => '<?php return ["internal_api" => [], "redsys" => ["intent_create_roles" => ["FINANCE"]]];',
    'src/autoload.php' => <<<'SRC'
<?php
namespace Prisma\Sif\Database {
    final class ConnectionFactory { public static function make($config) { return new \stdClass(); } }
}
namespace Prisma\Sif\Domain { final class UuidGenerator {} }
namespace Prisma\Sif\Repository {
    final class InternalApiRequestRepository {}
    final class RedsysPaymentIntentRepository {}
}
namespace Prisma\Sif\Service {
    require __DIR__ . '/exception.php';
    require __DIR__ . '/guard.php';
    final class InternalApiAuthenticator {
        public function __construct(...$args) {}
        public function authenticate(...$args) {
            if (getenv('UC051_AUTH') === 'deny') {
                throw \Prisma\Sif\Exception\SifException::forbidden('Authentication rejected');
            }
            return ['actor_id' => 'trusted-actor', 'roles' => [getenv('UC051_ROLE')]];
        }
    }
    final class RedsysPaymentIntentService {
        public function __construct(...$args) { $GLOBALS['events'][] = 'construct'; }
        public function create($db, $payload) {
            $GLOBALS['events'][] = 'generic-create';
            return ['created_by' => $payload['created_by']];
        }
    }
    final class RedsysPackPaymentIntentService {
        public function __construct(...$args) {}
        public function create($db, $payload) {
            $GLOBALS['events'][] = 'pack-create';
            return ['created_by' => $payload['created_by']];
        }
    }
}
namespace Prisma\Sif\Http {
    final class JsonResponse {
        public static function send($data, $status = 200) {
            echo json_encode(['status' => $status, 'data' => $data, 'events' => $GLOBALS['events']], JSON_THROW_ON_ERROR);
        }
        public static function fromThrowable($e) { self::send(['ok' => false], $e->getCode()); }
    }
}
SRC,
    'harness.php' => <<<'SRC'
<?php
// Replace only the input stream in this child process. Endpoint bytes remain unchanged.
final class FixtureInput {
    public $context;
    private int $offset = 0;
    public function stream_open($path, $mode, $options, &$opened): bool { return $path === 'php://input'; }
    public function stream_read($count): string {
        $value = substr(getenv('UC051_BODY'), $this->offset, $count);
        $this->offset += strlen($value);
        return $value;
    }
    public function stream_eof(): bool { return $this->offset >= strlen(getenv('UC051_BODY')); }
    public function stream_stat(): array { return []; }
}
stream_wrapper_unregister('php');
stream_wrapper_register('php', FixtureInput::class);
$GLOBALS['events'] = [];
$_SERVER['REQUEST_METHOD'] = getenv('UC051_METHOD');
require __DIR__ . '/public/api/redsys/intents/create.php';
SRC,
];
$cases = [];
foreach (['CURS', 'USOC_ALUMNE', 'GRUP', 'REGAL', 'UNKNOWN', '', ' curs ', ' usoc_alumne ', 'grup', 'regal'] as $source) {
    $cases[] = [$source, json_encode(['source_type' => $source, 'created_by' => 'spoof']), 'POST', 'allow', 'FINANCE', 422, []];
}
$cases[] = ['PACK dispatch', '{"source_type":"PACK","created_by":"spoof"}', 'POST', 'allow', 'FINANCE', 200, ['construct', 'pack-create']];
$cases[] = ['PACK normalized', '{"source_type":" pack "}', 'POST', 'allow', 'FINANCE', 200, ['construct', 'pack-create']];
$cases[] = ['debt dispatch only (flags not exercised)', '{"source_type":"WITHDRAWN_COURSE_DEBT"}', 'POST', 'allow', 'FINANCE', 200, ['construct', 'generic-create']];
$cases[] = ['auth before dispatch', '{"source_type":"PACK"}', 'POST', 'deny', 'FINANCE', 403, []];
$cases[] = ['role before dispatch', '{"source_type":"PACK"}', 'POST', 'allow', 'OTHER', 403, []];
$cases[] = ['array source rejected without PHP warning', '{"source_type":["CURS"]}', 'POST', 'allow', 'FINANCE', 422, []];
$cases[] = ['object source rejected without PHP warning', '{"source_type":{"value":"PACK"}}', 'POST', 'allow', 'FINANCE', 422, []];
$cases[] = ['invalid JSON', '{', 'POST', 'allow', 'FINANCE', 422, []];
$cases[] = ['GET rejected', '{}', 'GET', 'allow', 'FINANCE', 405, []];
$passed = $failed = 0;
try {
    foreach ($files as $path => $content) {
        if (!is_dir(dirname($tmp . '/' . $path))) { mkdir(dirname($tmp . '/' . $path), 0700, true); }
        if (file_put_contents($tmp . '/' . $path, $content) !== strlen($content)) { throw new RuntimeException('Fixture write failed'); }
    }
    echo 'Endpoint blob: ', sha1('blob ' . strlen($endpoint) . "\0" . $endpoint), PHP_EOL;
    foreach ($cases as [$label, $body, $method, $auth, $role, $status, $events]) {
        $process = proc_open([PHP_BINARY, '-n', $tmp . '/harness.php'],
            [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes, $tmp,
            ['UC051_BODY' => $body, 'UC051_METHOD' => $method, 'UC051_AUTH' => $auth, 'UC051_ROLE' => $role]);
        if (!is_resource($process)) { throw new RuntimeException('Cannot start fixture'); }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($process);
        $data = json_decode($stdout, true);
        $ok = $exit === 0 && $stderr === '' && is_array($data)
            && $data['status'] === $status && $data['events'] === $events
            && ($status !== 200 || ($data['data']['intent']['created_by'] ?? null) === 'trusted-actor');
        if ($ok) { $passed++; } else { $failed++; }
        echo $ok ? 'PASS ' : 'FAIL ', $label, PHP_EOL;
    }
} finally {
    if (is_dir($tmp)) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) { $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); }
        rmdir($tmp);
    }
}
echo "UC-051 endpoint fixture: {$passed} passed, {$failed} failed (fake auth/storage, no HTTP)\n";
exit($failed === 0 && $passed === count($cases) ? 0 : 1);

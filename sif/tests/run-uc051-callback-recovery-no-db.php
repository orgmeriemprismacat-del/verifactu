<?php
declare(strict_types=1);

// Complete callback endpoint; simulated signature verification, storage and service.
// Proves control flow and transaction ordering, not MAC/MySQL/bank durability.
$root = dirname(__DIR__);
$endpoint = file_get_contents($root . '/public/api/redsys/callback.php');
$reviewService = file_get_contents($root . '/src/Service/RedsysSignedCallbackReviewService.php');
$exception = file_get_contents($root . '/src/Exception/SifException.php');
foreach ([$endpoint, $reviewService, $exception] as $source) {
    if (!is_string($source)) throw new RuntimeException('Missing recovery source');
}
$tmp = sys_get_temp_dir() . '/uc051-recovery-' . bin2hex(random_bytes(12));
$files = [
    'public/api/redsys/callback.php' => $endpoint,
    'src/review.php' => $reviewService,
    'src/exception.php' => $exception,
    'src/autoload.php' => '<?php require_once __DIR__ . "/mocks.php"; require_once __DIR__ . "/review.php";',
    'config/sif.php' => '<?php return ["redsys" => ["merchant_code" => "synthetic", "merchant_key" => "synthetic"]];',
    'src/mocks.php' => <<<'SRC'
<?php
namespace Prisma\Sif\Database {
    final class ConnectionFactory { public static function make($config) { return $GLOBALS['db']; } }
    final class FixtureDb extends \PDO {
        public bool $review = false;
        public ?array $incident = null;
        public int $incidentCalls = 0;
        public int $serviceCalls = 0;
        public int $settlements = 0;
        public int $released = 0;
        public bool $failIncident = false;
        public bool $failMark = false;
        public bool $failLookup = false;
        public string $mode = 'unknown';
        private ?array $snapshot = null;
        public function __construct() {}
        public function beginTransaction(): bool {
            if ($this->snapshot !== null) throw new \RuntimeException('Nested transaction');
            $this->snapshot = [$this->review, $this->incident]; return true;
        }
        public function inTransaction(): bool { return $this->snapshot !== null; }
        public function commit(): bool { $this->snapshot = null; return true; }
        public function rollBack(): bool {
            [$this->review, $this->incident] = $this->snapshot;
            $this->snapshot = null; return true;
        }
        public function prepare(string $query, array $options = []): \PDOStatement|false {
            // On unknown/mismatch/conflict there is no matching canonical
            // late-authorized notification to reuse. Production looks this up
            // before deciding to repair the generic signed-review incident.
            $kind = str_contains($query, 'FROM redsys_notifications')
                ? 'canonical-notification'
                : (str_contains($query, 'FROM errors_verifactu WHERE IDEMPOTENCY_KEY = ?')
                    ? 'incident' : null);
            if ($kind === null) throw new \RuntimeException('Unexpected SQL');
            if ($this->failLookup) throw new \RuntimeException('Synthetic lookup failure');
            return new FixtureStatement($this, $kind);
        }
    }
    final class FixtureStatement extends \PDOStatement {
        public function __construct(private FixtureDb $db, private string $kind) {}
        public function execute(?array $params = null): bool {
            $expected = $this->kind === 'canonical-notification'
                ? ['051000000001', '051000000001']
                : ['REDSYS_SIGNED_REVIEW|051000000001|' . str_repeat('a', 32)];
            if ($params !== $expected) throw new \RuntimeException('Wrong review binding');
            return true;
        }
        public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
            return $this->kind === 'canonical-notification'
                ? false // no late-authorized REVIEW notification in these paths
                : ($this->db->incident ?? false);
        }
    }
}
namespace Prisma\Sif\Domain { final class UuidGenerator {} }
namespace Prisma\Sif\Repository {
    require __DIR__ . '/exception.php';
    final class RedsysPaymentIntentRepository {}
    final class RedsysNotificationRepository {}
    final class RedsysCallbackQueueRepository { public function __construct(...$args) {} }
    final class RedsysSignedCallbackEvidenceRepository {
        public function archiveVerified($db, $payload, $retired = false) {
            if ($retired) $db->review = true;
            return ['ds_order' => '051000000001', 'payload_hash' => str_repeat('a',64), 'duplicate' => $db->review, 'review_required' => $db->review];
        }
        public function markReview($db, $order, $hash): void {
            if ($db->failMark) throw new \RuntimeException('Synthetic mark failure');
            $db->review = true;
        }
    }
    final class IncidentRepository {
        public function openDetailedWithJournal($db, $payload): void {
            $db->incidentCalls++;
            $owns = !$db->inTransaction();
            if ($owns) $db->beginTransaction();
            try {
                if ($db->failIncident) throw new \RuntimeException('Synthetic incident failure');
                $db->incident = ['SOURCE_TYPE' => $payload['source_type'], 'SOURCE_ID' => $payload['source_id'],
                    'TIPUS_INCIDENCIA' => $payload['type'], 'DETAILS' => $payload['message']];
                if ($owns) $db->commit();
            } catch (\Throwable $error) {
                if ($owns && $db->inTransaction()) $db->rollBack();
                throw $error;
            }
        }
    }
}
namespace Prisma\Sif\Service {
    final class RedsysSignatureValidator {
        public function __construct(...$args) {}
        public function decodeAndVerify($payload) { return ['ds_order' => '051000000001']; }
    }
    final class RedsysOrderCriticalSection {
        public static function acquire($db, $order) { return 'synthetic-lock'; }
        public static function release($db, $name) { $db->released++; }
    }
    final class RedsysCallbackService {
        public function __construct(...$args) {}
        public function receiveCallback($db, $payload, $valid) {
            $db->serviceCalls++;
            $message = match ($db->mode) {
                'unknown' => 'Unknown Redsys payment intent',
                'mismatch' => 'Redsys callback does not match payment intent',
                'conflict' => 'Contradictory Redsys callback for existing DS_ORDER',
                default => null,
            };
            if ($message !== null) throw \Prisma\Sif\Exception\SifException::validation($message);
            $db->settlements++;
            return ['ok' => true, 'status' => 'VALIDATED'];
        }
    }
}
namespace Prisma\Sif\Http {
    final class JsonResponse {
        public static function send($data, $status = 200): void { $GLOBALS['responses'][] = [$status, $data]; }
        public static function fromThrowable($error): void { self::send(['error' => get_class($error)], 500); }
    }
}
SRC,
    'harness.php' => <<<'SRC'
<?php
require __DIR__ . '/src/autoload.php';
use Prisma\Sif\Database\FixtureDb;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;
use Prisma\Sif\Service\RedsysSignedCallbackReviewService;
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [];
$passed = $failed = 0;
function check($name, $ok): void {
    global $passed, $failed;
    if ($ok) $passed++; else $failed++;
    echo ($ok ? 'PASS ' : 'FAIL '), $name, PHP_EOL;
}
function invokeEndpoint($db): array {
    $GLOBALS['db'] = $db; $GLOBALS['responses'] = [];
    // Capture the native fail-closed response even if autoload/JsonResponse
    // are unavailable; keep the success spy for the simulated collaborators.
    ob_start();
    http_response_code(200);
    require __DIR__ . '/public/api/redsys/callback.php';
    $raw = ob_get_clean();
    if ($raw !== '') {
        $GLOBALS['responses'][] = [http_response_code(), json_decode($raw, true, 512, JSON_THROW_ON_ERROR)];
    }
    return $GLOBALS['responses'];
}
ob_start();
foreach (['unknown', 'mismatch', 'conflict'] as $mode) {
    $db = new FixtureDb(); $db->mode = $mode; $db->failIncident = true;
    $response = invokeEndpoint($db);
    check($mode . ': failure retains durable review', $db->review && $db->incident === null && !$db->inTransaction()
        && $response[0][0] === 500 && $db->released === 1);
    // Model a later authoritative intent now becoming eligible. Quarantine
    // must stop re-entry despite that changed business state.
    $db->mode = 'valid'; $db->failIncident = false;
    $response = invokeEndpoint($db);
    check($mode . ': retry repairs incident without settlement', $db->review && $db->incident !== null
        && $db->serviceCalls === 1 && $db->settlements === 0 && $db->released === 2
        && $response === [[200, ['ok' => true, 'duplicate' => true, 'ds_order' => '051000000001', 'status' => 'REVIEW', 'queue_status' => null]]]);
    $incident = $db->incident; $calls = $db->incidentCalls;
    invokeEndpoint($db);
    check($mode . ': repeated retry preserves original incident', $db->incident === $incident && $db->incidentCalls === $calls
        && $db->serviceCalls === 1 && $db->settlements === 0 && $db->released === 3);
}
$db = new FixtureDb(); $db->review = true;
$db->incident = ['SOURCE_TYPE' => 'REDSYS', 'SOURCE_ID' => 'wrong', 'TIPUS_INCIDENCIA' => 'REDSYS_SIGNED_REVIEW', 'DETAILS' => '{}'];
$response = invokeEndpoint($db);
check('incident identity conflict fails closed', $response[0][0] === 500 && $db->review && $db->incidentCalls === 0 && $db->serviceCalls === 0);
$db = new FixtureDb(); $db->review = true; $db->failLookup = true;
$response = invokeEndpoint($db);
check('lookup failure fails closed', $response[0][0] === 500 && $db->review && $db->serviceCalls === 0 && $db->released === 1);
$db = new FixtureDb(); $db->failMark = true;
$response = invokeEndpoint($db);
check('marker failure returns error and releases lock', $response[0][0] === 500 && !$db->inTransaction() && $db->incidentCalls === 0 && $db->released === 1);
$db = new FixtureDb(); $db->beginTransaction();
try {
    (new RedsysSignedCallbackReviewService(new RedsysSignedCallbackEvidenceRepository(), new IncidentRepository()))
        ->quarantine($db, '051000000001', str_repeat('a',64), 'UNKNOWN_SIF_INTENT');
    $rejected = false;
} catch (RuntimeException $error) { $rejected = $error->getMessage() === 'REDSYS_REVIEW_REQUIRES_OWN_TRANSACTION'; }
check('nested transaction rejected without rolling caller back', $rejected && $db->inTransaction() && !$db->review && $db->incidentCalls === 0);
$db->rollBack();
$content = ob_get_clean();
echo $content, "UC-051 recovery fixture: {$passed} passed, {$failed} failed\n";
exit($failed === 0 && $passed === 13 ? 0 : 1);
SRC,
];
try {
    foreach ($files as $path => $content) {
        if (!is_dir(dirname($tmp . '/' . $path))) mkdir(dirname($tmp . '/' . $path), 0700, true);
        if (file_put_contents($tmp . '/' . $path, $content) !== strlen($content)) throw new RuntimeException('Fixture write failed');
    }
    echo 'Callback blob: ', sha1('blob ' . strlen($endpoint) . "\0" . $endpoint), PHP_EOL;
    $process = proc_open([PHP_BINARY, $tmp . '/harness.php'],
        [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes, $tmp);
    if (!is_resource($process)) throw new RuntimeException('Cannot start fixture');
    fclose($pipes[0]); $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($process);
    echo $stdout;
    if ($stderr !== '') fwrite(STDERR, $stderr);
} finally {
    if (is_dir($tmp)) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        rmdir($tmp);
    }
}
exit($exit === 0 && $stderr === '' ? 0 : 1);

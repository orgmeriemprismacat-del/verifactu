<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Offline\RedsysIngress;

// Real production classes; only PDO and the business processor are simulated.
// This suite does NOT establish MySQL locking, fiscal settlement or FTP/E2E.
foreach ([
    'Exception/SifException.php',
    'Exception/StaleRedsysJobClaimException.php',
    'Service/RedsysJobProcessor.php',
    'Service/RedsysOrderCriticalSection.php',
    'Service/RedsysWorkerResultClassifier.php',
    'Repository/RedsysCallbackQueueRepository.php',
    'Repository/RedsysSignedCallbackEvidenceRepository.php',
    'Service/RedsysCallbackWorker.php',
] as $file) {
    require_once dirname(__DIR__) . '/src/' . $file;
}

use Prisma\Sif\Exception\StaleRedsysJobClaimException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;
use Prisma\Sif\Service\RedsysCallbackWorker;
use Prisma\Sif\Service\RedsysJobProcessor;

final class ScriptedPdo extends \PDO
{
    public bool $transaction = false;
    public array $calls = [];
    public ?\Closure $onCommit = null;
    public function __construct(public \Closure $executeSql) {}
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new ScriptedStatement($this, preg_replace('/\s+/', ' ', trim($query)));
    }
    public function beginTransaction(): bool
    {
        check(!$this->transaction, 'Unexpected nested transaction');
        return $this->transaction = true;
    }
    public function commit(): bool
    {
        check($this->transaction, 'Commit without transaction');
        $this->transaction = false;
        if ($this->onCommit !== null) ($this->onCommit)();
        return true;
    }
    public function rollBack(): bool { $this->transaction = false; return true; }
    public function inTransaction(): bool { return $this->transaction; }
}
final class ScriptedStatement extends \PDOStatement
{
    private array $result = [];
    public function __construct(private ScriptedPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->db->calls[] = [$this->sql, $params ?? []];
        $this->result = ($this->db->executeSql)($this->sql, $params ?? []);
        return true;
    }
    public function fetchColumn(int $column = 0): mixed { return $this->result['column'] ?? false; }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    { return $this->result['row'] ?? false; }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    { return $this->result['rows'] ?? []; }
    public function rowCount(): int { return $this->result['affected'] ?? 0; }
}
function check(bool $condition, string $message): void
{
    if (!$condition) throw new \RuntimeException($message);
}
function queue(): RedsysCallbackQueueRepository
{
    // UUID generator is not used by recovery/claim validation/terminal updates.
    return (new \ReflectionClass(RedsysCallbackQueueRepository::class))->newInstanceWithoutConstructor();
}
function payload(): array
{
    $parameters = base64_encode('{"Ds_Order":"1234OLD901","Ds_Amount":"1990"}');
    // Already-verified input fixture: cryptographic verification is tested separately.
    return [
        'ds_order' => '1234OLD901', 'amount' => '19.90', 'response_code' => '0000',
        'signature_version' => 'HMAC_SHA256_V1', 'payload_hash' => hash('sha256', $parameters),
        'currency' => 'EUR', 'terminal' => '1', 'merchant_code' => '123456789',
        'redsys' => ['merchant_parameters' => $parameters, 'received_signature' => 'fixture-mac'],
    ];
}
function journalDatabase(array &$state, array &$commits): ScriptedPdo
{
    $db = new ScriptedPdo(static function (string $sql, array $params) use (&$state): array {
        if (str_starts_with($sql, 'INSERT INTO redsys_signed_callback_evidence')) {
            if ($state !== []) {
                $duplicate = new \PDOException('Duplicate fixture');
                $duplicate->errorInfo = ['23000', 1062, 'Duplicate fixture'];
                throw $duplicate;
            }
            $state = ['json' => $params[5], 'status' => $params[6] ?? 'CAPTURED'];
            return ['affected' => 1];
        }
        if (str_starts_with($sql, 'SELECT SIGNED_PAYLOAD_JSON')) return ['column' => $state['json']];
        if (str_starts_with($sql, 'SELECT STATUS FROM redsys_signed_callback_evidence')) return ['column' => $state['status']];
        if (str_starts_with($sql, 'UPDATE redsys_signed_callback_evidence')) {
            $affected = $state['status'] === 'REVIEW_REQUIRED' ? 0 : 1;
            $state['status'] = 'REVIEW_REQUIRED';
            return ['affected' => $affected];
        }
        throw new \RuntimeException('Unexpected journal SQL: ' . $sql);
    });
    $db->onCommit = static function () use (&$state, &$commits): void { $commits[] = $state; };
    return $db;
}

$tests = [];
$tests['retired key is quarantined in the FIRST durable commit'] = static function (): void {
    $state = $commits = [];
    $db = journalDatabase($state, $commits);
    $result = (new RedsysSignedCallbackEvidenceRepository())->archiveVerified($db, payload(), true);
    check(($commits[0]['status'] ?? '') === 'REVIEW_REQUIRED', 'Crash window: first commit published CAPTURED');
    check($result['review_required'] === true && !$result['duplicate'], 'Incorrect first receipt status');
};
$tests['duplicate custody can escalate but can NEVER downgrade review'] = static function (): void {
    $state = $commits = [];
    $db = journalDatabase($state, $commits);
    $repository = new RedsysSignedCallbackEvidenceRepository();
    $repository->archiveVerified($db, payload());
    check($state['status'] === 'CAPTURED', 'Modern custody changed');
    $retired = $repository->archiveVerified($db, payload(), true);
    check($retired['duplicate'] && $retired['review_required'], 'Retired-key duplicate did not escalate');
    $again = $repository->archiveVerified($db, payload());
    check($again['duplicate'] && $again['review_required'], 'Replay downgraded review');
    check(count(array_unique(array_column($commits, 'json'))) === 1, 'Signed evidence was overwritten');
};
$tests['lost HTTP response preserves quarantine on the next connection'] = static function (): void {
    $state = $commits = [];
    $db = journalDatabase($state, $commits);
    $db->onCommit = static function () use (&$state, &$commits): void {
        $commits[] = $state;
        throw new \RuntimeException('SIMULATED_RESPONSE_LOST_AFTER_COMMIT');
    };
    try {
        (new RedsysSignedCallbackEvidenceRepository())->archiveVerified($db, payload(), true);
        throw new \LogicException('Fault injection was not reached');
    } catch (\RuntimeException $exception) {
        check($exception->getMessage() === 'SIMULATED_RESPONSE_LOST_AFTER_COMMIT', 'Unexpected failure');
    }
    $reconnected = journalDatabase($state, $commits);
    $replay = (new RedsysSignedCallbackEvidenceRepository())->archiveVerified($reconnected, payload());
    check($replay['duplicate'] && $replay['review_required'], 'Crash allowed replay to become settleable');
};
$tests['targeted recovery does not steal a live DS_ORDER lock'] = static function (): void {
    $writes = 0;
    $db = new ScriptedPdo(static function (string $sql, array $params) use (&$writes): array {
        if (str_starts_with($sql, 'SELECT GET_LOCK')) {
            check($params[1] === 0, 'Reaper must not wait on active workers');
            return ['column' => 0];
        }
        if (str_starts_with($sql, 'UPDATE redsys_callback_queue')) { $writes++; return ['affected' => 1]; }
        throw new \RuntimeException('Unexpected recovery SQL: ' . $sql);
    });
    $recovered = queue()->recoverStaleLockByDsOrder($db, '1234LIVE', new \DateTimeImmutable('2026-10-14T10:00:00Z'));
    check($recovered === 0 && $writes === 0, 'Reaper stole an active processing claim');
};
$tests['global recovery skips live worker and recovers abandoned worker'] = static function (): void {
    $locked = false; $writes = [];
    $liveName = 'sif:redsys:order:' . substr(hash('sha256', '1234LIVE'), 0, 40);
    $db = new ScriptedPdo(static function (string $sql, array $params) use (&$locked, &$writes, $liveName): array {
        if (str_starts_with($sql, 'SELECT DISTINCT n.DS_ORDER')) return ['rows' => ['1234LIVE', '1234DEAD']];
        if (str_starts_with($sql, 'SELECT GET_LOCK')) {
            check($params[1] === 0, 'Recovery must be nonblocking');
            $locked = $params[0] !== $liveName;
            return ['column' => $locked ? 1 : 0];
        }
        if (str_starts_with($sql, 'SELECT RELEASE_LOCK')) { check($locked, 'Unowned release'); $locked = false; return ['column' => 1]; }
        if (str_starts_with($sql, 'UPDATE redsys_callback_queue')) {
            check($locked, 'Global reaper writes without the shared lock');
            check($params[1] === '1234DEAD', 'Wrong recovered order');
            $writes[] = $params[1]; return ['affected' => 1];
        }
        throw new \RuntimeException('Unexpected global recovery SQL: ' . $sql);
    });
    $count = queue()->recoverStaleLocks($db, new \DateTimeImmutable('2026-10-14T10:00:00Z'));
    check($count === 1 && $writes === ['1234DEAD'] && !$locked, 'Recovery did not isolate live/dead jobs');
};
function exerciseWorker(bool $ownsClaim): array
{
    $locked = false;
    $processor = new class implements RedsysJobProcessor {
        public int $calls = 0;
        public function process(\PDO $sifDb, array $job): array
        {
            $this->calls++;
            return ['ok' => true, 'uuid_factura' => 'fixture-invoice', 'uuid_payment' => 'fixture-payment'];
        }
    };
    $db = new ScriptedPdo(static function (string $sql, array $params) use (&$locked, $ownsClaim): array {
        if (str_starts_with($sql, 'SELECT GET_LOCK')) { $locked = true; return ['column' => 1]; }
        if (str_starts_with($sql, 'SELECT RELEASE_LOCK')) { check($locked, 'Unowned release'); $locked = false; return ['column' => 1]; }
        check($locked, 'Worker query outside shared lock');
        if (str_starts_with($sql, 'SELECT 1 FROM redsys_callback_queue')) return ['column' => $ownsClaim ? 1 : false];
        if (str_contains($sql, 'FROM redsys_payment_intent')) return ['row' => false];
        if (str_contains($sql, 'FROM redsys_signed_callback_evidence')) return ['rows' => []];
        if (str_starts_with($sql, 'UPDATE redsys_callback_queue')) return ['affected' => $ownsClaim ? 1 : 0];
        throw new \RuntimeException('Unexpected worker SQL: ' . $sql);
    });
    // These success/stale paths must never access incidents or a redactor.
    // Leaving those properties uninitialized makes any such access a failure.
    $worker = (new \ReflectionClass(RedsysCallbackWorker::class))->newInstanceWithoutConstructor();
    foreach (['queue' => queue(), 'processor' => $processor, 'maxAttempts' => 5] as $name => $value) {
        (new \ReflectionProperty($worker, $name))->setValue($worker, $value);
    }
    $stale = false; $result = null;
    try {
        $result = (new \ReflectionMethod($worker, 'processClaimedJob'))->invoke($worker, $db, [
            'ID' => 42, 'DS_ORDER' => '1234WORKER', 'LOCKED_BY' => 'worker-a', 'ATTEMPTS' => 1,
        ], new \DateTimeImmutable('2026-10-14T10:00:00Z'));
    } catch (StaleRedsysJobClaimException) { $stale = true; }
    check(!$locked, 'Order lock leaked');
    return [$processor->calls, $stale, $result];
}
$tests['superseded claim cannot reach the business processor'] = static function (): void {
    [$calls, $stale] = exerciseWorker(false);
    check($stale && $calls === 0, 'Stale worker reached fiscal processor before fencing');
};
$tests['owned pre-migration job still completes once'] = static function (): void {
    [$calls, $stale, $result] = exerciseWorker(true);
    check(!$stale && $calls === 1 && $result['ok'] === true, 'Valid recovery path was broken');
};

$tests['HTTP ingress persists retired-key restriction before incident recovery'] = static function (): void {
    $source = file_get_contents(dirname(__DIR__) . '/public/api/redsys/callback.php');
    check(is_string($source), 'Callback source missing');
    check(str_contains($source, 'archiveVerified($db, $payload, $verifiedUsingRetiredKey)'),
        'HTTP ingress did not pass the retired-key trust restriction');
    $archive = strpos($source, 'archiveVerified(');
    $incident = strpos($source, "$" . "quarantineSigned('LEGACY_SIGNING_KEY')");
    $reviewReplay = strpos($source, "if ($" . "evidence['review_required'])");
    check(is_int($archive) && is_int($incident) && is_int($reviewReplay)
        && $archive < $incident && $incident < $reviewReplay,
        'Retired-key replay would skip recovery of a failed incident transaction');
};

$failed = 0;
foreach ($tests as $name => $test) {
    try { $test(); echo "[PASS] {$name}\n"; }
    catch (\Throwable $exception) { $failed++; echo "[FAIL] {$name}: {$exception->getMessage()}\n"; }
}
echo (count($tests) - $failed) . ' passed, ' . $failed . " failed (offline scripted PDO, no MySQL/E2E)\n";
exit($failed === 0 ? 0 : 1);

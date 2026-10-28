<?php

declare(strict_types=1);

/**
 * UC-030 consumes the UC-074/075 cancellation writer and the UC-077 worker.
 * This is a local transition/queue-boundary regression, not a second emitter.
 * No PDO connection, transport, unlock operation or runtime configuration is used.
 *
 * Default: require fail-closed invariants WITHOUT a human continuation receipt.
 * --require-recovery preserves the original diagnostic: this isolated fixture
 * must refuse unreviewed recovery. The complete reviewed circuit now lives in
 * run-uc030-offline.php --require-recovery, with its explicit synthetic policy.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
$arguments = array_slice($argv, 1);
if ($arguments !== [] && $arguments !== ['--require-recovery']) {
    fwrite(STDERR, "Usage: php sif/tests/run-uc030-rejected-cancellation-boundary-no-db.php [--require-recovery]\n");
    exit(2);
}
$requireRecovery = $arguments === ['--require-recovery'];
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Aeat\SerialWorker;
use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\AeatRejectedHeadPolicy;
use Prisma\Sif\Service\FiscalRecordPayloadBuilder;
use Prisma\Sif\Service\FiscalRecordTransitionValidator;

final class Uc030BoundaryStatement extends PDOStatement
{
    public function __construct(private mixed $value, private ?array $expectedParams = null)
    {
    }

    public function execute(?array $params = null): bool
    {
        if ($this->expectedParams !== null && $params !== $this->expectedParams) {
            throw new RuntimeException('Unexpected queue-boundary query parameters');
        }
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->value;
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->value;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (!is_array($this->value) || !array_is_list($this->value)) {
            throw new RuntimeException('Unexpected queue-boundary row-set fetch');
        }
        return $this->value;
    }
}

/** A strict query model. Unknown SQL fails instead of silently passing. */
final class Uc030BoundaryPdo extends PDO
{
    public array $queue = [
        ['ID' => 1, 'STATUS' => 'DEAD_LETTER', 'ATTEMPTS' => 1, 'IS_DUE' => 1],
        ['ID' => 2, 'STATUS' => 'PENDING', 'ATTEMPTS' => 0, 'IS_DUE' => 1],
    ];
    public array $calls = [];
    public int $releases = 0;
    public int $initializations = 0;

    public function __construct()
    {
        // Deliberately do not construct a real database connection.
    }

    public function query(
        string $query,
        ?int $fetchMode = null,
        mixed ...$fetchModeArgs
    ): PDOStatement|false {
        $this->calls[] = $query;
        $normalized = preg_replace('/\s+/', ' ', trim($query));
        if ($normalized === 'SELECT DATABASE()') {
            return new Uc030BoundaryStatement('uc030_synthetic_no_connection');
        }
        throw new RuntimeException('Unexpected queue-boundary query: ' . $query);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->calls[] = $query;
        $normalized = preg_replace('/\s+/', ' ', trim($query));
        if ($query === 'SELECT GET_LOCK(?, 0)') {
            return new Uc030BoundaryStatement(1);
        }
        if ($query === 'SELECT RELEASE_LOCK(?)') {
            ++$this->releases;
            return new Uc030BoundaryStatement(1);
        }
        if ($normalized === "SELECT *, (NEXT_RETRY_AT IS NULL OR NEXT_RETRY_AT <= NOW()) AS IS_DUE FROM fiscal_queue WHERE STATUS <> 'SENT' ORDER BY ID LIMIT 1") {
            foreach ($this->queue as $item) {
                if ($item['STATUS'] !== 'SENT') return new Uc030BoundaryStatement($item, []);
            }
            return new Uc030BoundaryStatement(false, []);
        }
        if ($normalized === "SELECT DISTINCT ACTION FROM sif_audit_event WHERE RESOURCE_TYPE = 'FISCAL_QUEUE' AND RESOURCE_ID = ? AND ACTION IN (?)") {
            // OFF still inspects the integrated UC031 certificate family, but
            // this boundary fixture deliberately contains no resolution proof.
            return new Uc030BoundaryStatement([], ['1', 'FISCAL_QUEUE_TERMINAL_RESOLVED']);
        }
        throw new RuntimeException('Unexpected queue-boundary statement: ' . $query);
    }

    public function exec(string $statement): int|false
    {
        $this->calls[] = $statement;
        if ($statement === 'INSERT IGNORE INTO aeat_worker_state (ID) VALUES (1)') {
            ++$this->initializations;
            return 0;
        }
        throw new RuntimeException('Unexpected queue-boundary mutation: ' . $statement);
    }
}

final class Uc030BoundaryTransport implements AeatTransport
{
    public int $calls = 0;

    public function send(array $fiscalPayload): array
    {
        ++$this->calls;
        throw new RuntimeException('UC-030 boundary probe must never call a transport');
    }
}

$passed = $failed = 0;
$check = static function (bool $condition, string $label) use (&$passed, &$failed): void {
    if ($condition) {
        ++$passed;
        echo '[PASS] ' . $label . PHP_EOL;
    } else {
        ++$failed;
        echo '[FAIL] ' . $label . PHP_EOL;
    }
};
$denied = static function (callable $operation, string $label) use ($check): void {
    try {
        $operation();
    } catch (SifException $error) {
        $check($error->getCode() === 409, $label);
        return;
    }
    $check(false, $label);
};

try {
    $validator = new FiscalRecordTransitionValidator();
    $payloads = new FiscalRecordPayloadBuilder();
    foreach (['ALTA', 'ANULACIO'] as $type) {
        $invoice = [
            'UUID_FACTURA' => '00000000-0000-4000-8000-000000000030',
            'NUM_VISIBLE' => 'UC030/SYNTHETIC',
            'ESTAT_FACTURA' => $type === 'ANULACIO' ? 'CANCELLED' : 'ISSUED',
            'ESTAT_AEAT' => 'REJECTED',
        ];
        $previous = [
            'ID' => 1, 'FISCAL_ORDER' => 1, 'TIPUS_REGISTRE' => $type,
            'HASH_FACT' => str_repeat('a', 64), 'ESTAT_AEAT' => 'REJECTED',
            'QUEUE_STATUS' => 'DEAD_LETTER', 'QUEUE_ATTEMPTS' => 1,
            // A transition-only sentinel, not evidence accepted by the origin guard.
            'PAYLOAD_JSON' => '{"aeat":{"type":"RegistroAlta"}}',
        ];
        $input = ['reason' => 'SYNTHETIC_TEST_ONLY', 'cancellation_mode' => 'RECHAZO_PREVIO'];
        $payload = $payloads->cancellation($invoice, $previous, $input);
        $validator->validate($invoice, $previous, $payload);
        $check(true, $type . ': explicit RECHAZO_PREVIO passes the local transition boundary');

        foreach ([[], ['cancellation_mode' => 'NORMAL']] as $ordinary) {
            $ordinaryPayload = $payloads->cancellation($invoice, $previous,
                $ordinary + ['reason' => 'SYNTHETIC_TEST_ONLY']);
            $denied(static fn () => $validator->validate($invoice, $previous, $ordinaryPayload),
                $type . ': ' . ($ordinary === [] ? 'omitted mode' : 'explicit NORMAL') . ' denied after rejection');
        }

        foreach (['REVIEW', 'PROCESSING'] as $queueState) {
            $uncertain = array_replace($previous, ['QUEUE_STATUS' => $queueState]);
            foreach (['NORMAL', 'RECHAZO_PREVIO', 'SIN_REGISTRO_PREVIO'] as $mode) {
                $uncertainPayload = $payloads->cancellation($invoice, $uncertain,
                    ['reason' => 'SYNTHETIC_TEST_ONLY', 'cancellation_mode' => $mode]);
                $denied(static fn () => $validator->validate($invoice, $uncertain, $uncertainPayload),
                    $type . ': ' . $queueState . ' denies ' . $mode);
            }
        }
    }

    $db = new Uc030BoundaryPdo();
    $transport = new Uc030BoundaryTransport();
    $before = $db->queue;
    $result = (new SerialWorker($db, $transport, 3, 60, 3600, 'preproduction', null,
        new AeatRejectedHeadPolicy(['enabled' => false])))->runOnce();
    $check(($result['ok'] ?? null) === false && ($result['processed'] ?? null) === false,
        'worker refuses to process behind a rejected DEAD_LETTER head');
    $check(($result['reason'] ?? null) === 'HEAD_REQUIRES_REVIEW' && ($result['queue_id'] ?? null) === 1,
        'worker reports the rejected predecessor requiring review');
    $check($db->queue === $before,
        'head and pending successor remain unchanged; no synthetic unlock or claim');
    $check($transport->calls === 0,
        'neither rejected predecessor nor corrected successor reaches transport');
    $check($db->releases === 1,
        'worker releases its advisory lock after refusing the blocked head');
    $check($db->initializations === 1 && count($db->calls) === 6,
        'strict PDO model permits only identity, lock, worker initialization, head/evidence reads and release');

    $recoveryBlocked = ($result['reason'] ?? null) === 'HEAD_REQUIRES_REVIEW'
        && $db->queue[1]['STATUS'] === 'PENDING' && $transport->calls === 0;
    $check($recoveryBlocked, 'unreviewed recovery remains blocked by the real worker');
    if ($recoveryBlocked) {
        echo '[BLOCKED_UNREVIEWED] UC-030: RECHAZO_PREVIO can pass local validation, '
            . 'but the corrected successor remains behind the rejected DEAD_LETTER head. '
            . 'An explicit validated continuation receipt is required; '
            . 'this isolated fixture provides none and never unlocks or resends.' . PHP_EOL;
    }
    echo json_encode([
        'use_case' => 'UC-030',
        'scope' => 'real transition/serial-worker boundary with strict PDO model',
        'safety_passed' => $passed,
        'safety_failed' => $failed,
        'unreviewed_recovery' => $recoveryBlocked ? 'BLOCKED' : 'REVIEW_REQUIRED',
        'require_recovery' => $requireRecovery,
        'database_connections' => 0,
        'transport_calls' => $transport->calls,
        'environment_acceptance' => 'NOT_EXECUTED',
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
    if ($requireRecovery && $recoveryBlocked) {
        fwrite(STDERR, "[FAIL] This isolated fixture has no review receipt. Use run-uc030-offline.php --require-recovery for the reviewed circuit.\n");
    }
    exit($failed > 0 || ($requireRecovery && $recoveryBlocked) ? 1 : 0);
} catch (Throwable $error) {
    fwrite(STDERR, '[FAIL] UC-030 boundary execution: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}

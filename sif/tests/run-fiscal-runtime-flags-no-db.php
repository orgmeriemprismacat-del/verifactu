<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\FiscalRuntimeFlags;

function check(bool $result, string $label): void {
    if (!$result) {
        throw new RuntimeException($label);
    }
    echo "PASS: ", $label, PHP_EOL;
}

// Initialize once before overriding flags for this process-only matrix.
require_once dirname(__DIR__) . '/config/load-runtime-secrets.php';

foreach (['SIF_AEAT_ENABLED', 'SIF_FISCAL_QR_ENABLED'] as $name) {
    $old = getenv($name);
    $read = $name === 'SIF_AEAT_ENABLED'
        ? [FiscalRuntimeFlags::class, 'aeatEnabled']
        : [FiscalRuntimeFlags::class, 'qrEnabled'];
    try {
        putenv($name);
        check($read() === true, $name . ' absent preserves behavior');
        putenv($name . '=0');
        check($read() === false, $name . ' off');
        putenv($name . '=1');
        check($read() === true, $name . ' on');
        putenv($name . '=invalid');
        $rejected = false;
        try { $read(); } catch (InvalidArgumentException) { $rejected = true; }
        check($rejected, $name . ' invalid rejected');
    } finally {
        putenv($old === false ? $name : $name . '=' . $old);
    }
}
check(FiscalRuntimeFlags::qrForFrozenPayload([]), 'historical record QR on');
check(!FiscalRuntimeFlags::qrForFrozenPayload(['fiscal_qr_enabled' => false]), 'frozen QR off');
check(FiscalRuntimeFlags::qrForFrozenPayload(['fiscal_qr_enabled' => true]), 'frozen QR on');

$oldAeat = getenv('SIF_AEAT_ENABLED');
$oldQr = getenv('SIF_FISCAL_QR_ENABLED');
try {
    foreach (['0', '1'] as $aeat) {
        foreach (['0', '1'] as $qr) {
            putenv('SIF_AEAT_ENABLED=' . $aeat);
            putenv('SIF_FISCAL_QR_ENABLED=' . $qr);
            check(FiscalRuntimeFlags::aeatEnabled() === ($aeat === '1')
                && FiscalRuntimeFlags::qrEnabled() === ($qr === '1'), 'independent matrix ' . $aeat . '/' . $qr);
        }
    }
    putenv('SIF_AEAT_ENABLED=0');
    // An uninitialized PDO throws on any SQL or transaction call.
    $db = new class extends PDO { public function __construct() {} };
    $transport = new class implements \Prisma\Sif\Contract\AeatTransport {
        public function send(array $payload): array { throw new RuntimeException('Unexpected transport'); }
    };
    // Direct calls must stop before the pre-send HOLD and before delegation.
    $flowDb = new class extends PDO {
        public int $calls = 0;
        public function __construct() {}
        public function prepare(string $query, array $options = []): PDOStatement|false {
            ++$this->calls;
            throw new RuntimeException('Unexpected SQL');
        }
    };
    $flowTransport = new class implements \Prisma\Sif\Contract\AeatTransport {
        public int $calls = 0;
        public function send(array $payload): array {
            ++$this->calls;
            throw new RuntimeException('Unexpected transport');
        }
    };
    $flow = new \Prisma\Sif\Aeat\FlowControlledTransport($flowDb, $flowTransport);
    foreach (['0', '1'] as $qr) {
        putenv('SIF_FISCAL_QR_ENABLED=' . $qr);
        $disabled = false;
        try { $flow->send([]); }
        catch (\Prisma\Sif\Exception\AeatNotSentException $e) {
            $disabled = $e->getMessage() === 'AEAT_SEND_DISABLED';
        }
        check($disabled && $flowDb->calls === 0 && $flowTransport->calls === 0,
            'flow transport off before SQL/HOLD/delegation, QR=' . $qr);
    }
    putenv('SIF_AEAT_ENABLED=invalid');
    $invalid = false;
    try { $flow->send([]); }
    catch (InvalidArgumentException) { $invalid = true; }
    check($invalid && $flowDb->calls === 0 && $flowTransport->calls === 0,
        'flow transport invalid flag before SQL/delegation');
    putenv('SIF_AEAT_ENABLED=0');
    $serial = new \Prisma\Sif\Aeat\SerialWorker($db, $transport);
    check($serial->runOnce(true)['reason'] === 'AEAT_SEND_DISABLED', 'serial off before SQL/recovery');
    $batchTransport = (new ReflectionClass(\Prisma\Sif\Aeat\BatchSoapTransport::class))->newInstanceWithoutConstructor();
    $batch = new \Prisma\Sif\Aeat\BatchSerialWorker($db, $batchTransport);
    check($batch->runOnce()['reason'] === 'AEAT_SEND_DISABLED', 'batch20 off before SQL');
    $processor = new \Prisma\Sif\Service\FiscalQueueProcessor(
        new \Prisma\Sif\Database\TransactionRunner($db),
        new \Prisma\Sif\Repository\FiscalQueueRepository(), $transport
    );
    check($processor->processNext()['reason'] === 'AEAT_SEND_DISABLED', 'processor off before claim');
    check($processor->processBatch(20)['reason'] === 'AEAT_SEND_DISABLED', 'processor batch off');
    check($processor->recoverStaleLocks(900) === 0, 'processor recovery paused');
    $rejected = false;
    try { FiscalRuntimeFlags::qrForFrozenPayload(['fiscal_qr_enabled' => '0']); }
    catch (UnexpectedValueException) { $rejected = true; }
    check($rejected, 'invalid frozen flag rejected');
} finally {
    putenv($oldAeat === false ? 'SIF_AEAT_ENABLED' : 'SIF_AEAT_ENABLED=' . $oldAeat);
    putenv($oldQr === false ? 'SIF_FISCAL_QR_ENABLED' : 'SIF_FISCAL_QR_ENABLED=' . $oldQr);
}

// Pure mail queue predicate: no historical/uncertain bypass and no SQL.
$guard = \Prisma\Sif\Service\CoursePaymentFiscalMailAttachment::class;
$untouched = ['STATUS' => 'PENDING', 'ATTEMPTS' => '0', 'PRIOR_ATTEMPTS' => '0',
    'RECORD_COUNT' => '1', 'LOCKED_AT' => null];
check($guard::isNeverAttemptedQueue([$untouched]), 'transitional mail untouched queue');
foreach (['STATUS' => 'REVIEW', 'ATTEMPTS' => 1, 'PRIOR_ATTEMPTS' => 1,
    'RECORD_COUNT' => 2, 'LOCKED_AT' => '2026-12-24 00:00:00'] as $key => $value) {
    check(!$guard::isNeverAttemptedQueue([array_replace($untouched, [$key => $value])]),
        'transitional mail blocks ' . $key);
}
foreach (array_keys($untouched) as $key) {
    $missing = $untouched;
    unset($missing[$key]);
    check(!$guard::isNeverAttemptedQueue([$missing]), 'transitional mail missing ' . $key);
}
check(!$guard::isNeverAttemptedQueue([]), 'transitional mail missing queue');
check(!$guard::isNeverAttemptedQueue([$untouched, $untouched]), 'transitional mail ambiguous queue');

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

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

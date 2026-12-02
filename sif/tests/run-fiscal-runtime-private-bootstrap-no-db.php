<?php
declare(strict_types=1);

// Run each scenario in a fresh CLI process, with no DB, HTTP or real secrets.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

use Prisma\Sif\Service\FiscalRuntimeFlags;
use Prisma\Sif\Aeat\SoapTransport;
use Prisma\Sif\Aeat\BatchSoapTransport;
use Prisma\Sif\Exception\AeatNotSentException;

$mode = $argv[1] ?? 'off';
$ini = match ($mode) {
    'off' => "SIF_AEAT_ENABLED=\"0\"\nSIF_FISCAL_QR_ENABLED=\"0\"\n",
    'legacy' => "; no fiscal flags\n",
    'invalid' => "SIF_AEAT_ENABLED=\"invalid\"\n",
    'malformed' => "SIF_AEAT_ENABLED=\"\n",
    default => throw new InvalidArgumentException('Unknown test scenario'),
};
$file = tempnam(sys_get_temp_dir(), 'sif-flags-');
if ($file === false) { throw new RuntimeException('Cannot create private test fixture'); }
function ensure(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
try {
    ensure(file_put_contents($file, $ini) === strlen($ini), 'Fixture write failed');
    putenv('SIF_RUNTIME_SECRETS_FILE=' . $file);
    putenv('SIF_AEAT_ENABLED');
    putenv('SIF_FISCAL_QR_ENABLED');
    require dirname(__DIR__) . '/src/autoload.php';
    ensure(getenv('SIF_AEAT_ENABLED') === false, 'Autoload must remain side-effect free');

    // Reflection deliberately omits certificates and evidence stores: the
    // disabled guard must run before accessing them or performing any HTTP.
    $soap = (new ReflectionClass(SoapTransport::class))->newInstanceWithoutConstructor();
    $batch = (new ReflectionClass(BatchSoapTransport::class))->newInstanceWithoutConstructor();

    if ($mode === 'off') {
        foreach ([fn() => $soap->send([]), fn() => $batch->send([], [])] as $send) {
            $blocked = false;
            try { $send(); }
            catch (AeatNotSentException $e) { $blocked = $e->getMessage() === 'AEAT_SEND_DISABLED'; }
            ensure($blocked, 'Direct transport did not respect private INI');
        }
        ensure(!FiscalRuntimeFlags::aeatEnabled() && !FiscalRuntimeFlags::qrEnabled(), 'Both private flags must be off');
        ensure(file_put_contents($file, "SIF_AEAT_ENABLED=\"1\"\n") !== false, 'Fixture update failed');
        ensure(!FiscalRuntimeFlags::aeatEnabled(), 'Private runtime must not reload on every read');
    } elseif ($mode === 'legacy') {
        ensure(FiscalRuntimeFlags::aeatEnabled() && FiscalRuntimeFlags::qrEnabled(), 'Absent flags must preserve legacy behavior');
    } elseif ($mode === 'invalid') {
        $blocked = false;
        try { $soap->send([]); }
        catch (InvalidArgumentException $e) { $blocked = str_contains($e->getMessage(), 'SIF_AEAT_ENABLED'); }
        ensure($blocked, 'Invalid private flag must block direct transport');
    } else {
        // Even when a caller catches the initial configuration error,
        // require_once must not allow subsequent fallback to enabled.
        for ($i = 0; $i < 2; ++$i) {
            $blocked = false;
            try { FiscalRuntimeFlags::aeatEnabled(); }
            catch (RuntimeException $e) { $blocked = true; }
            ensure($blocked, 'Malformed private configuration must remain blocked');
        }
    }
    echo 'PASS: private fiscal runtime bootstrap / ', $mode, PHP_EOL;
} finally {
    unlink($file);
}

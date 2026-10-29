<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysGenericIntentSourceGuard;

$guard = new RedsysGenericIntentSourceGuard();
$cases = [
    ['PACK preserved with specialised staging', 'PACK', true],
    ['withdrawn debt retains separate flags', 'WITHDRAWN_COURSE_DEBT', true],
    ['CURS cannot skip balance gate', 'CURS', false],
    ['USOC cannot skip payer gate', 'USOC_ALUMNE', false],
    ['GRUP cannot skip shared coverage', 'GRUP', false],
    ['REGAL cannot skip gift state', 'REGAL', false],
    ['unknown source rejected', 'UNKNOWN', false],
    ['blank source rejected', '', false],
    ['un-normalised source rejected by policy', 'curs', false],
];
$passed = 0;
foreach ($cases as [$description, $sourceType, $allowed]) {
    $actualAllowed = false;
    $errorOk = true;
    try {
        $guard->assertAllowed($sourceType);
        $actualAllowed = true;
    } catch (SifException $exception) {
        $errorOk = $exception->getCode() === 422;
    } catch (Throwable) {
        $errorOk = false;
    }
    $ok = $actualAllowed === $allowed && $errorOk;
    $passed += (int) $ok;
    echo ($ok ? '[PASS] ' : '[FAIL] '), $description, PHP_EOL;
}

// Structural contract: production endpoint must invoke the guard after
// normalising the source and before any intent-creation service is called.
$endpoint = file_get_contents(dirname(__DIR__) . '/public/api/redsys/intents/create.php');
$normalize = is_string($endpoint) ? strpos($endpoint, '$sourceType = strtoupper(trim(') : false;
$guardCall = is_string($endpoint) ? strpos($endpoint, '(new RedsysGenericIntentSourceGuard())->assertAllowed($sourceType);') : false;
$service = is_string($endpoint) ? strpos($endpoint, 'new RedsysPaymentIntentService(') : false;
$wired = $normalize !== false && $guardCall !== false && $service !== false
    && $normalize < $guardCall && $guardCall < $service;
$passed += (int) $wired;
echo ($wired ? '[PASS] ' : '[FAIL] '), 'generic HTTP entrypoint wiring (static)', PHP_EOL;

$total = count($cases) + 1;
echo "UC-051 generic Redsys source gate: {$passed}/{$total} PASS (no BD, no HTTP)\n";
exit($passed === $total ? 0 : 1);

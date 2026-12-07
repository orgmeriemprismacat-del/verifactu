<?php
declare(strict_types=1);

/**
 * Executable regression over the ORIGINAL generic RedsysPaymentIntentService:
 * malformed explicit EXPIRES_AT is never equal to historical SQL NULL.
 * This does not run DB, bank, callback, worker, or fiscal settlement.
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysPaymentIntentService;

$service = (new ReflectionClass(RedsysPaymentIntentService::class))->newInstanceWithoutConstructor();
$assertExpiry = new ReflectionMethod(RedsysPaymentIntentService::class, 'assertUnexpiredExistingIntent');
$pass = $fail = 0;
foreach (['UTC', 'Europe/Madrid', 'Asia/Tokyo'] as $zone) {
    date_default_timezone_set($zone);
    $future = gmdate('Y-m-d H:i:s', time() + 3600);
    $cases = [
        ['name' => 'historical-null', 'row' => ['EXPIRES_AT' => null], 'ok' => true],
        ['name' => 'future-utc', 'row' => ['EXPIRES_AT' => $future], 'ok' => true],
        ['name' => 'missing-field', 'row' => [], 'ok' => false],
        ['name' => 'explicit-empty', 'row' => ['EXPIRES_AT' => ''], 'ok' => false],
        ['name' => 'spaces-only', 'row' => ['EXPIRES_AT' => '  '], 'ok' => false],
        ['name' => 'padded-future', 'row' => ['EXPIRES_AT' => ' ' . $future], 'ok' => false],
        ['name' => 'datetime-suffix', 'row' => ['EXPIRES_AT' => $future . 'Z'], 'ok' => false],
        ['name' => 'invalid-calendar', 'row' => ['EXPIRES_AT' => '2099-02-31 10:00:00'], 'ok' => false],
        ['name' => 'expired', 'row' => ['EXPIRES_AT' => '2000-01-01 00:00:00'], 'ok' => false],
        ['name' => 'numeric-expiry', 'row' => ['EXPIRES_AT' => 1234], 'ok' => false],
    ];
    foreach ($cases as $test) {
        try {
            $assertExpiry->invoke($service, $test['row']);
            $ok = $test['ok'];
        } catch (SifException $error) {
            $ok = !$test['ok'] && $error->getCode() === 409;
        } catch (Throwable $error) {
            $ok = false;
        }
        echo ($ok ? '[PASS]' : '[FAIL]') . ' zone=' . $zone . ' case=' . $test['name'] . PHP_EOL;
        $ok ? ++$pass : ++$fail;
    }
}
echo "UC-112 generic expiry: {$pass} PASS / {$fail} FAIL" . PHP_EOL;
exit($pass === 30 && $fail === 0 ? 0 : 1);
